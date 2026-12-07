<x-mail.layout>
    <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;">{{ $title }}</h1>

    @if (filled($name))
        <p style="margin:0 0 12px;">{{ __('Kedves :name!', ['name' => $name]) }}</p>
    @endif

    <p style="margin:0 0 16px;">{!! nl2br(e($body)) !!}</p>

    @if (filled($resultSummary ?? null))
        <p style="margin:24px 0 8px;font-weight:bold;">{{ $resultSummary }}</p>
    @endif

    @if (($plan ?? []) !== [])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;">
            @foreach ($plan as $line)
                <tr>
                    <td style="padding:8px 0;border-top:1px solid #e2e8f0;">{{ $line }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($answers !== [])
        <p style="margin:24px 0 8px;font-weight:bold;">{{ __('Amit megadtál:') }}</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;">
            @foreach ($answers as $question => $answer)
                <tr>
                    <td style="padding:6px 0;border-top:1px solid #e2e8f0;color:#475569;">{{ $question }}</td>
                </tr>
                <tr>
                    <td style="padding:0 0 6px;font-weight:bold;">{{ $answer }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <p style="margin:24px 0 0;">{{ __('Üdvözlettel:') }}<br>{{ $brand['name'] ?? config('app.name') }}</p>

    <x-slot:footer>
        {{ __('Ezt a levelet azért kaptad, mert kitöltötted az űrlapunkat.') }}
        @if (filled($brand['controller'] ?? null))
            {{ __('Adatkezelő: :controller.', ['controller' => $brand['controller']]) }}
        @endif
        @if (filled($brand['privacy_url'] ?? null))
            <a href="{{ $brand['privacy_url'] }}" style="color:#64748b;">{{ __('Adatkezelési tájékoztató') }}</a>
        @endif
        @if ($unsubscribeUrl)
            <br><a href="{{ $unsubscribeUrl }}" style="color:#64748b;">{{ __('Leiratkozás az ajánlatokról') }}</a>
        @endif
    </x-slot:footer>
</x-mail.layout>
