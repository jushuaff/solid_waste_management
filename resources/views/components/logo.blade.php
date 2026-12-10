@props(['size' => 32])
{{-- LINIS mark: a leaf (ecology / segregation) with an inspection check. Single colour, uses currentColor. --}}
<svg {{ $attributes->merge(['class' => 'linis-logo']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="LINIS">
    <path d="M5.5 26.5C5.5 14.5 12.5 6 27 5c-.6 14.5-8.6 21.5-21.5 21.5Z"/>
    <path d="M5.5 26.5 3 29"/>
    <path d="M11 17.2l3.6 3.6 6.6-7.4"/>
</svg>
