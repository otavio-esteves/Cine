<li @class(['card', 'poster' => $poster ?? false]) data-id="{{ $title->id }}" data-legacy-id="{{ $title->legacy_id }}">
    <a class="card-main" href="{{ route('catalog.title', $title->slug) }}" data-title-link="{{ $title->id }}">
        <span class="card-media">
            @if ($title->active_art_id)
                <img src="{{ route('catalog.art', $title->active_art_id) }}" alt="" loading="lazy" decoding="async">
            @endif
            <span class="card-wordmark">{{ $title->name }}</span>
        </span>
        @if ($showMeta ?? true)
            <span class="card-caption"><span class="card-meta"><span>{{ $title->type === 'series' ? 'Série' : 'Filme' }}</span><span>{{ $title->year }}</span></span></span>
        @endif
    </a>
    <div class="card-controls">@include('catalog.favorite', ['compact' => true, 'cardControl' => true])</div>
</li>
