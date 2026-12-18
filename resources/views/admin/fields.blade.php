<div class="editorial-form-grid">
    <label class="editorial-field-wide">Título <input name="name" required maxlength="255" value="{{ old('name', $record->name ?? '') }}"></label>
    <label class="editorial-field-wide">Slug <input name="slug" required maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('slug', $record->slug ?? '') }}">
        <small>Identificador usado no endereço da obra.</small>
    </label>
    <label>Tipo <select name="type"><option value="film">Filme</option><option value="series" @selected(old('type', $record->type ?? '') === 'series')>Série</option></select></label>
    <label>Ano <input name="year" type="number" min="1880" max="2100" required value="{{ old('year', $record->year ?? '') }}"></label>
    <label>Duração em segundos <input name="duration_seconds" type="number" min="1" max="86400" value="{{ old('duration_seconds', $record->duration_seconds ?? '') }}"></label>
    <label>Classificação <select name="classification"><option value="">Sem classificação informada</option>
        @foreach (['L','10','12','14','16','18'] as $rating)
            <option value="{{ $rating }}" @selected(old('classification', $record->classification ?? '') === $rating)>{{ $rating }}</option>
        @endforeach
    </select></label>
    <label class="editorial-field-full">Sinopse <textarea name="synopsis" maxlength="4000" rows="4">{{ old('synopsis', $record->synopsis ?? '') }}</textarea></label>
    <label class="editorial-field-wide">Categorias <input name="categories" maxlength="320" value="{{ old('categories', $categoryText ?? '') }}">
        <small>Até oito categorias, separadas por vírgulas.</small>
    </label>
    <label class="editorial-field-wide">Texto alternativo da arte <input name="art_alt" maxlength="255" value="{{ old('art_alt', $record->art_alt ?? '') }}"></label>
    <label class="editorial-field-full">Créditos (opcional) <textarea name="credits_text" maxlength="5000" rows="3" placeholder="Telecine">{{ old('credits_text', $creditText ?? '') }}</textarea>
        <small>Um por linha. Use apenas o nome, como Telecine, ou inclua a função, como Ana Silva | Direção.</small>
    </label>
</div>
