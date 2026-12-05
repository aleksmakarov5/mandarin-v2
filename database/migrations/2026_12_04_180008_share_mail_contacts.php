<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mail_contacts', function (Blueprint $table) {
            $table->unsignedBigInteger('our_company_id')->nullable()->index();
            $table->unsignedBigInteger('mail_account_id')->nullable()->change();
            $table->unsignedBigInteger('insurance_company_id')->nullable()->index();
            $table->unsignedBigInteger('city_id')->nullable()->index();
        });
        Schema::table('mail_contacts', function (Blueprint $table) {
            $table->dropUnique(['mail_account_id', 'email']);
            $table->unique(['our_company_id', 'email']);
        });
        \Illuminate\Support\Facades\DB::table('mail_contacts')->orderBy('id')->each(function ($contact) {
            $branch = \Illuminate\Support\Facades\DB::table('mail_accounts')->where('id', $contact->mail_account_id)->value('our_company_id');
            \Illuminate\Support\Facades\DB::table('mail_contacts')->where('id', $contact->id)->update(['our_company_id' => $branch]);
        });
        Schema::table('mail_contacts', function (Blueprint $table) { $table->unsignedBigInteger('our_company_id')->nullable(false)->change(); });
        Schema::table('mail_templates', function (Blueprint $table) {
            $table->text('recipient')->nullable()->change();
        });
    }
};