@extends('layouts.catalog')

@section('title', 'Minha lista')

@section('content')
    <div class="catalog browse-page" data-library>
        <header class="browse">
            <div>
                <h1 id="page-heading" tabindex="-1">Minha lista</h1>
                <p class="browse-count">Favoritos e progresso guardados neste dispositivo.</p>
            </div>
            <button class="btn" type="button" hidden data-library-clear>Limpar dados deste dispositivo</button>
        </header>
        <noscript><p class="empty">Ative o JavaScript para ver a lista deste dispositivo.</p></noscript>
        <p class="empty" data-library-status role="status" hidden></p>
        <ul class="result-grid" data-library-items></ul>
        <details class="library-options" data-library-transfer hidden>
            <summary>Importar ou exportar dados</summary>
            <button class="btn" type="button" data-library-export>Exportar dados do dispositivo</button>
            <form data-library-import class="editor-form">
                <label>Arquivo de dados do Cine <input type="file" accept="application/json,.json" required></label>
                <button class="btn">Importar e substituir os dados locais</button>
            </form>
        </details>
        <template data-library-catalog>
            @foreach ($titles as $title)
                @include('catalog.card', ['poster' => true])
            @endforeach
        </template>
    </div>
@endsection
