<?php

namespace App\Models;

use App\Enums\DevelopmentRequestStatus;
use Database\Factories\DevelopmentRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fejlesztési kérés: egy igény, amit a platform még nem tud (Claude rögzíti a tulajdonos nevében).
 *
 * @property string $title
 * @property string $description
 * @property DevelopmentRequestStatus $status
 * @property ?string $response
 */
class DevelopmentRequest extends Model
{
    /** @use HasFactory<DevelopmentRequestFactory> */
    use HasFactory;

    protected $fillable = ['title', 'description', 'status', 'response'];

    protected $attributes = [
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'status' => DevelopmentRequestStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Landing, $this> */
    public function landing(): BelongsTo
    {
        return $this->belongsTo(Landing::class);
    }
}
