<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            // Élő (publikált) mezők, nyelvkulcsos JSON-ban.
            $table->json('title')->nullable();
            $table->json('body')->nullable();
            $table->json('meta_description')->nullable();
            // A médiatár (Image modell) a 3. lépésben jön; addig sima oszlop, idegen kulcs nélkül.
            $table->unsignedBigInteger('hero_image_id')->nullable();
            $table->boolean('is_home')->default(false)->index();
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft')->index();
            // Munkapéldány: a szerkesztés alatt álló változat.
            $table->json('draft')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }
};
