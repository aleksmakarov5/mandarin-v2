<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('case_chat_messages', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('application_id');
            $t->unsignedBigInteger('author_id'); $t->uuid('client_token');
            $t->unsignedBigInteger('reply_to_id')->nullable();
            $t->text('body')->nullable(); $t->string('audience', 16); $t->timestamps();
            $t->unique(['author_id', 'client_token'], 'cc_author_token');
            $t->index(['application_id', 'id'], 'cc_app_history');
            $t->foreign('reply_to_id')->references('id')->on('case_chat_messages')->nullOnDelete();
        });
        Schema::create('case_chat_recipients', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('message_id'); $t->unsignedBigInteger('user_id');
            $t->timestamp('read_at')->nullable(); $t->timestamps();
            $t->unique(['message_id', 'user_id'], 'cc_recipient_unique');
            $t->index(['user_id', 'read_at', 'message_id'], 'cc_unread');
            $t->foreign('message_id')->references('id')->on('case_chat_messages')->cascadeOnDelete();
        });
        Schema::create('case_chat_attachments', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('message_id');
            $t->string('disk', 80); $t->string('path'); $t->string('original_name');
            $t->string('mime', 120); $t->unsignedBigInteger('size');
            $t->string('document_id', 191); $t->timestamps();
            $t->foreign('message_id')->references('id')->on('case_chat_messages')->cascadeOnDelete();
        });
        Schema::create('case_chat_notifications', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('message_id'); $t->timestamp('read_at')->nullable(); $t->timestamps();
            $t->unique(['user_id', 'message_id'], 'cc_notify_unique');
            $t->index(['user_id', 'read_at', 'id'], 'cc_notify_unread');
            $t->foreign('message_id')->references('id')->on('case_chat_messages')->cascadeOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('case_chat_notifications'); Schema::dropIfExists('case_chat_attachments');
        Schema::dropIfExists('case_chat_recipients'); Schema::dropIfExists('case_chat_messages');
    }
};
