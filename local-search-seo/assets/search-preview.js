(() => {
	'use strict';
	document.querySelectorAll('.llq-serp').forEach(root => {
		const editor = root.dataset.mode === 'editor';
		const parent = editor ? root.closest('.llq-editor-fields') : root.closest('form');
		if (!parent) return;
		const title = root.querySelector('[data-title]');
		const desc = root.querySelector('[data-description]');
		const note = root.querySelector('[data-measure]');
		const expand = root.querySelector('[data-full]');
		const identity = Array.from(root.querySelectorAll('.llq-serp-site b, .llq-serp-site small'));
		const names = {editor:['#local-seo-title','#local-seo-description','#local-seo-noindex'],home:['#local-seo-home-title','#local-seo-home-description'],term:['[name="llq_term[title]"]','[name="llq_term[description]"]','[name="llq_term[noindex]"]']};
		const [t,d,index] = names[root.dataset.mode].map(key => parent.querySelector(key));
		const defaults = [title.textContent,desc.textContent];
		if(title.dataset.empty==='1') defaults[0]='';
		if(desc.dataset.empty==='1') defaults[1]='';
		if (!t || !d) return;
		const length = str => Array.from(str).length;
		let titleLength = length(defaults[0]);
		let descriptionLength = length(defaults[1]);
		let frame;
		const measure = (immediate=false) => {
			cancelAnimationFrame(frame);
			const update = () => {
				if (!root.clientWidth) return;
				let msg = '标题 ' + titleLength + ' 字 · 描述 ' + descriptionLength + ' 字';
				if (root.dataset.engine === 'baidu' && titleLength>32) msg += ' · 超过百度模式 32 字参考值';
				const cuts = [title,desc].filter(el=>el.scrollHeight>el.clientHeight+1).map(el=>el===title?'标题':'描述');
				if (root.dataset.expanded !== 'true') {
					// The compact Baidu preview also omits the URL by design.
					const shortSite = identity.some(el => el.scrollWidth > el.clientWidth + 1);
					expand.hidden = !cuts.length && !shortSite && root.dataset.engine !== 'baidu';
				}
				if (cuts.length) msg += ' · ' + cuts.join('、') + '可能截断';
				if (root.dataset.phase) msg += ' · ' + root.dataset.phase;
				note.dataset.cut=String(cuts.length>0);
				note.textContent=msg;
			};
			if(immediate===true)update();else frame=requestAnimationFrame(update);
		};
		const fields = [
			{key:'title', input:t, result:title, empty:'等待页面标题'},
			{key:'description', input:d, result:desc, empty:'暂无可用描述'}
		];
		const source = root.dataset.defaults ? JSON.parse(root.dataset.defaults) : {};
		const group = parent.querySelector('[data-seo-overrides]');
		const message = group?.querySelector('[data-seo-message]');
		const manual = row => !row.input.readOnly && !!row.input.value.trim() &&
			!(row.inherited && row.input.value === row.original);
		let changing = false;
		for (const row of fields) {
			row.origin = root.querySelector('[data-origin="'+row.key+'"]');
			row.wrapper = row.input.closest('[data-seo-key]');
			row.inherited = !!row.wrapper?.hasAttribute('data-inherited');
			row.original = row.input.value;
			row.reset = row.wrapper?.querySelector('[data-seo-reset]');
			row.use = row.wrapper?.querySelector('[data-seo-use]');
			row.undo = row.wrapper?.querySelector('[data-seo-undo]');
			row.fallback = source[row.key] ?? (manual(row) ? '' : defaults[fields.indexOf(row)]);
			row.label = source.sources?.[row.key] || row.origin.textContent;
			row.saved = row.origin.textContent;
			row.previous = null;
		}
		let updating = false, unverified = false;
		function sync() {
			for (const row of fields) {
				const custom = manual(row);
				const fixed = row.input.readOnly;
				const stored = row.input.value.replace(/<[^>]+>/g,'').trim().replace(/\s+/g,' ');
				const value = custom || fixed ? (row.resolved ?? stored) : row.fallback;
				row.result.textContent = value || row.empty;
				row.origin.textContent = fixed ? row.saved : custom ? '自定义' : row.label;
				row.origin.dataset.manual = custom ? '1' : '0';
				if (row === fields[0]) titleLength = length(value);
				else descriptionLength = length(value);
				if (fixed) continue;
				if (!custom) row.input.placeholder = row.fallback || row.empty;
				if (row.reset) row.reset.hidden = !custom;
				if (row.use) {
					row.use.hidden = custom || !row.fallback;
					row.use.disabled = updating || unverified;
				}
				if (row.undo) row.undo.hidden = row.previous === null;
			}
			if (group) {
				const count = fields.filter(manual).length;
				group.querySelector('[data-seo-count]').textContent = count ? count + ' 项自定义' : '自动跟随';
			}
			if (editor) {
				parent.dispatchEvent(new CustomEvent('llq:search-display', {detail:{
					title:titleLength ? title.textContent : '', description:descriptionLength ? desc.textContent : ''
				}}));
			}
			if(index)root.querySelector('[data-index]').hidden=!(index.type==='checkbox'?index.checked:index.value==='1');
			measure();
		}
		function change(row, next, undo) {
			const previous = row.input.value;
			row.previous = undo ? null : previous;
			changing = true;
			try {
				row.input.value = next;
				for (const type of ['input','change']) row.input.dispatchEvent(new Event(type,{bubbles:true}));
			} finally { changing = false; }
			if (message) message.textContent = undo ? '已撤销本次操作。' :
				next ? '已放入编辑框。保存后使用自定义内容。' : '保存后将随内容自动更新。';
			row.input.focus();
			if (next && !undo) row.input.select();
		}
		for (const row of fields) {
			if (row.input.readOnly) continue;
			row.reset?.addEventListener('click', () => change(row, '', false));
			row.use?.addEventListener('click', () => {
				if (!updating && !unverified && !manual(row) && row.fallback) change(row, row.fallback, false);
			});
			row.undo?.addEventListener('click', () => {
				if (row.previous !== null) change(row, row.previous, true);
			});
			row.input.addEventListener('input', () => {
				row.resolved = null;
				// A second save in the same editor can intentionally restore the original value.
				const initial = row.wrapper?.querySelector('[data-seo-initial]');
				if (initial) initial.value = '';
				if (!changing) {
					row.previous = null;
					if (message) message.textContent = '留空会随内容更新。自定义后请保存。';
				}
				if (editor && !manual(row) && !row.fallback) {
					row.label = '等待核对';
					root.dataset.phase = '正在恢复自动预览';
				}
				sync();
			});
		}
		index?.addEventListener('change',sync);
		function pending() {
			updating = true;
			root.dataset.phase = '正在核对';
			sync();
		}
		function apply(result) {
			updating = false;
			unverified = !result;
			if (!result) {
				root.dataset.phase = '自动预览未更新，请重新核对';
				for (const row of fields) if (row.use) row.use.disabled = true;
				measure();
				return;
			}
			for (const row of fields) {
				// Keep the last real automatic value separate from manual text.
				if (!editor || !manual(row)) {
					row.fallback = result[row.key] || '';
					row.label = result.sources[row.key];
					if (row.label === '正文提取' && parent.closest('[data-llq-builder]')) row.label = '当前画布';
				} else {
					row.resolved = result[row.key];
				}
			}
			root.dataset.phase = '';
			sync();
		}
		if (editor) {
			parent.addEventListener('llq:preview-pending',pending);
			parent.addEventListener('llq:preview',e=>apply(e.detail));
			parent.addEventListener('llq:seo-saved',()=>{
				for (const row of fields) row.previous = null;
				if (message) message.textContent = '留空会随内容更新。自定义后请保存。';
				sync();
			});
		}
		if (root.dataset.termId) {
			const name = parent.querySelector('[name="name"]');
			const description = parent.querySelector('[name="description"]');
			const nonce = parent.querySelector('[name="_llq_term_nonce"]');
			let request, timer, serial = 0;
			if (name && description && nonce && window.ajaxurl) {
				const checkTerm = () => {
					const run = ++serial;
					clearTimeout(timer);
					request?.abort();
					pending();
					timer = setTimeout(async () => {
						const controller = request = new AbortController();
						const timeout = setTimeout(()=>controller.abort(), 12000);
						try {
							const body = new URLSearchParams({action:'llq_term_preview',id:root.dataset.termId,
								nonce:nonce.value,name:name.value,description:description.value});
							const response = await fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',mode:'same-origin',
								body,redirect:'error',signal:controller.signal});
							const json = await response.json();
							if (serial === run) apply(response.ok && json.success ? json.data : null);
						} catch (error) {
							if (serial === run) apply(null);
						} finally { clearTimeout(timeout); }
					},550);
				};
				for (const el of [name,description]) el.addEventListener('input',checkTerm);
			}
		}
		sync();
		window.addEventListener('pageshow',event=>{ if (event.persisted) sync(); });
		root.querySelectorAll('.llq-serp-switch button').forEach(btn=>btn.addEventListener('click',()=>{
			const key = btn.dataset.engine ? 'engine' : 'view';
			root.dataset[key]=btn.dataset[key];
			btn.parentNode.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b===btn)));
			measure(true);
		}));
		expand.addEventListener('click',()=>{
			const open = root.dataset.expanded!=='true';
			root.dataset.expanded=String(open);
			expand.setAttribute('aria-expanded',String(open));
			expand.textContent=open?'收起全文':'查看全文';
			measure();
		});
		if(window.ResizeObserver)new ResizeObserver(measure).observe(root.querySelector('.llq-serp-result'));
		else window.addEventListener('resize',measure);
		measure();
	});
})();
