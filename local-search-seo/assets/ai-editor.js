(() => {
	'use strict';
	if (!window.fetch || !window.AbortController) return;
	const element = (name, text, className) => {
		const node = document.createElement(name);
		if (className) node.className = className;
		node.textContent = text;
		return node;
	};
	function button(label, handler) {
		const node = element('button', label);
		node.type = 'button';
		node.addEventListener('click', handler);
		return node;
	}

	document.querySelectorAll('[data-llq-ai-tools]').forEach(box => {
		const {postId, nonce, endpoint} = box.dataset;
		if (!endpoint || new URL(endpoint, location.href).origin !== location.origin) return;
		const mode = box.dataset.llqAiTools;
		const intents = JSON.parse(box.dataset.intents);
		const editor = mode === 'audit' ? null : box.closest('.llq-editor-fields');
		const builder = box.closest('[data-llq-builder]');
		const fieldNames = {title: '搜索标题', description: '页面描述', keywords: '目标词', intent: '读者意图'};
		const field = key => editor?.querySelector('#local-seo-' + (key === 'keywords' ? 'focus' : key));
		const get = key => box.querySelector('[data-ai-' + key + ']');
		const open = get('open'), sheet = box.querySelector('.llq-ai-sheet');
		const choices = Array.from(box.querySelectorAll('[data-ai-feature]'));
		const excerpt = get('excerpt'), output = get('results'), status = get('status');
		const selected = () => choices.filter(node => node.checked).map(node => node.dataset.aiFeature);
		const undo = new Map(), expected = new Map();
		let preview, busy = false, lastInput = '', applying = false;
		const inputKey = () => JSON.stringify([excerpt.value, selected()]);

		function message(text, error = false) {
			status.textContent = text;
			status.classList.toggle('llq-ai-error', error);
		}
		function controls() {
			const count = Array.from(excerpt.value).length;
			const invalid = !excerpt.value.trim() || count > 3200;
			const repeat = lastInput === inputKey();
			for (const node of choices) node.disabled = busy;
			excerpt.readOnly = busy;
			get('refresh').disabled = busy;
			get('run').disabled = busy || !selected().length || invalid;
			get('run').textContent = repeat ? '优先读取缓存' : '发送并分析';
			get('force').hidden = !repeat;
			get('force').disabled = busy || !preview?.remaining;
			get('count').textContent = count + ' / 3200 字符';
			excerpt.setAttribute('aria-invalid', String(invalid));
			if (!preview) return;
			// This estimate is for the reviewed fields only. Actual usage comes from the provider.
			const text = Object.values({...preview.sample, body: excerpt.value}).join('');
			const size = Array.from(text).length;
			const ascii = (text.match(/[\x00-\x7F]/g) || []).length;
			const low = Math.ceil(ascii / 4) + size - ascii;
			const high = Math.ceil(ascii / 3) + (size - ascii) * 2;
			get('estimate').textContent = '输入 ' + size + ' 字符，粗估 ' + low + '–' + high +
				' tokens（不含系统提示）。输出上限 ' + preview.max_tokens + ' tokens。今日剩余 ' +
				preview.remaining + ' / ' + preview.limit + ' 次，费用以服务商账单为准。';
		}

		function sameDocument() {
			const current = builder ? window.elementor?.documents?.getCurrent?.()?.id :
				editor && window.wp?.data?.select('core/editor')?.getCurrentPostId?.();
			return !current || String(current) === postId;
		}
		function syncField(key, value) {
			const target = field(key);
			applying = true;
			try {
				target.value = value;
				for (const type of ['input', 'change']) target.dispatchEvent(new Event(type, {bubbles: true}));
				expected.set(key, target.value);
				const current = output.querySelector('[data-ai-current="' + key + '"]');
				if (current) current.textContent = '当前值 · ' + display(key, target.value);
			} finally { applying = false; }
		}
		function writable(key) {
			const target = field(key);
			if (!target || target.readOnly || target.disabled || !sameDocument() || target.value !== expected.get(key)) {
				message('页面或字段已有新改动，未覆盖。请先保存，再重新读取本站。', true);
				return false;
			}
			return true;
		}
		function undoRow() {
			const area = get('undo');
			area.replaceChildren();
			area.hidden = !undo.size;
			if (area.hidden) return;
			area.append(element('span', mode === 'builder' ? '已填入，需保存 SEO 设置' : '已填入，需保存页面'));
			for (const [key, value] of undo) {
				const revert = button('还原' + fieldNames[key], () => {
					if (!writable(key)) return;
					syncField(key, value);
					undo.delete(key);
					undoRow();
					message('已还原' + fieldNames[key] + '。');
					get('open').focus({preventScroll: true});
				});
				revert.dataset.aiRevert = key;
				area.append(revert);
			}
		}
		function manualChange(e) {
			if (applying) return;
			for (const key of expected.keys()) {
				if (field(key) !== e.target || e.target.value === expected.get(key)) continue;
				expected.delete(key);
				undo.delete(key);
				const current = output.querySelector('[data-ai-current="' + key + '"]');
				if (current) current.textContent = '该字段已手动修改，建议仅供参考。';
				undoRow();
			}
		}
		editor?.addEventListener('input', manualChange);
		editor?.addEventListener('change', manualChange);
		if (builder) {
			new MutationObserver(() => {
				expected.clear();
				undo.clear();
				undoRow();
				if (!output.hidden) message('SEO 设置已保存，重新读取本站后可再分析。');
			}).observe(builder, {attributes: true, attributeFilter: ['data-signature']});
		}
		function display(key, value) {
			return key === 'intent' ? intents[value] || '未指定' : value || '未手填';
		}
		function apply(key, value) {
			if (!writable(key)) return;
			const target = field(key);
			if (target.value === value) return message('与当前' + fieldNames[key] + '相同。');
			const initial = key === 'intent' ? Array.from(target.options).find(opt => opt.defaultSelected)?.value || '' : target.defaultValue;
			if (!undo.has(key) && target.value !== initial &&
				!window.confirm('“' + fieldNames[key] + '”已在编辑器中改动。用该建议替换未保存的值？')) return;
			if (!undo.has(key)) undo.set(key, target.value);
			syncField(key, value);
			undoRow();
			message('已填入' + fieldNames[key] + '，请核对后保存。');
		}

		function suggestions(key, values, reason) {
			const group = element('div', '', 'llq-ai-group');
			group.append(element('h4', fieldNames[key]));
			const target = field(key);
			const before = target ? target.value : preview.sample[key === 'keywords' ? 'focus' : key];
			const current = element('p', '当前值 · ' + display(key, before), 'llq-ai-current');
			current.dataset.aiCurrent = key;
			if (target || before) group.append(current);
			if (editor?.querySelector('[data-routed]')?.dataset.routed.split(' ').includes(key)) {
				group.append(element('p', '该字段由其他组件负责，本站仅保存。', 'llq-ai-note'));
			}
			if (reason) group.append(element('p', reason));
			for (const value of values) {
				const row = element('div', '', 'llq-ai-candidate');
				row.append(element('span', display(key, value)));
				if (target && !target.readOnly && !target.disabled) {
					const use = button('采用', () => apply(key, value));
					use.dataset.aiApply = key;
					use.setAttribute('aria-label', '采用' + fieldNames[key] + ' · ' + display(key, value));
					row.append(use);
				}
				group.append(row);
			}
			output.append(group);
		}
		function diagnosis(rows) {
			const group = element('div', '', 'llq-ai-group');
			group.append(element('h4', '内容诊断'));
			if (!rows.length) group.append(element('p', '本次未返回有原文依据的问题。'));
			for (const row of rows) {
				const issue = element('div', '', 'llq-ai-finding');
				issue.append(element('strong', row.issue), element('blockquote', row.quote), element('p', row.suggestion));
				group.append(issue);
			}
			output.append(group);
		}
		function showResults(data, keys) {
			output.replaceChildren();
			const label = data.cached ? '已复用缓存 · 本次未调用模型' :
				Number.isInteger(data.tokens) ? '本次用量 ' + data.tokens + ' tokens' : '服务商未返回用量';
			output.append(element('h3', '分析建议'), element('p', label, 'llq-ai-note'));
			for (const key of keys) {
				const item = data.results[key];
				if (key === 'diagnosis') diagnosis(item);
				else if (key === 'intent' && intents[item.type]) suggestions(key, [item.type], item.reason);
				else if (Array.isArray(item)) suggestions(key, item);
			}
			output.hidden = false;
			get('inputs').open = false;
			if (!sheet.hidden) output.focus();
		}
		function showPreview(data) {
			preview = data;
			lastInput = '';
			for (const node of box.querySelectorAll('[data-ai-value]')) node.textContent = data.sample[node.dataset.aiValue] || '—';
			excerpt.value = data.sample.body;
			get('model').textContent = data.model;
			get('base').textContent = data.base;
			get('note').textContent = (data.truncated ? '正文已截取。' : '') + (data.redacted ? '已遮盖部分信息。' : '') +
				'仅改本次摘录，不改原文。请移除个人信息和密钥。';
			get('review').hidden = false;
			get('inputs').open = true;
			output.hidden = true;
			message('');
		}
		async function request(run, force = false) {
			if (busy) return;
			if (!sameDocument()) return message('当前编辑的页面已切换，请刷新后再分析。', true);
			const keys = selected();
			const body = new URLSearchParams({action:'llq_ai_seo', nonce, post_id:postId, operation:run ? 'run' : 'preview'});
			if (run) {
				if (!preview || get('run').disabled) return;
				const tasks = choices.filter(node => node.checked).map(node => node.closest('label').textContent.trim()).join('、');
				const prompt = force ? '跳过缓存并再次调用模型？本次可能额外计费。' :
					'优先复用 30 分钟内的相同结果。无缓存时将发送已核对的字段和摘录，可能计费。是否继续？';
				if (!window.confirm(tasks + '\n' + preview.base + '\n' + preview.model + '\n\n' + prompt)) return;
				body.set('features', keys.join(','));
				body.set('stamp', preview.stamp);
				body.set('body', excerpt.value);
				body.set('confirmed', 'yes');
				if (force) body.set('force', 'yes');
				for (const key of keys) {
					if (field(key)) expected.set(key, field(key).value);
				}
			} else if (preview && excerpt.value !== preview.sample.body && !window.confirm('重新读取将替换本次摘录，是否继续？')) return;
			busy = true;
			controls();
			output.hidden = true;
			box.setAttribute('aria-busy', 'true');
			message(run ? '正在分析…' : '正在读取已保存内容…');
			const controller = new AbortController();
			const timeout = setTimeout(() => controller.abort(), 55000);
			try {
				const response = await fetch(endpoint, {method:'POST', body, credentials:'same-origin', mode:'same-origin', redirect:'error',
					cache:'no-store', signal:controller.signal});
				const reply = await response.json();
				if (!response.ok || !reply.success) {
					if (preview && Number.isInteger(reply.data?.remaining)) preview.remaining = reply.data.remaining;
					message(typeof reply.data?.message === 'string' ? reply.data.message : '无法完成请求，请刷新后重试。', true);
					return;
				}
				if (!run) return showPreview(reply.data);
				lastInput = inputKey();
				preview.remaining = reply.data.remaining;
				showResults(reply.data, keys);
				message('分析完成。');
			} catch (error) {
				message(run ? '未收到有效结果。请求可能已计费，请先核对用量。' : '无法读取页面，请刷新后重试。', true);
			} finally {
				clearTimeout(timeout);
				busy = false;
				box.removeAttribute('aria-busy');
				controls();
			}
		}

		function toggle(show) {
			sheet.hidden = !show;
			open.setAttribute('aria-expanded', String(show));
			get('caption').textContent = show ? '收起' : '预览发送内容';
			if (show && !preview) request(false);
		}
		open.addEventListener('click', () => toggle(sheet.hidden));
		get('refresh').addEventListener('click', () => request(false));
		get('run').addEventListener('click', () => request(true));
		get('force').addEventListener('click', () => request(true, true));
		for (const type of ['input', 'change']) {
			box.addEventListener(type, e => {
				// Do not schedule editor checks for a private AI-only excerpt.
				e.stopPropagation();
				if (e.target === excerpt || e.target.matches('[data-ai-feature]')) {
					if (lastInput !== inputKey()) output.hidden = true;
					message('');
					controls();
				}
			});
		}
		box.addEventListener('keydown', e => {
			if (e.isComposing) return;
			if (e.key === 'Escape' && !sheet.hidden) {
				e.stopPropagation();
				toggle(false);
				open.focus();
			} else if (e.key === 'Enter') {
				e.stopPropagation();
				if (!e.target.closest('button, textarea, a, summary')) e.preventDefault();
			}
		});
		box.hidden = false;
	});
})();
