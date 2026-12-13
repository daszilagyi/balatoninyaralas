<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A hozzájárulást adó leadek átadása a hírlevélküldőnek (MailerLite): állapot, időpont
 * és hiba esetén rövid, személyes adat nélküli magyarázat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_submissions', function (Blueprint $table) {
            $table->string('newsletter_status', 20)->nullable()->index()->after('marketing_withdrawn_at');
            $table->timestamp('newsletter_status_at')->nullable()->after('newsletter_status');
            $table->string('newsletter_note')->nullable()->after('newsletter_status_at');
        });
    }

    public function down(): void
    {
        Schema::table('landing_submissions', function (Blueprint $table) {
            $table->dropIndex(['newsletter_status']);
            $table->dropColumn(['newsletter_status', 'newsletter_status_at', 'newsletter_note']);
        });
    }
};
