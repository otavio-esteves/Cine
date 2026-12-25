@php($canWatchEpisodes = Route::has('watch.episode'))
<ol class="episodes" start="{{ $episodes->firstItem() }}" role="list" data-page-items
    data-page-index="{{ $episodes->currentPage() }}" data-page-next="{{ $episodes->nextPageUrl() }}">
    @foreach ($episodes as $episode)
        <li class="episode-card" data-id="{{ $episode->id }}">
            <h3>
                @if ($canWatchEpisodes && $playableEpisodes->has($episode->id))
                    <a class="episode-play" href="{{ route('watch.episode', ['slug' => $title->slug, 'episode' => $episode->id, 'pagina' => $episodes->currentPage() > 1 ? $episodes->currentPage() : null]) }}"
                        aria-label="Assistir {{ $episode->name }}" data-title-link="{{ $episode->id }}">{{ $episode->name }}</a>
                @else
                    {{ $episode->name }}
                @endif
            </h3>
            <div class="episode-art" aria-hidden="true">
                <span>Episódio {{ $episode->number }}</span>
                @if ($still = \App\Editorial\TmdbEpisodeStills::path($episode->tmdb_still_path))
                    <img src="{{ \App\Editorial\TmdbEpisodeStills::IMAGE_BASE.$still }}" alt="" loading="lazy" decoding="async" data-episode-still>
                @endif
            </div>
        </li>
    @endforeach
</ol>
