@props(['slug', 'label'])

@php
    $icon = match ($slug) {
        'acao' => 'genre-action',
        'animacao' => 'genre-animation',
        'aventura' => 'genre-adventure',
        'comedia' => 'genre-comedy',
        'documentario' => 'genre-documentary',
        'drama' => 'genre-drama',
        'fantasia' => 'genre-fantasy',
        'ficcao' => 'genre-fiction',
        'ficcao-cientifica' => 'genre-sci-fi',
        'misterio' => 'genre-mystery',
        'policial' => 'genre-crime',
        'romance' => 'genre-romance',
        'suspense', 'thriller' => 'genre-suspense',
        'terror', 'horror' => 'genre-horror',
        default => null,
    };
@endphp

@if ($icon)
    <x-icon :name="$icon" class="genre-icon" />
@else
    <span class="genre-icon genre-initials" aria-hidden="true">{{ mb_strtoupper(mb_substr($label, 0, 3)) }}</span>
@endif
