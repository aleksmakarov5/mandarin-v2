<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->string('from_email')->nullable();
            $table->string('sent_folder')->default('Sent');
        });
        Schema::table('mail_messages', function (Blueprint $table) {
            $table->string('internet_message_id', 255)->nullable()->index();
            $table->boolean('remote_saved')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mail_messages', function (Blueprint $table) {
            $table->dropIndex(['internet_message_id']);
            $table->dropColumn(['internet_message_id', 'remote_saved']);
        });
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->dropColumn(['from_email', 'sent_folder']);
        });
    }
};