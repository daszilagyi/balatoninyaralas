<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Landing-kitöltések (leadek). Személyes adat: a kapcsolattartási adatok titkosítva;
 * IP-cím nincs tárolva. 12 hónap után automatikusan törlődnek (LandingSubmission::prunable).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_submissions', function (Blueprint $table) {
            $table->id();
            // A landing végleges törlésekor a lead megmarad (a megőrzési idő végéig).
            $table->foreignId('landing_id')->nullable()->constrained()->nullOnDelete();
            // Melyik publikált változat volt élő a kitöltéskor (tesztkitöltésnél üres).
            $table->foreignId('landing_revision_id')->nullable()->constrained('revisions')->nullOnDelete();
            $table->string('locale', 8);
            // Kvízválaszok a kérdés- és válaszkulcsokkal.
            $table->json('answers')->nullable();
            // Titkosított mezők (encrypted cast): szövegként tárolva.
            $table->text('name')->nullable();
            $table->text('email');
            $table->text('phone')->nullable();
            // További kért adatok (létszám, érkezés, üzenet) – titkosítva.
            $table->text('details')->nullable();
            // Hozzájárulások: időpont + a szöveg verziója; a marketing külön.
            $table->json('consents');
            $table->boolean('callback_requested')->default(false);
            $table->json('utm')->nullable();
            // A szabálymotor kimenete (5. lépés).
            $table->string('segment', 60)->nullable();
            $table->integer('score')->nullable();
            $table->string('result_key', 60)->nullable();
            $table->string('status', 20)->default('new')->index();
            $table->string('offer_token', 64)->nullable()->unique();
            $table->timestamp('offer_sent_at')->nullable();
            $table->boolean('is_test')->default(false)->index();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_submissions');
    }
};
