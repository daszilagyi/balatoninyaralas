<section id="{{ $anchor }}">
    <div class="mx-auto max-w-5xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-center text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        <ul class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
            @foreach ($data['images'] ?? [] as $item)
                @php($image = $images->get($item['image'] ?? 0))
                @if ($image !== null)
                    <li class="overflow-hidden rounded-lg bg-(--surface)">
                        <x-landing.picture :image="$image" :locale="$locale"
                            sizes="(min-width: 1024px) 330px, (min-width: 640px) 33vw, 50vw"
                            class="aspect-[4/3] size-full object-cover" />
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
</section>
