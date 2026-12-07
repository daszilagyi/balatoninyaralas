<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saját HTML-ből álló landing (lezárt keretben fut): a HTML nyelvenként, és a köszönőlevél
 * szövegei nyelvenként (blokkos landingnél ezeket az űrlapblokk adja).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landings', function (Blueprint $table) {
            $table->json('html')->nullable()->after('blocks');
            $table->json('email')->nullable()->after('html');
        });
    }

    public function down(): void
    {
        Schema::table('landings', function (Blueprint $table) {
            $table->dropColumn(['html', 'email']);
        });
    }
};
