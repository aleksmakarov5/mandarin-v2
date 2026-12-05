<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('application_id')->nullable()->index();
            $table->unsignedBigInteger('legacy_message_id')->nullable()->unique();
            $table->string('folder');
            $table->unsignedBigInteger('uid_validity')->nullable();
            $table->unsignedBigInteger('uid')->nullable();
            $table->string('subject', 1000)->default('');
            $table->text('sender')->nullable();
            $table->text('recipients')->nullable();
            $table->longText('body_text')->nullable();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_outgoing')->default(false);
            $table->timestamp('message_date')->nullable();
            $table->timestamps();
            $table->unique(['mail_account_id', 'folder', 'uid_validity', 'uid'], 'mail_remote_identity');
            $table->index(['mail_account_id', 'message_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_messages');
    }
};