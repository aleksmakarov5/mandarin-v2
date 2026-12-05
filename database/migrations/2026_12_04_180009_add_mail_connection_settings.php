<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->string('imap_host')->default('imap.yandex.ru');
            $table->unsignedSmallInteger('imap_port')->default(993);
            $table->string('imap_encryption', 20)->default('ssl');
            $table->string('smtp_host')->default('smtp.yandex.ru');
            $table->unsignedSmallInteger('smtp_port')->default(465);
            $table->string('smtp_encryption', 20)->default('ssl');
        });
    }

    public function down(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->dropColumn(['imap_host','imap_port','imap_encryption','smtp_host','smtp_port','smtp_encryption']);
        });
    }
};