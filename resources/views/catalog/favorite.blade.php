<button type="button" @class(['save', 'btn' => !($cardControl ?? false), 'square' => ($compact ?? false) && !($cardControl ?? false), 'icon' => $cardControl ?? false])
    hidden data-favorite="{{ $title->id }}" data-legacy-id="{{ $title->legacy_id }}" aria-pressed="false" aria-label="Adicionar à minha lista" title="Adicionar à minha lista">
    <x-icon name="plus" class="save-add" /><x-icon name="check" class="save-check" />
    @unless ($compact ?? false) <span data-favorite-label>Adicionar à minha lista</span> @endunless
</button>
