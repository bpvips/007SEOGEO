(function () {
	'use strict';

	var buttons = document.querySelectorAll('[data-local-seo-copy]');
	var status = document.getElementById('local-seo-copy-status');

	buttons.forEach(function (button) {
		button.hidden = false;
		button.addEventListener('click', async function () {
			var message;
			try {
				await navigator.clipboard.writeText(button.dataset.localSeoCopy);
				message = '已复制';
			} catch (error) {
				var link = button.closest('.llq-map-address, tr').querySelector('a');
				var range = document.createRange();
				range.selectNodeContents(link);
				var selection = window.getSelection();
				selection.removeAllRanges();
				selection.addRange(range);
				message = '已选中地址，请手动复制';
			}
			button.textContent = message;
			status.textContent = message;
			window.setTimeout(function () {
				button.textContent = '复制地址';
			}, 2500);
		});
	});
})();

(function () {
	'use strict';
	document.querySelectorAll('[data-llq-map]').forEach(box => {
		const button = box.querySelector('[data-map-probe]');
		if (!button) return;
		const output = box.querySelector('[data-map-result]');
		const fields = Array.from(box.querySelectorAll('[data-map-key]'));
		const values = () => Object.fromEntries(fields.map(input => [input.dataset.mapKey, input.value.trim()]));
		box.addEventListener('input', () => { output.textContent = '字段已变动，请重新试读。'; });
		button.addEventListener('click', async () => {
			const before = values();
			button.disabled = true;
			output.textContent = '正在检查已发布内容…';
			try {
				const payload = new URLSearchParams({action:'llq_mapping_check', nonce:button.dataset.mapProbe, kind:box.dataset.llqMap, ...before});
				const res = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body:payload});
				const data = await res.json();
				if (JSON.stringify(before) !== JSON.stringify(values())) return;
				if (!data.success) { output.textContent = typeof data.data==='string'?data.data:'无法试读，请刷新页面。'; return; }
				output.textContent = '抽样 ' + data.data.total + ' 页，仅核对标题与已保存正文。点击候选只填入表单，保存后才生效。';
				fields.forEach(input => {
					const item = data.data.fields[input.dataset.mapKey];
					const line = document.createElement('p');
					line.textContent = item.label + ' · ' + (item.current ? '当前匹配 ' + item.matched + ' 页' : '未映射') + ' ';
					if (!item.choices.length) line.append('暂无可核对的候选');
					item.choices.forEach(choice => {
						const use = document.createElement('button');
						use.type='button'; use.className='button button-small';
						use.textContent = choice.key + '（' + choice.count + ' 页）';
						use.addEventListener('click', () => {
							input.value = choice.key;
							input.dispatchEvent(new Event('input',{bubbles:true})); input.focus();
						});
						line.append(use);
					});
					output.append(line);
				});
			} catch (_) { output.textContent = '试读失败，请重试。'; }
			finally { button.disabled = false; }
		});
	});
})();

(() => {
	'use strict';
	const presets = document.querySelector('#llq-templates [data-seo-patterns]');
	if (!presets) return;
	const form = presets.closest('form');
	const fields = ['title','description'].map(name=>form.elements.namedItem(name));
	if (fields.some(el=>!el || el.readOnly)) return;
	const undo = presets.querySelector('[data-restore-pattern]');
	const status = form.querySelector('[data-pattern-status]');
	const choices = Array.from(presets.querySelectorAll('[data-pattern]'));
	const values = () => fields.map(el=>el.value);
	let previous;
	function sync() {
		const current = JSON.stringify(values());
		for (const button of choices) button.setAttribute('aria-pressed', String(JSON.stringify(JSON.parse(button.dataset.pattern)) === current));
		undo.hidden = !previous;
	}
	function set(pair, message) {
		fields.forEach((field, i)=>{ field.value = pair[i]; });
		status.textContent = message;
		sync();
	}
	for (const button of choices) {
		button.addEventListener('click',()=>{
			if (button.getAttribute('aria-pressed') === 'true') return;
			previous = values();
			set(JSON.parse(button.dataset.pattern), '已选择“' + button.textContent + '”。预览并确认后才会生效。');
		});
	}
	undo.addEventListener('click',()=>{
		const before = previous;
		previous = null;
		set(before, '已撤销本次选择。');
		choices.find(button=>button.getAttribute('aria-pressed')==='true')?.focus();
	});
	for (const field of fields) field.addEventListener('input',()=>{
		status.textContent = '';
		previous = null;
		sync();
	});
	presets.hidden = false;
	sync();
})();
