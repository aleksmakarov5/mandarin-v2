<?php
namespace App\Http\Controllers;
use App\Services\CaseChat\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\CaseChat\Realtime;
use App\Services\CaseChat\ChatImages;
use Illuminate\Database\QueryException;

class CaseChatController extends Controller
{
    private ChatService $chat;
    public function __construct(ChatService $chat)
    {
        $this->chat = $chat;
    }
    public function context(Request $r, int $application)
    {
        $app = $this->chat->access->application($r->user(), $application);
        return [
            'user_id' => $r->user()->id,
            'role' => $this->chat->access->role($r->user(), $app),
            'recipients' => $this->chat->access->recipients($app)->map(fn($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'full_name' => $u->full_name,
            ])->values(),
            /*
             * Загрузка вложений теперь означает только изображения.
             */
            'uploads_enabled' => true,
            'images_enabled' => true,
            'documents_enabled' => false,
            'max_files' => 8,
            'max_file_kb' => 10240,
        ];
    }
    public function index(Request $r, int $application)
    {
        $this->chat->access->application($r->user(), $application);
        $data = $r->validate(['before' => 'nullable|integer|min:1', 'after' => 'nullable|integer|min:0']);
        if (isset($data['before'], $data['after']))
            abort(422, 'Укажите один курсор.');
        $q = $this->chat->query($r->user(), $application);
        $forward = isset($data['after']);
        if ($forward)
            $q->where('case_chat_messages.id', '>', $data['after']);
        if (isset($data['before']))
            $q->where('case_chat_messages.id', '<', $data['before']);
        $rows = $q->orderBy('case_chat_messages.id', $forward ? 'asc' : 'desc')->limit(51)->get();
        $more = $rows->count() > 50;
        $rows = $rows->take(50);
        if (!$forward)
            $rows = $rows->reverse()->values();
        return [
            'messages' => $this->chat->serialize($rows, $r->user()),
            'has_more' => $more,
            'oldest_id' => $rows->min('id'),
            'newest_id' => $rows->max('id')
        ];
    }
    public function show(Request $r, int $application, int $message)
    {
        $this->chat->access->application($r->user(), $application);
        $m = $this->chat->query($r->user(), $application)->where('case_chat_messages.id', $message)->first();
        abort_unless($m, 404);
        return ['message' => $this->chat->serialize([$m], $r->user())[0]];
    }
    public function store(
        Request $r,
        int $application,
        ChatImages $images
    ) {
        $user = $r->user();
        $userId = (int) $user->id;

        $app = $this->chat->access->application(
            $user,
            $application
        );

        $d = $r->validate([
            'client_token' => [
                'required',
                'uuid',
            ],

            'body' => [
                'nullable',
                'string',
                'max:10000',
            ],

            'audience' => [
                'required',
                Rule::in(['note', 'selected', 'all']),
            ],

            'recipient_ids' => [
                'nullable',
                'array',
                'max:500',
            ],

            'recipient_ids.*' => [
                'integer',
                'distinct',
                'min:1',
            ],

            'reply_to_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            /*
             * Документы в этом варианте не принимаем.
             * Для изображений используется отдельное поле images.
             */
            'files' => [
                'prohibited',
            ],

            'images' => [
                'sometimes',
                'array',
                'max:8',
            ],

            'images.*' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:10240',
            ],
        ]);

        /*
         * Быстрый повтор уже выполненной отправки:
         * изображения повторно не обрабатываем.
         */
        $existing = DB::table('case_chat_messages')
            ->where('author_id', $userId)
            ->where('client_token', $d['client_token'])
            ->first();

        if ($existing) {
            abort_unless(
                (int) $existing->application_id === $application,
                409,
                'Ключ отправки уже использован в другом деле.'
            );

            $visible = $this->chat
                ->query($user, $application)
                ->where('case_chat_messages.id', $existing->id)
                ->first();

            abort_unless($visible, 404);

            return response()->json([
                'message' => $this->chat->serialize(
                    [$visible],
                    $user
                )[0],
            ]);
        }

        $body = trim((string) ($d['body'] ?? ''));
        $uploads = $r->file('images', []);

        if ($body === '' && $uploads === []) {
            throw ValidationException::withMessages([
                'body' =>
                    'Напишите сообщение или приложите изображение.',
            ]);
        }

