<?php

namespace App\Services\PrintForms;

use App\Models\LegalEntity;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use ZipArchive;

class PrintFormFacsimileApplier
{
    private const W =
        'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const REL =
        'http://schemas.openxmlformats.org/package/2006/relationships';

    private const IMAGE_REL =
        'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image';

    private const CONTENT_TYPES =
        'http://schemas.openxmlformats.org/package/2006/content-types';

    private const MARKERS = [
        'company_signature' => [
            'column' => 'signature_image_path',
            'kind' => 'signature',
            'label' => 'подпись',

            // Максимальный размер изображения, пиксели.
            'width' => 120,
            'height' => 45,

            // Смещение относительно позиции маркера.
            'x_mm' => 15,
            'y_mm' => -5,
        ],

        'company_stamp' => [
            'column' => 'stamp_image_path',
            'kind' => 'stamp',
            'label' => 'печать',

            'width' => 100,
            'height' => 100,

            'x_mm' => 3,
            'y_mm' => -5,
        ],
    ];

    /**
     * Проверяет изображения и заменяет маркеры
     * временными уникальными метками.
     *
     * Возвращает данные для finalize().
     */
    public function apply(
        TemplateProcessor $processor,
        ?int $legalEntityId,
        bool $enabled
    ): array {
        if (!$enabled) {
            foreach (array_keys(self::MARKERS) as $marker) {
                $processor->setValue($marker, '');
            }

            return [];
        }

        if ($legalEntityId === null || $legalEntityId <= 0) {
            throw new RuntimeException(
                'Для факсимиле не определено юридическое лицо исполнителя.'
            );
        }

        $variables = $processor->getVariables();

        foreach (self::MARKERS as $marker => $settings) {
            if (!in_array($marker, $variables, true)) {
                throw new RuntimeException(
                    "В шаблоне нет маркера \${{$marker}}."
                );
            }
        }

        $entity = LegalEntity::find($legalEntityId);

        if (!$entity) {
            throw new RuntimeException(
                'Юридическое лицо исполнителя не найдено.'
            );
        }

        $disk = Storage::disk('legal_assets');
        $images = [];

        foreach (self::MARKERS as $marker => $settings) {
            $path = $entity->getAttribute(
                $settings['column']
            );

            $pattern = '~^'
                . $legalEntityId
                . '/'
                . preg_quote($settings['kind'], '~')
                . '-[a-f0-9-]{36}\.png$~D';

            if (
                !is_string($path)
                || preg_match($pattern, $path) !== 1
            ) {
                throw new RuntimeException(
                    'У юрлица исполнителя не загружена '
                    . $settings['label']
                    . '.'
                );
            }

            if (!$disk->exists($path)) {
                throw new RuntimeException(
                    'В хранилище отсутствует '
                    . $settings['label']
                    . ' юрлица исполнителя.'
                );
            }

            $localPath = $disk->path($path);
            $info = @getimagesize($localPath);

            if (
                $info === false
                || $info[2] !== IMAGETYPE_PNG
                || $info[0] <= 0
                || $info[1] <= 0
            ) {
                throw new RuntimeException(
                    'Некорректное изображение: '
                    . $settings['label']
                    . '.'
                );
            }

            /*
             * Сохраняем реальные пропорции картинки.
             * Итоговые размеры переводим из px в EMU.
             */
            $scale = min(
                $settings['width'] / $info[0],
                $settings['height'] / $info[1]
            );

            $images[] = [
                'marker' => $marker,

                'token' => 'MANDARIN_FACSIMILE_'
                    . strtoupper(bin2hex(random_bytes(16))),

                'path' => $localPath,

                'cx' => max(
                    1,
                    (int) round($info[0] * $scale * 9525)
                ),

                'cy' => max(
                    1,
                    (int) round($info[1] * $scale * 9525)
                ),

                'x' => (int) round(
                    $settings['x_mm'] * 36000
                ),

                'y' => (int) round(
                    $settings['y_mm'] * 36000
                ),
            ];
        }

        /*
         * Не используем setImageValue():
         * фактическую вставку выполним после saveAs().
         */
        foreach ($images as $image) {
            $processor->setValue(
                $image['marker'],
                $image['token']
            );
        }

        return $images;
    }

