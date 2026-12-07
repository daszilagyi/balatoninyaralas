{{ $title }}

@if (filled($name))
{{ __('Kedves :name!', ['name' => $name]) }}

@endif
{{ $body }}
@if (filled($resultSummary ?? null))

{{ $resultSummary }}
@endif
@foreach ($plan ?? [] as $line)
- {{ $line }}
@endforeach
@if ($answers !== [])

{{ __('Amit megadtál:') }}
@foreach ($answers as $question => $answer)
- {{ $question }}: {{ $answer }}
@endforeach
@endif

{{ __('Üdvözlettel:') }}
{{ $brand['name'] ?? config('app.name') }}

--
{{ __('Ezt a levelet azért kaptad, mert kitöltötted az űrlapunkat.') }}
@if (filled($brand['controller'] ?? null))
{{ __('Adatkezelő: :controller.', ['controller' => $brand['controller']]) }}
@endif
@if (filled($brand['privacy_url'] ?? null))
{{ __('Adatkezelési tájékoztató') }}: {{ $brand['privacy_url'] }}
@endif
@if ($unsubscribeUrl)
{{ __('Leiratkozás az ajánlatokról') }}: {{ $unsubscribeUrl }}
@endif
