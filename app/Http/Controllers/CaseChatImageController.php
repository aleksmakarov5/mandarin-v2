<?php

namespace App\Http\Controllers;

use App\Services\CaseChat\ChatImages;
use App\Services\CaseChat\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class CaseChatImageController extends Controller
{
    public function show(
        Request $request,
        int $attachment,
        ChatService $chat
    ) {
        $file = DB::table('case_chat_attachments')
            ->where('id', $attachment)
            ->where('disk', ChatImages::DISK)
            ->first();

        abort_unless($file, 404);

        abort_unless(
            in_array(
                $file->mime,
                [
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                ],
                true
            ),
            404
        );

        /*
         * Проверка доступа именно к сообщению.
         */
        $visible = $chat
            ->query($request->user())
            ->where(
                'case_chat_messages.id',
                $file->message_id
            )
            ->exists();

        abort_unless($visible, 404);

        $disk = Storage::disk(ChatImages::DISK);

        $thumbnail = $request->boolean('thumbnail');

        $path = $thumbnail
            ? dirname($file->path) . '/thumb.jpg'
            : $file->path;

        abort_unless($disk->exists($path), 404);

        return $disk->response(
            $path,
            null,
            [
                'Content-Type' => $thumbnail
                    ? 'image/jpeg'
                    : $file->mime,

                'Cache-Control' => 'private, no-store',

                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline'
        );
    }
}