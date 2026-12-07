Új lead: {{ $landingTitle }}
{{ $receivedAt }} · {{ $language }}
@if ($callback)

VISSZAHÍVÁST KÉR TELEFONON.
@endif

@foreach ($summary as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
Hírlevél: {{ $marketing ? 'feliratkozott' : 'nem kért' }}
@if ($source)
Forrás: {{ $source }}{{ $campaign ? ' / '.$campaign : '' }}
@endif
@if ($answers !== [])

Kvízválaszok:
@foreach ($answers as $question => $answer)
- {{ $question }}: {{ $answer }}
@endforeach
@endif

Lead megnyitása az adminban: {{ $url }}

--
A név, az e-mail-cím és a telefonszám adatvédelmi okból csak az adminban látható.
