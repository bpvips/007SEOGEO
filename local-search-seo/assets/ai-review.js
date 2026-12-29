/* Keep candidate URLs local. References in a request are renumbered in the order reviewed. */
(() => {
	'use strict';
	function node(tag, text = '', cls = '') {
		const el = document.createElement(tag);
		el.textContent = text;
		if (cls) el.className = cls;
		return el;
	}
	function link(url, title) {
		const el = node('a', title);
		try {
			const site = new URL(url);
			if (['https:', 'http:'].includes(site.protocol)) {
				el.href = site.href;
				el.target = '_blank';
				el.rel = 'noopener noreferrer';
			}
		} catch (_) { /* Missing local address. */ }
		return el;
	}
	function action(title, run) {
		const el = node('button', title);
		el.type = 'button';
		el.addEventListener('click', run);
		return el;
	}

	window.llqAiReview = (box, sourceButton) => {
		const get = name => box.querySelector('[data-ai-' + name + ']');
		const {postId, nonce, endpoint, linkEndpoint, linkNonce} = box.dataset;
		const card = get('related'), pages = get('pages'), note = get('related-note');
		const log = get('log'), items = get('log-items');
		const count = get('related-count');
		let candidates = [], picked = [], ticket = '', reading = false;

		function populate(rows) {
			if (!card) return;
			candidates = rows;
			pages.replaceChildren();
			rows.forEach((row, i) => {
				const label = node('label');
				const control = document.createElement('input');
				control.type = 'checkbox';
				control.dataset.aiCandidate = String(i + 1);
				const info = node('span');
				info.append(node('strong', row.name));
				if (row.focus) info.append(node('span', '目标词 · ' + row.focus));
				if (row.summary) info.append(node('span', row.summary));
				if (row.linked) info.append(node('small', '已有链接 · 仅供主题对照'));
				label.append(control, info);
				const wrap = node('div', '', 'llq-ai-page');
				const dest = link(row.url, '查看 ↗');
				dest.setAttribute('aria-label', '查看候选页 · ' + row.name);
				wrap.append(label, dest);
				pages.append(wrap);
			});
		}

		function selection(keys, busy) {
			const links = keys.includes('links');
			const compare = keys.includes('overlap');
			picked = [];
			if (!card) return true;
			const wasHidden = card.hidden;
			card.hidden = !links && !compare;
			if (card.hidden) return true;
			if (wasHidden) card.open = true;
			for (const input of pages.querySelectorAll('[data-ai-candidate]')) {
				const row = candidates[Number(input.dataset.aiCandidate) - 1];
				if (row.linked && !compare) input.checked = false;
				input.disabled = busy || (row.linked && !compare);
				if (input.checked) picked.push(row);
			}
			const available = !links || picked.some(row => !row.linked);
			const message = !candidates.length ? '暂无相关的公开页。可核对目标词、可见性和编辑权限。' :
				links && !available ? '请选择至少一篇正文尚未链接的页面。' : '请选择要比较的页面。';
			count.textContent = '已选 ' + picked.length + ' / ' + candidates.length;
			note.textContent = (picked.length && available ? '' : message) + (candidates.length ?
				'仅发送所选页面的名称、目标词、摘要和链接状态，不发送网址和页面 ID。' : '');
			return available && picked.length > 0;
		}
		function refs() {
			return picked.map(row => candidates.indexOf(row) + 1).join(',');
		}
		function extra() {
			return picked.length ? JSON.stringify(picked.map(({name, focus, summary, linked}, i) => ({ref:i+1, name, focus, summary, linked}))) : '';
		}

		// This posts only to the established WordPress link preview and never applies the change.
		function previewLink(row, anchor) {
			if (new URL(linkEndpoint, location.href).origin !== location.origin) return;
			const form = document.createElement('form');
			form.method = 'post';
			form.action = linkEndpoint;
			form.target = '_blank';
			form.rel = 'noopener';
			const values = {action:'llq_maintenance', command:'link_preview', source:postId, target:row.id, phrase:anchor, _llq_nonce:linkNonce};
			for (const [name, value] of Object.entries(values)) {
				const input = document.createElement('input');
				input.type = 'hidden';
				input.name = name;
				input.value = value;
				form.append(input);
			}
			document.body.append(form);
			form.submit();
			form.remove();
		}

		function recommendations(key, rows, output) {
			const links = key === 'links';
			const group = node('div', '', 'llq-ai-group');
			group.dataset.aiCross = key;
			group.append(node('h4', links ? '智能内链' : '潜在主题重叠'));
			if (!rows.length) group.append(node('p', links ? '未找到可明确定位的内链建议。' : '本次选中的页面未发现明确的意图重叠。'));
			if (rows.length && !links) group.append(node('p', '仅对照已选页面的内容，不能据此判断真实搜索排名竞争。', 'llq-ai-note'));
			if (rows.length && links && linkNonce) group.append(node('p', '插入预览使用已保存的原文。请先保存编辑器中的改动。', 'llq-ai-note'));
			rows.forEach((item, i) => {
				const row = picked[item.ref - 1];
				if (!row) return;
				const panel = node('div', '', 'llq-ai-finding');
				const heading = link(row.url, row.name + ' ↗');
				panel.append(heading);
				if (links) panel.append(node('blockquote', item.anchor));
				panel.append(node('p', item.reason));
				if (!links) {
					panel.append(node('p', '建议 · ' + item.action));
				} else {
					const tools = node('div', '', 'llq-ai-actions-row');
					const notice = node('span', '', 'llq-ai-note');
					notice.setAttribute('role', 'status');
					const copy = action('复制网址', async () => {
						try {
							await navigator.clipboard.writeText(row.url);
							notice.textContent = '网址已复制';
						} catch (_) { notice.textContent = row.url; }
					});
					tools.append(sourceButton(item.anchor, i+1), copy);
					if (linkEndpoint && linkNonce) {
						const open = action('检查目标并预览内链 ↗', () => previewLink(row, item.anchor));
						open.dataset.aiLinkPreview = '';
						tools.append(open);
					}
					tools.append(notice);
					panel.append(tools);
				}
				group.append(panel);
			});
			output.append(group);
		}

		// The only adoption data in the native save is a reference to an encrypted recommendation.
		function mark(key, selected) {
			const field = key === 'keywords' ? 'focus' : key;
			box.querySelector('[data-ai-picked="' + field + '"]')?.remove();
			if (!selected || !ticket) return;
			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = 'llq_ai_pick[' + field + ']';
			input.dataset.aiPicked = field;
			input.value = ticket;
			box.append(input);
		}
		async function history() {
			if (!log.open || reading) return;
			reading = true;
			items.textContent = '正在读取本站记录…';
			items.setAttribute('aria-busy', 'true');
			const controller = new AbortController();
			const timeout = setTimeout(() => controller.abort(), 20000);
			try {
				const body = new URLSearchParams({action:'llq_ai_seo',nonce,post_id:postId,operation:'history'});
				const r = await fetch(endpoint, {method:'POST', body, mode:'same-origin', credentials:'same-origin', cache:'no-store', redirect:'error', signal:controller.signal});
				const response = await r.json();
				if (!r.ok || !response.success) throw new Error();
				const data = response.data;
				items.replaceChildren();
				if (data.url) {
					const sample = node('div', '', 'llq-ai-line');
					sample.append(node('span', data.sample ? '最近公开样本 · ' + data.sample : '暂无有效公开样本'),
						link(data.url, '前往公开复检 ↗'));
					items.append(sample);
				}
				if (!data.entries.length) items.append(node('p', '本页暂无分析记录，成功分析后可在此核对。'));
				for (const entry of data.entries) {
					const panel = document.createElement('details');
					const summary = entry.time + ' · 第 ' + entry.part + ' 段 · ' + (entry.tokens === null ? '用量未知' : entry.tokens + ' tokens');
					panel.append(node('summary', summary));
					for (const item of entry.details) {
						const row = node('div', '', 'llq-ai-row');
						const state = node('span', item.state);
						if (item.state === '公开实测一致') state.className = 'llq-ai-verified';
						else if (/不同|重复|缺失|未验证|待复检|后续已变更/.test(item.state)) state.className = 'llq-ai-reviewing';
						row.append(node('strong', item.label), state);
						if (item.text) row.append(node('p',item.text));
						panel.append(row);
					}
					items.append(panel);
				}
				items.append(node('p', '仅自己可见 · 最近 8 次成功分析，最长保留 30 天。清理缓存可能提前移除。', 'llq-ai-note'));
			} catch (_) {
				items.replaceChildren(node('p', '未读取到记录，请检查登录状态。'), action('重试读取记录', history));
			} finally {
				clearTimeout(timeout);
				items.removeAttribute('aria-busy');
				reading = false;
			}
		}
		log.addEventListener('toggle', history);
		return {populate,selection,refs,extra,recommendations,mark,history,record(id) { ticket = id || ''; log.open = false; }};
	};
})();
