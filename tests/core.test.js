// Run with: node --test tests/
const test = require('node:test');
const assert = require('node:assert/strict');
const core = require('../assets/onlysearch-core.js');

const items = [
	{ i: 1, n: 'Pipeta Revolution 6% gatos 2,6 a 7,5 kg', s: 1, k: '7804650310011', c: 'Antiparasitarios Gatos' },
	{ i: 2, n: 'Bravecto Perros 10 a 20 kg', s: 1, k: 'BRV-1020', c: 'Antiparasitarios Perros' },
	{ i: 3, n: 'Superpet Omega Perro Adulto', s: 0, k: '', c: 'Alimentos' },
	{ i: 4, n: 'Champú Regepipel Plus', s: 1, k: 'REG-PLUS', c: 'Higiene' },
	{ i: 5, n: 'Collar Isabelino N°3', s: 2, k: '', c: 'Accesorios' },
	{ i: 6, n: 'Perro de peluche', s: 1, k: '', c: 'Juguetes' }
];
const prepared = core.prepare(items);
const ids = (q, opts) => core.search(prepared, q, opts).results.map((r) => r.i);

test('normalize removes accents, case and symbols', () => {
	assert.equal(core.normalize('  Champú  N°3 — GATOS! '), 'champu n 3 gatos');
	assert.equal(core.normalize('Ñandú'), 'nandu');
});

test('finds by word prefix, ignoring accents and case', () => {
	assert.deepEqual(ids('champu'), [4]);
	assert.deepEqual(ids('CHAMP'), [4]);
	assert.deepEqual(ids('brav'), [2]);
});

test('every query word must match, in any order', () => {
	assert.deepEqual(ids('gatos pipeta'), [1]);
	assert.deepEqual(ids('pipeta perro'), []);
});

test('plural in the query also matches singular in the name', () => {
	assert.deepEqual(ids('perros adulto'), [3]);
});

test('finds by SKU or barcode', () => {
	assert.deepEqual(ids('7804650310011'), [1]);
	assert.deepEqual(ids('brv'), [2]);
});

test('finds by category name', () => {
	assert.deepEqual(ids('higiene'), [4]);
});

test('names starting with the query rank first', () => {
	const r = ids('perro');
	assert.equal(r[0], 6, 'in-stock "Perro de peluche" starts with the query');
	assert.ok(r.includes(2));
});

test('out of stock goes last by default, can be hidden or mixed', () => {
	assert.equal(ids('perro').at(-1), 3);
	assert.ok(!ids('perro', { outOfStock: 'hide' }).includes(3));
	assert.ok(ids('superpet', { outOfStock: 'mixed' }).includes(3));
});

test('backorder counts as available', () => {
	assert.deepEqual(ids('collar'), [5]);
});

test('limit and total', () => {
	const r = core.search(prepared, 'a', { limit: 2 });
	assert.ok(r.total >= r.results.length);
	assert.ok(r.results.length <= 2);
});

test('empty or symbol-only query returns nothing', () => {
	assert.deepEqual(ids(''), []);
	assert.deepEqual(ids('  %%  '), []);
});

test('highlight marks matching words and keeps the original text', () => {
	const parts = core.highlight('Pipeta Revolution 6% gatos', 'gato pip');
	assert.equal(parts.map((p) => p.text).join(''), 'Pipeta Revolution 6% gatos');
	assert.deepEqual(
		parts.filter((p) => p.match).map((p) => p.text),
		['Pipeta', 'gatos']
	);
});

test('a thousand products search in well under a frame', () => {
	const many = [];
	for (let n = 0; n < 1000; n++) {
		many.push({ i: n, n: 'Producto ' + n + ' alimento perro gato', s: n % 5 ? 1 : 0, k: 'SKU' + n, c: 'Cat' });
	}
	const p = core.prepare(many);
	const t0 = process.hrtime.bigint();
	for (let k = 0; k < 20; k++) core.search(p, 'alim gato 5');
	const ms = Number(process.hrtime.bigint() - t0) / 1e6 / 20;
	assert.ok(ms < 10, 'took ' + ms.toFixed(2) + ' ms');
});
