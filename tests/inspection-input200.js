'use strict';
// Run the actual lookup script with a small, local form. No server or browser globals required.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const listeners = {};
const mode = {value: 'ids', addEventListener: (key, fn) => { listeners[key] = fn; }};
const ids = {
	value: '19', defaultValue: '19', parentElement: {},
	dataset: {frontId: '7', idMax: '9223372036854775807'},
	addEventListener(key, fn) { listeners[key] = fn; },
	setCustomValidity(message) { this.message = message; },
	setAttribute(name, value) { this[name] = value; }
};
const url = {parentElement: {}};
const selected = {};
const help = {textContent: '首页填 0', classList: { toggle(name, hasError) { help.invalid = hasError; } }};
const form = {
	elements: {ids, url, lookup: mode},
	querySelectorAll: () => [mode],
	querySelector: q => q === '[data-llq-selected-page]' ? selected : help
};
const document = {querySelector: () => form, querySelectorAll: () => []};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../local-search-seo/assets/inspection-page.js'), 'utf8'), {document});
assert.equal(selected.hidden, false);
assert.equal(ids.required, true);
assert.equal(url.disabled, true);
for (const value of ['12,13,14,15', '1.5', '-3', '   ', '，', '01', '9223372036854775808', '9x']) {
	ids.value = value;
	listeners.input();
	assert.ok(ids.message && help.invalid && ids['aria-invalid'] === 'true', value);
}
for (const value of ['0', '3 6', '19，29，42', '9223372036854775807']) {
	ids.value = value;
	listeners.input();
	assert.equal(ids.message, '');
	assert.equal(help.invalid, false);
	assert.equal(help.textContent, '首页填 0');
}
ids.value = '0,7,18';
listeners.input();
assert.ok(help.textContent.includes('2 页'));
ids.value = 'bad';
listeners.input();
mode.value = 'url';
listeners.change();
assert.equal(url.disabled, false);
assert.equal(ids.disabled, true);
assert.equal(ids.message, '');
assert.equal(help.hidden, true);
mode.value = 'ids';
listeners.change();
assert.ok(ids.message);
console.log('Inspection inputs: invalid, duplicate, alias and mode checks passed');
