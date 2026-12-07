<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minden MCP-eszközhívás naplója: ki, mit, milyen paraméterekkel (összefoglaló,
 * személyes adat nélkül), mi lett az eredménye, mennyi ideig tartott.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tool', 60)->index();
            $table->string('params', 500)->nullable();
            $table->boolean('ok');
            $table->string('message', 500)->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_logs');
    }
};
