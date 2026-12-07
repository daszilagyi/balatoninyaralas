<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Katalógus: szállástípusok és programok (App\Catalog\CatalogType). A szerkezet
     * a landing-blokkokéval egyezik: data (nyelvfüggetlen) + text.{nyelv}.
     */
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index();
            $table->string('key', 60)->unique();
            $table->json('data');
            $table->json('text');
            $table->boolean('active')->default(true);
            // Ellenőrizetlen (pl. Claude által gyűjtött) adat nem kerül a látogató elé, amíg a tulajdonos jóvá nem hagyja.
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 500)->nullable();
            $table->date('checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
    }
};
