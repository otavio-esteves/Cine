export function selectHighlights(editorialOrder, eligibleCards) {
    const eligibleById = new Map(eligibleCards.map(card => [card.id, card]));

    return [...new Set(editorialOrder)]
        .map(id => eligibleById.get(id))
        .filter(card => card !== undefined);
}
