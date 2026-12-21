@props(['brand' => null])
{{-- Branded layout (Sprint 8): the workspace's name and logo, never another workspace's. --}}
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')" :brand="$brand">
{{ $brand['name'] ?? config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@if (isset($brand['name']) && $brand['name'] !== config('app.name'))
{{ $brand['name'] }} · Sent with {{ config('app.name') }}
@else
© {{ date('Y') }} {{ config('app.name') }}
@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
