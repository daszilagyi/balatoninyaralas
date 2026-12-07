<x-mail.layout>
    <h1 style="margin:0 0 4px;font-size:20px;line-height:1.3;">Új lead: {{ $landingTitle }}</h1>
    <p style="margin:0 0 16px;color:#475569;">{{ $receivedAt }} · {{ $language }}</p>

    @if ($callback)
        <p style="margin:0 0 16px;padding:10px 12px;background:#fef3c7;border-radius:6px;font-weight:bold;">Visszahívást kér telefonon.</p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;">
        @foreach ($summary as $label => $value)
            <tr>
                <td style="padding:4px 12px 4px 0;color:#475569;white-space:nowrap;">{{ $label }}</td>
                <td style="padding:4px 0;font-weight:bold;">{{ $value }}</td>
            </tr>
        @endforeach
        <tr>
            <td style="padding:4px 12px 4px 0;color:#475569;white-space:nowrap;">Hírlevél</td>
            <td style="padding:4px 0;">{{ $marketing ? 'feliratkozott' : 'nem kért' }}</td>
        </tr>
        @if ($source)
            <tr>
                <td style="padding:4px 12px 4px 0;color:#475569;white-space:nowrap;">Forrás</td>
                <td style="padding:4px 0;">{{ $source }}{{ $campaign ? ' / '.$campaign : '' }}</td>
            </tr>
        @endif
    </table>

    @if ($answers !== [])
        <p style="margin:20px 0 8px;font-weight:bold;">Kvízválaszok</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;">
            @foreach ($answers as $question => $answer)
                <tr>
                    <td style="padding:6px 0 0;border-top:1px solid #e2e8f0;color:#475569;">{{ $question }}</td>
                </tr>
                <tr>
                    <td style="padding:0 0 6px;font-weight:bold;">{{ $answer }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <p style="margin:24px 0 0;">
        <a href="{{ $url }}" style="display:inline-block;padding:12px 20px;background:#0f766e;color:#ffffff;border-radius:6px;text-decoration:none;font-weight:bold;">Lead megnyitása az adminban</a>
    </p>

    <x-slot:footer>
        A név, az e-mail-cím és a telefonszám adatvédelmi okból csak az adminban látható.
    </x-slot:footer>
</x-mail.layout>
