<?php
namespace App\Modules\Defectation;
use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use App\Services\PrintForms\StandardPrintFormSourceBuilder;
use App\Services\PrintForms\StandardPrintFormContextBuilder;
final class ActService
{
    public function __construct(private Access $access, private SheetService $sheets, private PhotoCatalog $photos)
    {
    }
    public function view(ActRun $r): array
    {
        return [
            'id' => $r->id,
            'status' => $r->status,
            'sheet_id' => $r->defectation_sheet_id,
            'sheet_revision' => $r->sheet_revision,
            'error' => $r->error,
            'document_id' => $r->document_id,
            'document_file_id' => $r->document_file_id
        ];
    }
    public function request(User $user, Application $app, array $data): ActRun
    {
        $this->access->generate($user, $app);
        // Повтор запроса сравнивается с первоначальными параметрами, а не с уже изменённой таблицей.
        $signature = [
            'application_id' => (int) $app->id,
            'user_id' => (int) $user->id,
            'sheet_id' => isset($data['sheet_id']) ? (int) $data['sheet_id'] : null,
            'document_date' => $data['document_date'],
            'revision' => isset($data['revision']) ? (int) $data['revision'] : null,
            'with_logo' => (bool) ($data['with_logo'] ?? false),
            'with_facsimile' => (bool) ($data['with_facsimile'] ?? false)
        ];
        $hash = hash('sha256', json_encode($signature, JSON_THROW_ON_ERROR));
        $run = DB::transaction(function () use ($user, $app, $data, $hash) {
            Application::whereKey($app->id)->lockForUpdate()->firstOrFail();
            $existing = ActRun::where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless((int) $existing->application_id === (int) $app->id && (int) $existing->requested_by_user_id === (int) $user->id && hash_equals($existing->request_hash, $hash), 409, 'Ключ использован с другими параметрами.');
                $this->sheets->find($user, $app, $existing->defectation_sheet_id);
                return $existing;
            }
            $sheetId = $data['sheet_id'] ?? null;
            if (!$sheetId) {
                $visible = [];
                foreach (Sheet::where('application_id', $app->id)->orderBy('id')->get() as $s) {
                    $doc = \App\Models\Document::find($s->gallery_document_id);
                    if ($doc && \Illuminate\Support\Facades\Gate::forUser($user)->allows(config('defectation.document_view_ability'), $doc))
                        $visible[] = $s->id;
                }

                $visible = collect($visible ?? []);

                if ($visible->count() !== 1) {
                    throw ValidationException::withMessages([
                        'sheet_id' => $visible->isNotEmpty()
                            ? 'Выберите таблицу дефектовки.'
                            : 'Сначала создайте таблицу дефектовки.',
                    ]);
                }
                $sheetId = $visible[0];
            }
            $sheet = $this->sheets->find($user, $app, (int) $sheetId);
            $sheet = Sheet::whereKey($sheet->id)->lockForUpdate()->firstOrFail();
            $doc = \App\Models\Document::whereKey($sheet->gallery_document_id)->lockForUpdate()->firstOrFail();
            if (isset($data['revision']))
                abort_unless((int) $data['revision'] === (int) $sheet->content_revision, 409, 'Таблица изменилась. Обновите данные.');
            $view = $this->sheets->show($user, $app, $sheet);
            $rows = $view['rows'] ?? [];

            if ($rows instanceof \Illuminate\Support\Collection) {
                $rows = $rows->all();
            }

            if (!is_array($rows)) {
                throw ValidationException::withMessages([
                    'rows' => 'Строки таблицы дефектовки имеют неверный формат.',
                ]);
            }

            abort_if(
                $rows === [],
                422,
                'В таблице нет повреждений.'
            );

            foreach ($rows as $row) {
                abort_if(
                    $row['photo_missing'],
                    422,
                    'В таблице есть ссылки на отсутствующие фотографии. '
                    . 'Исправьте привязки перед созданием АСП.'
                );
            }
            $source = app(StandardPrintFormSourceBuilder::class)->build($app->id, $user);
            $rows = [];

            foreach (array_values($view['rows']) as $index => $row) {
                $partName = trim((string) (
                    $row['part_name'] ?? ''
                ));

                $photoNumber = $row['photo_number'] ?? null;

                $photoLabel = $photoNumber === null
                    ? ''
                    : str_pad(
                        (string) $photoNumber,
                        4,
                        '0',
                        STR_PAD_LEFT
                    );

                if ($photoLabel !== '') {
                    $partName .= ' (фото ' . $photoLabel . ')';
                }

                $damage = (string) ($row['damage'] ?? '');

                $rows[] = [
                    'id_row' => (string) ($index + 1),

                    /*
                     * В Word:
                     * Капот (фото 0003)
                     */
                    'PartName' => $partName,

                    'Work' => (string) (
                        $row['repair_action'] ?? ''
                    ),

                    // В первом ключе «С» — кириллическая.
                    'Сonclusion' => $damage,

                    'Conclusion' => $damage,
                    'damage' => $damage,

                    'ExpertApinion' => (string) (
                        $row['expert_opinion'] ?? ''
                    ),

                    'img' => $photoLabel,
                    'photo_number' => $photoLabel,
                ];
            }
            // Никогда не читаем все повреждения дела для конкретного акта.
            $source['troubleshooting'] = array_map(fn($r) => ['PartName' => $r['PartName'], 'Work' => $r['Work'], 'Сonclusion' => $r['Сonclusion'], 'img' => $r['img'], 'ExpertApinion' => $r['ExpertApinion']], $rows);
            $context = app(StandardPrintFormContextBuilder::class)->build($source, 'hda', $data['document_date']);
            $context['rows'] = [['anchor' => 'id_row', 'rows' => $rows]];
            $context['placeholders']['defectation_title'] = $sheet->title;
            $context['placeholders']['inspection_date'] = $sheet->inspection_date->format('d.m.Y');
            $template = $this->template($source);
            $context['template'] = $template;
            $type = $this->documentType();
            return ActRun::create([
                'request_key' => $data['request_key'],
                'request_hash' => $hash,
                'application_id' => $app->id,
                'defectation_sheet_id' => $sheet->id,
                'sheet_revision' => $sheet->content_revision,
                'photo_revision' => $view['gallery']['revision'],
                'requested_by_user_id' => $user->id,
                'document_date' => $data['document_date'],
                'status' => 'pending',
                'snapshot' => [
                    'context' => $context,
                    'rows' => $view['rows'],
                    'gallery_document_id' => $doc->id,
                    'legal_entity_id' => (int) ($source['legal_entity_id'] ?? 0),
                    'document_type_id' => $type->id,
                    'with_facsimile' => (bool) ($data['with_facsimile'] ?? false),
                    'with_logo' => (bool) ($data['with_logo'] ?? false),
                    'template_sha256' => $template['sha256'],
                    'title' => 'Акт скрытых повреждений № ' . $app->id . '-' . $sheet->id . ' от ' . \Carbon\Carbon::parse($data['document_date'])->format('d.m.Y')
                ]
            ]);
        });
        if ($run->status === 'pending')
            GenerateAct::dispatch($run->id)->onQueue(config('defectation.queue', 'documents'));
        return $run;
    }
    public function documentType(): object
    {
        $q = DB::table('document_types');
        $id = config('defectation.hda_document_type_id');
        $t = $id ? $q->where('id', $id)->first() : $q->where('code', config('defectation.hda_document_type_code'))->first();
        if (!$t || $t->category !== config('defectation.supporting_category'))
            throw new RuntimeException('Настройте тип результата АСП в категории «Закрывающие»: config/defectation.php.');
        return $t;
    }
    private function template(array $source): array
    {
        $form = DB::table('print_form_types')->where('code', 'hda')->where('is_active', true)->first();
        if (!$form)
            throw new RuntimeException('Печатная форма hda отключена.');
        $ic = (int) ($source['insurance_company_id'] ?? $source['insurance']['id'] ?? 0);
        if (!$ic || !DB::table('insurance_company_print_forms')->where('insurance_company_id', $ic)->where('print_form_type_id', $form->id)->exists())
            throw new RuntimeException('АСП не разрешён для страховой компании дела.');
        $t = DB::table('print_form_templates')->where('print_form_type_id', $form->id)->where('is_active', true)
            ->where(fn($q) => $q->where('insurance_company_id', $ic)->orWhereNull('insurance_company_id'))
            ->orderByRaw('insurance_company_id IS NULL ASC')->orderByDesc('version')->orderByDesc('id')->first();
        if (!$t)
            throw new RuntimeException('Не загружен шаблон hda.');
        $path = $t->file_path;
        $disk = Storage::disk(config('defectation.template_disk'));
        if (!preg_match('~^' . (int) $form->id . '/[a-f0-9-]{36}\.docx$~D', $path) || !$disk->exists($path))
            throw new RuntimeException('Некорректный путь шаблона hda.');
        $sha = hash_file('sha256', $disk->path($path));
        if (!$sha)
            throw new RuntimeException('Не удалось проверить шаблон hda.');
        return ['form_id' => (int) $form->id, 'disk' => config('defectation.template_disk'), 'path' => $path, 'sha256' => $sha];
    }
}
