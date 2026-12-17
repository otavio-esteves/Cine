<section class="shelf" aria-labelledby="{{ $id }}" data-shelf>
    <header class="shelf-head">
        <h2 id="{{ $id }}" tabindex="-1">{{ $label }}</h2>
        @isset($destination) <a class="shelf-link" href="{{ $destination }}" aria-label="Ver tudo em {{ $label }}">Ver tudo <x-icon name="right" /></a> @endisset
        <div class="shelf-controls" hidden data-shelf-controls>
            <button class="icon" type="button" data-scroll-shelf="-1" aria-label="Voltar na estante {{ $label }}"><x-icon name="left" /></button>
            <button class="icon" type="button" data-scroll-shelf="1" aria-label="Avançar na estante {{ $label }}"><x-icon name="right" /></button>
        </div>
    </header>
    <ul @class(['track', 'posters' => $posters ?? false]) data-shelf-track>
        @foreach ($items as $title)
            @include('catalog.card', ['poster' => $posters ?? false, 'showMeta' => false])
        @endforeach
    </ul>
</section>
