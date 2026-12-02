<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PrintForms\DocxFormPreviewGenerator;
use App\Services\PrintForms\InvoiceFormContextBuilder;
use App\Services\PrintForms\InvoiceSourceBuilder;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class PrintFormPreviewCommand extends Command
{
    protected $signature = 'print-forms:preview
        {applicationId : ID дела}
        {userId : ID пользователя, от имени которого проверяются права}
        {--form=zn : Код формы: sch, zn или sch_def}
        {--facsimile : Добавить факсимиле печати и подписи}';

    protected $description =
        'Создать тестовый DOCX без публикации в документы дела';

    public function handle(
        InvoiceSourceBuilder $sourceBuilder,
        InvoiceFormContextBuilder $contextBuilder,
        DocxFormPreviewGenerator $generator
    ): int {
        $applicationId = filter_var(
            $this->argument('applicationId'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        $userId = filter_var(
            $this->argument('userId'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($applicationId === false || $userId === false) {
            $this->error(
                'ID дела и пользователя должны быть положительными целыми числами.'
            );

            return self::FAILURE;
        }

        $formCode = strtolower(
            trim((string) $this->option('form'))
        );

        if (!in_array($formCode, ['sch', 'zn', 'sch_def'], true)) {
            $this->error(
                'Допустимые коды форм: sch, zn, sch_def.'
            );

            return self::FAILURE;
        }

        $withFacsimile = (bool) $this->option('facsimile');

        try {
            $user = User::findOrFail($userId);

            /*
             * Используем существующий сборщик источника,
             * включая предусмотренные в нём проверки доступа.
             */
            $source = $sourceBuilder->build(
                $applicationId,
                $user
            );

            $forms = $contextBuilder->build($source);
            $context = $forms[$formCode] ?? null;

            if (!is_array($context)) {
                throw new RuntimeException(
                    "Не подготовлен контекст формы {$formCode}."
                );
            }

            $legalEntityId = (int) (
                $source['legal_entity_id'] ?? 0
            );

            if ($legalEntityId <= 0) {
                throw new RuntimeException(
                    'Не определено юридическое лицо исполнителя.'
                );
            }

            $path = $generator->generate(
                context: $context,
                formCode: $formCode,
                legalEntityId: $legalEntityId,
                withFacsimile: $withFacsimile
            );

            $this->info('Тестовый DOCX создан.');

            $this->table(
                ['Параметр', 'Значение'],
                [
                    ['Дело', (string) $applicationId],
                    ['Форма', $formCode],
                    ['Юрлицо исполнителя', (string) $legalEntityId],
                    [
                        'Факсимиле',
                        $withFacsimile ? 'Включено' : 'Выключено',
                    ],
                ]
            );

            $this->newLine();
            $this->line($path);

            $this->newLine();
            $this->comment(
                'Файл не опубликован в дело. Статусы не изменялись.'
            );

            return self::SUCCESS;
        } catch (Throwable $error) {
            report($error);

            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}