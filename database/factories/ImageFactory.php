<?php

namespace Database\Factories;

use App\Models\Image;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\UploadedFile;

/**
 * @extends Factory<Image>
 */
class ImageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'alt' => ['hu' => 'Mobilház a fák között', 'en' => 'Mobile home among the trees'],
        ];
    }

    /** Csak magyar alt szöveggel. */
    public function hungarianOnly(): static
    {
        return $this->state(['alt' => ['hu' => 'Mobilház a fák között']]);
    }

    /** Valódi képfájllal (a méretváltozatok is elkészülnek). */
    public function withFile(int $width = 2000, int $height = 1500): static
    {
        return $this->afterCreating(function (Image $image) use ($width, $height) {
            $image->addMedia(UploadedFile::fake()->image('kep.jpg', $width, $height))
                ->toMediaCollection(Image::COLLECTION);
        });
    }
}
