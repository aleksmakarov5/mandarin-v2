<?php

namespace App\Services\PrintForms;

use Carbon\CarbonImmutable;
use RuntimeException;

class PrintFormDocumentName
{
    public static function title(
        string $formCode,
        array $context,
        string $documentDate
    ): string {
        [$label, $numberMarker] = match ($formCode) {
            'sch' => ['Счёт', 'sch_number'],
            'zn' => ['Заказ-наряд', 'number'],
            'sch_def' => ['Счёт за дефектовку', 'sch_number'],

            'dk' => ['Договор ремонта', 'number'],
            'if' => ['Информационный акт', 'number'],
            'sogl' => ['Соглашение о ремонте', 'number'],

            'ap' => ['Акт приёма автомобиля в ремонт', 'number'],
            'ap_osmotr' => ['Акт приёма автомобиля на осмотр', 'number'],
            'as' => ['Акт сдачи автомобиля', 'number'],
            'hda' => ['Акт скрытых повреждений', 'number'],
            'ds' => ['Дополнительное соглашение', 'number'],
            'rv' => ['Ремонтная ведомость', 'number'],
            'pzn' => ['Предварительный заказ-наряд', 'number'],
            'avr' => ['Акт выполненных работ', 'number'],
            'upd' => ['УПД ремонта', 'number'],
            'upd_def' => ['УПД дефектовки', 'number'],

            default => throw new RuntimeException(
                "Не настроено название формы {$formCode}."
            ),
        };

        $number = $context['placeholders'][$numberMarker] ?? null;

        if (
            !is_scalar($number)
            || trim((string) $number) === ''
        ) {
            throw new RuntimeException(
                "В контексте {$formCode} отсутствует номер {$numberMarker}."
            );
        }

        $date = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $documentDate
        )->format('d.m.Y');

        $title = $label
            . ' № '
            . trim((string) $number)
            . ' от '
            . $date;

        if (mb_strlen($title) > 240) {
            throw new RuntimeException(
                'Название печатной формы слишком длинное.'
            );
        }

        return $title;
    }

    public static function fileName(
        string $title,
        string $extension
    ): string {
        /*
         * Недопустимые символы имени файла заменяем.
         * Знак № и кириллицу сохраняем.
         */
        $name = preg_replace(
            '~[<>:"/\\\\|?*\x00-\x1F\x7F]+~u',
            '-',
            $title
        );

        $name = trim($name ?? '', " .\t\n\r\0\x0B");

        if ($name === '') {
            $name = 'document';
        }

        $extension = strtolower($extension);

        if (!preg_match('/^[a-z0-9]{1,10}$/D', $extension)) {
            throw new RuntimeException(
                'Недопустимое расширение файла.'
            );
        }

        if (!str_ends_with(mb_strtolower($name), '.' . $extension)) {
            $name .= '.' . $extension;
        }

        return $name;
    }
}