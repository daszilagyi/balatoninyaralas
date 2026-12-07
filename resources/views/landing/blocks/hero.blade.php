<section id="{{ $anchor }}" class="bg-(--surface)">
    <div class="mx-auto max-w-3xl px-4 py-12 text-center sm:py-20">
        @if (filled($text['eyebrow'] ?? null))
            <p class="text-sm font-semibold uppercase tracking-wide text-(--muted)">{{ $text['eyebrow'] }}</p>
        @endif
        <h1 class="mt-2 text-3xl font-bold leading-tight tracking-tight text-balance sm:text-5xl">{{ $text['title'] }}</h1>
        @if (filled($text['subtitle'] ?? null))
            <p class="mx-auto mt-4 max-w-2xl text-lg leading-relaxed text-(--muted)">{!! nl2br(e($text['subtitle'])) !!}</p>
        @endif
        <div class="mt-8">
            <x-landing.button :target="$data['button_target'] ?? null" :label="$text['button_label'] ?? null" />
        </div>
    </div>
</section>
