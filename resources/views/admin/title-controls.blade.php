<div class="editorial-ficha-controls">
    <details class="editorial-disclosure" id="metadados" @if ($errors->hasAny(['year', 'duration_seconds', 'art_alt', 'credits_text', 'categories', 'categories.*'])) open @endif>
        <summary>Metadados da obra <x-icon name="down" class="editorial-disclosure-arrow" /></summary>
        @if ((!$record->published_at || $record->withdrawn_at) && Gate::allows('editorial', 'editor'))
            <form method="post" action="{{ $base }}" class="editorial-form">
                @csrf
                <input name="revision" type="hidden" value="{{ $record->revision }}">
                @include('admin.fields')
                <button class="btn editorial-compact">Salvar metadados</button>
            </form>
        @else
            <div class="editorial-panel-body">
                <dl class="editorial-facts">
                    <div><dt>Tipo</dt><dd>{{ $record->type === 'series' ? 'Série' : 'Filme' }}</dd></div>
                    @if ($record->year)<div><dt>Ano</dt><dd>{{ $record->year }}</dd></div>@endif
                    @if ($record->classification)<div><dt>Classificação</dt><dd>{{ $record->classification }}</dd></div>@endif
                    @if ($record->duration_seconds)<div><dt>Duração</dt><dd>{{ $record->duration_seconds }} s</dd></div>@endif
                    @if ($record->art_alt !== '')<div><dt>Texto alternativo da arte</dt><dd>{{ $record->art_alt }}</dd></div>@endif
                    @if ($creditText !== '')<div><dt>Créditos</dt><dd class="editorial-multiline">{{ $creditText }}</dd></div>@endif
                </dl>
            </div>
        @endif
    </details>
    @if ($record->type === 'series')
        @include('admin.seasons')
    @endif
    @if ($captionVersions->isNotEmpty() && (Gate::allows('editorial', 'editor') || Gate::allows('editorial', 'publisher')))
        @include('admin.captions')
    @endif
</div>