    /**
     * Встраивает PNG в сохранённый DOCX и заменяет
     * временные метки плавающими DrawingML-изображениями.
     *
     * Работает с основным текстом, колонтитулами.
     */
    /**
     * Возвращает путь к готовому DOCX.
     *
     * Исходный файл не изменяется.
     * При выключенном факсимиле возвращается исходный путь.
     */
    public function finalize(
        string $docxPath,
        array $images
    ): string {
        if ($images === []) {
            return $docxPath;
        }

        /*
         * Сначала читаем XML из исходного DOCX.
         * Во время чтения ничего в архив не добавляем.
         */
        $reader = new ZipArchive();

        if ($reader->open($docxPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(
                'Не удалось открыть исходный DOCX.'
            );
        }

        $parts = [];
        $drawingId = 1;

        try {
            $typesXml = $reader->getFromName(
                '[Content_Types].xml'
            );

            if ($typesXml === false) {
                throw new RuntimeException(
                    'В DOCX отсутствует [Content_Types].xml.'
                );
            }

            for ($i = 0; $i < $reader->numFiles; $i++) {
                $name = $reader->getNameIndex($i);

                if (
                    !is_string($name)
                    || preg_match(
                        '~^word/(document|header[0-9]+|footer[0-9]+|footnotes|endnotes)\.xml$~D',
                        $name
                    ) !== 1
                ) {
                    continue;
                }

                $xml = $reader->getFromIndex($i);

                if ($xml === false) {
                    throw new RuntimeException(
                        "Не удалось прочитать {$name}."
                    );
                }

                $dom = $this->xml($xml);
                $xpath = new DOMXPath($dom);

                $xpath->registerNamespace(
                    'wp',
                    'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing'
                );

                foreach ($xpath->query('//wp:docPr') as $property) {
                    $drawingId = max(
                        $drawingId,
                        (int) $property->getAttribute('id') + 1
                    );
                }

                $containsToken = false;

                foreach ($images as $image) {
                    if (str_contains($xml, $image['token'])) {
                        $containsToken = true;
                        break;
                    }
                }

                if (!$containsToken) {
                    continue;
                }

                $relsPath = dirname($name)
                    . '/_rels/'
                    . basename($name)
                    . '.rels';

                $relsXml = $reader->getFromName($relsPath);

                $parts[$name] = [
                    'dom' => $dom,
                    'rels_path' => $relsPath,

                    'rels' => $this->xml(
                        $relsXml === false
                        ? '<?xml version="1.0" encoding="UTF-8"?>'
                        . '<Relationships xmlns="'
                        . self::REL
                        . '"/>'
                        : $relsXml
                    ),
                ];
            }
        } finally {
            $reader->close();
            unset($reader);
        }

        $found = [];
        $media = [];

        foreach ($images as $image) {
            $found[$image['token']] = 0;

            $bytes = file_get_contents($image['path']);

            if ($bytes === false || $bytes === '') {
                throw new RuntimeException(
                    'Не удалось прочитать изображение: '
                    . $image['marker']
                );
            }

            $media[$image['token']] = [
                'name' => 'mandarin-facsimile-'
                    . bin2hex(random_bytes(16))
                    . '.png',

                'bytes' => $bytes,
            ];
        }

        /*
         * Все изменения сначала выполняются в памяти.
         */
        foreach ($parts as &$part) {
            $dom = $part['dom'];
            $rels = $part['rels'];

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', self::W);

            foreach ($images as $image) {
                $nodes = [];

                foreach ($xpath->query('//w:r/w:t') as $node) {
                    if (
                        str_contains(
                            $node->textContent,
                            $image['token']
                        )
                    ) {
                        $nodes[] = $node;
                    }
                }

                if ($nodes === []) {
                    continue;
                }

                $relationshipId = 'rIdMandarin'
                    . bin2hex(random_bytes(12));

                $relationship = $rels->createElementNS(
                    self::REL,
                    'Relationship'
                );

                $relationship->setAttribute(
                    'Id',
                    $relationshipId
                );

                $relationship->setAttribute(
                    'Type',
                    self::IMAGE_REL
                );

                $relationship->setAttribute(
                    'Target',
                    'media/' . $media[$image['token']]['name']
                );

                $rels->documentElement->appendChild(
                    $relationship
                );

                foreach ($nodes as $node) {
                    $run = $node->parentNode;

                    $chunks = explode(
                        $image['token'],
                        $node->textContent
                    );

                    $last = count($chunks) - 1;

                    foreach ($chunks as $position => $text) {
                        if ($text !== '') {
                            $textNode = $dom->createElementNS(
                                self::W,
                                'w:t'
                            );

                            $textNode->setAttributeNS(
                                'http://www.w3.org/XML/1998/namespace',
                                'xml:space',
                                'preserve'
                            );

                            $textNode->appendChild(
                                $dom->createTextNode($text)
                            );

                            $run->insertBefore(
                                $textNode,
                                $node
                            );
                        }

                        if ($position < $last) {
                            $drawing = $this->drawing(
                                $image,
                                $relationshipId,
                                $drawingId++
                            );

                            $run->insertBefore(
                                $dom->importNode($drawing, true),
                                $node
                            );

                            $found[$image['token']]++;
                        }
                    }

                    $run->removeChild($node);
                }
            }
        }

        unset($part);

        foreach ($images as $image) {
            if ($found[$image['token']] === 0) {
                throw new RuntimeException(
                    'Не удалось заменить временную метку: '
                    . $image['marker']
                );
            }
        }

        /*
         * Объявляем PNG в типах содержимого.
         */
        $types = $this->xml($typesXml);
        $pngDeclared = false;

        foreach (
            $types->getElementsByTagNameNS(
                self::CONTENT_TYPES,
                'Default'
            ) as $type
        ) {
            if (
                strtolower($type->getAttribute('Extension'))
                === 'png'
            ) {
                if (
                    $type->getAttribute('ContentType')
                    !== 'image/png'
                ) {
                    throw new RuntimeException(
                        'В DOCX некорректно объявлен формат PNG.'
                    );
                }

                $pngDeclared = true;
            }
        }

        if (!$pngDeclared) {
            $type = $types->createElementNS(
                self::CONTENT_TYPES,
                'Default'
            );

            $type->setAttribute('Extension', 'png');
            $type->setAttribute('ContentType', 'image/png');

            $types->documentElement->appendChild($type);
        }

        /*
         * Записываем отдельный готовый файл.
         * Никаких unlink + rename исходного DOCX.
         */
        $readyPath = dirname($docxPath)
            . DIRECTORY_SEPARATOR
            . pathinfo($docxPath, PATHINFO_FILENAME)
            . '_facsimile_'
            . bin2hex(random_bytes(8))
            . '.docx';

        if (!copy($docxPath, $readyPath)) {
            throw new RuntimeException(
                'Не удалось создать копию DOCX для факсимиле.'
            );
        }

        $writer = new ZipArchive();
        $opened = false;

        try {
            if ($writer->open($readyPath) !== true) {
                throw new RuntimeException(
                    'Не удалось открыть копию DOCX для записи.'
                );
            }

            $opened = true;

            foreach ($media as $item) {
                $this->put(
                    $writer,
                    'word/media/' . $item['name'],
                    $item['bytes']
                );
            }

            foreach ($parts as $name => $part) {
                $this->put(
                    $writer,
                    $name,
                    $part['dom']->saveXML()
                );

                $this->put(
                    $writer,
                    $part['rels_path'],
                    $part['rels']->saveXML()
                );
            }

            $this->put(
                $writer,
                '[Content_Types].xml',
                $types->saveXML()
            );

            $closed = $writer->close();
            $opened = false;

            unset($writer);

            if (!$closed) {
                throw new RuntimeException(
                    'Не удалось сохранить DOCX с факсимиле.'
                );
            }

            clearstatcache(true, $readyPath);

            if (
                !is_file($readyPath)
                || filesize($readyPath) === 0
            ) {
                throw new RuntimeException(
                    'Готовый DOCX отсутствует или пуст.'
                );
            }

            return $readyPath;
        } catch (\Throwable $error) {
            if ($opened) {
                $writer->close();
            }

            unset($writer);
            @unlink($readyPath);

            throw $error;
        }
    }
    private function drawing(
        array $image,
        string $relationshipId,
        int $id
    ): DOMElement {
        $cx = (int) $image['cx'];
        $cy = (int) $image['cy'];
        $x = (int) $image['x'];
        $y = (int) $image['y'];

        /*
         * relationshipId генерируется внутри сервиса
         * и содержит только безопасные буквы и цифры.
         *
         * По горизонтали — от позиции маркера.
         * По вертикали — от верхней границы его абзаца.
         */
        $xml = <<<XML
<w:drawing
 xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
 xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
 xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
 xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"
 xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
 <wp:anchor distT="0" distB="0" distL="0" distR="0"
  simplePos="0" relativeHeight="0" behindDoc="1"
  locked="0" layoutInCell="1" allowOverlap="1">
  <wp:simplePos x="0" y="0"/>
  <wp:positionH relativeFrom="character">
   <wp:posOffset>{$x}</wp:posOffset>
  </wp:positionH>
  <wp:positionV relativeFrom="paragraph">
   <wp:posOffset>{$y}</wp:posOffset>
  </wp:positionV>
  <wp:extent cx="{$cx}" cy="{$cy}"/>
  <wp:effectExtent l="0" t="0" r="0" b="0"/>
  <wp:wrapNone/>
  <wp:docPr id="{$id}" name="MandarinFacsimile{$id}"/>
  <wp:cNvGraphicFramePr>
   <a:graphicFrameLocks noChangeAspect="1"/>
  </wp:cNvGraphicFramePr>
  <a:graphic>
   <a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">
    <pic:pic>
     <pic:nvPicPr>
      <pic:cNvPr id="{$id}" name="Facsimile{$id}.png"/>
      <pic:cNvPicPr/>
     </pic:nvPicPr>
     <pic:blipFill>
      <a:blip r:embed="{$relationshipId}"/>
      <a:stretch><a:fillRect/></a:stretch>
     </pic:blipFill>
     <pic:spPr>
      <a:xfrm>
       <a:off x="0" y="0"/>
       <a:ext cx="{$cx}" cy="{$cy}"/>
      </a:xfrm>
      <a:prstGeom prst="rect"><a:avLst/></a:prstGeom>
     </pic:spPr>
    </pic:pic>
   </a:graphicData>
  </a:graphic>
 </wp:anchor>
</w:drawing>
XML;

        return $this->xml($xml)->documentElement;
    }

    private function xml(string $xml): DOMDocument
    {
        if (
            stripos($xml, '<!DOCTYPE') !== false
            || stripos($xml, '<!ENTITY') !== false
        ) {
            throw new RuntimeException(
                'Недопустимая XML-структура DOCX.'
            );
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument();
            $dom->preserveWhiteSpace = true;

            if (!$dom->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException(
                    'Не удалось прочитать XML документа.'
                );
            }

            return $dom;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function put(
        ZipArchive $zip,
        string $path,
        string $contents
    ): void {
        if (!$zip->addFromString($path, $contents)) {
            throw new RuntimeException(
                'Не удалось обновить содержимое DOCX.'
            );
        }
    }
}