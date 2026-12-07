<?php

namespace App\Filament\Resources\Images\Pages;

use App\Filament\Resources\Images\ImageResource;
use App\Models\Image;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateImage extends CreateRecord
{
    protected static string $resource = ImageResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $image = new Image(['title' => $data['title'], 'alt' => array_filter($data['alt'] ?? [])]);
        $image->uploaded_by = auth()->id();
        $image->save();

        return $image;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
