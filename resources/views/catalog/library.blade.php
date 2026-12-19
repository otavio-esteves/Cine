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
        <dialog class="library-clear-dialog" data-library-clear-dialog aria-labelledby="library-clear-title" aria-describedby="library-clear-note">
            <h2 id="library-clear-title">Limpar dados deste navegador?</h2>
            <p id="library-clear-note">Seus favoritos e seu progresso serão apagados. As preferências de reprodução voltarão aos valores padrão.</p>
            <form method="dialog" class="actions">
                <button class="btn" value="cancel" autofocus>Cancelar</button>
                <button class="btn primary" value="clear">Limpar dados</button>
            </form>
        </dialog>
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
