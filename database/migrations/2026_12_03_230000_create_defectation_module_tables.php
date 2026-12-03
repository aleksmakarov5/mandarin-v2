<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('defectation_sheets')) {
            Schema::create('defectation_sheets', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('application_id')->constrained('applications')->restrictOnDelete();
                $t->foreignId('gallery_document_id')->constrained('documents')->restrictOnDelete();
                $t->string('title',255); $t->date('inspection_date');
                $t->unsignedBigInteger('content_revision')->default(1);
                $t->uuid('request_key')->nullable()->unique();
                $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps(); $t->softDeletes();
                $t->index(['application_id','inspection_date','id'],'defect_sheets_app_date_idx');
            });
        } else {
            // Совместимость с ранее предложенной миграцией: остальные поля проверит doctor.
            if (!Schema::hasColumn('defectation_sheets','request_key')) {
                Schema::table('defectation_sheets', fn(Blueprint $t) => $t->uuid('request_key')->nullable()->unique());
            }
        }
        if (!Schema::hasTable('defectation_rows')) {
            Schema::create('defectation_rows', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('defectation_sheet_id')->constrained('defectation_sheets')->cascadeOnDelete();
                $t->foreignId('photo_file_id')->nullable()->constrained('document_files')->restrictOnDelete();
                $t->text('part_name')->nullable(); $t->text('damage')->nullable();
                $t->text('repair_action')->nullable(); $t->text('expert_opinion')->nullable();
                $t->unsignedInteger('sort_order')->default(0);
                $t->timestamps(); $t->softDeletes();
                $t->index(['defectation_sheet_id','sort_order','id'],'defect_rows_sheet_order_idx');
            });
        }
        Schema::create('defectation_act_runs', function (Blueprint $t): void {
            $t->id(); $t->uuid('request_key')->unique(); $t->char('request_hash',64);
            $t->foreignId('application_id')->constrained('applications')->restrictOnDelete();
            $t->foreignId('defectation_sheet_id')->constrained('defectation_sheets')->restrictOnDelete();
            $t->unsignedBigInteger('sheet_revision'); $t->unsignedBigInteger('photo_revision');
            $t->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $t->date('document_date'); $t->string('status',24)->default('pending');
            $t->longText('snapshot'); $t->text('error')->nullable();
            $t->foreignId('document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $t->foreignId('document_file_id')->nullable()->constrained('document_files')->restrictOnDelete();
            $t->timestamps();
        });
    }
    public function down(): void {
        // Не удаляем деловые данные автоматически: осознанный rollback описан в README.
        throw new RuntimeException('Модуль содержит данные дефектовок. Используйте план отката из README.');
    }
};
