{{-- A vendég programterve (PDF, dompdf): csak egyszerű, táblázatos CSS használható. --}}
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Balatoni programterv') }}</title>
    <style>
        @page { margin: 18mm 16mm 20mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.45; color: #12303a; margin: 0; }
        h1 { font-size: 20pt; line-height: 1.2; margin: 0 0 6pt; color: #0b5563; }
        h2 { font-size: 13pt; margin: 18pt 0 6pt; color: #0b5563; }
        p { margin: 0 0 6pt; }
        .brand { font-size: 10pt; font-weight: bold; color: #0b5563; border-bottom: 2pt solid #f2b134; padding-bottom: 6pt; margin-bottom: 14pt; }
        .day { page-break-inside: avoid; margin-bottom: 10pt; }
        .day-title { background: #0b5563; color: #ffffff; font-weight: bold; padding: 4pt 8pt; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 6pt 8pt; border-bottom: 0.5pt solid #cfdde0; }
        td.slot { width: 62pt; color: #4b6a72; font-size: 9pt; }
        .name { font-weight: bold; }
        .meta { color: #4b6a72; font-size: 9pt; }
        .box { page-break-inside: avoid; background: #eef6f7; border-left: 3pt solid #f2b134; padding: 10pt 12pt; margin-top: 16pt; }
        .box h2 { margin-top: 0; }
        .button { display: inline-block; background: #0b5563; color: #ffffff; text-decoration: none; font-weight: bold; padding: 6pt 12pt; margin-top: 4pt; }
        .footer { margin-top: 18pt; font-size: 8pt; color: #4b6a72; }
    </style>
</head>
<body>
    <div class="brand">{{ $brand['name'] ?? config('app.name') }}</div>

    <h1>{{ filled($name) ? __(':name, összeállítottuk a programodat', ['name' => $name]) : __('Összeállítottuk a programodat') }}</h1>
    <p>{{ __('A válaszaid alapján így nézhet ki a balatoni nyaralásod, napról napra. A programok szabadon cserélhetők.') }}</p>

    @foreach ($days as $day)
        <div class="day">
            @if (filled($day['title']))
                <div class="day-title">{{ $day['title'] }}</div>
            @endif
            <table>
                @foreach ($day['items'] as $item)
                    <tr>
                        <td class="slot">{{ filled($item['slot']) ? Str::ucfirst($item['slot']) : '' }}</td>
                        <td>@include('pdf.plan-item')</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach

    @if ($rainy !== [])
        <h2>{{ __('Ha esik az eső') }}</h2>
        <table>
            @foreach ($rainy as $item)
                <tr><td>@include('pdf.plan-item')</td></tr>
            @endforeach
        </table>
    @endif

    @if ($accommodation !== null || filled($resultSummary))
        <div class="box">
            <h2>{{ __('A hozzátok illő szállás') }}</h2>
            @if ($accommodation !== null)
                <p class="name">{{ $accommodation['name'] }}</p>
                @foreach (['summary', 'location', 'equipment'] as $field)
                    @if (filled($accommodation[$field]))
                        <p>{!! nl2br(e($accommodation[$field])) !!}</p>
                    @endif
                @endforeach
            @else
                <p>{{ $resultSummary }}</p>
            @endif
            @if (filled($bookingUrl = $accommodation['booking_url'] ?? $brand['booking_url'] ?? null))
                <a class="button" href="{{ $bookingUrl }}">{{ __('Szabad helyek és árak') }}</a>
            @endif
        </div>
    @endif

    <div class="footer">
        {{ __('A nyitvatartás és a menetrend változhat, indulás előtt érdemes ellenőrizni.') }}
        @if (filled($brand['contact_email'] ?? null))
            <br>{{ __('Kérdésed van? Írj nekünk:') }} {{ $brand['contact_email'] }}
        @endif
        @if (filled($brand['controller'] ?? null))
            <br>{{ __('Adatkezelő: :controller.', ['controller' => rtrim($brand['controller'], '.')]) }}
        @endif
        @if (filled($brand['privacy_url'] ?? null))
            {{ __('Adatkezelési tájékoztató') }}: {{ $brand['privacy_url'] }}
        @endif
    </div>
</body>
</html>
