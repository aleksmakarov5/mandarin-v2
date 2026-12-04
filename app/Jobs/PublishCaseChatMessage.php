<?php

namespace App\Jobs;

use App\Events\CaseChatChanged;
use App\Models\Application;
use App\Models\User;
use App\Services\CaseChat\ChatService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PublishCaseChatMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public int $messageId
    ) {
    }

    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(ChatService $chat): void
    {
        $message = DB::table('case_chat_messages')
            ->where('id', $this->messageId)
            ->first();

        if (!$message) {
            return;
        }

        $application = Application::query()
            ->find($message->application_id);

        if (!$application) {
            return;
        }

        $recipientIds = DB::table('case_chat_recipients')
            ->where('message_id', $message->id)
            ->pluck('user_id')
            ->map(static fn($id): int => (int) $id)
            ->all();

        /*
         * Получатели сообщения и зрители переписки —
         * разные множества.
         *
         * Например, сотрудник филиала может видеть
         * сообщение, даже если не указан получателем.
         *
         * Проверяем пользователей пакетами, не загружая
         * всех одновременно в память.
         */
        foreach (User::query()->lazyById(100) as $user) {
            if (
                !Gate::forUser($user)->allows(
                    'view',
                    $application
                )
            ) {
                continue;
            }

            if (
                $chat->access->role(
                    $user,
                    $application
                ) === null
            ) {
                continue;
            }

            /*
             * Используем тот же фильтр сообщений,
             * который применяется в HTTP API.
             *
             * Сервис и СПМ не получают события
             * о чужих недоступных им сообщениях.
             */
            $visible = $chat->query(
                $user,
                (int) $application->id
            )
                ->where(
                    'case_chat_messages.id',
                    $message->id
                )
                ->exists();

            if (!$visible) {
                continue;
            }

            CaseChatChanged::dispatch(
                (int) $user->id,
                [
                    /*
                     * При повторе задания идентификатор
                     * события остаётся прежним.
                     */
                    'event_id' => 'message.created:'
                        . $message->id,

                    'kind' => 'message.created',

                    'application_id' =>
                        (int) $application->id,

                    'message_id' => (int) $message->id,

                    'is_recipient' => in_array(
                        (int) $user->id,
                        $recipientIds,
                        true
                    ),

                    'occurred_at' => now()
                        ->toIso8601String(),
                ]
            );
        }
    }
}