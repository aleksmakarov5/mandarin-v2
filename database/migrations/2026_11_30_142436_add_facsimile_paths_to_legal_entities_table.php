<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->string('stamp_image_path')->nullable();
            $table->string('signature_image_path')->nullable();
        });
    }

    public function down(): void
    {
        /*
         * Перед откатом необходимо сохранить изображения,
         * если они уже используются.
         *
         * Физические файлы эта миграция не удаляет.
         */
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->dropColumn([
                'stamp_image_path',
                'signature_image_path',
            ]);
        });
    }
};