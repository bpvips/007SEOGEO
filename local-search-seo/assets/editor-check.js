(function () {
	'use strict';
	const panel = document.querySelector('[data-llq-draft]');
	if (!panel) return;
	const shell = panel.closest('[data-llq-builder]');
	document.querySelectorAll('[data-focus-choice]').forEach(button => {
		button.addEventListener('click', () => {
			const input = button.closest('.llq-editor-fields')?.querySelector('#local-seo-focus');
			if (!input) return;
			input.value = button.textContent;
			input.dispatchEvent(new Event('input', {bubbles:true}));
			input.focus();
		});
	});
	const endpoint = shell?.dataset.endpoint || window.ajaxurl;
	if (!endpoint || new URL(endpoint, location.href).origin !== location.origin) return;
	const form = panel.closest('.llq-editor-fields');
	const field = key => form.querySelector('#local-seo-' + key);
	const state = panel.querySelector('[data-check-state]');
	const routing = form.querySelector('[data-routed]');
	if (routing) {
		routing.dataset.routed.split(' ').forEach(key => {
			const input = field(key);
			if (!input) return;
			const label = form.querySelector('label[for="' + input.id + '"]') || input.closest('label');
			if (!label) return;
			const badge = document.createElement('small');
			badge.className = 'llq-local-only';
			badge.textContent = '仅保存 · 不输出';
			label.insertBefore(badge, label.contains(input) ? input : null);
		});
	}
	const output = panel.querySelector('[data-check-output]');
	const preview = panel.querySelector('[data-check-preview]');
	const id = Number(panel.dataset.llqDraft);
	let timer, active, sequence = 0, last, visible = false;
	const data = window.wp && wp.data;
	const blockMode = !shell && document.body.classList.contains('block-editor-page') && data;
	const store = () => blockMode && data.select('core/editor');
	const visual = () => window.tinymce && tinymce.get('content');
	const adapter = shell && window.llqCanvasEditor?.(shell, id, schedule);
	if (shell && !adapter) return;
	function current() {
		if (adapter) return adapter.read();
		const source = store();
		const editor = visual();
		const text = document.getElementById('content');
		if (blockMode && (!source || Number(source.getCurrentPostId()) !== id)) return null;
		const get = (key, selector) => source ? source.getEditedPostAttribute(key) : document.querySelector(selector)?.value;
		// While TinyMCE is mounting its empty iframe, the WordPress source still holds the saved post.
		const visualReady = editor && editor.initialized !== false && !editor.isHidden();
		const body = source ? source.getEditedPostContent() : (visualReady ? editor.getContent() : text?.value);
		return {
			name: get('title', '#title') || '', body: body || '', excerpt: get('excerpt', '#excerpt') || '',
			title: field('title').value, description: field('description').value,
			focus: field('focus').value, related: field('related')?.value || '', intent: field('intent')?.value || '', canonical: field('canonical').value, noindex: field('noindex').value,
			priority: form.querySelector('[name="local_search_seo[priority]"][type="checkbox"]').checked ? '1' : '0'
		};
	}
	function showState(text, tone) {
		state.textContent = text;
		panel.dataset.tone = tone;
	}
	function element(tag, text, cls) {
		const el = document.createElement(tag);
		if (cls) el.className = cls;
		el.textContent = text;
		return el;
	}
	function focusField(key) {
		const input = field(key);
		const group = input.closest('details');
		if (group) group.open = true;
		input.focus();
		input.scrollIntoView({block:'center'});
	}
	function locate(point) {
		if (adapter) return adapter.locate(point);
		const selector = point.kind === 'paragraph' ? 'p' : point.kind === 'image' ? 'img' : 'h1,h2,h3,h4,h5,h6';
		const matches = node => node && (point.kind === 'image' ? !node.hasAttribute('alt') :
			node.tagName === (point.kind === 'paragraph' ? 'P' : 'H' + point.level) && node.textContent.trim().replace(/\s+/g, ' ').startsWith(point.text));
		if (store()) {
			const blocks = data.select('core/block-editor');
			const name = point.kind === 'image' ? 'core/image' : point.kind === 'paragraph' ? 'core/paragraph' : 'core/heading';
			const candidates = blocks.getClientIdsWithDescendants().filter(client => blocks.getBlockName(client) === name);
			const doc = document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
			const canvas = doc.querySelector('.is-root-container, .editor-styles-wrapper');
			const first = canvas?.querySelectorAll(selector)[point.index - 1];
			let client = first && matches(first) && first.closest('[data-block]')?.dataset.block;
			let node = client && first;
			// Native heading blocks are also addressable when the editor canvas is not mounted.
			if (!client && (point.kind === 'heading' || point.kind === 'paragraph')) {
				const candidate = candidates[point.index - 1];
				const block = candidate && blocks.getBlock(candidate);
				if (!block || (point.kind === 'heading' && (block.attributes.level || 2) !== point.level) || !point.text) return false;
				const blockNode = doc.querySelector('[data-block="' + candidate + '"]');
				const label = blockNode?.textContent || block.attributes.content?.text || block.attributes.content;
				if (typeof label !== 'string' || !label.trim().replace(/\s+/g, ' ').startsWith(point.text)) return false;
				client = candidate;
				node = blockNode;
			}
			if (!client) return false;
			data.dispatch('core/block-editor').selectBlock(client);
			if (node) {
				node.focus({preventScroll:true});
				node.scrollIntoView({block:'center'});
			}
			return true;
		}
		const editor = visual();
		if (editor && !editor.isHidden()) {
			const node = editor.getBody().querySelectorAll(selector)[point.index - 1];
			if (!matches(node)) return false;
			editor.focus();
			editor.selection.select(node);
			node.scrollIntoView({block:'center'});
			return true;
		}
		const text = document.getElementById('content');
		if (!text) return false;
		// In source mode, only select an unambiguous match. Never edit the underlying HTML.
		let needle = point.text;
		if (point.kind === 'image') {
			const candidates = text.value.match(/<img(?=[\s/>])/ig);
			if (point.index !== 1 || candidates?.length !== 1) return false;
			needle = candidates[0];
		}
		if (!needle) return false;
		let pos = text.value.indexOf(needle);
		if (point.kind === 'paragraph' && /<p[\s>]/i.test(text.value)) {
			// A repeated excerpt is ambiguous globally. Check the exact paragraph start and ordinal.
			if (/<!--|<(?:script|style|pre|code|form|template|svg)\b/i.test(text.value)) return false;
			const starts = Array.from(text.value.matchAll(/<p(?:\s[^<>]*)?>\s*/gi));
			const start = starts[point.index - 1];
			if (!start) return false;
			pos = start.index + start[0].length;
			if (!text.value.startsWith(needle,pos)) return false;
		} else if (pos === -1 || pos !== text.value.lastIndexOf(needle)) return false;
		text.focus();
		text.setSelectionRange(pos, pos + needle.length);
		return true;
	}
	function render(result) {
		const urgent = result.issues.filter(issue => issue.urgent);
		const other = result.issues.filter(issue => !issue.urgent);
		const sorted = urgent.concat(other.filter(issue => issue.target !== 'body'), other.filter(issue => issue.target === 'body'));
		const metrics = panel.querySelector('[data-check-metrics]');
		metrics.replaceChildren();
		if (result.metrics) {
			const info = result.metrics;
			for (const [label, value] of [['段落',info.paragraphs],['标题',info.headings],['图片',info.images],['内链目标',info.links >= 500 ? '500+' : info.links]]) {
				metrics.append(element('span', label + ' ' + value));
			}
			const analysis = info.analysis;
			if (analysis?.intent) metrics.append(element('small', analysis.intent));
			if (analysis?.terms?.length) {
				const review = element('details', '', 'llq-topic-review');
				review.append(element('summary', '查看目标词分布 · ' + analysis.terms.length));
				analysis.terms.forEach(row => {
					const line = element('p', '');
					line.append(element('strong', row.term), document.createTextNode(' · ' + (row.hits.join('、') || '未找到原文')));
					review.append(line);
				});
				review.append(element('small', '按原文匹配，网址只看已保存的别名。无需刻意重复用词。'));
				metrics.append(review);
			}
			const topics = Object.entries(info.topic);
			if (topics.length && !analysis?.terms?.length) {
				const found = topics.filter(([,hit]) => hit).map(([label]) => label);
				metrics.append(element('small', '目标词原文' + (found.length ? '出现在' + found.join('、') : '未在检查范围内找到') + '。同义表达可保留。'));
			}
		}
		const count = sorted.length;
		const summary = [urgent.length && urgent.length + ' 项需处理', other.length && other.length + ' 项建议'].filter(Boolean).join(' · ');
		showState(count ? summary :
			(result.notes.length ? '部分可查' : '当前输入未发现问题'),
			urgent.length ? 'urgent' : count ? 'review' : result.notes.length ? 'neutral' : 'good');
		output.replaceChildren();
		form.dispatchEvent(new CustomEvent('llq:preview',{detail:result}));
		preview.replaceChildren();
		preview.append(element('strong', result.title || '标题待填写'), element('p', result.description || '描述待补充'),
			element('small', '标题 ' + Array.from(result.title).length + ' 字 · ' + result.source + ' ' + Array.from(result.description).length + ' 字'));
		const more = element('details','', 'llq-draft-more');
		more.append(element('summary', '另有 ' + (count - 2) + ' 项检查结果'));
		sorted.forEach(function (issue, index) {
			const row = element('div', '', 'llq-draft-row');
			const content = element('div', '');
			const point = issue.point;
			content.append(element('strong', issue.label + (point.count > 1 ? '（' + point.count + ' 处）' : '')));
			if (point.label) content.append(element('span', point.label, 'llq-draft-point'));
			content.append(element('p', issue.tip));
			row.append(content);
			if (issue.target !== 'body' || point.label) {
				const btn = element('button', issue.target === 'body' ? '定位' : '去修改', 'button button-small');
				btn.type = 'button';
				btn.setAttribute('aria-label', btn.textContent + ' · ' + issue.label);
				btn.addEventListener('click', function () {
					if (issue.target !== 'body') return focusField(issue.target);
					const draft = current();
					if (!draft || !last || draft.body !== last.body || !locate(point)) {
						btn.replaceWith(element('small', '请按左侧位置在正文中核对。'));
					}
				});
				row.append(btn);
			}
			(index < 2 ? output : more).append(row);
		});
		if (count > 2) output.append(more);
		result.notes.forEach(note => output.append(element('p', note, 'llq-draft-note')));
		const title = form.querySelector('[data-llq-title-preview]');
		if (title) title.textContent = result.title || '标题待填写';
		const hint = form.querySelector('[data-llq-baidu-hint]');
		if (hint) hint.textContent = '32 字仅为编辑参考，请优先准确表达主题。';
	}
	function clear(message) {
		last = null;
		const title = form.querySelector('[data-llq-title-preview]');
		if (title) title.textContent = field('title').value.trim() || '当前预览不可用';
		output.replaceChildren();
		panel.querySelector('[data-check-metrics]').replaceChildren();
		form.dispatchEvent(new CustomEvent('llq:preview',{detail:null}));
		preview.replaceChildren();
		showState(message, 'neutral');
	}
	async function run(force) {
		if (!visible && !force) return;
		clearTimeout(timer);
		const fields = current();
		if (!fields) return clear(adapter ? '等待原页面画布，请确认正在编辑此页。' : '编辑器尚未就绪，请重试');
		if (!force && last && Object.keys(fields).every(key => fields[key] === last[key])) return;
		const token = ++sequence;
		if (active) active.abort();
		if (new Blob([fields.body]).size > Number(panel.dataset.limit)) return clear('正文超过 512 KiB，请保存后做网站检查');
		last = fields;
		const request = active = new AbortController();
		const deadline = setTimeout(() => request.abort(), 15000);
		form.dispatchEvent(new CustomEvent('llq:preview-pending'));
		showState('正在核对当前输入…', 'neutral');
		try {
			const body = new URLSearchParams(Object.assign({action:'llq_editor_check', id, nonce:panel.dataset.nonce}, fields));
			const response = await fetch(endpoint, {method:'POST', body, credentials:'same-origin', signal:request.signal, redirect:'error'});
			if (token !== sequence) return;
			if (response.status === 403) return clear('权限或登录状态已变更，请刷新页面');
			if (response.status === 413) return clear('输入过长，请缩短字段或保存后检查');
			const result = await response.json();
			if (!response.ok || !result.success) throw new Error();
			if (token === sequence) {
				const latest = current();
				if (latest && Object.keys(fields).every(key => fields[key] === latest[key])) render(result.data);
				else schedule();
			}
		} catch (err) {
			if (token === sequence) clear('未能完成检查，请重试');
		} finally {
			clearTimeout(deadline);
			if (active === request) active = null;
		}
	}
	function schedule() {
		if (!visible) return;
		if (active) {
			++sequence;
			active.abort();
			active = null;
			last = null;
		}
		clearTimeout(timer);
		timer = setTimeout(() => run(false), 700);
	}
	document.addEventListener('input', function (e) {
		if (e.target.closest('#llq-editor-seo, #llq-builder-fields, #title, #excerpt, #content, .editor-post-text-editor')) schedule();
	});
	if (!blockMode && !adapter) {
		window.addEventListener('load', schedule, {once:true});
	}
	form.addEventListener('change', function (e) { if (e.target.closest('#llq-editor-seo')) schedule(); });
	panel.querySelector('[data-check-refresh]').addEventListener('click', () => run(true));
	if (blockMode) {
		let previous = [];
		data.subscribe(function () {
			if (!visible) return;
			const source = store();
			if (!source) return;
			// Serialize content only after the pause, not on every cursor or sidebar change.
			const next = [source.getEditedPostAttribute('title'), source.getEditedPostAttribute('excerpt'),
				data.select('core/block-editor')?.getBlocks(), source.getCurrentPostId()];
			if (next.some((value,index) => value !== previous[index])) {
				previous = next;
				schedule();
			}
		});
	} else if (!adapter && window.jQuery) {
		const bind = editor => {
			if (editor?.id !== 'content') return;
			editor.on('input change Undo Redo SetContent init show hide', schedule);
			schedule();
		};
		bind(visual());
		window.jQuery(document).on('tinymce-editor-init.llqDraft', (e, editor) => bind(editor));
	}
	panel.hidden = false;
	form.classList.add('llq-live-ready');
	if (adapter) {
		shell.addEventListener('llq-visibility', () => {
			visible = !form.hidden;
			if (visible) { schedule(); return; }
			clearTimeout(timer);
			++sequence;
			active?.abort();
			active = null;
			last = null;
		});
	} else if (window.IntersectionObserver) {
		new IntersectionObserver(function (entries) {
			visible = entries[0].isIntersecting;
			if (visible) schedule();
			else if (active || timer) {
				clearTimeout(timer);
				++sequence;
				active?.abort();
				active = null;
				last = null;
			}
		}, {rootMargin:'160px'}).observe(form);
	} else {
		visible = true;
		schedule();
	}
})();

