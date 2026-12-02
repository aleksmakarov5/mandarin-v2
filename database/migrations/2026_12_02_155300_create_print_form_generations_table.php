<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('print_form_generations', function (Blueprint $table) {
            $table->id();

            $table->uuid('request_key')->unique();
            $table->char('request_hash', 64);

            $table->unsignedBigInteger('application_id')->index();
            $table->unsignedBigInteger('created_by_user_id')->index();

            $table->string('status', 20)->default('pending');
            // pending, processing, completed, failed

            $table->json('form_codes');
            $table->date('document_date');
            $table->boolean('with_facsimile')->default(false);

            /*
             * Зашифрованный снимок контекстов sch/zn/sch_def.
             * Поле должно быть TEXT/LONGTEXT, а не JSON:
             * encrypted:array возвращает строку.
             */
            $table->longText('payload')->nullable();

            $table->longText('result')->nullable();
            $table->text('error')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            $table->timestamps();

            $table->index([
                'application_id',
                'status',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_form_generations');
    }
};