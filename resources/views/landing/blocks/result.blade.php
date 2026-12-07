{{--
    Eredmény a kitöltés után. A statikus oldalon üres és rejtett: a landing.js a szerver
    válaszából (ResultPayload) tölti ki, kizárólag szövegként (textContent), HTML-t nem fogad.
--}}
<section id="{{ $anchor }}" class="bg-(--surface)" data-result hidden tabindex="-1" aria-live="polite">
    <div class="mx-auto max-w-3xl px-4 py-10 sm:py-14">
        <p class="text-sm font-semibold uppercase tracking-wide text-(--accent)" data-r="eyebrow"></p>
        <h2 class="mt-1 text-2xl font-bold leading-snug tracking-tight text-balance sm:text-3xl" data-r="title"></h2>
        <p class="mt-3 whitespace-pre-line text-lg" data-r="body"></p>

        <h3 class="mt-8 text-xl font-bold" data-r="accommodations_title"></h3>
        <ul class="mt-4 grid gap-4 sm:grid-cols-2" role="list" data-r="list"></ul>

        <template data-r="item">
            <li class="flex flex-col overflow-hidden rounded-2xl border border-(--border) bg-(--bg) shadow-sm">
                <img class="aspect-3/2 w-full object-cover" loading="lazy" decoding="async" sizes="(min-width: 640px) 22rem, 100vw" data-r="image">
                <div class="flex flex-1 flex-col p-5">
                    <h4 class="text-lg font-bold" data-r="name"></h4>
                    <p class="mt-1 text-sm text-(--muted)" data-r="capacity"></p>
                    <p class="mt-2" data-r="summary"></p>
                    <p class="mt-3 whitespace-pre-line text-sm" data-r="price_info"></p>
                    <p class="mt-2 whitespace-pre-line text-sm font-semibold text-(--accent)" data-r="discounts"></p>
                    <div class="mt-auto pt-5">
                        <a class="inline-flex min-h-12 items-center justify-center rounded-lg bg-(--accent) px-6 py-3 text-base font-semibold text-(--on-accent) no-underline shadow-sm transition hover:brightness-110 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-(--accent) motion-reduce:transition-none"
                           rel="noopener" data-r="booking"></a>
                    </div>
                </div>
            </li>
        </template>
    </div>
</section>
