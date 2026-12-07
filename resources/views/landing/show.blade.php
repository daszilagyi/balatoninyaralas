<x-layouts::landing
    :locale="$locale"
    :title="$title"
    :meta-description="$metaDescription"
    :canonical="$canonical"
    :alternates="$alternates"
    :switcher="$switcher"
    :noindex="$noindex"
    :theme-css="$themeCss"
    :brand="$brand"
    :preview="$preview ?? false"
    :interactive="$interactive ?? false"
>
    @foreach ($blocks as $block)
        @include($block['view'], [
            'anchor' => $block['anchor'],
            'text' => $block['text'],
            'data' => $block['data'],
            'locale' => $locale,
            'brand' => $brand,
            'submit' => $submit,
            'images' => $images,
        ])
    @endforeach
</x-layouts::landing>
