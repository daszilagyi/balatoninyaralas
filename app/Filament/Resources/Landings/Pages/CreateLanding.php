<?php

namespace App\Filament\Resources\Landings\Pages;

use App\Actions\SaveDraft;
use App\Filament\Concerns\ReportsContentValidation;
use App\Filament\Resources\Landings\LandingFormState;
use App\Filament\Resources\Landings\LandingResource;
use App\Models\Landing;
use App\Support\Actor;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLanding extends CreateRecord
{
    use ReportsContentValidation;

    protected static string $resource = LandingResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->withFormErrors(fn () => app(SaveDraft::class)->handle(new Landing, LandingFormState::fromForm($data), Actor::user(auth()->user())));
    }

    protected function formErrorPath(string $key): string
    {
        return LandingFormState::errorPath($key, $this->data ?? []);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Piszkozat mentve';
    }

    protected function getRedirectUrl(): string
    {
        return LandingResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
