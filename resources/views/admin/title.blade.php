@extends('layouts.editorial')

@section('title', $record->name ?? 'Nova obra')

@section('editorial-heading')
    <a class="editorial-back" href="{{ route('admin.index') }}"><x-icon name="arrow" /> Obras</a>
@endsection

@section('content')
    <section class="editorial-panel editorial-ficha" id="ficha" aria-labelledby="ficha-titulo">
        <div class="editorial-section-heading">
            <h1 id="ficha-titulo">Ficha da obra</h1>
        </div>
        @can('editorial', 'editor')
            @include('admin.upload-form', ['action' => isset($record) ? route('admin.upload.update', $record->id) : route('admin.upload.create')])
        @else
            <div class="editorial-panel-body">
                <dl class="editorial-facts">
                    <div><dt>Título</dt><dd>{{ $record->name }}</dd></div>
                    <div><dt>Slug</dt><dd>{{ $record->slug }}</dd></div>
                    @if ($categoryText !== '')<div><dt>Gênero</dt><dd>{{ $categoryText }}</dd></div>@endif
                    @if ($record->synopsis !== '')<div><dt>Sinopse</dt><dd class="editorial-multiline">{{ $record->synopsis }}</dd></div>@endif
                    @if ($record->editorial_notes !== null)<div><dt>Observações</dt><dd class="editorial-multiline">{{ $record->editorial_notes }}</dd></div>@endif
                </dl>
            </div>
        @endcan
        @isset($record)
            @php($base = url('/admin/titles/'.$record->id))
            @can('editorial', 'editor')
                @can('editorial', 'publisher')
                    <dialog id="delete-title" class="editorial-delete" aria-labelledby="delete-heading" aria-describedby="delete-note">
                        <h2 id="delete-heading">Deletar “{{ $record->name }}”?</h2>
                        <p id="delete-note">A obra será apagada definitivamente do Cine, incluindo @if ($record->type === 'series')temporadas, episódios, @endif capas, legendas e agendamentos. Os arquivos de vídeo continuarão no provedor.</p>
                        <form class="editorial-publish-actions" method="post" action="{{ route('admin.title.destroy', $record->id) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="revision" value="{{ $record->revision }}">
                            <button class="btn" type="button" data-cancel-delete autofocus>Cancelar</button>
                            <button class="btn editorial-danger" type="submit" name="confirm" value="1">Deletar definitivamente</button>
                        </form>
                    </dialog>
                @endcan
            @endcan
            @if ($videoStatuses->isNotEmpty() || $publicationOptions)
                <div class="editorial-ficha-footer">
                    @foreach ($videoStatuses as $videoStatus)
                        @include('admin.media-processing-status', ['version' => $videoStatus])
                    @endforeach
                    @isset($publicationOptions)
                        @include('admin.publication')
                    @endisset
                </div>
            @endif
            @include('admin.title-controls')
        @endisset
    </section>
@endsection
