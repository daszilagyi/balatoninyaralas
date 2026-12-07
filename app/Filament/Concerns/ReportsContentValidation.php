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
                ->mapWithKeys(fn (array $messages, string $key) => ["{$statePath}.{$this->formErrorPath($key)}" => $messages])
                ->all());
        }
    }

    /**
     * A hibakulcs útja az űrlapon belül (ha a tárolt alak eltér az űrlapétól, felülírható).
     */
    protected function formErrorPath(string $key): string
    {
        return $key;
    }
}
