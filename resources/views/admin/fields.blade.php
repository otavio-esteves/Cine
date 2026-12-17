<label>Título <input name="name" required maxlength="255" value="{{ old('name', $record->name ?? '') }}"></label>
<label>Slug <input name="slug" required maxlength="120" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('slug', $record->slug ?? '') }}"></label>
<label>Tipo <select name="type"><option value="film">Filme</option><option value="series" @selected(old('type', $record->type ?? '') === 'series')>Série</option></select></label>
<label>Ano <input name="year" type="number" min="1880" max="2100" required value="{{ old('year', $record->year ?? date('Y')) }}"></label>
<label>Sinopse <textarea name="synopsis" maxlength="4000">{{ old('synopsis', $record->synopsis ?? '') }}</textarea></label>
<label>Categorias separadas por vírgula <input name="categories" maxlength="320" value="{{ old('categories', $categoryText ?? '') }}"></label>
<label>Créditos, um por linha no formato Nome | Função | URL opcional <textarea name="credits_text" maxlength="5000">{{ old('credits_text', $creditText ?? '') }}</textarea></label>
<label>Duração em segundos <input name="duration_seconds" type="number" min="1" max="86400" value="{{ old('duration_seconds', $record->duration_seconds ?? '') }}"></label>
<label>Classificação <select name="classification"><option value="">Sem classificação informada</option>
    @foreach (['L','10','12','14','16','18'] as $rating)
        <option value="{{ $rating }}" @selected(old('classification', $record->classification ?? '') === $rating)>{{ $rating }}</option>
    @endforeach
</select></label>
<label>Texto alternativo da arte <input name="art_alt" maxlength="255" value="{{ old('art_alt', $record->art_alt ?? '') }}"></label>
