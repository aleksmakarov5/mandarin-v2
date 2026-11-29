<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('document_files', function (Blueprint $table) {
            /*
             * Исходный файл-архив.
             *
             * Не parent_file_id: это поле уже используется
             * для связи миниатюры с основной фотографией.
             */
            $table->unsignedBigInteger('source_archive_file_id')
                ->nullable()
                ->index();

            /*
             * Запись каталога, из которой получен файл.
             */
            $table->unsignedBigInteger('source_archive_entry_id')
                ->nullable();

            /*
             * Детерминированный ключ:
             * один результат публикации на элемент архива.
             *
             * Для обычных загрузок и миниатюр остаётся NULL.
             */
            $table->char('archive_import_key', 64)
                ->nullable()
                ->unique();
        });
    }

    public function down(): void
    {
        Schema::table('document_files', function (Blueprint $table) {
            $table->dropUnique([
                'archive_import_key',
            ]);

            $table->dropIndex([
                'source_archive_file_id',
            ]);

            $table->dropColumn([
                'source_archive_file_id',
                'source_archive_entry_id',
                'archive_import_key',
            ]);
        });
    }
};