<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('url_slugs', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 8);
            // Előtag nélküli teljes út, pl. 'rolunk' vagy 'szallasok/napfeny-villa'.
            $table->string('path', 191);
            $table->morphs('sluggable');
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->unique(['locale', 'path']);
            $table->index(['sluggable_type', 'sluggable_id', 'locale', 'is_current'], 'url_slugs_current_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('url_slugs');
    }
};
