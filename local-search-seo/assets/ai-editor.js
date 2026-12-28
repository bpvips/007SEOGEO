(() => {
	'use strict';
	if (!window.fetch || !window.AbortController || !window.llqAiReview) return;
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
		const explain = choices.find(node => node.dataset.aiFeature === 'explain');
		const part = get('part'), checks = get('checks'), locationNote = get('location');
		const excerpt = get('excerpt'), output = get('results'), status = get('status');
		const selected = () => choices.filter(node => node.checked).map(node => node.dataset.aiFeature);
		const undo = new Map(), expected = new Map();
		let preview, busy = false, lastInput = '', applying = false, initialExcerpt = '';
		const review = window.llqAiReview(box, sourceButton);
		const inputKey = () => JSON.stringify([preview?.part, excerpt.value, selected(), review.refs()]);

		function message(text, error = false) {
			status.textContent = text;
			status.classList.toggle('llq-ai-error', error);
		}
		function controls() {
			const count = Array.from(excerpt.value).length;
			const invalid = !excerpt.value.trim() || count > 3200;
			const validPages = review.selection(selected(), busy);
			const repeat = lastInput === inputKey();
			for (const node of choices) node.disabled = busy || (node === explain && !get('no-checks').hidden);
			part.disabled = busy;
			excerpt.readOnly = busy;
			get('refresh').disabled = busy;
			get('run').disabled = busy || !selected().length || invalid || !validPages;
			get('run').textContent = repeat ? '优先读取缓存' : '发送并分析';
			get('force').hidden = !repeat;
			get('force').disabled = busy || !preview?.remaining;
			get('count').textContent = count + ' / 3200 字符';
			excerpt.setAttribute('aria-invalid', String(invalid));
			if (!preview) return;
			// This estimate is for the reviewed fields only. Actual usage comes from the provider.
			if (checks) checks.hidden = !explain.checked;
			const text = Object.values({...preview.sample, body: excerpt.value}).join('') +
				(explain?.checked ? JSON.stringify(preview.checks) : '') + review.extra();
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
					review.mark(key, false);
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
				review.mark(key, false);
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
				for (const key of undo.keys()) review.mark(key, false);
				review.history();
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
			review.mark(key, true);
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
		function selectExcerpt(start, end) {
			get('inputs').open = true;
			excerpt.focus({preventScroll: true});
			excerpt.setSelectionRange(start, end);
			// Selection ranges alone don't scroll a long, wrapped textarea in Chromium.
			if (excerpt.scrollHeight > excerpt.clientHeight) {
				const probe = excerpt.cloneNode(false);
				probe.removeAttribute('id');
				probe.tabIndex = -1;
				probe.style.cssText = 'position:absolute;visibility:hidden;overflow:hidden;box-sizing:border-box;border:0;height:1px;min-height:0';
				probe.style.width = excerpt.clientWidth + 'px';
				probe.value = excerpt.value.slice(0, start + Math.ceil((end - start) / 2));
				excerpt.after(probe);
				excerpt.scrollTop = probe.scrollHeight - excerpt.clientHeight / 2;
				probe.remove();
			}
			excerpt.scrollIntoView({block: 'center'});
		}

		function sourceButton(quote, number) {
			const locate = button('定位原句', () => {
				const start = excerpt.value.indexOf(quote);
				const repeated = start !== excerpt.value.lastIndexOf(quote);
				if (start < 0 || lastInput !== inputKey()) return message('摘录已变更，请重新核对。', true);
				locationNote.textContent = '';
				if (mode !== 'audit' && !repeated && sameDocument()) {
					// A builder may switch documents or detach its frame while this panel is open.
					try {
						if (window.llqAiLocate?.(quote, mode, postId) === true) {
							message('已在当前编辑器中定位原句。');
							return;
						}
					} catch (error) { /* Keep the reviewed excerpt available. */ }
				}
				locationNote.textContent = repeated ? '摘录中有多处相同文字，已选中第一处。请核对上下文。' :
					mode === 'audit' ? '已在本次摘录中选中原句。' : '未能在编辑器中唯一定位，已选中本次摘录中的原句。';
				selectExcerpt(start, start + quote.length);
			});
			locate.dataset.aiLocate = '';
			locate.setAttribute('aria-label', '定位第 ' + number + ' 条原句 · ' + quote);
			return locate;
		}

		function copyButton(replacement, notice, number) {
			const copy = button('复制建议', async () => {
				try {
					await navigator.clipboard.writeText(replacement.textContent);
					notice.textContent = '已复制，正文未改动。';
				} catch (error) {
					if (!replacement.isConnected || output.hidden) return;
					const selection = window.getSelection();
					if (selection) {
						replacement.focus();
						selection.selectAllChildren(replacement);
					}
					notice.textContent = '浏览器限制了剪贴板，请手动复制建议。';
				}
			});
			copy.dataset.aiCopy = '';
			copy.setAttribute('aria-label', '复制第 ' + number + ' 条改写建议');
			return copy;
		}

		function explanations(rows) {
			const group = element('div', '', 'llq-ai-group');
			group.append(element('h4', '问题解读'));
			for (const row of rows) {
				const label = preview.checks[row.code];
				if (typeof label !== 'string') continue;
				const item = element('div', '', 'llq-ai-finding');
				item.dataset.aiExplain = row.code;
				const details = element('dl', '', 'llq-ai-values');
				details.append(element('dt', 'AI 解读'), element('dd', row.meaning),
					element('dt', '下一步'), element('dd', row.action));
				item.append(element('span', '本站检查', 'llq-ai-source'), element('strong', label), details);
				group.append(item);
			}
			output.append(group);
		}

		function rewrites(rows) {
			const group = element('div', '', 'llq-ai-group');
			group.append(element('h4', '正文改写'));
			group.append(element('p', rows.length ? '核对后可复制到原编辑器。不会自动替换正文。' :
				'本次摘录没有可对照的改写建议。', 'llq-ai-note'));
			rows.forEach((row, i) => {
				const item = element('div', '', 'llq-ai-finding');
				item.dataset.aiRewrite = '';
				const compare = element('div', '', 'llq-ai-compare');
				const original = element('div', ''), proposed = element('div', '');
				const replacement = element('p', row.replacement);
				replacement.tabIndex = -1;
				original.append(element('strong', '原句'), element('p', row.quote));
				proposed.append(element('strong', '建议改写'), replacement);
				compare.append(original, proposed);
				const actions = element('div', '', 'llq-ai-actions-row');
				const notice = element('span', '', 'llq-ai-note');
				notice.setAttribute('role', 'status');
				actions.append(sourceButton(row.quote, i + 1), copyButton(replacement, notice, i + 1), notice);
				item.append(compare, element('p', row.reason), actions);
				group.append(item);
			});
			output.append(group);
		}

		function diagnosis(rows) {
			const group = element('div', '', 'llq-ai-group');
			group.append(element('h4', '内容诊断'));
			if (!rows.length) group.append(element('p', '本次未返回有原文依据的问题。'));
			rows.forEach((row, i) => {
				const issue = element('div', '', 'llq-ai-finding');
				issue.append(element('strong', row.issue), element('blockquote', row.quote),
					element('p', row.suggestion), sourceButton(row.quote, i + 1));
				group.append(issue);
			});
			output.append(group);
		}
		function showResults(data, keys) {
			output.replaceChildren();
			const label = data.cached ? '已复用缓存 · 本次未调用模型' :
				Number.isInteger(data.tokens) ? '本次用量 ' + data.tokens + ' tokens' : '服务商未返回用量';
			output.append(element('h3', '分析建议'), element('p', label, 'llq-ai-note'));
			review.record(data.ticket);
			for (const key of keys) {
				const item = data.results[key];
				if (key === 'links' || key === 'overlap') review.recommendations(key, item, output);
				else if (key === 'diagnosis') diagnosis(item);
				else if (key === 'explain') explanations(item);
				else if (key === 'rewrite') rewrites(item);
				else if (key === 'intent' && intents[item.type]) suggestions(key, [item.type], item.reason);
				else if (Array.isArray(item)) suggestions(key, item);
			}
			output.hidden = false;
			get('inputs').open = false;
			if (!sheet.hidden) output.focus();
		}
		function showPreview(data) {
			preview = data;
			review.populate(data.candidates || []);
			lastInput = '';
			preview.part = data.part ?? 0;
			preview.parts = data.parts ?? 1;
			part.replaceChildren();
			for (let n = 0; n < preview.parts; n++) part.add(new Option('第 ' + (n + 1) + ' 段 / 共 ' + preview.parts + ' 段', String(n)));
			part.value = String(preview.part);
			get('part-row').hidden = preview.parts < 2;
			if (explain) {
				const labels = Object.values(data.checks || {});
				checks.querySelector('ul').replaceChildren(...labels.map(label => element('li', label)));
				get('no-checks').hidden = labels.length > 0;
				if (!labels.length && explain.checked) {
					explain.checked = false;
					const fallback = choices.find(node => node !== explain);
					if (fallback && !selected().length) fallback.checked = true;
				}
			}
			for (const node of box.querySelectorAll('[data-ai-value]')) node.textContent = data.sample[node.dataset.aiValue] || '—';
			excerpt.value = data.sample.body;
			initialExcerpt = excerpt.value;
			locationNote.textContent = '';
			get('model').textContent = data.model;
			get('base').textContent = data.base;
			get('note').textContent = (data.parts > 1 ? '正文只发送当前段。' : data.truncated ? '内容已截取。' : '') + (data.redacted ? '已遮盖部分信息。' : '') +
				'编辑摘录不改原文。请移除个人信息和密钥。';
			get('review').hidden = false;
			get('inputs').open = true;
			output.hidden = true;
			message('');
		}
		async function request(run, force = false, nextPart = preview?.part ?? 0) {
			if (busy) return;
			if (!sameDocument()) return message('当前编辑的页面已切换，请刷新后再分析。', true);
			const keys = selected();
			const body = new URLSearchParams({action:'llq_ai_seo', nonce, post_id:postId, operation:run ? 'run' : 'preview', part:String(nextPart)});
			if (run) {
				if (!preview || get('run').disabled) return;
				const tasks = choices.filter(node => node.checked).map(node => node.closest('label').textContent.trim()).join('、');
				const prompt = force ? '跳过缓存并再次调用模型？本次可能额外计费。' :
					'优先复用 30 分钟内的相同结果。无缓存时将发送已核对的字段和摘录，可能计费。是否继续？';
				const segment = preview.parts > 1 ? ' · 第 ' + (preview.part + 1) + ' 段' : '';
				const extra = explain?.checked ? '\n附带本站检查项：' + Object.values(preview.checks).join('、') : '';
				const related = review.refs() ? '\n附带所选 ' + review.refs().split(',').length + ' 页的名称、目标词、摘要与链接状态。' : '';
				if (!window.confirm(tasks + segment + extra + related + '\n' + preview.base + '\n' + preview.model + '\n\n' + prompt)) return;
				body.set('features', keys.join(','));
				if (review.refs()) body.set('refs', review.refs());
				body.set('stamp', preview.stamp);
				body.set('body', excerpt.value);
				body.set('confirmed', 'yes');
				if (force) body.set('force', 'yes');
				for (const key of keys) {
					if (field(key)) expected.set(key, field(key).value);
				}
			} else if (preview && excerpt.value !== initialExcerpt && !window.confirm('重新读取将替换手动修改的摘录，是否继续？')) return;
			const previousResults = !output.hidden;
			let refreshed = false;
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
				if (!run) {
					showPreview(reply.data);
					refreshed = true;
					return;
				}
				lastInput = inputKey();
				preview.remaining = reply.data.remaining;
				showResults(reply.data, keys);
				message(reply.data.ticket ? '分析完成。' : '分析完成，本次未能记录到历史。');
			} catch (error) {
				message(run ? '未收到有效结果。请求可能已计费，请先核对用量。' : '无法读取页面，请刷新后重试。', true);
			} finally {
				clearTimeout(timeout);
				if (!run && !refreshed) output.hidden = !previousResults;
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
		part.addEventListener('change', async () => {
			const next = Number(part.value);
			if (!preview || next === preview.part) return;
			await request(false, false, next);
			part.value = String(preview.part);
		});
		get('run').addEventListener('click', () => request(true));
		get('force').addEventListener('click', () => request(true, true));
		for (const type of ['input', 'change']) {
			box.addEventListener(type, e => {
				// Do not schedule editor checks for a private AI-only excerpt.
				e.stopPropagation();
				if (e.target === excerpt || e.target.matches('[data-ai-feature], [data-ai-candidate]')) {
					if (lastInput !== inputKey()) output.hidden = true;
					locationNote.textContent = '';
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
				if (!e.target.closest('button, textarea, select, a, summary')) e.preventDefault();
			}
		});
		box.hidden = false;
	});
})();
