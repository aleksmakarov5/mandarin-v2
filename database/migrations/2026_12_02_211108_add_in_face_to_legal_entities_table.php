<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->string('in_face', 500)
                ->nullable()
                ->after('director_post');
        });
    }

    public function down(): void
    {
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->dropColumn('in_face');
        });
    }
};