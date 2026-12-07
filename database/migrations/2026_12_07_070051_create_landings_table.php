<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landings', function (Blueprint $table) {
            $table->id();
            // Élő (publikált) mezők; a szövegek nyelvkulcsos JSON-ban.
            $table->json('title')->nullable();
            $table->json('meta_description')->nullable();
            // Márka / adatkezelő kulcsa (config/site.php → brands), pl. 'pelso'; publikáláskor töltődik.
            $table->string('brand', 40)->nullable()->index();
            $table->json('blocks')->nullable();
            $table->json('theme')->nullable();
            $table->json('settings')->nullable();
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft')->index();
            // Munkapéldány: a szerkesztés alatt álló változat.
            $table->json('draft')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landings');
    }
};
