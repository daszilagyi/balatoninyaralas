<x-mail.layout>
    <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;">Fejlesztési kérés: {{ $title }}</h1>

    <p style="margin:0 0 16px;">{!! nl2br(e($description)) !!}</p>

    <p style="margin:0 0 8px;color:#475569;font-size:14px;">
        @if ($requestedBy)
            Kérte: {{ $requestedBy }} (Claude-on keresztül)<br>
        @endif
        @if ($landingTitle)
            Landing: {{ $landingTitle }}
        @endif
    </p>

    <p style="margin:24px 0 0;"><a href="{{ $url }}" style="color:#0d5b8a;font-weight:bold;">Megnyitás az adminban</a></p>
</x-mail.layout>
