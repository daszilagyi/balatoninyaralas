<x-layouts::site
    :locale="$locale"
    :title="$title"
    :meta-description="$metaDescription"
    :canonical="$canonical"
    :alternates="$alternates"
    :switcher="$switcher"
>
    <article>
        <h1 class="text-3xl font-bold leading-tight tracking-tight text-slate-900 sm:text-4xl">{{ $title }}</h1>
        <div class="content mt-6">
            {!! $body !!}
        </div>
    </article>
</x-layouts::site>
