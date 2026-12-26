// Exercise the post-scan client without making any requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const js = fs.readFileSync(path.resolve(__dirname, '../local-search-seo/assets/audit.js'), 'utf8');

async function replay(read, hidden) {
	const calls = [];
	let busy = false;
	const sample = {dataset: {sampleToken: 'run-token'}, appendChild(link) { this.link = link; }};
	const controls = {
		dataset: {auto: '0', report: '/audit', url: '/ajax'},
		querySelector: selector => selector === '[data-sample-token]' ? sample : {value: 'nonce'}
	};
	const document = {
		hidden, querySelector: () => null, querySelectorAll: () => [],
		getElementById: id => id === 'llq-audit-controls' ? controls : null,
		createElement: () => ({})
	};
	const fetch = async (url, {body, method}) => {
		assert.equal(busy, false);
		busy = true;
		assert.equal(url, '/ajax');
		assert.equal(method, 'POST');
		assert.equal(body.get('action'), 'llq_audit_sample');
		assert.equal(body.get('_llq_audit_nonce'), 'nonce');
		assert.equal(body.get('token'), 'run-token');
		calls.push(body.get('position'));
		return {ok: true, json: async () => {
			busy = false;
			return {success: true, data: {more: read, read}};
		}};
	};
	const history = {replaceState() {}};
	vm.runInNewContext(js, {document, window: {history, fetch, URLSearchParams}, fetch, URLSearchParams, setTimeout: cb => cb()});
	await new Promise(resolve => setImmediate(resolve));
	assert.equal(sample.link.href, '/audit');
	return calls;
}

(async () => {
	assert.deepEqual(await replay(true, false), ['0', '1', '2']);
	assert.deepEqual(await replay(false, false), ['0']);
	assert.deepEqual(await replay(true, true), []);
	console.log('Post-scan sequence: 3 passed');
})().catch(error => { console.error(error); process.exitCode = 1; });
