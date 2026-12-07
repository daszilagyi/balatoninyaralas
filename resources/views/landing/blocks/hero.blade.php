@php($heroImage = $images->get($data['image'] ?? 0))
<section id="{{ $anchor }}" class="bg-(--surface)">
    <div @class([
        'mx-auto px-4 py-12 sm:py-20',
        'max-w-3xl text-center' => $heroImage === null,
        'grid max-w-6xl items-center gap-8 lg:grid-cols-2 lg:gap-12' => $heroImage !== null,
    ])>
        <div @class(['text-center lg:text-left' => $heroImage !== null])>
            @if (filled($text['eyebrow'] ?? null))
                <p class="text-sm font-semibold uppercase tracking-wide text-(--muted)">{{ $text['eyebrow'] }}</p>
            @endif
            <h1 class="mt-2 text-3xl font-bold leading-tight tracking-tight text-balance sm:text-5xl">{{ $text['title'] }}</h1>
            @if (filled($text['subtitle'] ?? null))
                <p @class(['mt-4 max-w-2xl text-lg leading-relaxed text-(--muted)', 'mx-auto' => $heroImage === null, 'mx-auto lg:mx-0' => $heroImage !== null])>{!! nl2br(e($text['subtitle'])) !!}</p>
            @endif
            <div class="mt-8">
                <x-landing.button :target="$data['button_target'] ?? null" :label="$text['button_label'] ?? null" />
            </div>
        </div>
        @if ($heroImage !== null)
            <x-landing.picture :image="$heroImage" :locale="$locale" eager
                sizes="(min-width: 1152px) 552px, (min-width: 1024px) 48vw, 100vw"
                class="aspect-[4/3] w-full rounded-xl object-cover shadow-sm" />
        @endif
    </div>
</section>
