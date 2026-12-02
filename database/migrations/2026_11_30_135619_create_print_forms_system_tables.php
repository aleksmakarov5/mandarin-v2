<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Поля факсимиле, печати и руководителя в юридических лицах
        Schema::table('legal_entities', function (Blueprint $table) {
            if (!Schema::hasColumn('legal_entities', 'stamp_path')) {
                $table->string('stamp_path', 500)->nullable()->comment('Путь к изображению круглой печати (PNG без фона)');
            }
            if (!Schema::hasColumn('legal_entities', 'signature_path')) {
                $table->string('signature_path', 500)->nullable()->comment('Путь к изображению подписи директора (PNG без фона)');
            }
            if (!Schema::hasColumn('legal_entities', 'facsimile_path')) {
                $table->string('facsimile_path', 500)->nullable()->comment('Путь к готовому факсимиле (печать + подпись в сборе)');
            }
            if (!Schema::hasColumn('legal_entities', 'director_post')) {
                $table->string('director_post', 150)->default('Генеральный директор');
            }
            if (!Schema::hasColumn('legal_entities', 'director_name_short')) {
                $table->string('director_name_short', 100)->nullable()->comment('Иванов И.И.');
            }
            if (!Schema::hasColumn('legal_entities', 'director_name_genitive')) {
                $table->string('director_name_genitive', 255)->nullable()->comment('Иванова Ивана Ивановича (для договоров)');
            }
        });

        // 2. Справочник видов печатных форм
        Schema::create('print_form_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique()->comment('Уникальный код: sch, upd, act_defect, contract_repair, etc.');
            $table->string('name', 255)->comment('Отображаемое название: Счет на оплату, Акт приема-передачи');
            $table->string('category', 64)->default('general')->comment('closing, contract, primary, warranty');
            $table->boolean('supports_facsimile')->default(false)->comment('Поддерживает ли вставку факсимиле');
            $table->boolean('has_parts_table')->default(false)->comment('Требует ли детализацию запчастей');
            $table->boolean('has_works_table')->default(false)->comment('Требует ли детализацию работ');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // 3. Шаблоны документов (файлы docx)
        Schema::create('print_form_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('print_form_type_id')->constrained('print_form_types')->cascadeOnDelete();
            // Если insurance_company_id IS NULL — это общий/базовый шаблон
            $table->unsignedBigInteger('insurance_company_id')->nullable()->index();
            $table->string('name', 255);
            $table->string('file_path', 500);
            $table->string('file_name', 255);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['print_form_type_id', 'insurance_company_id', 'is_active'], 'idx_pft_ic_active');
        });

        // 4. Связка: доступные формы для каждой СК + настройки по умолчанию
        Schema::create('insurance_company_print_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('insurance_company_id')->index();
            $table->foreignId('print_form_type_id')->constrained('print_form_types')->cascadeOnDelete();
            $table->boolean('default_facsimile')->default(false)->comment('Включать ли факсимиле по умолчанию для этой СК');
            $table->string('custom_title', 255)->nullable()->comment('Специфичное наименование для этой СК');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['insurance_company_id', 'print_form_type_id'], 'uniq_ic_form');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_company_print_forms');
        Schema::dropIfExists('print_form_templates');
        Schema::dropIfExists('print_form_types');

        Schema::table('legal_entities', function (Blueprint $table) {
            $table->dropColumn([
                'stamp_path',
                'signature_path',
                'facsimile_path',
                'director_post',
                'director_name_short',
                'director_name_genitive'
            ]);
        });
    }
};