@props(['label', 'tone' => 'neutral'])

<span {{ $attributes->class(['editorial-status']) }} data-tone="{{ $tone }}">{{ $label }}</span>
