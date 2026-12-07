<?php

namespace App\Filament\Resources\Images\Pages;

use App\Filament\Resources\Images\ImageResource;
use App\Models\Image;
use App\Models\Landing;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * @property Image $record
 */
class EditImage extends EditRecord
{
    protected static string $resource = ImageResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['alt'] = array_filter($data['alt'] ?? []);

        return $data;
    }

    public function getSubheading(): ?string
    {
        $landings = $this->record->landings();

        return $landings->isEmpty()
            ? 'Még egyik landing sem használja.'
            : 'Használja: '.$landings->map(fn (Landing $landing) => $landing->adminTitle())->implode(', ');
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
