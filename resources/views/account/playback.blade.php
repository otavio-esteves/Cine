@extends('layouts.account')

@section('title', 'Preferências de reprodução')
@section('account-heading', 'Reprodução')

@section('account-content')
    <section class="account-card" aria-labelledby="account-playback-settings">
        <h2 id="account-playback-settings">Preferências deste navegador</h2>
        <p>As mudanças valem para a próxima reprodução ou visita à página inicial.</p>
        <noscript><p>Ative o JavaScript para editar as preferências.</p></noscript>
        <div class="account-preferences" data-account-preferences hidden>
            <label>
                <span><strong>Legendas automáticas</strong><small>Ative as legendas quando estiverem disponíveis.</small></span>
                <input type="checkbox" name="captions" data-on="Legendas automáticas ativadas." data-off="Legendas automáticas desativadas.">
            </label>
            <label>
                <span><strong>Retomar de onde parei</strong><small>Inicie o vídeo na última posição salva.</small></span>
                <input type="checkbox" name="resumePlayback" data-on="Retomada da reprodução ativada." data-off="Retomada da reprodução desativada." checked>
            </label>
            <label>
                <span><strong>Rotação dos destaques</strong><small>Alterne automaticamente os títulos em destaque na página inicial.</small></span>
                <input type="checkbox" name="rotateHighlights" data-on="Rotação dos destaques ativada." data-off="Rotação dos destaques desativada." checked>
            </label>
            <p class="account-preference-status" role="status"></p>
        </div>
    </section>

    <section class="account-card" aria-labelledby="account-local-data">
        <h2 id="account-local-data">Lista e dados locais</h2>
        <p>Na sua lista, você pode importar, exportar ou limpar os favoritos, o progresso e as preferências de reprodução deste navegador.</p>
        <a class="account-card-link" href="{{ route('catalog.library') }}">Abrir minha lista <x-icon name="right" /></a>
    </section>
@endsection
