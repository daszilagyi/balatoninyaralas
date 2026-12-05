<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property string $locale
 * @property string $path
 * @property bool $is_current
 */
class UrlSlug extends Model
{
    protected $fillable = ['locale', 'path', 'is_current'];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
        ];
    }

    public function sluggable(): MorphTo
    {
        return $this->morphTo();
    }
}
