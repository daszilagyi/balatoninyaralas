<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Actions\SaveDraft;
use App\Filament\Concerns\ReportsContentValidation;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Support\Actor;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePage extends CreateRecord
{
    use ReportsContentValidation;

    protected static string $resource = PageResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->withFormErrors(fn () => app(SaveDraft::class)->handle(new Page, $data, Actor::user(auth()->user())));
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Piszkozat mentve';
    }

    protected function getRedirectUrl(): string
    {
        return PageResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
