<?php

namespace App\Actions;

use App\Models\Image;
use App\Models\User;
use App\Support\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kép felvétele a médiatárba egy helyi fájlból (feltöltés vagy letöltött kép).
 * Ugyanezt hívja az MCP (webcímről) és a feltöltőoldal; a fájl tartalmát
 * ellenőrzi (valódi JPG/PNG/WebP, méretkorlát), nem a kiterjesztést.
 */
class StoreImage
{
    /** A legnagyobb elfogadott képoldal (px). */
    public const MAX_SIDE = 8000;

    /**
     * A legtöbb képpont (24 MP, pl. 6000×4000): a feldolgozás képpontonként kb. 5 bájt
     * memóriát kér, a tárhely PHP-memóriája véges. A mai telefonok fotói (12 MP) bőven beleférnek.
     */
    public const MAX_PIXELS = 24_000_000;

    /**
     * @param  array<string, string>  $alt
     */
    public function handle(string $path, string $title, array $alt, ?User $uploader, string $field = 'kep'): Image
    {
        $this->validateFile($path, $field);

        $alt = $this->cleanAlt($alt, $field);
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 120) {
            throw ValidationException::withMessages(['megnevezes' => 'A kép megnevezése kötelező, legfeljebb 120 karakter.']);
        }

        return DB::transaction(function () use ($path, $title, $alt, $uploader) {
            $image = new Image(['title' => $title, 'alt' => $alt]);
            $image->uploaded_by = $uploader?->getKey();
            $image->save();

            $image->addMedia($path)->preservingOriginal()->toMediaCollection(Image::COLLECTION);

            return $image->refresh();
        });
    }

    /**
     * Alt szöveg nyelvenként: csak ismert nyelv, legfeljebb 200 karakter, HTML nélkül.
     *
     * @param  array<mixed>  $alt
     * @return array<string, string>
     */
    public function cleanAlt(array $alt, string $field = 'alt'): array
    {
        $clean = [];
        foreach ($alt as $locale => $text) {
            if (! is_string($locale) || ! Site::isLocale($locale)) {
                throw ValidationException::withMessages(["{$field}.{$locale}" => 'Ismeretlen nyelv a képleírásban. Lehetséges: '.implode(', ', Site::locales()).'.']);
            }
            if (! is_string($text) && $text !== null) {
                throw ValidationException::withMessages(["{$field}.{$locale}" => 'A képleírás szöveg legyen.']);
            }
            $text = trim((string) $text);
            if ($text === '') {
                continue;
            }
            if (mb_strlen($text) > 200 || $text !== strip_tags($text)) {
                throw ValidationException::withMessages(["{$field}.{$locale}" => 'A képleírás legfeljebb 200 karakter, HTML nélkül.']);
            }
            $clean[$locale] = $text;
        }

        return $clean;
    }

    private function validateFile(string $path, string $field): void
    {
        if (! is_file($path) || filesize($path) === 0) {
            throw ValidationException::withMessages([$field => 'A képfájl üres vagy nem olvasható.']);
        }
        if (filesize($path) > Image::MAX_UPLOAD_KB * 1024) {
            throw ValidationException::withMessages([$field => 'A kép túl nagy: legfeljebb '.(Image::MAX_UPLOAD_KB / 1024).' MB lehet.']);
        }

        $info = @getimagesize($path);
        if ($info === false || ! in_array($info['mime'] ?? null, Image::MIME_TYPES, true)) {
            throw ValidationException::withMessages([$field => 'Ez nem JPG, PNG vagy WebP kép.']);
        }
        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages([$field => 'A kép túl nagy felbontású (legfeljebb 24 megapixel, pl. 6000×4000 px). Kicsinyítsd le, és töltsd fel újra.']);
        }
        if ($info[0] < 200 || $info[1] < 150) {
            throw ValidationException::withMessages([$field => 'A kép túl kicsi (legalább 200×150 px kell).']);
        }
    }
}
