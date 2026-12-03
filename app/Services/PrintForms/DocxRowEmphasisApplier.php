<?php

namespace App\Services\PrintForms;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use Throwable;
use ZipArchive;

class DocxRowEmphasisApplier
{
    private const W =
        'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /**
     * Возвращает отдельную готовую копию DOCX.
     * Исходный файл не изменяет.
     */
    public function apply(
        string $docxPath,
        array $tokens
    ): string {
        if ($tokens === []) {
            return $docxPath;
        }

        $tokens = array_values(array_unique($tokens));

        foreach ($tokens as $token) {
            if (
                !is_string($token)
                || preg_match(
                    '/^MANDARINBOLD[a-f0-9]{32}END$/D',
                    $token
                ) !== 1
            ) {
                throw new RuntimeException(
                    'Некорректная метка выделения строки.'
                );
            }
        }

        $readyPath = dirname($docxPath)
            . DIRECTORY_SEPARATOR
            . pathinfo($docxPath, PATHINFO_FILENAME)
            . '_styled_'
            . bin2hex(random_bytes(8))
            . '.docx';

        if (!copy($docxPath, $readyPath)) {
            throw new RuntimeException(
                'Не удалось создать копию DOCX для оформления.'
            );
        }

        $zip = new ZipArchive();
        $opened = false;

        try {
            if ($zip->open($readyPath) !== true) {
                throw new RuntimeException(
                    'Не удалось открыть DOCX для оформления.'
                );
            }

            $opened = true;

            $xml = $zip->getFromName('word/document.xml');

            if ($xml === false) {
                throw new RuntimeException(
                    'В DOCX отсутствует word/document.xml.'
                );
            }

            $dom = new DOMDocument();

            $previous = libxml_use_internal_errors(true);

            try {
                $loaded = $dom->loadXML(
                    $xml,
                    LIBXML_NONET
                );
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }

            if (!$loaded) {
                throw new RuntimeException(
                    'Некорректный XML документа.'
                );
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', self::W);

            $found = array_fill_keys($tokens, false);

            foreach ($xpath->query('//w:tr') as $row) {
                $marked = false;

                /*
                 * PHPWord подставляет название и временную
                 * метку в текстовые узлы строки таблицы.
                 */
                foreach ($xpath->query('.//w:t', $row) as $text) {
                    $value = $text->textContent;

                    foreach ($tokens as $token) {
                        if (!str_contains($value, $token)) {
                            continue;
                        }

                        $value = str_replace($token, '', $value);

                        $found[$token] = true;
                        $marked = true;
                    }

                    if ($value !== $text->textContent) {
                        $text->textContent = $value;
                    }
                }

                if (!$marked) {
                    continue;
                }

                /*
                 * Жирным выделяется вся строка,
                 * включая наименование, количество и суммы.
                 */
                foreach ($xpath->query('.//w:r', $row) as $run) {
                    $properties = $xpath
                        ->query('./w:rPr', $run)
                        ->item(0);

                    if (!$properties instanceof DOMElement) {
                        $properties = $dom->createElementNS(
                            self::W,
                            'w:rPr'
                        );

                        $run->insertBefore(
                            $properties,
                            $run->firstChild
                        );
                    }

                    foreach (['b', 'bCs'] as $propertyName) {
                        $property = $xpath
                            ->query(
                                './w:' . $propertyName,
                                $properties
                            )
                            ->item(0);

                        if (!$property instanceof DOMElement) {
                            $property = $dom->createElementNS(
                                self::W,
                                'w:' . $propertyName
                            );

                            $properties->appendChild($property);
                        }

                        $property->setAttributeNS(
                            self::W,
                            'w:val',
                            '1'
                        );
                    }
                }
            }

            if (in_array(false, $found, true)) {
                throw new RuntimeException(
                    'Не найдены все строки для выделения. '
                    . 'Документ не будет выдан с временными метками.'
                );
            }

            $resultXml = $dom->saveXML();

            if (
                $resultXml === false
                || !$zip->addFromString(
                    'word/document.xml',
                    $resultXml
                )
            ) {
                throw new RuntimeException(
                    'Не удалось записать оформление строк.'
                );
            }

            $closed = $zip->close();
            $opened = false;

            if (!$closed) {
                throw new RuntimeException(
                    'Не удалось сохранить оформленный DOCX.'
                );
            }

            return $readyPath;
        } catch (Throwable $error) {
            if ($opened) {
                $zip->close();
            }

            unset($zip);
            @unlink($readyPath);

            throw $error;
        }
    }
}