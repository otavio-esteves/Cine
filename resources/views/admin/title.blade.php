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
            @php($videoStatus = $attachment?->kind === 'video' ? $attachment : $latestVideo)
            @if ($videoStatus || $publicationOptions)
                <div class="editorial-ficha-footer">
                    @if ($videoStatus && $videoStatus->state !== 'ready')
                        @include('admin.media-processing-status', ['version' => $videoStatus])
                    @endif
                    @isset($publicationOptions)
                        @include('admin.publication')
                    @endisset
                </div>
            @endif
            @include('admin.title-controls')
        @endisset
    </section>
@endsection