        /*
         * Обработка изображений — до транзакции:
         * не держим блокировку дела во время работы Imagick.
         *
         * prepare() самостоятельно очищает файлы,
         * если подготовка одного из изображений завершилась ошибкой.
         */
        $preparedImages = $images->prepare(
            $uploads,
            $application
        );

        try {
            $result = DB::transaction(function () use ($app, $user, $userId, $application, $d, $body, $images, $preparedImages): array {
                /*
                 * Сериализуем отправки в одном деле.
                 *
                 * После получения блокировки обязательно
                 * повторно проверяем client_token.
                 */
                $app->newQuery()
                    ->whereKey($application)
                    ->lockForUpdate()
                    ->firstOrFail();

                $checkedApp = $this->chat->access->application(
                    $user,
                    $application
                );

                $existing = DB::table('case_chat_messages')
                    ->where('author_id', $userId)
                    ->where('client_token', $d['client_token'])
                    ->first();

                if ($existing) {
                    abort_unless(
                        (int) $existing->application_id
                        === $application,
                        409,
                        'Ключ отправки уже использован в другом деле.'
                    );

                    return [
                        'id' => (int) $existing->id,
                        'created' => false,
                    ];
                }

                /*
                 * Актуальные разрешённые адресаты.
                 * Повторно используем этот список при ответе.
                 */
                $eligible = $this->chat->access
                    ->recipients($checkedApp)
                    ->pluck('id')
                    ->map(static fn($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $audience = $d['audience'];

                $ids = match ($audience) {
                    'all' => $eligible,

                    'selected' => array_map(
                        'intval',
                        $d['recipient_ids'] ?? []
                    ),

                    default => [],
                };

                if (array_diff($ids, $eligible) !== []) {
                    throw ValidationException::withMessages([
                        'recipient_ids' =>
                            'Адресат недоступен в филиале дела.',
                    ]);
                }

                $replyToId = !empty($d['reply_to_id'])
                    ? (int) $d['reply_to_id']
                    : null;

                /*
                 * Ответ другому пользователю автоматически
                 * включает автора исходного сообщения
                 * в адресаты нового сообщения.
                 */
                if ($replyToId !== null) {
                    $parent = $this->chat
                        ->query($user, $application)
                        ->where(
                            'case_chat_messages.id',
                            $replyToId
                        )
                        ->first();

                    abort_unless(
                        $parent,
                        404,
                        'Исходное сообщение недоступно.'
                    );

                    $parentAuthorId = (int) $parent->author_id;

                    if ($parentAuthorId !== $userId) {
                        if (
                            !in_array(
                                $parentAuthorId,
                                $eligible,
                                true
                            )
                        ) {
                            throw ValidationException::withMessages([
                                'reply_to_id' =>
                                    'Автор исходного сообщения больше '
                                    . 'недоступен среди получателей дела. '
                                    . 'Отмените ответ и отправьте '
                                    . 'отдельное сообщение.',
                            ]);
                        }

                        $ids[] = $parentAuthorId;

                        if ($audience === 'note') {
                            $audience = 'selected';
                        }
                    }
                }

                /*
                 * Убираем повторы и самого отправителя.
                 *
                 * Если автор исходного сообщения уже выбран
                 * вручную либо входит в «ВСЕМ», второй записи
                 * адресата и уведомления не появится.
                 */
                $ids = array_values(array_unique(
                    array_filter(
                        array_map('intval', $ids),
                        static fn(int $id): bool =>
                            $id > 0 && $id !== $userId
                    )
                ));

                /*
                 * Проверяем после добавления автора ответа.
                 * Поэтому selected без ручных адресатов допустим,
                 * если получатель добавлен через reply_to_id.
                 */
                if ($audience === 'selected' && $ids === []) {
                    throw ValidationException::withMessages([
                        'recipient_ids' => 'Выберите получателей.',
                    ]);
                }

                $now = now();

                $messageId = (int) DB::table(
                    'case_chat_messages'
                )->insertGetId([
                            'application_id' => $application,
                            'author_id' => $userId,
                            'client_token' => $d['client_token'],

                            /*
                             * Пустая строка допустима для сообщения
                             * только с изображениями.
                             * Строка "0" не превращается в null.
                             */
                            'body' => $body,

                            'audience' => $audience,
                            'reply_to_id' => $replyToId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);

                foreach ($ids as $recipientId) {
                    DB::table('case_chat_recipients')->insert([
                        'message_id' => $messageId,
                        'user_id' => $recipientId,
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    DB::table('case_chat_notifications')->insert([
                        'message_id' => $messageId,
                        'user_id' => $recipientId,
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                /*
                 * Только attachment-записи чата.
                 * DocumentInbox не вызывается.
                 */
                $images->attach(
                    $messageId,
                    $preparedImages
                );

                /*
                 * Realtime публикует событие после commit.
                 */
                app(Realtime::class)->messageCreated(
                    $messageId
                );

                return [
                    'id' => $messageId,
                    'created' => true,
                ];
            });
        } catch (QueryException $error) {
            /*
             * Дополнительная защита при конфликте уникального
             * индекса в MySQL.
             *
             * Другие ошибки БД не маскируем успешным ответом.
             */
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }

            $same = DB::table('case_chat_messages')
                ->where('author_id', $userId)
                ->where('client_token', $d['client_token'])
                ->first();

            if (!$same) {
                throw $error;
            }

            abort_unless(
                (int) $same->application_id === $application,
                409,
                'Ключ отправки уже использован в другом деле.'
            );

            $result = [
                'id' => (int) $same->id,
                'created' => false,
            ];
        } finally {
            /*
             * После commit связанные файлы сохраняются.
             * После rollback либо параллельного повтора
             * неподключённые подготовленные файлы удаляются.
             */
            $images->discardUnattached(
                $preparedImages
            );
        }

        $message = $this->chat
            ->query($user, $application)
            ->where(
                'case_chat_messages.id',
                $result['id']
            )
            ->first();

        abort_unless($message, 404);

        return response()->json(
            [
                'message' => $this->chat->serialize(
                    [$message],
                    $user
                )[0],
            ],
            $result['created'] ? 201 : 200
        );
    }
    public function read(
        Request $r,
        int $application
    ) {
        $userId = (int) $r->user()->id;

        $this->chat->access->application(
            $r->user(),
            $application
        );

        $data = $r->validate([
            'message_ids' => 'required|array|max:100',
            'message_ids.*' => 'required|integer|min:1|distinct',
        ]);

        /*
         * Сначала проверяем видимость сообщений.
         * Затем оставляем только сообщения, где текущий
         * пользователь действительно является адресатом.
         */
        $visibleIds = $this->chat
            ->query($r->user(), $application)
            ->whereIn(
                'case_chat_messages.id',
                $data['message_ids']
            )
            ->pluck('case_chat_messages.id');

        $ids = DB::table('case_chat_recipients')
            ->where('user_id', $userId)
            ->whereIn('message_id', $visibleIds)
            ->pluck('message_id')
            ->map(static fn($id): int => (int) $id)
            ->unique()
            ->values();

        DB::transaction(function () use ($ids, $userId, $application): void {
            $now = now();

            $recipientsChanged = DB::table(
                'case_chat_recipients'
            )
                ->where('user_id', $userId)
                ->whereIn('message_id', $ids)
                ->whereNull('read_at')
                ->update([
                    'read_at' => $now,
                    'updated_at' => $now,
                ]);

            $notificationsChanged = DB::table(
                'case_chat_notifications'
            )
                ->where('user_id', $userId)
                ->whereIn('message_id', $ids)
                ->whereNull('read_at')
                ->update([
                    'read_at' => $now,
                    'updated_at' => $now,
                ]);

            if (
                $recipientsChanged > 0
                || $notificationsChanged > 0
            ) {
                app(Realtime::class)->readStateChanged(
                    $userId,
                    $application,
                    $ids->all(),
                    false
                );
            }
        });

        return [
            'read_ids' => $ids,
            'summary' => $this->chat->summary($r->user()),
        ];
    }
    public function unread(
        Request $r,
        int $application,
        int $message
    ) {
        $userId = (int) $r->user()->id;

        $this->chat->access->application(
            $r->user(),
            $application
        );

        $visible = $this->chat
            ->query($r->user(), $application)
            ->where('case_chat_messages.id', $message)
            ->exists();

        abort_unless($visible, 404);

        $isRecipient = DB::table('case_chat_recipients')
            ->where('message_id', $message)
            ->where('user_id', $userId)
            ->exists();

        abort_unless(
            $isRecipient,
            422,
            'Непрочитанным можно отметить адресованное вам сообщение.'
        );

        DB::transaction(function () use ($userId, $application, $message): void {
            $now = now();

            DB::table('case_chat_recipients')
                ->where('message_id', $message)
                ->where('user_id', $userId)
                ->update([
                    'read_at' => null,
                    'updated_at' => $now,
                ]);

            DB::table('case_chat_notifications')
                ->where('message_id', $message)
                ->where('user_id', $userId)
                ->update([
                    'read_at' => null,
                    'updated_at' => $now,
                ]);

            app(Realtime::class)->readStateChanged(
                $userId,
                $application,
                [$message],
                true
            );
        });

        return [
            'summary' => $this->chat->summary($r->user()),
        ];
    }
    public function summary(Request $r)
    {
        return $this->chat->summary($r->user());
    }
    public function notifications(Request $r)
    {
        $q = $this->chat->query($r->user())->join('case_chat_notifications as cn', 'cn.message_id', '=', 'case_chat_messages.id')
            ->where('cn.user_id', $r->user()->id)->whereNull('cn.read_at');
        $count = (clone $q)->count();
        $rows = $q->orderByDesc('cn.id')->limit(40)->select(
            'cn.id',
            'case_chat_messages.id as message_id',
            'case_chat_messages.application_id',
            'case_chat_messages.created_at'
        )->get();
        return [
            'notifications' => $this->withNotificationMessages(
                $rows,
                $r->user()
            ),
            'unread_count' => $count
        ];
    }
    public function attachment(Request $r, int $attachment)
    {
        $f = DB::table('case_chat_attachments')->where('id', $attachment)->first();
        abort_unless($f, 404);
        $m = $this->chat->query($r->user())->where('case_chat_messages.id', $f->message_id)->first();
        abort_unless($m, 404);
        $this->chat->access->application($r->user(), (int) $m->application_id);
        abort_unless(Storage::disk($f->disk)->exists($f->path), 404);
        // Даже картинки отдаются attachment: исключаем inline HTML/SVG и публичные ссылки.
        return Storage::disk($f->disk)->download(
            $f->path,
            $f->original_name,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']
        );
    }

    private function withNotificationMessages(
        iterable $notifications,
        \App\Models\User $user
    ): array {
        $items = collect($notifications)->values();

        $messageIds = $items
            ->map(
                static fn($item): int =>
                    (int) data_get($item, 'message_id')
            )
            ->filter(
                static fn(int $id): bool => $id > 0
            )
            ->unique()
            ->values()
            ->all();

        if ($messageIds === []) {
            return [];
        }

        $query = \Illuminate\Support\Facades\DB::table(
            'case_chat_messages'
        )->whereIn(
                'case_chat_messages.id',
                $messageIds
            );

        /*
         * Те же ограничения дела и видимости сообщений,
         * что используются в самом чате.
         */
        $this->chat->access->scopeApplications($query, $user);
        $this->chat->access->scopeMessages($query, $user);

        $messages = $query
            ->get([
                'case_chat_messages.id',
                'case_chat_messages.application_id',
                'case_chat_messages.author_id',
                'case_chat_messages.body',
            ])
            ->keyBy('id');

        $authors = \App\Models\User::query()
            ->whereIn(
                'id',
                $messages
                    ->pluck('author_id')
                    ->unique()
                    ->values()
                    ->all()
            )
            ->get()
            ->keyBy('id');

        $result = [];

        foreach ($items as $item) {
            $messageId = (int) data_get(
                $item,
                'message_id'
            );

            $message = $messages->get($messageId);

            if (!$message) {
                continue;
            }

            $author = $authors->get(
                (int) $message->author_id
            );

            $authorName = $author
                ? trim((string) (
                    $author->full_name ?: $author->name
                ))
                : 'Удалённый пользователь';

            /*
             * Сохраняем существующие поля уведомления.
             */
            if (is_array($item)) {
                $data = $item;
            } elseif (
                $item instanceof \Illuminate\Contracts\Support\Arrayable
            ) {
                $data = $item->toArray();
            } else {
                $data = (array) $item;
            }

            $result[] = array_merge($data, [
                'application_id' =>
                    (int) $message->application_id,

                'message_id' =>
                    (int) $message->id,

                'author_id' =>
                    (int) $message->author_id,

                'author_name' => $authorName,

                /*
                 * Достаточно текста для предпросмотра.
                 * Полное сообщение остаётся в API чата.
                 */
                'body' => \Illuminate\Support\Str::limit(
                    (string) ($message->body ?? ''),
                    500,
                    '…'
                ),
            ]);
        }

        return $result;
    }
}
