@props(['brand' => null])
{{ $brand['name'] ?? config('app.name') }}

{!! $slot !!}
@isset($subcopy)

{!! $subcopy !!}
@endisset

{{ isset($brand['name']) && $brand['name'] !== config('app.name') ? $brand['name'].' · Sent with '.config('app.name') : config('app.name') }}
