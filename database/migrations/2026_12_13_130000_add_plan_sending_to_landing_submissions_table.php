<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A vendég programtervének (PDF) időzített kiküldése. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_submissions', function (Blueprint $table) {
            $table->timestamp('plan_send_at')->nullable()->index();
            $table->timestamp('plan_sent_at')->nullable();
            $table->unsignedSmallInteger('plan_sends')->default(0);
            $table->string('plan_error')->nullable();
            $table->string('plan_channel', 20)->nullable();
            $table->string('plan_token', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('landing_submissions', function (Blueprint $table) {
            $table->dropIndex(['plan_send_at']);
            $table->dropUnique(['plan_token']);
            $table->dropColumn(['plan_send_at', 'plan_sent_at', 'plan_sends', 'plan_error', 'plan_channel', 'plan_token']);
        });
    }
};
