<div class="name">{{ $item['name'] }}</div>
@if (filled($item['place'] ?? null))
    <div class="meta">{{ $item['place'] }}{{ ($item['distance'] ?? 0) > 0 ? ' · '.__(':km km a kempingtől', ['km' => $item['distance']]) : '' }}</div>
@endif
@if (filled($item['description'] ?? null))
    <div>{!! nl2br(e($item['description'])) !!}</div>
@endif
@if (filled($item['tip'] ?? null))
    <div class="meta">{{ __('Tipp') }}: {{ $item['tip'] }}</div>
@endif
