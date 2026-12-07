{{-- Egyszerű, inline stílusú levélkeret (a levelezőprogramok nem töltenek külső CSS-t). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject ?? '' }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;">
                    <tr>
                        <td style="padding:28px 24px;font-size:16px;line-height:1.55;">
                            {{ $slot }}
                        </td>
                    </tr>
                </table>
                @isset($footer)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                        <tr>
                            <td style="padding:16px 24px;font-size:12px;line-height:1.5;color:#64748b;">
                                {{ $footer }}
                            </td>
                        </tr>
                    </table>
                @endisset
            </td>
        </tr>
    </table>
</body>
</html>
