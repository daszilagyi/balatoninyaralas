<section id="{{ $anchor }}" class="bg-(--surface)">
    <div class="mx-auto max-w-2xl px-4 py-12 text-center sm:py-16">
        <h2 class="text-2xl font-bold leading-snug tracking-tight text-balance sm:text-3xl">{{ $text['title'] }}</h2>
        @if (filled($text['body'] ?? null))
            <p class="mt-3 text-(--muted)">{!! nl2br(e($text['body'])) !!}</p>
        @endif
        <div class="mt-6">
            <x-landing.button :target="$data['button_target'] ?? null" :label="$text['button_label'] ?? null" />
        </div>
    </div>
</section>
