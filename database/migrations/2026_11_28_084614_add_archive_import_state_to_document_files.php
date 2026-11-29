<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $columns = Schema::getColumnListing('document_files');

        Schema::table('document_files', function (Blueprint $table) use ($columns) {
            if (!in_array('archive_import_status', $columns, true)) {
                $table->string('archive_import_status', 30)
                    ->nullable()
                    ->after('archive_index_status');
            }

            if (!in_array('archive_imported_at', $columns, true)) {
                $table->timestamp('archive_imported_at')
                    ->nullable();
            }

            if (!in_array('archive_import_error', $columns, true)) {
                $table->text('archive_import_error')
                    ->nullable();
            }
        });
    }

    public function down(): void
    {
        // Историю обработки автоматически не удаляем.
    }
};