<?php

namespace App\Actions;

use App\Mail\DevelopmentRequestCreated;
use App\Models\DevelopmentRequest;
use App\Models\Landing;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

/**
 * Fejlesztési kérés rögzítése és e-mail a fejlesztőnek (sorban).
 */
class StoreDevelopmentRequest
{
    public const MAX_TITLE = 150;

    public const MAX_DESCRIPTION = 5000;

    /**
     * @param  array{title: mixed, description: mixed}  $input
     */
    public function handle(array $input, ?User $user, ?Landing $landing): DevelopmentRequest
    {
        $valid = Validator::make($input, [
            'title' => ['required', 'string', 'max:'.self::MAX_TITLE],
            'description' => ['required', 'string', 'max:'.self::MAX_DESCRIPTION],
        ], [
            'required' => 'Ezt meg kell adni.',
            'string' => 'Szöveget adj meg.',
            'title.max' => 'A cím legfeljebb '.self::MAX_TITLE.' karakter lehet.',
            'description.max' => 'A leírás legfeljebb '.self::MAX_DESCRIPTION.' karakter lehet.',
        ])->validate();

        $request = new DevelopmentRequest([
            'title' => trim($valid['title']),
            'description' => trim($valid['description']),
        ]);
        $request->user()->associate($user);
        $request->landing()->associate($landing);
        $request->save();

        $recipients = config('site.developer_emails') ?: config('site.admin_emails');
        if ($recipients === []) {
            Log::warning('Új fejlesztési kérés, de nincs értesítendő címzett.', ['id' => $request->getKey()]);
        } else {
            Mail::to($recipients)->locale('hu')->queue(new DevelopmentRequestCreated($request));
        }

        return $request;
    }
}
