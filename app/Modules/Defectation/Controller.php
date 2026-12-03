<?php
namespace App\Modules\Defectation;
use App\Http\Controllers\Controller as BaseController;
use App\Models\Application;
use App\Models\Document;
use App\Models\DocumentFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
final class Controller extends BaseController
{
    public function __construct(private SheetService $sheets, private PhotoCatalog $photos, private Access $access, private ActService $acts)
    {
    }
    private function app(int $id): Application
    {
        return Application::findOrFail($id);
    }

    public function permissions(
        Request $r,
        int $applicationId
    ) {
        $app = $this->app($applicationId);
        $user = $r->user();

        $gate = Gate::forUser($user);

        /*
         * Пользователь должен иметь доступ к самому делу.
         * Но доступ к документам здесь не требуем:
         * у дефектовки теперь отдельные разрешения.
         */
        $gate->authorize('view', $app);

        $read = $gate->allows(
            config(
                'defectation.read_ability',
                'viewDefectation'
            ),
            $app
        );

        $edit = $read && $gate->allows(
            config(
                'defectation.edit_ability',
                'manageDefectation'
            ),
            $app
        );

        $generate = $edit
            && $this->access->canGenerate($user, $app);

        return response()->json([
            'data' => [
                'read' => $read,
                'edit' => $edit,
                'generate' => $generate,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
    public function index(Request $r, int $applicationId)
    {
        $app = $this->app($applicationId);
        $this->access->application($r->user(), $app);
        $items = [];
        foreach (Sheet::where('application_id', $app->id)->orderByDesc('inspection_date')->orderByDesc('id')->get() as $sheet) {
            try {
                $doc = $this->photos->document($app->id, $sheet->gallery_document_id);
                $this->access->document($r->user(), $doc);
            } catch (\Illuminate\Auth\Access\AuthorizationException | \Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                continue;
            }
            $items[] = [
                'id' => $sheet->id,
                'title' => $sheet->title,
                'inspection_date' => $sheet->inspection_date->format('Y-m-d'),
                'gallery_document_id' => $sheet->gallery_document_id,
                'gallery_title' => $doc->title,
                'revision' => $sheet->content_revision
            ];
        }
        return response()->json([
            'data' => $items,
            'permissions' => [
                'edit' => Gate::forUser($r->user())->allows(config('defectation.edit_ability'), $app),
                'generate' => $this->access->canGenerate($r->user(), $app),
            ]
        ])->header('Cache-Control', 'private, no-store');
    }
    public function galleries(Request $r, int $applicationId)
    {
        $app = $this->app($applicationId);
        $this->access->application($r->user(), $app, true);
        $items = [];
        $q = Document::where('application_id', $app->id)->whereIn('id', DocumentFile::query()->select('document_id')
            ->where('is_current', true)->where('processing_status', 'ready')->whereIn('file_role', $this->photos->roles())
            ->where('mime_type', 'like', 'image/%'));
        foreach ($q->orderByDesc('id')->cursor() as $doc) {
            try {
                $this->photos->document($app->id, $doc->id);
                $this->access->document($r->user(), $doc);
            } catch (\Illuminate\Auth\Access\AuthorizationException | \Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                continue;
            }
            $items[] = [
                'id' => (int) $doc->id,
                'title' => $doc->title,
                'photos_count' => $this->photos
                    ->query((int) $doc->id)
                    ->reorder()
                    ->count(),
            ];
        }
        return response()->json(['data' => $items])->header('Cache-Control', 'private, no-store');
    }
    public function store(Request $r, int $applicationId)
    {
        $d = $r->validate(['request_key' => 'required|uuid', 'title' => 'required|string|max:255', 'inspection_date' => 'required|date_format:Y-m-d', 'gallery_document_id' => 'required|integer|min:1']);
        $app = $this->app($applicationId);
        $sheet = $this->sheets->create($r->user(), $app, $d);
        return response()->json(['data' => $this->sheets->show($r->user(), $app, $sheet)], 201)->header('Cache-Control', 'private, no-store');
    }
    public function show(Request $r, int $applicationId, int $sheetId)
    {
        $app = $this->app($applicationId);
        $s = $this->sheets->find($r->user(), $app, $sheetId);
        return response()->json(['data' => $this->sheets->show($r->user(), $app, $s)])->header('Cache-Control', 'private, no-store');
    }
    public function update(Request $r, int $applicationId, int $sheetId)
    {
        $d = $r->validate([
            'revision' => 'required|integer|min:1',
            'title' => 'required|string|max:255',
            'inspection_date' => 'required|date_format:Y-m-d',
            'rows' => 'present|array|max:' . config('defectation.max_rows', 2000),
            'rows.*.id' => 'nullable|integer|min:1',
            'rows.*.photo_file_id' => 'nullable|integer|min:1',
            'rows.*.part_name' => 'nullable|string|max:4000',
            'rows.*.damage' => 'nullable|string|max:8000',
            'rows.*.repair_action' => 'nullable|string|max:8000',
            'rows.*.expert_opinion' => 'nullable|string|max:8000'
        ]);
        $app = $this->app($applicationId);
        $sheet = $this->sheets->save($r->user(), $app, $sheetId, $d);
        return response()->json(['data' => $this->sheets->show($r->user(), $app, $sheet)])->header('Cache-Control', 'private, no-store');
    }
    public function photo(Request $r, int $applicationId, int $fileId)
    {
        $app = $this->app($applicationId);
        $this->access->application($r->user(), $app);
        $file = DocumentFile::findOrFail($fileId);
        $doc = $this->photos->document($app->id, $file->document_id);
        $this->access->document($r->user(), $doc);
        abort_unless($this->photos->query($doc->id)->whereKey($fileId)->exists(), 404);
        if ($r->boolean('thumbnail')) {
            $thumb = DocumentFile::where('document_id', $doc->id)->where('parent_file_id', $fileId)->where('file_role', 'thumbnail')
                ->where('is_current', true)->where('processing_status', 'ready')->first();
            abort_unless($thumb, 404, 'Миниатюра не готова.');
            $file = $thumb;
        }
        abort_unless(in_array($file->mime_type, ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'], true), 415);
        $stream = Storage::disk($file->storage_disk)->readStream($file->storage_path);
        abort_unless(is_resource($stream), 404);
        return response()->stream(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $file->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Content-Disposition' => 'inline'
        ]);
    }
    public function generate(
        Request $r,
        int $applicationId
    ) {
        $app = $this->app($applicationId);

        /*
         * Проверяем доступ к делу и право создания
         * до постановки операции в очередь.
         */
        $this->access->application($r->user(), $app);

        Gate::forUser($r->user())->authorize(
            config(
                'defectation.generate_ability',
                'generateHiddenDamageAct'
            ),
            $app
        );

        $d = $r->validate([
            'request_key' => 'required|uuid',

            'sheet_id' => 'nullable|integer|min:1',

            'document_date' => 'required|date_format:Y-m-d',

            'revision' => 'nullable|integer|min:1',

            'with_facsimile' => 'sometimes|boolean',

            'with_logo' => 'sometimes|boolean',
        ]);

        /*
         * Проверки принадлежности таблицы делу,
         * доступа к галерее и снимка данных
         * остаются внутри существующего ActService.
         */
        $run = $this->acts->request(
            $r->user(),
            $app,
            $d
        );

        return response()->json([
            'data' => $this->acts->view($run),
        ], 202)->header('Cache-Control', 'private, no-store');
    }
    public function run(Request $r, int $applicationId, int $runId)
    {
        $app = $this->app($applicationId);
        $run = ActRun::where('application_id', $app->id)->findOrFail($runId);
        $this->sheets->find($r->user(), $app, $run->defectation_sheet_id);
        $this->access->generate($r->user(), $app);
        return response()->json(['data' => $this->acts->view($run)])->header('Cache-Control', 'private, no-store');
    }
}
