<section id="{{ $anchor }}">
    <div class="mx-auto max-w-2xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        <div class="content mt-4">
            <p>{!! \App\Landing\RichText::render($text['body'] ?? null) !!}</p>
        </div>
    </div>
</section>
