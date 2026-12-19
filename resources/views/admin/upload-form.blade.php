@php
    $locked = isset($record->published_at) && !$record->withdrawn_at;
    $series = ($record->type ?? 'film') === 'series';
    $canPublish = Gate::allows('editorial', 'publisher');
    $publishOnSave = $canPublish && (isset($record) || old('type') !== 'series');
    $saveLabel = $publishOnSave ? 'Salvar e publicar' : ($locked ? 'Salvar alterações' : 'Salvar rascunho');
    $videoAllowed = $vod->enabled() && (!$series || $episodes->isNotEmpty());
    $embedAllowed = \App\Vod\EmbeddedVideo::hosts() !== [] && (!$series || $episodes->isNotEmpty());
    $maxBytes = $vod->uploadLimit();
    $videoLimit = $maxBytes >= 1073741824 ? number_format($maxBytes / 1073741824, 1, ',', '.').' GiB' : number_format($maxBytes / 1048576, 1, ',', '.').' MiB';
@endphp
<form data-editorial-upload data-max-bytes="{{ $maxBytes }}" action="{{ $action }}" method="post" enctype="multipart/form-data" class="editorial-form editorial-file-form">
    @csrf
    @isset($record)<input type="hidden" name="revision" value="{{ $record->revision }}">@endisset
    <div class="editorial-form-grid editorial-form-grid-two">
        <label>Título <input name="name" required maxlength="255" value="{{ old('season_id') ? ($record->name ?? '') : old('name', $record->name ?? '') }}" @readonly($locked)></label>
        <label>Slug <input name="slug" required maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('slug', $record->slug ?? '') }}" @readonly($locked)></label>
        @unless (isset($record))
            @include('admin.type-select')
        @endunless
        @include('admin.category-select', ['fieldClass' => isset($record) ? 'editorial-field-full' : ''])
        <label class="editorial-field-full">Sinopse <textarea name="synopsis" maxlength="4000" rows="4">{{ old('season_id') ? ($record->synopsis ?? '') : old('synopsis', $record->synopsis ?? '') }}</textarea></label>
        <label class="editorial-field-full">Observações <textarea name="editorial_notes" maxlength="2048" rows="3">{{ old('editorial_notes', $record->editorial_notes ?? '') }}</textarea></label>
        @if ($series && ($videoAllowed || $embedAllowed))
            <label class="editorial-field-full">Episódio <select name="episode_id">
                <option value="">Selecione para anexar um vídeo</option>
                @foreach ($episodes as $episode)
                    <option value="{{ $episode->id }}" @selected(old('episode_id', request()->query('episode')) === $episode->id)>{{ $episode->season_number }}.{{ $episode->number }} · {{ $episode->name }}</option>
                @endforeach
            </select></label>
        @endif
        <label>Anexar capa <input type="file" name="image" accept="image/png,image/jpeg,image/webp" data-max-bytes="{{ \App\Editorial\MediaRegistration::COVER_MAX_KIB * 1024 }}">
            <small>PNG, JPEG ou WebP, até 768 KiB.</small>
        </label>
        <label @unless (isset($record)) data-film-only @endunless>Anexar vídeo <input type="file" data-video-file accept="video/mp4,video/x-matroska,video/matroska,.mp4,.mkv" @disabled(!$videoAllowed)>
            @if ($videoAllowed)
                <small>MP4 ou MKV, até {{ $videoLimit }}.</small>
            @elseif ($vod->enabled())
                <small><a href="#temporadas">Adicione um episódio</a> para anexar o vídeo.</small>
            @else
                <small>Envio de vídeo indisponível.</small>
            @endif
        </label>
        @if ($embedAllowed)
            <label class="editorial-field-full" @unless (isset($record)) data-film-only @endunless>Link do player externo <input type="url" name="embed_url" maxlength="2048" value="{{ old('embed_url') }}">
                <small>Use o endereço HTTPS do player, o valor de <code>src</code> no iframe.</small>
            </label>
        @endif
    </div>
    @if ($locked && !$canPublish)
        <small>A sinopse de uma obra publicada entra no catálogo ao salvar.</small>
    @endif
    <div class="editorial-publish-actions">
        @if (isset($record) && $canPublish)
            <button type="button" class="btn editorial-danger" data-delete-title aria-haspopup="dialog" aria-controls="delete-title">
                <x-icon name="trash" /> Deletar obra
            </button>
            @if ($locked)
                <button class="btn" type="submit" form="withdraw-title">Remover publicação</button>
            @endif
        @endif
        <button class="btn primary" type="submit" name="publish" value="{{ (int) $publishOnSave }}" data-save-title @if ($canPublish && !isset($record)) data-publish-film @endif>
            <span>{{ $saveLabel }}</span>
        </button>
    </div>
    <a data-saved-work hidden>Ver obra salva</a>
    <p role="status"></p>
</form>
