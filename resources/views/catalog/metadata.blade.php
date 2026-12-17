<div class="meta">
    <span>{{ $item->year }}</span><i aria-hidden="true"></i>
    <span>{{ $genre ?? ($item->type === 'series' ? 'Série' : 'Filme') }}</span>
    @if ($item->duration_seconds)
        <i aria-hidden="true"></i><span>{{ $item->duration_seconds < 60 ? $item->duration_seconds.' s' : intdiv($item->duration_seconds, 60).' min' }}</span>
    @endif
    @if ($item->classification ?? null) <span class="rating">{{ $item->classification }}</span> @endif
</div>
