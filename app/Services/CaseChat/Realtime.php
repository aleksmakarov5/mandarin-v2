<?php

namespace App\Services\CaseChat;

use App\Events\CaseChatChanged;
use App\Jobs\PublishCaseChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class Realtime
{
    public function messageCreated(int $messageId): void
    {
        DB::afterCommit(
            static function () use ($messageId): void {
                try {
                    PublishCaseChatMessage::dispatch(
                        $messageId
                    )->onQueue('default');
                } catch (Throwable $error) {
                    /*
                     * Сообщение уже сохранено.
                     * Ошибка очереди не должна превращать
                     * успешную отправку в HTTP-ошибку.
                     */
                    report($error);
                }
            }
        );
    }

    public function readStateChanged(
        int $userId,
        int $applicationId,
        array $messageIds,
        bool $isUnread
    ): void {
        $ids = array_values(array_unique(
            array_filter(
                array_map('intval', $messageIds),
                static fn(int $id): bool => $id > 0
            )
        ));

        if ($ids === []) {
            return;
        }

        $payload = [
            'event_id' => (string) Str::uuid(),
            'kind' => 'read-state.changed',
            'application_id' => $applicationId,
            'message_ids' => $ids,
            'is_unread' => $isUnread,
            'occurred_at' => now()->toIso8601String(),
        ];

        DB::afterCommit(
            static function () use ($userId, $payload): void {
                try {
                    /*
                     * Только персональный канал.
                     * Обновятся все открытые вкладки
                     * текущего пользователя.
                     */
                    CaseChatChanged::dispatch(
                        $userId,
                        $payload
                    );
                } catch (Throwable $error) {
                    report($error);
                }
            }
        );
    }
}