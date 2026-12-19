@php($selectedType = old('type', $record->type ?? 'film'))
<div class="editorial-type-field">
    <details class="filter-menu editorial-picker" data-type-picker>
        <summary>
            <span class="filter-trigger-icon"><x-icon name="film" /></span>
            <span>Tipo
                <strong class="editorial-picker-selection" data-type-value="film">Filme</strong>
                <strong class="editorial-picker-selection" data-type-value="series">Série</strong>
            </span>
            <x-icon name="down" />
        </summary>
        <fieldset class="filter-options editorial-picker-options">
            <legend class="sr-only">Tipo de obra</legend>
            <div class="filter-options-list">
                <label class="filter-choice">
                    <input class="sr-only" type="radio" name="type" value="film" @checked($selectedType !== 'series') required>
                    <span class="filter-option-label"><x-icon name="film" /> Filme</span>
                    <x-icon name="check" />
                </label>
                <label class="filter-choice">
                    <input class="sr-only" type="radio" name="type" value="series" @checked($selectedType === 'series') required>
                    <span class="filter-option-label"><x-icon name="grid" /> Série</span>
                    <x-icon name="check" />
                </label>
            </div>
        </fieldset>
    </details>
    @unless (isset($record))
        <small data-series-note hidden>Salve o rascunho para adicionar temporadas e episódios.</small>
    @endunless
</div>
