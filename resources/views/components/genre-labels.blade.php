@props(['genres'])

<span class="genre-labels">
    @foreach ($genres as $genre)
        <span class="genre-label"><x-genre-icon :slug="$genre->slug" :label="$genre->name" /> {{ $genre->name }}</span>
    @endforeach
</span>