(() => {
	'use strict';
	document.querySelectorAll('[data-links-id]').forEach(box=>{
		const btn=box.querySelector('[data-find-links]');
		const out=box.querySelector('[data-matches]');
		const endpoint=box.closest('[data-llq-builder]')?.dataset.endpoint || window.ajaxurl;
		btn.addEventListener('click',async()=>{
			btn.disabled=true;
			out.textContent='正在核对正文…';
			try{
				const r=await fetch(endpoint,{method:'POST',mode:'same-origin',credentials:'same-origin',body:new URLSearchParams({action:'llq_link_matches',id:box.dataset.linksId,nonce:box.dataset.linkNonce})});
				const j=await r.json();
				if(!j.success){out.textContent=typeof j.data==='string'?j.data:'无权限或页面已变化，请刷新。';return;}
				out.textContent=j.data.items.length?'请先保存编辑器改动，再打开链接预览。':'当前范围未发现可以安全插入的原句。';
				for(const item of j.data.items){
					const row=document.createElement('div');
					const link=document.createElement('a');
					link.href=item.url;link.target='_blank';link.rel='noopener';
					link.textContent=(item.priority?'重点页 · ':'')+item.name;
					const txt=document.createElement('p');
					txt.textContent='「'+item.word+'」 · '+item.snippet;
					row.append(link,txt);
					if(j.data.endpoint){
						const preview=document.createElement('button');
						preview.className='button button-small';preview.type='button';preview.textContent='检查目标并预览内链 ↗';
						preview.addEventListener('click',()=>{
							const f=document.createElement('form');
							f.method='post';f.target='_blank';f.rel='noopener';f.action=j.data.endpoint;
							for(const [name,value] of Object.entries({action:'llq_maintenance',command:'link_preview',_llq_nonce:j.data.ticket,source:box.dataset.linksId,target:item.target,phrase:item.word})){
								const h=document.createElement('input');h.type='hidden';h.name=name;h.value=value;f.append(h);
							}
							document.body.append(f);f.submit();f.remove();
						});
						row.append(preview);
					}
					out.append(row);
				}
			}catch(_){out.textContent='未能读取候选，请刷新重试。';}
			finally{btn.disabled=false;}
		});
	});
})();
