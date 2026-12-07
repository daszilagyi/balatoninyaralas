<section id="{{ $anchor }}">
    <div class="mx-auto max-w-2xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        <div class="mt-6 divide-y divide-(--line) border-y border-(--line)">
            @foreach ($text['items'] ?? [] as $item)
                <details class="group">
                    <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-4 py-3 font-semibold">
                        <span>{{ $item['question'] }}</span>
                        <span class="shrink-0 transition group-open:rotate-45 motion-reduce:transition-none" aria-hidden="true">+</span>
                    </summary>
                    <div class="content pb-4 text-(--muted)">
                        <p>{!! \App\Landing\RichText::render($item['answer']) !!}</p>
                    </div>
                </details>
            @endforeach
        </div>
    </div>
</section>
