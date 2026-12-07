@props(['target', 'label', 'variant' => 'primary'])
{{-- A cél a mentéskor ellenőrzött: "#blokktípus" vagy engedélylistás https-cím. --}}
@if (filled($target) && filled($label))
    <a href="{{ $target }}"
       @class([
           'inline-flex min-h-12 items-center justify-center rounded-lg px-6 py-3 text-base font-semibold no-underline shadow-sm transition focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-(--accent) motion-reduce:transition-none',
           'bg-(--accent) text-(--on-accent) hover:brightness-110' => $variant === 'primary',
           'border-2 border-(--accent) bg-(--bg) text-(--fg) hover:bg-(--surface)' => $variant === 'secondary',
       ])
       @if (str_starts_with($target, 'https://')) rel="noopener" @endif
    >{{ $label }}</a>
@endif
