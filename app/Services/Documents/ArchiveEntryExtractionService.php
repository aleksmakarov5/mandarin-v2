<?php

namespace App\Services\Documents;

use App\Models\ArchiveEntry;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class ArchiveEntryExtractionService
{
    /**
     * $archivePath — локальная рабочая копия архива.
     *
     * Возвращает путь к временному извлечённому файлу.
     * Удалить этот файл обязан вызывающий сервис
     * после проверки и публикации.
     */
    public function extract(
        string $archivePath,
        ArchiveEntry $entry
    ): string {
        if (!is_file($archivePath) || !is_readable($archivePath)) {
            throw new RuntimeException(
                'Рабочая копия архива недоступна.'
            );
        }

        if (
            !(bool) $entry->is_safe
            || $entry->entry_type !== 'file'
        ) {
            throw new RuntimeException(
                'Этот элемент нельзя извлекать автоматически.'
            );
        }

        $sourcePath = (string) $entry->source_path;

        if ($sourcePath === '') {
            throw new RuntimeException(
                'Не сохранён исходный путь элемента. '
                . 'Повторите индексацию архива.'
            );
        }

        /*
         * Не разрешаем управляющие символы и синтаксис
         * listfile 7-Zip. Не угадываем неоднозначные имена.
         */
        if (
            preg_match('/[\x00-\x1F\x7F]/', $sourcePath)
            || str_starts_with($sourcePath, '@')
        ) {
            throw new RuntimeException(
                'Путь элемента не подходит для безопасного извлечения.'
            );
        }

        $sizeValue = $entry->uncompressed_size;

        if (
            $sizeValue === null
            || !preg_match('/^\d+$/D', (string) $sizeValue)
        ) {
            throw new RuntimeException(
                'В каталоге не указан корректный размер элемента.'
            );
        }

        $expectedBytes = (int) $sizeValue;

        $maxEntryBytes = (int) config(
            'documents.archives.max_entry_bytes',
            209715200
        );

        if (
            $maxEntryBytes <= 0
            || $expectedBytes > $maxEntryBytes
        ) {
            throw new RuntimeException(
                'Элемент превышает допустимый размер.'
            );
        }

        $binary = (string) config(
            'documents.archives.executable'
        );

        if ($binary === '') {
            throw new RuntimeException(
                'Не задан путь к 7-Zip.'
            );
        }

        $temporaryPath = tempnam(
            sys_get_temp_dir(),
            'mandarin-entry-'
        );

        if ($temporaryPath === false) {
            throw new RuntimeException(
                'Не удалось создать временный файл элемента.'
            );
        }

        $destination = null;
        $completed = false;
        $receivedBytes = 0;

        /*
         * Заведомо случайный пароль исключает интерактивный
         * запрос для зашифрованного архива.
         *
         * Импорт архивов с паролем сейчас не поддерживается.
         */
        $password = bin2hex(random_bytes(32));

        $process = new Process([
            $binary,
            'x',
            '-so',
            '-y',
            '-bd',
            '-bb0',

            // Выводить данные файла в stdout, сообщения — в stderr.
            '-bso0',
            '-bse2',
            '-bsp0',

            // Имена рассматриваются буквально, без масок.
            '-spd',

            // Не выбирать соседний файл только из-за регистра.
            '-ssc',

            '-p' . $password,
            '--',
            $archivePath,
            $sourcePath,
        ]);

        $process->setInput(null);
        $process->setTimeout(180);

        try {
            $destination = fopen($temporaryPath, 'wb');

            if ($destination === false) {
                throw new RuntimeException(
                    'Не удалось открыть временный файл для записи.'
                );
            }

            $process->run(
                function (string $type, string $buffer) use ($process, $destination, $expectedBytes, $maxEntryBytes, &$receivedBytes): void {
                    if ($type === Process::ERR) {
                        /*
                         * Не накапливаем диагностический вывод
                         * внешней программы в памяти.
                         */
                        $process->clearErrorOutput();

                        return;
                    }

                    $length = strlen($buffer);

                    if (
                        $length > $maxEntryBytes - $receivedBytes
                        || $length > $expectedBytes - $receivedBytes
                    ) {
                        throw new RuntimeException(
                            'Фактический размер элемента превышает '
                            . 'размер каталога или установленный лимит.'
                        );
                    }

                    $offset = 0;

                    while ($offset < $length) {
                        $written = fwrite(
                            $destination,
                            substr($buffer, $offset)
                        );

                        if ($written === false || $written === 0) {
                            throw new RuntimeException(
                                'Не удалось записать извлечённый файл.'
                            );
                        }

                        $offset += $written;
                    }

                    $receivedBytes += $length;

                    /*
                     * Symfony Process иначе сохраняет stdout.
                     * Содержимое уже записано в рабочий файл.
                     */
                    $process->clearOutput();
                }
            );

            if (!$process->isSuccessful()) {
                throw new RuntimeException(
                    '7-Zip не смог извлечь элемент. '
                    . 'Возможные причины: повреждение архива, '
                    . 'шифрование или неподдерживаемая структура.'
                );
            }

            if ($receivedBytes !== $expectedBytes) {
                throw new RuntimeException(
                    'Размер извлечённого файла не совпадает с каталогом.'
                );
            }

            if (!fflush($destination)) {
                throw new RuntimeException(
                    'Не удалось завершить запись извлечённого файла.'
                );
            }

            $completed = true;

            return $temporaryPath;
        } catch (Throwable $error) {
            if ($process->isRunning()) {
                $process->stop(1);
            }

            throw $error;
        } finally {
            if (is_resource($destination)) {
                fclose($destination);
            }

            if (!$completed) {
                @unlink($temporaryPath);
            }
        }
    }
}