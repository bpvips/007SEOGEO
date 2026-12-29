'use strict';
// Run both production scripts in registration order. A select-all change reaches
// the form twice: capture before the header handler and bubble after it.
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const assert = require('node:assert/strict');

function control(attrs = {}) {
	const listeners = {};
	return {
		...attrs, disabled:false, hidden:false, dataset:{}, checked:false,
		addEventListener(name, fn, capture) {
			const key = name + (capture ? ':before' : '');
			(listeners[key] ||= []).push(fn);
		},
		fire(key, event) { for (const fn of listeners[key] || []) fn(event); },
		replaceChildren() {},
		classList:{toggle() {}},
		matches() { return false; }
	};
}

function fixture(size) {
	const ui = {};
	const form = control(), master = control(), count = control(), button = control(), hint = control();
	const field = control(), panel = control(), task = control();
	const rows = Array.from({length:size},(_,id) => control({value:String(id+1)}));
	task.checked=true;
	task.dataset.task='title';
	field.closest = panel.closest = () => form;
	field.querySelectorAll = () => [];
	const controls = {'[data-llq-bulk-all]':master,'[data-llq-selected]':count,'[type="submit"]':button,'[data-llq-bulk-hint]':hint};
	form.querySelector = s => controls[s];
	form.querySelectorAll = s => s.endsWith(':checked') ? rows.filter(r=>r.checked) : rows;
	for (const target of [master,...rows]) target.matches = s => s.includes('ids[]');
	panel.querySelector = s => (ui[s.slice(6,-1)] ||= control());
	panel.querySelectorAll = () => [task];
	const document = {
		addEventListener() {}, getElementById:()=>null, querySelector:s=>s==='[data-llq-ai-batch]'?panel:null,
		querySelectorAll:s=>s==='[data-llq-bulk-fields]'?[field]:[]
	};
	const location = new URL('https://example.invalid/bulk');
	const window = {location,fetch:()=>assert.fail('unexpected request'),ajaxurl:'/ajax',AbortController};
	for (const src of ['workspace','ai-batch']) {
		vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../local-search-seo/assets',src+'.js'),'utf8'),{document,window,location,URL});
	}
	function changed(target, checked) {
		target.checked=checked;
		const event={target};
		form.fire('change:before',event);
		target.fire('change',event);
		form.fire('change',event);
	}
	function check(n) {
		assert.equal(count.textContent,'已选 '+n+' / '+size+' 条');
		assert.equal(ui.status.textContent,'已选 '+n+' 页');
		assert.equal(ui.prepare.disabled,!n || n>20 || !task.checked);
	}
	check(0);
	changed(master,true);check(size);
	changed(rows[0],false);check(size-1);
	assert.equal(master.indeterminate,size>1);
	changed(rows[0],true);check(size);
	changed(task,false);check(size);
	changed(task,true);check(size);
	changed(master,false);check(0);
}
for (const size of [1,2,20,21]) fixture(size);
console.log('Bulk selection: 4 sizes, 28 states passed');
