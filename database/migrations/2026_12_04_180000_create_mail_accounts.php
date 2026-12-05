<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('our_company_id')->index();
            $table->string('name');
            $table->string('email')->unique();
            $table->text('password');
            $table->boolean('is_active')->default(false);
            $table->unsignedBigInteger('legacy_mailbox_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_accounts');
    }
};