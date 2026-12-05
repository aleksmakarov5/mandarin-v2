<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('insurance_company_id')->index();
            $table->string('name');
            $table->string('recipient')->nullable();
            $table->string('subject', 1000);
            $table->text('body');
            $table->unsignedBigInteger('document_type_id')->nullable();
            $table->timestamps();
            $table->unique(['insurance_company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_templates');
    }
};