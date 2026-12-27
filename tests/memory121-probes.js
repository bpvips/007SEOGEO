// Run the actual scan controls against a recoverable server response.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const code = fs.readFileSync(path.resolve(__dirname, '../local-search-seo/assets/audit.js'), 'utf8');
const message = '检查已暂停在内容 #67。';
const form = {elements: {_llq_audit_nonce: {value: 'fixture'}}};
const progress = {};
const pause = {addEventListener() {}};
const controls = {
	dataset: {auto: '1', report: '/audit', url: '/ajax', run: '8'},
	querySelector: selector => selector === '.llq-audit-run-form' ? form : null
};
const ids = {'llq-audit-controls': controls, 'llq-audit-pause': pause, 'llq-audit-progress': progress};
const document = {getElementById: id => ids[id], querySelector: () => null, querySelectorAll: () => []};
let requests = 0;
let timers = 0;
const fetch = async () => {
	requests++;
	return {ok: false, status: 409, json: async () => ({success: false, data: {code: 'audit_memory', message}})};
};
const window = {fetch, URLSearchParams, history: {replaceState() {}}};
vm.runInNewContext(code, {document, window, fetch, URLSearchParams, setTimeout: () => timers++});
setImmediate(() => {
	assert.equal(requests, 1);
	assert.equal(timers, 0);
	assert.equal(progress.textContent, message);
	assert.equal(form.hidden, false);
	assert.equal(pause.hidden, true);
	console.log('Paused scan controls: 5 passed');
});
