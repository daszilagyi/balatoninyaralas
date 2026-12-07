@props(['result'])
{{-- Az eredmény szerveroldali megjelenítése (JavaScript nélküli beküldés után). --}}
<section class="mt-8">
    @if (filled($result['eyebrow'] ?? null))
        <p class="text-sm font-semibold uppercase tracking-wide">{{ $result['eyebrow'] }}</p>
    @endif
    <h2 class="mt-1 text-2xl font-bold">{{ $result['title'] }}</h2>
    @if (filled($result['body'] ?? null))
        <p class="mt-3 whitespace-pre-line">{{ $result['body'] }}</p>
    @endif

    @if ($result['accommodations'] !== [])
        @if (filled($result['accommodations_title'] ?? null))
            <h3 class="mt-6 text-xl font-bold">{{ $result['accommodations_title'] }}</h3>
        @endif
        <ul class="mt-4 space-y-4" role="list">
            @foreach ($result['accommodations'] as $item)
                <li class="rounded-xl border border-slate-200 p-4">
                    @if ($item['image'])
                        <img src="{{ $item['image']['src'] }}" srcset="{{ $item['image']['srcset'] }}" sizes="(min-width: 640px) 36rem, 100vw"
                             width="{{ $item['image']['width'] }}" height="{{ $item['image']['height'] }}" alt="{{ $item['image']['alt'] }}"
                             class="h-auto w-full rounded-lg" loading="lazy" decoding="async">
                    @endif
                    <h4 class="mt-3 text-lg font-bold">{{ $item['name'] }}</h4>
                    @if ($item['capacity'])
                        <p class="text-sm text-slate-600">{{ $item['capacity'] }}</p>
                    @endif
                    @if ($item['summary'])
                        <p class="mt-2">{{ $item['summary'] }}</p>
                    @endif
                    @if ($item['price_info'])
                        <p class="mt-2 whitespace-pre-line text-sm">{{ $item['price_info'] }}</p>
                    @endif
                    @if ($item['discounts'])
                        <p class="mt-2 whitespace-pre-line text-sm font-semibold">{{ $item['discounts'] }}</p>
                    @endif
                    @if ($item['booking_url'] && filled($result['booking_label']))
                        <p class="mt-4"><a href="{{ $item['booking_url'] }}" rel="noopener" class="inline-flex min-h-12 items-center rounded-lg bg-slate-900 px-6 py-3 font-semibold text-white no-underline">{{ $result['booking_label'] }}</a></p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
