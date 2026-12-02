<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->string('correspondent_account', 20)
                ->nullable()
                ->comment('Корреспондентский счёт банка исполнителя');
        });
    }

    public function down(): void
    {
        Schema::table('legal_entities', function (Blueprint $table): void {
            $table->dropColumn('correspondent_account');
        });
    }
};