<section id="{{ $anchor }}">
    <div class="mx-auto max-w-2xl px-4 py-10 sm:py-14">
        <div class="rounded-2xl border-2 border-(--accent) bg-(--surface) p-6 shadow-sm sm:p-8">
            @if (filled($text['badge'] ?? null))
                <p class="inline-block rounded-full bg-(--accent) px-3 py-1 text-sm font-semibold text-(--on-accent)">{{ $text['badge'] }}</p>
            @endif
            <h2 class="mt-3 text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
            @if (filled($text['body'] ?? null))
                <div class="content mt-3">
                    <p>{!! \App\Landing\RichText::render($text['body']) !!}</p>
                </div>
            @endif
            @if (filled($text['items'] ?? null))
                <ul class="mt-4 space-y-2" role="list">
                    @foreach ($text['items'] as $item)
                        <li class="flex gap-2">
                            <span class="mt-0.5 shrink-0 text-(--accent)">{!! \App\Landing\Icons::svg('check', 'size-5') !!}</span>
                            <span>{{ $item['text'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if (filled($text['validity'] ?? null))
                <p class="mt-4 text-sm text-(--muted)">{{ $text['validity'] }}</p>
            @endif
            <div class="mt-6">
                <x-landing.button :target="$data['button_target'] ?? null" :label="$text['button_label'] ?? null" />
            </div>
        </div>
    </div>
</section>
