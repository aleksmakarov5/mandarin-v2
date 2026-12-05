<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mail_account_id')->index();
            $table->string('name');
            $table->string('email');
            $table->string('organization')->nullable();
            $table->string('phone', 64)->nullable();
            $table->timestamps();
            $table->unique(['mail_account_id', 'email']);
            $table->foreign('mail_account_id')->references('id')->on('mail_accounts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_contacts');
    }
};