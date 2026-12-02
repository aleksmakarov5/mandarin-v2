<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use DOMDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

class PrintFormController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $forms = DB::table('print_form_types')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        /*
         * Только общие шаблоны.
         * Файловые пути клиенту не выдаём.
         */
        $templates = DB::table('print_form_templates')
            ->whereNull('insurance_company_id')
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get([
                'id',
                'print_form_type_id',
                'name',
                'file_name',
                'version',
                'is_active',
                'created_at',
            ])
            ->groupBy('print_form_type_id');

        $result = $forms->map(function ($form) use ($templates) {
            return [
                'id' => (int) $form->id,
                'code' => $form->code,
                'name' => $form->name,
                'category' => $form->category,

                'supports_facsimile' =>
                    (bool) $form->supports_facsimile,

                'has_parts_table' => (bool) $form->has_parts_table,
                'has_works_table' => (bool) $form->has_works_table,
                'is_active' => (bool) $form->is_active,
                'sort_order' => (int) $form->sort_order,

                'templates' => $templates
                    ->get($form->id, collect())
                    ->map(fn($template) => [
                        'id' => (int) $template->id,
                        'name' => $template->name,
                        'file_name' => $template->file_name,
                        'version' => (int) $template->version,
                        'is_active' => (bool) $template->is_active,
                        'created_at' => $template->created_at,
                    ])
                    ->values(),
            ];
        });

        return response()->json([
            'data' => $result,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z][a-z0-9_]*$/D',
                'unique:print_form_types,code',
            ],

            ...$this->formRules(),
        ]);

        $id = DB::table('print_form_types')->insertGetId([
            ...$this->formValues($data),
            'code' => $data['code'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => ['id' => (int) $id],
        ], 201);
    }

    public function update(
        Request $request,
        int $formId
    ): JsonResponse {
        $this->authorizeAdmin($request);

        /*
         * Код формы после создания не меняем:
         * на него могут ссылаться настройки и генератор.
         */
        $data = $request->validate($this->formRules());

        DB::transaction(function () use ($formId, $data): void {
            $form = DB::table('print_form_types')
                ->where('id', $formId)
                ->lockForUpdate()
                ->first();

            abort_unless($form, 404);

            DB::table('print_form_types')
                ->where('id', $formId)
                ->update([
                    ...$this->formValues($data),
                    'updated_at' => now(),
                ]);
        });

        return response()->json([
            'data' => ['id' => $formId],
        ]);
    }

    public function uploadTemplate(
        Request $request,
        int $formId
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
        ]);

        abort_unless(
            DB::table('print_form_types')->where('id', $formId)->exists(),
            404
        );

        $file = $request->file('file');

        $variables = $this->inspectDocx($file);

        $path = sprintf(
            '%d/%s.docx',
            $formId,
            (string) Str::uuid()
        );

        /*
         * Новое содержимое всегда получает новый путь.
         * Старую версию не перезаписываем.
         */
        Storage::disk('print_templates')->putFileAs(
            (string) $formId,
            $file,
            basename($path)
        );

        try {
            $result = DB::transaction(function () use ($request, $formId, $file, $path): array {
                $form = DB::table('print_form_types')
                    ->where('id', $formId)
                    ->lockForUpdate()
                    ->first();

                abort_unless($form, 404);

                $version = (int) DB::table('print_form_templates')
                    ->where('print_form_type_id', $formId)
                    ->max('version') + 1;

                /*
                 * Под блокировкой формы назначаем
                 * единственный текущий общий шаблон.
                 */
                DB::table('print_form_templates')
                    ->where('print_form_type_id', $formId)
                    ->whereNull('insurance_company_id')
                    ->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'updated_at' => now(),
                    ]);

                $id = DB::table('print_form_templates')->insertGetId([
                    'print_form_type_id' => $formId,
                    'insurance_company_id' => null,
                    'name' => $form->name . ' · версия ' . $version,
                    'file_path' => $path,
                    'file_name' => Str::limit(
                        basename($file->getClientOriginalName()),
                        240,
                        ''
                    ),
                    'version' => $version,
                    'is_active' => true,
                    'uploaded_by_user_id' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return [
                    'id' => (int) $id,
                    'version' => $version,
                ];
            });
        } catch (Throwable $error) {
            Storage::disk('print_templates')->delete($path);
            throw $error;
        }

        return response()->json([
            'data' => [
                ...$result,
                'variables' => $variables,
            ],
        ], 201);
    }

    public function downloadTemplate(
        Request $request,
        int $formId,
        int $templateId
    ): BinaryFileResponse {
        $this->authorizeAdmin($request);

        $template = DB::table('print_form_templates')
            ->where('print_form_type_id', $formId)
            ->whereNull('insurance_company_id')
            ->where('id', $templateId)
            ->first();

        abort_unless($template, 404);

        /*
         * Этот endpoint выдаёт только файлы нового хранилища.
         * Старые произвольные пути не открываем.
         */
        abort_unless(
            preg_match(
                '/^' . $formId . '\/[a-f0-9-]{36}\.docx$/D',
                $template->file_path
            ) === 1,
            404
        );

        $disk = Storage::disk('print_templates');

        abort_unless($disk->exists($template->file_path), 404);

        return response()->download(
            $disk->path($template->file_path),
            $template->file_name,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->isSystemAdmin(),
            403
        );
    }

    private function formRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:64'],
            'supports_facsimile' => ['required', 'boolean'],
            'has_parts_table' => ['required', 'boolean'],
            'has_works_table' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    private function formValues(array $data): array
    {
        $name = trim($data['name']);
        $category = trim($data['category']);

        if ($name === '' || $category === '') {
            throw ValidationException::withMessages([
                'name' => 'Название и группа формы не должны быть пустыми.',
            ]);
        }

        return [
            'name' => $name,
            'category' => $category,
            'supports_facsimile' => (bool) $data['supports_facsimile'],
            'has_parts_table' => (bool) $data['has_parts_table'],
            'has_works_table' => (bool) $data['has_works_table'],
            'is_active' => (bool) $data['is_active'],
            'sort_order' => (int) $data['sort_order'],
        ];
    }

    private function inspectDocx(UploadedFile $file): array
    {
        $fail = function (string $message): never {
            throw ValidationException::withMessages([
                'file' => $message,
            ]);
        };

        if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
            $fail('На этом этапе принимаются только DOCX-шаблоны.');
        }

        $zip = new ZipArchive();

        if ($zip->open($file->getRealPath()) !== true) {
            $fail('Файл не является корректным DOCX.');
        }

        try {
            if (
                $zip->numFiles > 3000
                || $zip->locateName('[Content_Types].xml') === false
                || $zip->locateName('word/document.xml') === false
            ) {
                $fail('Не найдена структура Word или превышен лимит элементов.');
            }

            $totalSize = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);

                if ($stat === false) {
                    $fail('Не удалось прочитать структуру DOCX.');
                }

                $name = $stat['name'];
                $lowerName = strtolower($name);
                $totalSize += (int) $stat['size'];

                if (
                    $totalSize > 100 * 1024 * 1024
                    || (int) $stat['size'] > 25 * 1024 * 1024
                ) {
                    $fail('Распакованный шаблон превышает допустимый размер.');
                }

                if (
                    str_contains($name, '\\')
                    || str_starts_with($name, '/')
                    || preg_match('~(^|/)\.\.(/|$)~', $name)
                    || str_contains($lowerName, 'vbaproject')
                    || str_contains($lowerName, 'activex/')
                    || str_contains($lowerName, 'embeddings/')
                    || !empty($stat['encryption_method'])
                ) {
                    $fail('Макросы, вложенные объекты и шифрование не разрешены.');
                }

                if (
                    !str_ends_with($lowerName, '.xml')
                    && !str_ends_with($lowerName, '.rels')
                ) {
                    continue;
                }

                $xml = $zip->getFromIndex($index);

                if (
                    $xml === false
                    || stripos($xml, '<!DOCTYPE') !== false
                    || stripos($xml, '<!ENTITY') !== false
                ) {
                    $fail('Недопустимое XML-содержимое шаблона.');
                }

                $previous = libxml_use_internal_errors(true);

                try {
                    $dom = new DOMDocument();

                    if (!$dom->loadXML($xml, LIBXML_NONET)) {
                        $fail('Повреждена XML-разметка шаблона.');
                    }

                    if ($name === 'word/document.xml') {
                        if (
                            $dom->documentElement?->localName !== 'document'
                            || $dom->documentElement?->namespaceURI
                            !== 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
                        ) {
                            $fail('Не поддерживается структура этого DOCX.');
                        }
                    }

                    if (str_ends_with($lowerName, '.rels')) {
                        foreach (
                            $dom->getElementsByTagNameNS('*', 'Relationship')
                            as $relationship
                        ) {
                            $isExternal = strcasecmp(
                                $relationship->getAttribute('TargetMode'),
                                'External'
                            ) === 0;

                            if (!$isExternal) {
                                continue;
                            }

                            $relationshipType = $relationship->getAttribute('Type');
                            $target = trim($relationship->getAttribute('Target'));

                            /*
                             * Разрешаем только обычные гиперссылки.
                             * Внешние изображения, подключаемые шаблоны
                             * и прочие ресурсы остаются запрещёнными.
                             */
                            $isHyperlink = in_array(
                                $relationshipType,
                                [
                                    'http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink',
                                    'http://purl.oclc.org/ooxml/officeDocument/relationships/hyperlink',
                                ],
                                true
                            );

                            if (!$isHyperlink) {
                                $fail(
                                    'Шаблон содержит внешнее изображение, '
                                    . 'подключаемый шаблон или другой внешний ресурс. '
                                    . 'Вставьте изображения непосредственно в DOCX '
                                    . 'и удалите подключения к внешним файлам.'
                                );
                            }

                            /*
                             * Не допускаем управляющие символы и пути Windows.
                             */
                            if (
                                $target === ''
                                || preg_match('/[\x00-\x20\x7F]/', $target)
                                || str_contains($target, '\\')
                            ) {
                                $fail(
                                    'В шаблоне обнаружена некорректная внешняя ссылка.'
                                );
                            }

                            $url = parse_url($target);

                            if ($url === false) {
                                $fail('Не удалось прочитать гиперссылку в шаблоне.');
                            }

                            $scheme = strtolower($url['scheme'] ?? '');

                            $isWebLink = in_array(
                                $scheme,
                                ['http', 'https'],
                                true
                            )
                                && !empty($url['host'])
                                && !isset($url['user'])
                                && !isset($url['pass']);

                            $isEmailLink = $scheme === 'mailto'
                                && !empty($url['path']);

                            if (!$isWebLink && !$isEmailLink) {
                                $fail(
                                    'В шаблоне разрешены только гиперссылки '
                                    . 'http://, https:// и mailto:. '
                                    . 'Ссылки на локальные файлы и сетевые папки удалите.'
                                );
                            }
                        }
                    }
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($previous);
                }
            }
        } finally {
            $zip->close();
        }

        try {
            $processor = new TemplateProcessor($file->getRealPath());

            return array_values(array_unique(
                $processor->getVariables()
            ));
        } catch (Throwable $error) {
            report($error);

            $fail('PHPWord не смог открыть этот шаблон.');
        }
    }
}