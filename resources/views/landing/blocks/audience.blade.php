<section id="{{ $anchor }}">
    <div class="mx-auto max-w-4xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-center text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        <div @class(['mt-8 grid gap-4', 'sm:grid-cols-2' => filled($text['no_items'] ?? null)])>
            <div class="rounded-xl border border-(--line) bg-(--surface) p-5">
                <h3 class="text-lg font-semibold">{{ $text['yes_title'] }}</h3>
                <ul class="mt-3 space-y-2" role="list">
                    @foreach ($text['yes_items'] ?? [] as $item)
                        <li class="flex gap-2">
                            <span class="mt-0.5 shrink-0 text-(--accent)">{!! \App\Landing\Icons::svg('check', 'size-5') !!}</span>
                            <span>{{ $item['text'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            @if (filled($text['no_items'] ?? null))
                <div class="rounded-xl border border-(--line) p-5">
                    <h3 class="text-lg font-semibold">{{ $text['no_title'] }}</h3>
                    <ul class="mt-3 space-y-2" role="list">
                        @foreach ($text['no_items'] as $item)
                            <li class="flex gap-2">
                                <span class="mt-0.5 shrink-0 text-(--muted)" aria-hidden="true">–</span>
                                <span>{{ $item['text'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</section>
