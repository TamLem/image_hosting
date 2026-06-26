@props(['bytes'])

@if ($bytes === null)
    —
@else
    {{ number_format(((int) $bytes) / 1024, 1) }} KB
@endif
