<?php

namespace App\Services\PrintForms;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

class PznPartsReportXlsxGenerator
{
    public function generate(array $context): string
    {
        $template = $context['template'] ?? [];
        if (($context['format'] ?? null) !== 'xlsx'
            || ($template['disk'] ?? null) !== 'print_templates'
            || ($template['path'] ?? null) !== 'xlsx/ingosstrakh/parts-v1.xlsx'
            || !is_array($context['report_rows'] ?? null)) {
            throw new RuntimeException('Некорректный XLSX-контекст приложения к ПЗН.');
        }
        $disk = Storage::disk('print_templates');
        if (!$disk->exists($template['path'])) {
            throw new RuntimeException('Утверждённый XLSX-шаблон не найден.');
        }
        $templatePath = $disk->path($template['path']);
        $hash = hash_file('sha256', $templatePath);
        if (!is_string($hash) || !hash_equals((string) ($template['sha256'] ?? ''), $hash)) {
            throw new RuntimeException('XLSX-шаблон изменён после подготовки операции. Создайте новую операцию.');
        }
        $book = null;
        $output = null;
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false);
            $book = $reader->load($templatePath);
            $sheet = $book->getSheet(0);
            // Привязка к приложенной утверждённой версии. Не перерисовываем форму.
            if (trim((string) $sheet->getCell('A12')->getValue()) !== 'Итого:') {
                throw new RuntimeException('Структура XLSX-шаблона отличается от утверждённой версии.');
            }
            $colors = [];
            foreach (['original' => 'H1', 'analogue' => 'H2', 'used' => 'H3', 'sto' => 'H1'] as $kind => $cell) {
                $fill = $sheet->getStyle($cell)->getFill();
                $colors[$kind] = [$fill->getFillType(), $fill->getStartColor()->getARGB()];
            }
            // В исходной форме образцы деталей занимают строки 4..11.
            $rows = $context['report_rows'];
            $capacity = max(1, count($rows));
            $delta = $capacity - 8;
            if ($delta > 0) {
                $sheet->insertNewRowBefore(12, $delta);
            } elseif ($delta < 0) {
                $sheet->removeRow(4 + $capacity, -$delta);
            }
            $total = 4 + $capacity;
            $height = $sheet->getRowDimension(4)->getRowHeight();
            // Копируем оформление строки-макета, включая пустые G:I.
            for ($r = 4; $r < $total; $r++) {
                if ($r !== 4) {
                    foreach (range('A', 'I') as $column) {
                        $sheet->duplicateStyle($sheet->getStyle($column . '4'), $column . $r);
                    }
                    $sheet->getRowDimension($r)->setRowHeight($height);
                }
                foreach (range('A', 'I') as $column) {
                    $sheet->getCell($column . $r)->setValue(null);
                }
            }
            foreach ($rows as $index => $row) {
                $r = 4 + $index;
                $kind = $row['selection_kind'] ?? null;
                if (!isset($colors[$kind])) {
                    throw new RuntimeException('Неизвестный вариант цены в XLSX.');
                }
                // Явный текст: ведущие нули и строки с = не превращаются в формулы.
                $sheet->setCellValueExplicit("A{$r}", (string) $row['catalog'], DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("B{$r}", (string) $row['name'], DataType::TYPE_STRING);
                foreach (['C' => 'rsa', 'D' => 'market', 'E' => 'original', 'F' => 'selected'] as $column => $key) {
                    $amount = $row[$key] ?? null;
                    if ($amount !== null && (!is_int($amount) || $amount < 0)) {
                        throw new RuntimeException("Некорректная сумма XLSX в {$key}.");
                    }
                    if ($amount !== null) {
                        $sheet->setCellValueExplicit($column . $r, $amount / 100, DataType::TYPE_NUMERIC);
                    }
                }
                [$fillType, $argb] = $colors[$kind];
                $fill = $sheet->getStyle("F{$r}")->getFill();
                $fill->setFillType($fillType);
                $fill->getStartColor()->setARGB($argb);
            }
            foreach (['C', 'D', 'E', 'F'] as $column) {
                $formula = $rows === [] ? '=0' : "=SUM({$column}4:{$column}" . ($total - 1) . ')';
                $sheet->setCellValue($column . $total, $formula);
            }
            // Сохраняем утверждённый смысл процентов: стоимость / РСА * 100.
            foreach ([3 => 'D', 4 => 'F', 5 => 'E'] as $offset => $column) {
                $r = $total + $offset;
                $sheet->setCellValue("C{$r}", "={$column}{$total}-C{$total}");
                $sheet->setCellValue("D{$r}", "=IFERROR({$column}{$total}/C{$total}*100,0)");
            }
            $directory = storage_path('app/private/print-form-previews');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Не удалось создать временный каталог XLSX.');
            }
            $output = $directory . DIRECTORY_SEPARATOR . 'pzn_parts_' . Str::uuid() . '.xlsx';
            $writer = new Xlsx($book);
            $writer->setPreCalculateFormulas(true);
            $writer->save($output);
            clearstatcache(true, $output);
            if (!is_file($output) || filesize($output) <= 0) {
                throw new RuntimeException('Не удалось сохранить XLSX-приложение.');
            }
            return $output;
        } catch (Throwable $error) {
            if ($output !== null && is_file($output)) {
                @unlink($output);
            }
            throw $error;
        } finally {
            if ($book !== null) {
                $book->disconnectWorksheets();
            }
        }
    }
}
