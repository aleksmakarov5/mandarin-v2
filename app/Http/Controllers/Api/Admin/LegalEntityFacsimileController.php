<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class LegalEntityFacsimileController extends Controller
{
    private const COLUMNS = [
        'stamp' => 'stamp_image_path',
        'signature' => 'signature_image_path',
        'logo' => 'logo_image_path',
    ];

    public function index(
        Request $request,
        int $entityId
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $entity = LegalEntity::findOrFail($entityId);

        return response()->json([
            'data' => [
                'stamp' => filled($entity->stamp_image_path),
                'signature' => filled($entity->signature_image_path),
                'logo' => filled($entity->logo_image_path),

            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        int $entityId,
        string $kind
    ): BinaryFileResponse {
        $this->authorizeAdmin($request);

        $column = $this->column($kind);
        $entity = LegalEntity::findOrFail($entityId);
        $path = $entity->{$column};

        abort_unless(
            $this->validPath($path, $entityId, $kind),
            404,
            'Изображение не загружено.'
        );

        $disk = Storage::disk('legal_assets');

        abort_unless(
            $disk->exists($path),
            404,
            'Изображение отсутствует в хранилище.'
        );

        return response()->file(
            $disk->path($path),
            [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function store(
        Request $request,
        int $entityId,
        string $kind
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $column = $this->column($kind);

        LegalEntity::findOrFail($entityId);

        $request->validate([
            'file' => [
                'required',
                'file',
                'image',
                'mimes:png,jpg,jpeg',
                'max:3072',
                'dimensions:max_width=2400,max_height=2400',
            ],
        ]);

        abort_unless(
            extension_loaded('gd'),
            503,
            'Для обработки изображений необходимо расширение PHP GD.'
        );

        $file = $request->file('file');
        $source = file_get_contents($file->getRealPath());

        if ($source === false) {
            throw ValidationException::withMessages([
                'file' => 'Не удалось прочитать изображение.',
            ]);
        }

        $size = @getimagesizefromstring($source);

        if (
            $size === false
            || !in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            || $size[0] * $size[1] > 4_000_000
        ) {
            throw ValidationException::withMessages([
                'file' =>
                    'Разрешены PNG/JPEG до 4 миллионов пикселей '
                    . 'и не более 2400 пикселей по каждой стороне.',
            ]);
        }

        $image = @imagecreatefromstring($source);

        if ($image === false) {
            throw ValidationException::withMessages([
                'file' => 'Не удалось декодировать изображение.',
            ]);
        }

        /*
         * Повторно кодируем изображение.
         * Не сохраняем произвольные исходные байты файла.
         */
        ob_start();

        try {
            imagealphablending($image, false);
            imagesavealpha($image, true);

            if (!imagepng($image, null, 6)) {
                throw new \RuntimeException(
                    'Не удалось подготовить PNG.'
                );
            }

            $png = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }

        if (!is_string($png) || $png === '') {
            throw ValidationException::withMessages([
                'file' => 'Не удалось подготовить изображение.',
            ]);
        }

        $path = sprintf(
            '%d/%s-%s.png',
            $entityId,
            $kind,
            (string) Str::uuid()
        );

        /*
         * Каждый новый файл имеет уникальный путь.
         * Сначала записываем файл, затем меняем ссылку в БД.
         */
        Storage::disk('legal_assets')->put($path, $png);

        try {
            $oldPath = DB::transaction(
                function () use ($entityId, $column, $path): ?string {
                    $entity = LegalEntity::query()
                        ->lockForUpdate()
                        ->findOrFail($entityId);

                    $oldPath = $entity->{$column};

                    $entity->{$column} = $path;
                    $entity->save();

                    return $oldPath;
                }
            );
        } catch (Throwable $error) {
            $this->deleteFile($path);
            throw $error;
        }

        /*
         * Старый файл удаляем только после успешного изменения БД.
         * Ошибка очистки не превращает успешное сохранение в 500.
         */
        if ($this->validPath($oldPath, $entityId, $kind)) {
            $this->deleteFile($oldPath);
        }

        return response()->json([
            'message' => 'Изображение сохранено.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(
        Request $request,
        int $entityId,
        string $kind
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $column = $this->column($kind);

        $oldPath = DB::transaction(
            function () use ($entityId, $column): ?string {
                $entity = LegalEntity::query()
                    ->lockForUpdate()
                    ->findOrFail($entityId);

                $oldPath = $entity->{$column};

                $entity->{$column} = null;
                $entity->save();

                return $oldPath;
            }
        );

        if ($this->validPath($oldPath, $entityId, $kind)) {
            $this->deleteFile($oldPath);
        }

        return response()->json([
            'message' => 'Изображение удалено.',
        ])->header('Cache-Control', 'private, no-store');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->isSystemAdmin(),
            403
        );
    }

    private function column(string $kind): string
    {
        abort_unless(
            array_key_exists($kind, self::COLUMNS),
            404
        );

        return self::COLUMNS[$kind];
    }

    private function validPath(
        mixed $path,
        int $entityId,
        string $kind
    ): bool {
        return is_string($path)
            && preg_match(
                '~^' . $entityId . '/'
                . preg_quote($kind, '~')
                . '-[a-f0-9-]{36}\.png$~D',
                $path
            ) === 1;
    }

    private function deleteFile(string $path): void
    {
        try {
            Storage::disk('legal_assets')->delete($path);
        } catch (Throwable $error) {
            Log::warning('Не удалось удалить файл факсимиле.', [
                'path' => $path,
                'error' => $error->getMessage(),
            ]);
        }
    }
}