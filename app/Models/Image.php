<?php

namespace App\Models;

use App\Actions\BuildStaticPages;
use App\Landing\LandingSchema;
use Database\Factories\ImageFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Egy kép a médiatárban. A fájlból feltöltéskor WebP-méretváltozatok készülnek
 * (480, 960, 1600 px széles, sosem nagyítva); a landing ezekből `srcset`-et ad.
 * Az alt szöveg nyelvenként: a landing csak akkor teljes egy nyelven, ha minden
 * képének van alt szövege azon a nyelven.
 *
 * @property int $id
 * @property string $title
 * @property array<string, string> $alt
 * @property ?int $width
 * @property ?int $height
 * @property ?int $uploaded_by
 */
class Image extends Model implements HasMedia
{
    /** @use HasFactory<ImageFactory> */
    use HasFactory, InteractsWithMedia;

    public const COLLECTION = 'file';

    /** @var list<int> A méretváltozatok szélességei (px). */
    public const WIDTHS = [480, 960, 1600];

    public const MAX_UPLOAD_KB = 10240;

    /** @var list<string> */
    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    protected $fillable = ['title', 'alt'];

    protected function casts(): array
    {
        return [
            'alt' => 'array',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Az alt szöveg az élő oldal része: módosításkor az érintett landingek újragenerálódnak.
        static::updated(function (Image $image) {
            if ($image->wasChanged('alt')) {
                $image->rebuildPages();
            }
        });
    }

    /** Az élő landingek statikus oldalainak újragenerálása, amelyeken a kép szerepel. */
    public function rebuildPages(): void
    {
        $build = app(BuildStaticPages::class);
        $this->landings()
            ->filter(fn (Landing $landing) => in_array($this->id, LandingSchema::imageIds($landing->blocks ?? []), true))
            ->each(fn (Landing $landing) => $build->content($landing));
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(self::MIME_TYPES);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 240, 160)
            ->format('webp')
            ->nonQueued();

        foreach (self::WIDTHS as $width) {
            $this->addMediaConversion("w{$width}")
                ->fit(Fit::Max, $width, 10 * $width)
                ->format('webp')
                ->quality(80)
                ->nonQueued();
        }
    }

    public function file(): ?Media
    {
        return $this->getFirstMedia(self::COLLECTION);
    }

    public function altText(string $locale): ?string
    {
        $alt = $this->alt[$locale] ?? null;

        return is_string($alt) && trim($alt) !== '' ? $alt : null;
    }

    public function thumbUrl(): ?string
    {
        return $this->file()?->getUrl('thumb');
    }

    /**
     * A megjelenítéshez szükséges adatok: src, srcset, méret (a CLS elkerülésére).
     *
     * @return array{src: string, srcset: string, width: int, height: int}|null
     */
    public function sources(): ?array
    {
        $media = $this->file();
        if ($media === null || ! $this->width || ! $this->height) {
            return null;
        }

        $candidates = [];
        foreach (self::WIDTHS as $width) {
            if (! $media->hasGeneratedConversion("w{$width}")) {
                continue;
            }
            // Kisebb eredetinél a változat nem nagyobb az eredetinél.
            $candidates[min($width, $this->width)] ??= $media->getUrl("w{$width}");
        }
        if ($candidates === []) {
            return null;
        }

        $srcset = collect($candidates)->map(fn (string $url, int $width) => "{$url} {$width}w")->implode(', ');
        $src = $candidates[min(960, $this->width)] ?? end($candidates);

        return ['src' => $src, 'srcset' => $srcset, 'width' => $this->width, 'height' => $this->height];
    }

    /** A feltöltött fájl valódi mérete (a medialibrary eseményéből hívva). */
    public function syncDimensions(): void
    {
        $path = $this->file()?->getPath();
        $size = is_string($path) && is_file($path) ? @getimagesize($path) : false;

        $this->forceFill([
            'width' => $size ? $size[0] : null,
            'height' => $size ? $size[1] : null,
        ])->saveQuietly();
    }

    /**
     * A landingek, amelyek használják a képet (élő változat vagy munkapéldány).
     *
     * @return Collection<int, Landing>
     */
    public function landings(): Collection
    {
        return Landing::query()->get()->filter(fn (Landing $landing) => in_array($this->id, [
            ...LandingSchema::imageIds($landing->blocks ?? []),
            ...LandingSchema::imageIds($landing->workingCopy()['blocks'] ?? []),
        ], true))->values();
    }

    /**
     * Képek azonosító szerint, egy lekérdezéssel (a fájladatokkal együtt).
     *
     * @param  list<int>  $ids
     * @return Collection<int, self>
     */
    public static function lookup(array $ids): Collection
    {
        return $ids === [] ? new Collection : static::query()->with('media')->whereKey(array_unique($ids))->get()->keyBy('id');
    }
}
