'use strict';
// Deterministic UI tests. No network, credentials, browser profile or production options.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../local-search-seo/assets/archive.js'), 'utf8');
function target() {
	const handlers = {};
	return {
		handlers, dataset: {proof: 'check'}, disabled: false, hidden: false, textContent: '',
		addEventListener(event, fn) {handlers[event] = fn;},
		reportValidity() {return true;}, focus() {this.focused = true;}
	};
}
async function queue(mode) {
	const names = ['address', 'pages', 'suffix', 'description', 'scan', 'stop', 'note'];
	const ui = Object.fromEntries(names.map(k => [k, target()]));
	ui.address.value = mode === 'empty' ? '' : 'https://example.test/workshops/?course_page=2';
	ui.pages.value = '3';
	ui.suffix.checked = ui.description.checked = mode === 'scoped';
	const panel = target();
	panel.querySelector = key => ui[key.slice(6, -1)];
	const document = target();
	document.querySelector = () => panel;
	const requests = [], redirects = [];
	const window = {
		location: {origin: 'https://example.test', href: 'https://example.test/wp-admin/', assign: url => redirects.push(url)},
		ajaxurl: '/wp-admin/admin-ajax.php',
		setTimeout: fn => fn(),
		async fetch(url, opts) {
			assert.equal(url, this.ajaxurl);
			assert.equal(opts.credentials, 'same-origin');
			assert.equal(opts.method, 'POST');
			const args = Object.fromEntries(opts.body);
			assert.equal(args.action, 'llq_archive_check');
			assert.equal(args.nonce,'check');
			assert.equal(args.suffix,mode==='scoped'?'scoped':'0');
			assert.equal(args.description,mode==='scoped'?'1':'0');
			assert.equal(ui.description.disabled,true);
			assert.equal(args.ticket, requests.length ? 't' + requests.length : '');
			requests.push(args.stage);
			assert.equal(ui.scan.disabled,true);
			if (mode === 'cancel') ui.stop.handlers.click();
			if (mode === 'hidden') {document.hidden = true; document.handlers.visibilitychange();}
			if (mode === 'refuse') return {ok:false,json:async()=>({success:false,data:'已有规范网址'})};
			if (requests.length > 4) throw Error('unexpected extra fetch');
			const data = {ticket:'t'+requests.length,checked:requests.length-1,total:3,done:requests.length===4,
				redirect:mode === 'offsite' ? 'https://elsewhere.test/' : '/wp-admin/admin.php?archive_preview=t4#llq-archive-pages'};
			return {ok:true,json:async()=>({success:true,data})};
		}
	};
	vm.runInNewContext(source,{document, window, URL, URLSearchParams, fetch:window.fetch.bind(window)});
	assert.equal(ui.scan.disabled,false);
	await ui.scan.handlers.click();
	assert.equal(ui.scan.disabled,false);
	if (mode === 'empty') {assert.equal(ui.address.focused,true); assert.equal(requests.length,0);}
	if (mode === 'hidden' || mode === 'cancel') {assert.match(ui.note.textContent,/停止/);assert.equal(requests.length,1);}
	if (mode === 'refuse') assert.match(ui.note.textContent,/已有规范网址/);
	if (mode === 'offsite') assert.match(ui.note.textContent,/地址发生变化/);
	assert.equal(ui.description.disabled,false);
	if (mode === 'normal' || mode === 'scoped') {
		assert.deepEqual(requests,['start','next','next','next']);
		assert.equal(redirects[0], 'https://example.test/wp-admin/admin.php?archive_preview=t4#llq-archive-pages');
	} else assert.equal(redirects.length,0);
}
(async () => {
	for (const mode of ['normal','scoped','empty','cancel','hidden','refuse','offsite']) await queue(mode);
	console.log('Archive preview controls: 7 scenarios passed');
})().catch(e=>{console.error(e);process.exitCode=1;});
