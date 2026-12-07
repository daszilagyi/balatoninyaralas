@props(['image', 'locale', 'sizes' => '100vw', 'eager' => false])
{{-- Kép a médiatárból: WebP srcset, mindig width/height (CLS), lusta betöltés – kivéve a nyitóképet. --}}
@php($sources = $image?->sources())
@if ($sources !== null)
    <img src="{{ $sources['src'] }}"
         srcset="{{ $sources['srcset'] }}"
         sizes="{{ $sizes }}"
         width="{{ $sources['width'] }}"
         height="{{ $sources['height'] }}"
         alt="{{ $image->altText($locale) ?? '' }}"
         @if ($eager) fetchpriority="high" @else loading="lazy" @endif
         decoding="async"
         {{ $attributes }}>
@endif
