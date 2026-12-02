<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $columns = Schema::getColumnListing('legal_entities');

        /*
         * Добавляем только отсутствующие поля.
         * Уже существующие значения и типы колонок не меняем.
         */
        Schema::table(
            'legal_entities',
            function (Blueprint $table) use ($columns): void {
                if (!in_array('full_name', $columns, true)) {
                    $table->string('full_name', 500)->nullable();
                }

                if (!in_array('ogrn', $columns, true)) {
                    $table->string('ogrn', 30)->nullable();
                }

                if (!in_array('legal_address', $columns, true)) {
                    $table->string('legal_address', 500)->nullable();
                }

                if (!in_array('actual_address', $columns, true)) {
                    $table->string('actual_address', 500)->nullable();
                }

                if (!in_array('bank_name', $columns, true)) {
                    $table->string('bank_name', 255)->nullable();
                }

                if (!in_array('bik', $columns, true)) {
                    $table->string('bik', 20)->nullable();
                }

                if (!in_array('checking_account', $columns, true)) {
                    $table->string('checking_account', 50)->nullable();
                }

                if (!in_array('director_name', $columns, true)) {
                    $table->string('director_name', 255)->nullable();
                }

                if (!in_array('phone', $columns, true)) {
                    $table->string('phone', 50)->nullable();
                }

                if (!in_array('email', $columns, true)) {
                    $table->string('email', 255)->nullable();
                }

                if (!in_array('stamp_image_path', $columns, true)) {
                    $table->string('stamp_image_path', 255)->nullable();
                }

                if (!in_array('signature_image_path', $columns, true)) {
                    $table->string('signature_image_path', 255)->nullable();
                }
            }
        );
    }

    public function down(): void
    {
        /*
         * Согласование существующей схемы.
         * Не удаляем реквизиты автоматически:
         * часть полей могла существовать до этой миграции.
         *
         * Обратное изменение выполняется отдельной
         * проверенной миграцией после резервного копирования.
         */
    }
};