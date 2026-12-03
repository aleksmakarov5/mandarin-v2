<?php
namespace App\Modules\Defectation;
use App\Models\Application;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class SheetService
{
    public function __construct(private Access $access, private PhotoCatalog $catalog)
    {
    }
    public function find(User $user, Application $app, int $sheetId, bool $edit = false): Sheet
    {
        $this->access->application($user, $app, $edit);
        $sheet = Sheet::where('application_id', $app->id)->findOrFail($sheetId);
        $doc = $this->catalog->document((int) $app->id, (int) $sheet->gallery_document_id);
        $this->access->document($user, $doc);
        return $sheet;
    }
    public function show(User $user, Application $app, Sheet $sheet): array
    {
        $doc = $this->catalog->document((int) $app->id, (int) $sheet->gallery_document_id);
        $this->access->document($user, $doc);
        $gallery = $this->catalog->view((int) $app->id, $doc);
        $numbers = PhotoNumbers::map(array_column($gallery['photos'], 'id'));
        return [
            'id' => (int) $sheet->id,
            'title' => $sheet->title,
            'inspection_date' => $sheet->inspection_date->format('Y-m-d'),
            'revision' => (int) $sheet->content_revision,
            'gallery' => $gallery,
            'can_edit' => \Illuminate\Support\Facades\Gate::forUser($user)->allows(config('defectation.edit_ability'), $app),
            'can_generate' => $this->access->canGenerate($user, $app),
            'rows' => $sheet->rows()->get()->map(fn($r) => [
                'id' => (int) $r->id,
                'part_name' => $r->part_name ?? '',
                'damage' => $r->damage ?? '',
                'repair_action' => $r->repair_action ?? '',
                'expert_opinion' => $r->expert_opinion ?? '',
                'photo_file_id' => $r->photo_file_id === null ? null : (int) $r->photo_file_id,
                'photo_number' => $r->photo_file_id === null ? null : ($numbers[$r->photo_file_id] ?? null),
                'photo_missing' => $r->photo_file_id !== null && !isset($numbers[$r->photo_file_id]),
            ])->all()
        ];
    }
    public function create(User $user, Application $app, array $data): Sheet
    {
        $this->access->application($user, $app, true);
        return DB::transaction(function () use ($user, $app, $data) {
            Application::whereKey($app->id)->lockForUpdate()->firstOrFail();
            $existing = Sheet::withTrashed()->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless((int) $existing->application_id === (int) $app->id && (int) $existing->created_by_user_id === (int) $user->id, 409, 'Ключ запроса уже использован.');
                abort_if($existing->trashed(), 409, 'Эта операция создала уже удалённую таблицу.');
                abort_unless($existing->gallery_document_id == (int) $data['gallery_document_id'] && $existing->title === $data['title'] && $existing->inspection_date->format('Y-m-d') === $data['inspection_date'], 409, 'Параметры повторного запроса изменились.');
                $doc = $this->catalog->document((int) $app->id, (int) $existing->gallery_document_id);
                $this->access->document($user, $doc);
                return $existing;
            }
            $doc = $this->catalog->document((int) $app->id, (int) $data['gallery_document_id']);
            $doc = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $this->access->document($user, $doc);
            if ($this->catalog->photos((int) $doc->id)->isEmpty())
                throw ValidationException::withMessages(['gallery_document_id' => 'Выберите готовую галерею с фотографиями.']);
            return Sheet::create([
                'application_id' => $app->id,
                'gallery_document_id' => $doc->id,
                'title' => $data['title'],
                'inspection_date' => $data['inspection_date'],
                'request_key' => $data['request_key'],
                'created_by_user_id' => $user->id,
                'updated_by_user_id' => $user->id
            ]);
        });
    }
    public function save(User $user, Application $app, int $sheetId, array $data): Sheet
    {
        $this->find($user, $app, $sheetId, true);
        return DB::transaction(function () use ($user, $app, $sheetId, $data) {
            $sheet = Sheet::where('application_id', $app->id)->lockForUpdate()->findOrFail($sheetId);
            abort_unless((int) $sheet->content_revision === (int) $data['revision'], 409, 'Таблица изменена другим пользователем. Сохраните свой текст отдельно и обновите таблицу.');
            $doc = $this->catalog->document((int) $app->id, (int) $sheet->gallery_document_id);
            $this->access->document($user, $doc);
            $validPhotos = $this->catalog->photos((int) $doc->id)->keyBy('id');
            $old = $sheet->rows()->get()->keyBy('id');
            $kept = [];
            foreach ($data['rows'] as $index => $input) {
                $id = $input['id'] ?? null;
                $row = $id ? ($old[$id] ?? null) : new Row(['defectation_sheet_id' => $sheet->id]);
                abort_if($id && !$row, 422, 'Строка не принадлежит этой таблице.');
                abort_if($id && in_array((int) $id, $kept, true), 422, 'Повторный ID строки.');
                $photo = $input['photo_file_id'] ?? null;
                // Старая отсутствующая связь сохраняется как отсутствующая, а не заменяется соседним фото.
                if ($photo !== null && !isset($validPhotos[$photo]) && (!$row->exists || (int) $row->photo_file_id !== (int) $photo))
                    throw ValidationException::withMessages(['rows' => "В строке " . ($index + 1) . ' выбрана фотография из другого комплекта.']);
                foreach (['part_name', 'damage', 'repair_action', 'expert_opinion'] as $field)
                    $row->$field = trim((string) ($input[$field] ?? ''));
                $row->photo_file_id = $photo;
                $row->sort_order = $index;
                $row->save();
                $kept[] = (int) $row->id;
            }
            $remove = $sheet->rows();
            if ($kept !== [])
                $remove->whereNotIn('id', $kept);
            $remove->delete();
            $sheet->title = $data['title'];
            $sheet->inspection_date = $data['inspection_date'];
            $sheet->content_revision++;
            $sheet->updated_by_user_id = $user->id;
            $sheet->save();
            return $sheet;
        });
    }
}
