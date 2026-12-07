<?php

namespace App\Http\Controllers;

use App\Actions\StoreImage;
use App\Models\Image;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Egyszerű, bejelentkezés nélküli képfeltöltő oldal Claude-on keresztül kért,
 * aláírt és lejáró linkkel (kep_feltolto_link). A link egy felhasználóhoz kötött:
 * a képek az ő nevében kerülnek a médiatárba. Telefonról is működik.
 */
class ImageUploadController extends Controller
{
    public const LINK_HOURS = 24;

    public const MAX_FILES = 10;

    public static function signedUrl(User $user): string
    {
        return URL::temporarySignedRoute('images.upload', now()->addHours(self::LINK_HOURS), ['user' => $user->getKey()]);
    }

    public function show(Request $request, User $user): View
    {
        $this->authorizeUser($user);

        return view('media.upload', ['action' => $request->fullUrl(), 'uploaded' => [], 'failed' => []]);
    }

    public function store(Request $request, User $user, StoreImage $store): View
    {
        $this->authorizeUser($user);

        $files = array_values(array_filter(
            is_array($request->file('kepek')) ? $request->file('kepek') : [],
            fn ($file) => $file instanceof UploadedFile,
        ));

        $uploaded = [];
        $failed = [];
        if ($files === []) {
            $failed[] = ['nev' => '', 'hiba' => 'Nem választottál ki képet (vagy túl nagy volt a feltöltéshez).'];
        }

        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            $name = mb_substr($file->getClientOriginalName(), 0, 100);
            if (! $file->isValid()) {
                $failed[] = ['nev' => $name, 'hiba' => 'Nem sikerült feltölteni (valószínűleg túl nagy; legfeljebb '.(Image::MAX_UPLOAD_KB / 1024).' MB).'];

                continue;
            }

            try {
                $title = trim((string) pathinfo($name, PATHINFO_FILENAME)) ?: 'Feltöltött kép';
                $image = $store->handle($file->getRealPath(), mb_substr($title, 0, 120), [], $user);
                $uploaded[] = ['nev' => $name, 'thumb' => $image->thumbUrl()];
            } catch (ValidationException $exception) {
                $failed[] = ['nev' => $name, 'hiba' => collect($exception->errors())->flatten()->first()];
            }
        }

        if (count($files) > self::MAX_FILES) {
            $failed[] = ['nev' => '', 'hiba' => 'Egyszerre legfeljebb '.self::MAX_FILES.' képet tölthetsz fel; a többit küldd újra.'];
        }

        return view('media.upload', ['action' => $request->fullUrl(), 'uploaded' => $uploaded, 'failed' => $failed]);
    }

    private function authorizeUser(User $user): void
    {
        abort_unless($user->canAccessPanel(Filament::getPanel('admin')), 403);
    }
}
