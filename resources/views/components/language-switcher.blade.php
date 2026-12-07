@props(['items' => [], 'themed' => false])
{{-- themed: a landing arculati változóit használja (világos és sötét módban is olvasható). --}}
{{-- Mindig minden aktív nyelv; fordítás híján az adott nyelv főoldalára visz. --}}
<nav aria-label="{{ __('Nyelv') }}">
    <ul class="flex gap-1">
        @foreach ($items as $item)
            <li>
                <a href="{{ $item['url'] }}"
                   hreflang="{{ \App\Support\Site::hreflang($item['locale']) }}"
                   lang="{{ \App\Support\Site::hreflang($item['locale']) }}"
                   @if ($item['current']) aria-current="true" @endif
                   class="flex min-h-11 min-w-11 items-center justify-center rounded px-2 text-sm font-medium uppercase {{ match (true) {
                       $themed && $item['current'] => 'bg-(--accent) text-(--on-accent)',
                       $themed => 'text-(--fg) hover:bg-(--surface)',
                       $item['current'] => 'bg-sky-900 text-white',
                       default => 'text-sky-900 hover:bg-sky-50',
                   } }}">
                    <span class="sr-only">{{ $item['name'] }}</span>
                    <span aria-hidden="true">{{ $item['locale'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
