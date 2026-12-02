<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $columns = Schema::getColumnListing(
            'insurance_companies'
        );

        Schema::table(
            'insurance_companies',
            function (Blueprint $table) use ($columns): void {
                if (!in_array('full_name', $columns, true)) {
                    $table->string('full_name', 500)
                        ->nullable()
                        ->comment('Официальное наименование для документов');
                }

                if (!in_array('inn', $columns, true)) {
                    $table->string('inn', 12)
                        ->nullable();
                }

                if (!in_array('kpp', $columns, true)) {
                    $table->string('kpp', 9)
                        ->nullable();
                }

                if (!in_array('osn_osago', $columns, true)) {
                    $table->text('osn_osago')
                        ->nullable()
                        ->comment('Основание для печатных форм ОСАГО');
                }

                if (!in_array('osn_casco', $columns, true)) {
                    $table->text('osn_casco')
                        ->nullable()
                        ->comment('Основание для печатных форм КАСКО');
                }
            }
        );
    }

    public function down(): void
    {
        /*
         * Согласование существующей схемы.
         * Колонки могли существовать до этой миграции.
         *
         * Автоматически не удаляем реквизиты:
         * обратное изменение — отдельной миграцией
         * после резервного копирования.
         */
    }
};