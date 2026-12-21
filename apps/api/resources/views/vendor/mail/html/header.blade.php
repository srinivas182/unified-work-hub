@props(['url', 'brand' => null])
<tr>
<td class="header" @if (isset($brand['color'])) style="border-top: 4px solid {{ $brand['color'] }};" @endif>
@if (! empty($brand['logo_url']))
<img src="{{ $brand['logo_url'] }}" alt="{{ $brand['name'] }}" style="max-height: 48px; max-width: 200px; display: block; margin: 0 auto 8px;">
@endif
<span style="display: inline-block;">{!! $slot !!}</span>
</td>
</tr>
