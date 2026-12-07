<section id="{{ $anchor }}">
    <div class="mx-auto max-w-5xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-center text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        @if (filled($text['intro'] ?? null))
            <p class="mx-auto mt-3 max-w-2xl text-center text-(--muted)">{!! nl2br(e($text['intro'])) !!}</p>
        @endif
        <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
            @foreach ($text['items'] ?? [] as $item)
                <li class="rounded-xl border border-(--line) bg-(--surface) p-5">
                    <span class="inline-flex size-11 items-center justify-center rounded-full bg-(--accent) text-(--on-accent)">
                        {!! \App\Landing\Icons::svg($item['icon'] ?? 'check') !!}
                    </span>
                    <h3 class="mt-3 text-lg font-semibold">{{ $item['title'] }}</h3>
                    @if (filled($item['body'] ?? null))
                        <p class="mt-1 text-(--muted)">{!! nl2br(e($item['body'])) !!}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
