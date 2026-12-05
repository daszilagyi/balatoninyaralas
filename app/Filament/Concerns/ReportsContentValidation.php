<?php

namespace App\Filament\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Az Actionök hibakulcsai (pl. "slug.en") az űrlap állapotútjára ("data.slug.en")
 * képezve, hogy a hiba a megfelelő mezőnél jelenjen meg.
 */
trait ReportsContentValidation
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function withFormErrors(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $statePath = $this->form->getStatePath();

            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $key) => ["{$statePath}.{$key}" => $messages])
                ->all());
        }
    }
}
