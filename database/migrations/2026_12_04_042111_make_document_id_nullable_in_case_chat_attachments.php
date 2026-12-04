<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table(
            'case_chat_attachments',
            function (Blueprint $table): void {
                $table->unsignedBigInteger('document_id')
                    ->nullable()
                    ->change();
            }
        );
    }

    public function down(): void
    {
        /*
         * Не подставляем фиктивные document_id
         * и не удаляем изображения ради отката.
         */
        if (
            DB::table('case_chat_attachments')
                ->whereNull('document_id')
                ->exists()
        ) {
            throw new RuntimeException(
                'Откат невозможен: существуют вложения чата '
                . 'без привязки к документам дела.'
            );
        }

        Schema::table(
            'case_chat_attachments',
            function (Blueprint $table): void {
                $table->unsignedBigInteger('document_id')
                    ->nullable(false)
                    ->change();
            }
        );
    }
};