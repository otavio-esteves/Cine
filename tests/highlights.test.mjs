import assert from 'node:assert/strict';
import { test } from 'node:test';
import cards from './fixtures/catalog.json' with { type: 'json' };
import { selectHighlights } from '../resources/js/highlights.js';

const [station, clock] = cards;
const editorialOrder = ['farol', clock.id, station.id, clock.id];

test('oculta a seleção quando nenhum destaque é elegível', () => {
    assert.deepEqual(selectHighlights(editorialOrder, []), []);
});

test('mantém somente o destaque restante após a retirada', () => {
    assert.deepEqual(selectHighlights(editorialOrder, [station]), [station]);
});

test('remove o farol e duplicatas, preservando a ordem editorial', () => {
    assert.deepEqual(selectHighlights(editorialOrder, cards), [clock, station]);
});
