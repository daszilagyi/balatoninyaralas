<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leiratkozás: az e-mail titkosítva tárolódik, ezért a keresés egy kulcsolt hash-sel
 * megy (ugyanazon cím összes leadjéről egyszerre visszavonható a marketing-hozzájárulás).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_submissions', function (Blueprint $table) {
            $table->string('email_hash', 64)->nullable()->index()->after('email');
            $table->timestamp('marketing_withdrawn_at')->nullable()->after('consents');
        });
    }

    public function down(): void
    {
        Schema::table('landing_submissions', function (Blueprint $table) {
            $table->dropIndex(['email_hash']);
            $table->dropColumn(['email_hash', 'marketing_withdrawn_at']);
        });
    }
};
