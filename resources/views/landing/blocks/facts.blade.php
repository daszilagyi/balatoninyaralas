<section id="{{ $anchor }}" class="bg-(--surface)">
    <div class="mx-auto max-w-5xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-center text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        <dl class="mt-6 grid grid-cols-2 gap-6 text-center sm:grid-cols-3">
            @foreach ($text['items'] ?? [] as $item)
                <div class="flex flex-col-reverse">
                    <dt class="mt-1 text-(--muted)">{{ $item['label'] }}</dt>
                    <dd class="text-3xl font-bold text-(--accent) sm:text-4xl">{{ $item['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>
