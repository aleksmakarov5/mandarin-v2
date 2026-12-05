<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_message_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->string('name');
            $table->string('path', 500);
            $table->string('mime');
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('document_id')->nullable();
            $table->timestamps();
            $table->unique(['mail_message_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_attachments');
    }
};