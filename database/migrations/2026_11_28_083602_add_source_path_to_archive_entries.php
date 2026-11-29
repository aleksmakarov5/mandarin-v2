<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('archive_entries', 'source_path')) {
            Schema::table('archive_entries', function (Blueprint $table) {
                $table->text('source_path')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('archive_entries', 'source_path')) {
            Schema::table('archive_entries', function (Blueprint $table) {
                $table->dropColumn('source_path');
            });
        }
    }
};