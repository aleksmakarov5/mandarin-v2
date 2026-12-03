<?php
namespace App\Services\CaseChat;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Общая БД и транзакция с чатом. Файл не копируется второй раз. */
class DocumentInbox
{
    public function assertReady(): void
    {
        $cfg = config('case_chat.documents');
        if (!$cfg['enabled'] || !class_exists($cfg['model'])) {
            throw ValidationException::withMessages(['files' => 'Не настроен адаптер нераспределённых документов.']);
        }
        $model = new $cfg['model'];
        if ($model->getConnectionName() && $model->getConnectionName() !== config('database.default')) {
            throw ValidationException::withMessages(['files' => 'Документы и чат должны использовать одну транзакционную БД.']);
        }
        foreach (array_filter(array_values($cfg['fields'])) as $col) {
            if (!Schema::hasColumn($model->getTable(), $col)) {
                throw ValidationException::withMessages(['files' => "В таблице документов отсутствует настроенная колонка {$col}."]);
            }
        }
    }
    public function register(array $file, int $applicationId, int $authorId): string
    {
        $this->assertReady(); $cfg = config('case_chat.documents'); $fields = $cfg['fields'];
        $attrs = $cfg['defaults'];
        $values = ['application' => $applicationId, 'author' => $authorId,
            'title' => $file['original_name'], 'path' => $file['path'], 'disk' => $file['disk'],
            'category' => $cfg['unallocated_value']];
        foreach ($values as $key => $value) if (!empty($fields[$key])) $attrs[$fields[$key]] = $value;
        $model = new $cfg['model']; $model->forceFill($attrs); $model->saveOrFail();
        return (string) $model->getKey();
    }
}
