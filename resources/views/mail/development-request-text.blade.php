Fejlesztési kérés: {{ $title }}

{{ $description }}

@if ($requestedBy)
Kérte: {{ $requestedBy }} (Claude-on keresztül)
@endif
@if ($landingTitle)
Landing: {{ $landingTitle }}
@endif

Megnyitás az adminban: {{ $url }}
