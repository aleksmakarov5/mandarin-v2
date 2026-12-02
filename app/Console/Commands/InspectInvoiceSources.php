<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PrintForms\InvoiceSourceBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;
use Throwable;
use App\Services\PrintForms\RepairInvoiceAmountsBuilder;
use App\Services\PrintForms\InvoiceFormContextBuilder;


class InspectInvoiceSources extends Command
{
    protected $signature =
        'print-forms:inspect {applicationId} {userId}';

    protected $description =
        'Проверить исходники счёта и заказ-наряда без генерации файлов';

    public function handle(
        InvoiceSourceBuilder $builder
    ): int {
        try {
            $user = User::findOrFail(
                $this->argument('userId')
            );

            $source = $builder->build(
                (int) $this->argument('applicationId'),
                $user
            );
            $contexts = app(
                InvoiceFormContextBuilder::class
            )->build($source);

            $znDetails = $contexts['zn']['details'] ?? [];

            $this->newLine();
            $this->info('Детализация заказ-наряда:');

            $this->line(json_encode(
                [
                    'parts_count' => count(
                        $znDetails['parts'] ?? []
                    ),

                    'works_count' => count(
                        $znDetails['works'] ?? []
                    ),

                    'parts_total' => $znDetails['parts_total']
                        ?? null,

                    'works_total' => $znDetails['works_total']
                        ?? null,

                    'placeholders' => $znDetails['placeholders']
                        ?? [],

                    'first_part' => $znDetails['parts'][0]
                        ?? null,

                    'first_work' => $znDetails['works'][0]
                        ?? null,
                ],
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_THROW_ON_ERROR
            ));

            $this->newLine();
            $this->info('Проверка покрытия маркеров:');

            /*
             * Эти переменные обслуживаются отдельными механизмами,
             * а не обычной подстановкой строк.
             */
            $imageMarkers = [
                'company_logo',
                'company_signature',
                'company_stamp',
            ];

            $znRowMarkers = [
                'SparePart',
                'part_number',
                'count',
                'price',
                'summ',
                'iznos',
                'sum_half',

                'work_name',
                'count_hours',
                'price_w',
                'sum_w',
            ];

            $hasUnresolved = false;

            foreach ($contexts as $code => $context) {
                $template = $context['template'];

                $processor = new TemplateProcessor(
                    Storage::disk($template['disk'])
                        ->path($template['path'])
                );

                $variables = array_values(array_unique(
                    $processor->getVariables()
                ));

                unset($processor);

                $provided = array_keys(
                    $context['placeholders']
                );

                $special = $imageMarkers;

                if ($code === 'zn') {
                    $special = array_merge(
                        $special,
                        $znRowMarkers
                    );
                }

                $unresolved = array_values(array_diff(
                    $variables,
                    $provided,
                    $special
                ));

                sort($unresolved, SORT_STRING);

                $deferred = array_values(array_intersect(
                    $variables,
                    $special
                ));

                $this->newLine();
                $this->info($code);

                $this->line(
                    'Подготовлено обычных маркеров: '
                    . count(array_intersect($variables, $provided))
                );

                if ($deferred !== []) {
                    $this->line(
                        'Отдельный обработчик: '
                        . implode(', ', $deferred)
                    );
                }

                if ($unresolved !== []) {
                    $hasUnresolved = true;

                    $this->warn(
                        'Нет значения или соответствия: '
                        . implode(', ', $unresolved)
                    );
                } else {
                    $this->line(
                        'Нерешённых обычных маркеров нет.'
                    );
                }
            }

            if ($hasUnresolved) {
                $this->warn(
                    'Проверка диагностическая. '
                    . 'Генерацию итоговых документов пока не включаем.'
                );
            }

            $this->newLine();
            $this->info('Контексты документов комплекта:');

            foreach ($contexts as $code => $context) {
                $this->line(json_encode(
                    [
                        'form' => $code,
                        'template_id' => $context['template']['template_id'],
                        'version' => $context['template']['version'],
                        'placeholders' => $context['placeholders'],
                    ],
                    JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
                ));
            }

            $this->info(
                'Исходники доступны. Документы не создавались.'
            );

            $this->table(
                ['Показатель', 'Значение'],
                [
                    ['Дело', $source['application_id']],
                    ['СК', $source['insurance_company_id']],
                    ['Юрлицо', $source['legal_entity_id']],
                    ['Запчастей', count($source['parts'])],
                    ['Работ', count($source['works'])],
                ]
            );

            foreach ($source['templates'] as $code => $template) {
                $this->newLine();

                $this->info(
                    "{$code}: шаблон #{$template['template_id']}, "
                    . "версия {$template['version']}"
                );

                $path = Storage::disk($template['disk'])
                    ->path($template['path']);

                $processor = new TemplateProcessor($path);

                $variables = array_values(array_unique(
                    $processor->getVariables()
                ));

                sort($variables, SORT_STRING);

                $this->line(implode(', ', $variables));

                unset($processor);
            }

            $this->newLine();
            $this->info('Фактический результат финансового сервиса:');

            $this->line(json_encode(
                $source['finance'],
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_THROW_ON_ERROR
            ));

            $invoiceAmounts = app(
                RepairInvoiceAmountsBuilder::class
            )->build($source);

            $this->newLine();
            $this->info('Денежные маркеры счёта на ремонт:');

            $this->line(json_encode(
                $invoiceAmounts,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_THROW_ON_ERROR
            ));
            $this->newLine();

            $this->info('Номера документов:');

            $this->line(json_encode(
                $source['numbers'],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            ));

            $repairAmounts = app(
                RepairInvoiceAmountsBuilder::class
            )->build($source, 'repair');

            $this->newLine();
            $this->info('Суммы ремонта:');

            $this->line(json_encode(
                $repairAmounts,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
            ));

            if ($source['include_defect']) {
                $defectAmounts = app(
                    RepairInvoiceAmountsBuilder::class
                )->build($source, 'defect');

                $this->newLine();
                $this->info('Суммы дефектовки:');

                $this->line(json_encode(
                    $defectAmounts,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                ));
            } else {
                $this->newLine();
                $this->info(
                    'Счёт дефектовки не включён: согласованная сумма равна нулю.'
                );
            }

            /*
             * Выводим названия полей, но не персональные
             * данные клиента и не банковские реквизиты.
             */
            foreach ([
                'application',
                'insurance',
                'legal_entity',
                'estimate',
            ] as $section) {
                $this->newLine();
                $this->info("Поля {$section}:");

                $this->line(implode(
                    ', ',
                    array_keys($source[$section])
                ));
            }

            foreach (['parts', 'works'] as $section) {
                $this->newLine();
                $this->info("Поля {$section}:");

                $firstRow = $source[$section][0] ?? [];

                $this->line(
                    $firstRow === []
                    ? 'Нет строк для проверки.'
                    : implode(', ', array_keys($firstRow))
                );
            }

            foreach ($source['warnings'] as $warning) {
                $this->warn($warning);
            }

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}