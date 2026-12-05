<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mail_messages', function (Blueprint $table) {
            $table->timestamp('parsed_at')->nullable();
            $table->string('parser', 80)->nullable();
            $table->text('parse_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mail_messages', function (Blueprint $table) {
            $table->dropColumn(['parsed_at', 'parser', 'parse_error']);
        });
    }
};