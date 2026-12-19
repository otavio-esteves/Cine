@php
    $selectedCategories = (array) old('categories', $categoryIds ?? []);
    $selection = $categoryOptions->whereIn('id', $selectedCategories)->pluck('name')->implode(', ');
    $placeholder = ($locked ?? false) ? 'Nenhuma categoria' : 'Selecionar categorias';
@endphp
<details class="filter-menu editorial-categories {{ $fieldClass }}" data-category-picker data-empty-label="{{ $placeholder }}">
    <summary>
        <span class="filter-trigger-icon"><x-icon name="grid" /></span>
        <span>Categorias<strong class="editorial-category-selection" data-category-summary title="{{ $selection }}">{{ $selection ?: $placeholder }}</strong></span>
        <x-icon name="down" />
    </summary>
    <fieldset class="filter-options editorial-category-options" @disabled($locked ?? false)>
        <legend class="sr-only">Categorias</legend>
        <div class="filter-options-list">
            @foreach ($categoryOptions as $category)
                <label class="filter-choice">
                    <input class="sr-only" type="checkbox" name="categories[]" value="{{ $category->id }}" @checked(in_array($category->id, $selectedCategories)) data-category-name="{{ $category->name }}">
                    <span class="filter-option-label"><x-genre-icon :slug="$category->slug" :label="$category->name" /> {{ $category->name }}</span>
                    <x-icon name="check" />
                </label>
            @endforeach
        </div>
        @unless ($locked ?? false)<small data-category-help aria-live="polite">Selecione até oito categorias.</small>@endunless
    </fieldset>
</details>
