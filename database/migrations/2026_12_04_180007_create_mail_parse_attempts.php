<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_parse_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_message_id')->constrained()->cascadeOnDelete();
            $table->string('parser', 80)->nullable();
            $table->string('status', 30);
            $table->unsignedBigInteger('application_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->text('error')->nullable();
            $table->json('attributes')->nullable();
            $table->timestamps();
            $table->index(['mail_message_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_parse_attempts');
    }
};