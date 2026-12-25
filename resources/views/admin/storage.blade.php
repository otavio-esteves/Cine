@extends('layouts.editorial')

@section('title', 'Armazenamento do servidor')

@section('content')
    @php
        $size = static function (int|float $bytes): string {
            $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
            $unit = 0;
            while ($bytes >= 1024 && $unit < count($units) - 1) {
                $bytes /= 1024;
                $unit++;
            }
            return number_format($bytes, $unit === 0 ? 0 : 1, ',', '.').' '.$units[$unit];
        };
        $states = [
            'waiting' => ['Aguardando envio', 'neutral'],
            'processing' => ['Processando', 'info'],
            'processed' => ['Processado', 'success'],
            'failed' => ['Falhou', 'danger'],
            'unknown' => ['Desconhecido', 'neutral'],
        ];
        $groups = [
            'original' => 'Arquivo original',
            'playback' => 'Reprodução',
            'light' => 'Versão leve',
            'audio' => 'Faixas de áudio',
            'temporary' => 'Temporários',
            'other' => 'Outros arquivos',
        ];
        $sampled = $inventory ? now()->setTimestamp($inventory['sampled_at'])->locale('pt_BR') : null;
    @endphp
    <section class="editorial-panel" aria-labelledby="storage-title">
        <div class="editorial-section-heading">
            <div class="editorial-section-title">
                <span class="editorial-icon"><x-icon name="storage" /></span>
                <h1 id="storage-title">Armazenamento do servidor</h1>
            </div>
            <a class="btn editorial-compact" href="{{ $rows->url($rows->currentPage()) }}">Atualizar</a>
        </div>
        <dl class="editorial-panel-body editorial-storage-metrics">
            @if ($inventory)
                <div>
                    <dt>Volume de vídeo</dt>
                    <dd>{{ $size($inventory['volume']['free']) }} livres</dd>
                    <dd><progress value="{{ $inventory['volume']['used'] }}" max="{{ $inventory['volume']['total'] }}" aria-label="Ocupação do volume de vídeo"></progress></dd>
                    <dd class="editorial-storage-note">{{ $size($inventory['volume']['total']) }} de capacidade</dd>
                </div>
                <div>
                    <dt>Vídeos no disco</dt>
                    <dd>{{ $size($inventory['allocated']) }}</dd>
                    <dd class="editorial-storage-note">{{ count($inventory['entries']) }} versões no disco</dd>
                </div>
            @endif
            <div>
                <dt>Banco do Cine</dt>
                <dd>{{ $size($databaseBytes) }}</dd>
                <dd class="editorial-storage-note">{{ $covers }} capas · {{ $captions }} legendas</dd>
            </div>
            @if ($inventory)
                <div>
                    <dt>Vídeos sem vínculo</dt>
                    <dd>{{ $unlinked }}</dd>
                    <dd class="editorial-storage-note">Sem registro no Cine</dd>
                </div>
            @endif
        </dl>
        @unless ($inventory)
            <p class="editorial-panel-body editorial-muted" role="status">O inventário do provedor de vídeo está indisponível.</p>
        @endunless
    </section>
    @if ($inventory)
        <section class="editorial-panel editorial-storage" aria-labelledby="storage-files">
            <div class="editorial-section-heading">
                <div class="editorial-section-title"><h2 id="storage-files">Arquivos de vídeo</h2></div>
                <form class="editorial-search" role="search" method="get" action="{{ route('admin.storage') }}">
                    @if ($unlinkedOnly)<input type="hidden" name="sem_vinculo" value="1">@endif
                    <input type="search" name="q" value="{{ $term }}" maxlength="255" placeholder="Obra ou nome do arquivo" aria-label="Pesquisar arquivos de vídeo">
                    <button type="submit" aria-label="Buscar" title="Buscar"><x-icon name="search" /></button>
                </form>
            </div>
            <div class="editorial-storage-tools">
                <nav class="actions" aria-label="Filtrar arquivos">
                    <a @class(['btn', 'editorial-compact', 'primary' => !$unlinkedOnly]) href="{{ route('admin.storage', ['q' => $term === '' ? null : $term]) }}"
                        @unless ($unlinkedOnly) aria-current="page" @endunless>Todos</a>
                    <a @class(['btn', 'editorial-compact', 'primary' => $unlinkedOnly]) href="{{ route('admin.storage', ['q' => $term === '' ? null : $term, 'sem_vinculo' => 1]) }}"
                        @if ($unlinkedOnly) aria-current="page" @endif>Sem vínculo</a>
                </nav>
                <small>Atualizado <time datetime="{{ $sampled->toIso8601String() }}">{{ $sampled->isAfter(now()->subSecond()) ? 'agora' : $sampled->diffForHumans() }}</time></small>
            </div>
            <ul class="editorial-storage-list" role="list">
                @forelse ($rows as $entry)
                    @php($media = $entry['media'])
                    <li>
                        <details class="editorial-disclosure">
                            <summary>
                                <span class="editorial-work-name">
                                    <strong>{{ $media?->title_name ?? 'Arquivo sem vínculo' }}@if ($media?->episode_name) · {{ $media->episode_name }}@endif</strong>
                                    <span>{{ $media?->source_ref ?? ($entry['format'] ? 'Original '.strtoupper($entry['format']) : 'Pasta de vídeo') }}</span>
                                </span>
                                <span class="editorial-storage-state">
                                    <x-editorial-status :label="$states[$entry['state']][0]" :tone="$states[$entry['state']][1]" />
                                    @if ($media?->active)<x-editorial-status label="Selecionado" tone="info" />@endif
                                </span>
                                <span class="editorial-storage-total">{{ $size($entry['total']) }}</span>
                                <x-icon name="down" class="editorial-disclosure-arrow" />
                            </summary>
                            <div class="editorial-panel-body editorial-stack">
                                <dl class="editorial-facts">
                                    @foreach ($groups as $key => $label)
                                        @if ($entry['bytes'][$key] > 0)
                                            <div><dt>{{ $label }}</dt><dd>{{ $size($entry['bytes'][$key]) }}@if ($key === 'original' && $entry['format']) · {{ strtoupper($entry['format']) }}@endif</dd></div>
                                        @endif
                                    @endforeach
                                    <div><dt>Arquivos</dt><dd>{{ $entry['files'] }}</dd></div>
                                    <div><dt>Identificador da versão</dt><dd>{{ $entry['id'] }}</dd></div>
                                </dl>
                                <div class="actions">
                                    @if ($media?->title_id)
                                        <a class="btn editorial-compact" href="{{ route('admin.title', $media->title_id) }}">Abrir ficha</a>
                                    @endif
                                    @if ($entry['original_removable'] ?? false)
                                        <button class="btn editorial-compact editorial-danger" type="button" data-storage-delete
                                            aria-haspopup="dialog" aria-controls="storage-original-{{ $entry['id'] }}"><x-icon name="trash" /> Deletar original</button>
                                    @endif
                                    @if ($entry['protection'] === null)
                                        <button class="btn editorial-compact editorial-danger" type="button" data-storage-delete
                                            aria-haspopup="dialog" aria-controls="storage-delete-{{ $entry['id'] }}"><x-icon name="trash" /> Deletar arquivos</button>
                                    @else
                                        <p class="editorial-muted">{{ $entry['protection'] }}</p>
                                    @endif
                                </div>
                                @if ($entry['original_removable'] ?? false)
                                    <dialog class="editorial-delete" id="storage-original-{{ $entry['id'] }}"
                                        aria-labelledby="storage-original-heading-{{ $entry['id'] }}" aria-describedby="storage-original-note-{{ $entry['id'] }}">
                                        <h2 id="storage-original-heading-{{ $entry['id'] }}">Deletar o arquivo original?</h2>
                                        <p id="storage-original-note-{{ $entry['id'] }}">
                                            {{ $media?->source_ref ?? $entry['id'] }} · {{ $size($entry['bytes']['original']) }}.
                                            O original será apagado deste volume. A cópia independente, a reprodução e as legendas continuam disponíveis.
                                        </p>
                                        <form class="editorial-publish-actions" method="post" action="{{ route('admin.storage.destroy-original', $entry['id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            @if ($term !== '')<input type="hidden" name="q" value="{{ $term }}">@endif
                                            @if ($unlinkedOnly)<input type="hidden" name="sem_vinculo" value="1">@endif
                                            <input type="hidden" name="page" value="{{ $rows->currentPage() }}">
                                            <button class="btn" type="button" data-storage-cancel-delete autofocus>Cancelar</button>
                                            <button class="btn editorial-danger" name="confirm" value="1" type="submit">Deletar original</button>
                                        </form>
                                    </dialog>
                                @endif
                                @if ($entry['protection'] === null)
                                    <dialog class="editorial-delete" id="storage-delete-{{ $entry['id'] }}"
                                        aria-labelledby="storage-delete-heading-{{ $entry['id'] }}" aria-describedby="storage-delete-note-{{ $entry['id'] }}">
                                        <h2 id="storage-delete-heading-{{ $entry['id'] }}">Deletar arquivos de vídeo?</h2>
                                        <p id="storage-delete-note-{{ $entry['id'] }}">
                                            {{ $media?->source_ref ?? $entry['id'] }} · {{ $size($entry['total']) }}.
                                            O original e os arquivos de reprodução desta versão serão apagados permanentemente do servidor.
                                        </p>
                                        <form class="editorial-publish-actions" method="post" action="{{ route('admin.storage.destroy', $entry['id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            @if ($term !== '')<input type="hidden" name="q" value="{{ $term }}">@endif
                                            @if ($unlinkedOnly)<input type="hidden" name="sem_vinculo" value="1">@endif
                                            <input type="hidden" name="page" value="{{ $rows->currentPage() }}">
                                            <button class="btn" type="button" data-storage-cancel-delete autofocus>Cancelar</button>
                                            <button class="btn editorial-danger" name="confirm" value="1" type="submit">Deletar definitivamente</button>
                                        </form>
                                    </dialog>
                                @endif
                            </div>
                        </details>
                    </li>
                @empty
                    <li class="editorial-empty">Nenhum arquivo encontrado.</li>
                @endforelse
            </ul>
            @include('admin.pagination', ['paginator' => $rows])
        </section>
    @endif
@endsection
