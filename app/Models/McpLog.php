<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Egy MCP-eszközhívás naplósora (lásd App\Mcp\Tools\McpTool). 12 hónapig marad meg.
 *
 * @property ?int $user_id
 * @property string $tool
 * @property ?string $params
 * @property bool $ok
 * @property ?string $message
 * @property int $duration_ms
 * @property Carbon $created_at
 */
class McpLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const RETENTION_MONTHS = 12;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'ok' => 'boolean',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
