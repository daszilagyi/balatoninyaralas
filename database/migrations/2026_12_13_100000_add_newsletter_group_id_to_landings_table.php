<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A landing (kampány) saját csoportja a MailerLite-ban; az első átadáskor jön létre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landings', function (Blueprint $table) {
            $table->string('newsletter_group_id', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('landings', function (Blueprint $table) {
            $table->dropColumn('newsletter_group_id');
        });
    }
};
