<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fejlesztési kérések: amit a meglévő blokkok és eszközök nem tudnak, azt Claude a
 * tulajdonos nevében ide rögzíti (fejlesztesi_keres); a fejlesztő e-mailt kap, és itt követi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('development_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('landing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->string('status', 20)->default('new')->index();
            $table->text('response')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('development_requests');
    }
};
