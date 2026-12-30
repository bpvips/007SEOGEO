(() => {
	'use strict';
	const panel = document.querySelector('[data-llq-image-ai]');
	if (!panel || !window.fetch || !window.AbortController || new URL(panel.dataset.url, location.href).origin !== location.origin) return;
	const scope = panel.closest('section');
	const output = Number(panel.dataset.maxTokens) > 0 ? '每张输出上限 ' + panel.dataset.maxTokens + ' tokens' : '每张输出由模型服务决定';
	const get = k => panel.querySelector('[data-img-' + k + ']');
	const preview = get('preview'), send = get('send'), stop = get('stop'), samples = get('samples'), status = get('status');
	const rows = [];
	let busy = false, paused = false, ready = [], remaining = Number(panel.dataset.remaining);

	function controls() {
		for (const r of rows) {
			if (r.decorative.checked) r.pick.checked = false;
			r.pick.disabled = busy || r.decorative.checked;
			r.decorative.disabled = busy;
		}
		const n = rows.filter(r => r.pick.checked).length;
		preview.disabled = busy || !n;
		preview.textContent = n ? '本地预览 ' + n + ' 张' : '预览所选图片';
		send.hidden = !ready.length || busy;
		send.disabled = ready.length > remaining;
		send.textContent = '确认发送 ' + ready.length + ' 张';
		get('budget').textContent = '今日剩余 ' + remaining + ' 次 · ' + output;
		stop.hidden = !busy;
		stop.disabled = paused;
		panel.setAttribute('aria-busy', String(busy));
	}
	function reset() {
		ready = [];
		samples.replaceChildren();
		status.textContent = '';
		controls();
	}
	function message(r, text) {
		r.reply.replaceChildren();
		r.reply.textContent = text;
		r.reply.hidden = false;
	}
	for (const row of scope.querySelectorAll('[data-image-post]')) {
		const {imagePost:id, imageIndex:index} = row.dataset;
		const pick = row.querySelector('[data-image-choice]');
		const source = row.closest('form')?.querySelector('[name="source[' + id + ']"]');
		if (!pick || !source) continue;
		const r = {
			id,index,pick,source:source.value,
			alt:row.querySelector('input[type="text"]'),
			decorative:row.querySelector('input[name$="[decorative]"]'),
			reply:row.querySelector('[data-image-answer]')
		};
		rows.push(r);
		row.querySelector('[data-image-select]').hidden = false;
		pick.addEventListener('change', reset);
		r.decorative.addEventListener('change', reset);
		row.querySelector('[data-llq-media-alt]')?.addEventListener('click', reset);
	}
	if (!rows.length) {
		panel.hidden = true;
		return;
	}
	// A network response never overwrites a typed field. Adoption is a separate, reversible click.
	function offer(r, data) {
		const use = document.createElement('button');
		use.type = 'button';
		use.className = 'button';
		use.textContent = '填入说明';
		message(r, 'AI 建议 · ' + data.alt + (Number.isInteger(data.tokens) ? '（' + data.tokens + ' tokens）' : ''));
		let previous, applied = false;
		use.addEventListener('click', () => {
			if (busy) return;
			if (r.decorative.checked) {
				status.textContent = '该图已标记为装饰图。要填写描述，请先取消装饰图选项。';
				r.decorative.focus();
				return;
			}
			if (applied) {
				if (r.alt.value !== data.alt) return;
				r.alt.value = previous;
			} else {
				if (r.alt.value && r.alt.value !== data.alt && !window.confirm('用这条建议替换尚未提交的图片说明？')) return;
				previous = r.alt.value;
				r.alt.value = data.alt;
			}
			applied = !applied;
			use.textContent = applied ? '已填入 · 还原' : '填入说明';
			r.alt.focus();
		});
		if (r.onEdit) r.alt.removeEventListener('input', r.onEdit);
		r.onEdit = () => {
			applied = false;
			use.textContent = '填入说明';
		};
		r.alt.addEventListener('input', r.onEdit);
		r.reply.append(use);
	}
	async function request(r, operation, ticket = '') {
		const body = new URLSearchParams({action:'llq_image_alt',nonce:panel.dataset.nonce,post_id:r.id,index:r.index,
			source:r.source,stamp:panel.dataset.stamp,operation,ticket,confirmed:operation === 'send' ? 'yes' : ''});
		const controller = new AbortController();
		const timer = setTimeout(() => controller.abort(), 42000);
		try {
			const result = await fetch(panel.dataset.url, {method:'POST', mode:'same-origin',credentials:'same-origin',redirect:'error',cache:'no-store',body,signal:controller.signal});
			const json = await result.json();
			if (Number.isInteger(json.data?.remaining)) remaining = json.data.remaining;
			if (!result.ok || !json.success) {
				if (operation === 'send' || result.status !== 400) paused = true;
				message(r, json.data?.message || '未完成，请重新核对。');
				return;
			}
			return json.data;
		} finally { clearTimeout(timer); }
	}
	function halt() {
		if (!busy) return;
		paused = true;
		stop.disabled = true;
		status.textContent = '处理完当前图片后停止，不会自动重试。';
	}
	stop.addEventListener('click', halt);
	rows[0].pick.closest('form').addEventListener('submit', event => {
		if (!busy) return;
		event.preventDefault();
		halt();
	});
	document.addEventListener('visibilitychange', () => { if (document.hidden) halt(); });
	async function batch(sending) {
		if (busy) return;
		const queue = sending ? ready.slice() : rows.filter(r => r.pick.checked).map(r => ({r}));
		if (!queue.length || queue.length > 20) return;
		if (sending) {
			if (queue.length > remaining) return;
			if (!window.confirm('向 ' + panel.dataset.host + '/chat/completions 发送已预览的 ' + queue.length +
				' 张小图及固定提示词？\n模型 ' + panel.dataset.model + '，最多 ' + queue.length +
				' 次请求。' + output + '，可能计费。失败也可能计次。请确认图片允许外发，且没有隐私信息。')) return;
		}
		busy = true;
		paused = false;
		ready = [];
		if (!sending) samples.replaceChildren();
		controls();
		let done = 0, called = 0;
		try {
			for (const {r,ticket} of queue) {
				if (paused || document.hidden || !r.pick.checked || r.decorative.checked || (sending && remaining < 1)) break;
				status.textContent = (sending ? '逐张分析' : '生成本地预览') + ' · ' + (++called) + ' / ' + queue.length;
				const data = await request(r, sending ? 'send' : 'preview', ticket);
				controls();
				if (!data) continue;
				if (sending) {
					offer(r,data);
					r.pick.checked = false;
				} else {
					const fig = document.createElement('figure'), img = document.createElement('img'), cap = document.createElement('figcaption');
					img.src = data.preview;
					img.alt = '待发送的本地小图';
					cap.textContent = '#' + r.id + ' · 第 ' + r.index + ' 张 · ' + data.width + ' × ' + data.height;
					fig.append(img,cap);
					samples.append(fig);
					ready.push({r,ticket:data.ticket});
					message(r,'已生成待发送的小图，尚未调用模型。');
				}
				++done;
			}
			if (!sending && done) {
				status.textContent = '已预览 ' + done + ' / ' + queue.length + ' 张。仅发送下方小图与固定提示词，' +
					panel.dataset.model + ' · ' + panel.dataset.host + '。预览 10 分钟有效。' +
					(done > remaining ? ' 今日额度不足，请减少选择。' : '') + (done < queue.length ? ' 未预览的图片不会发送。' : '');
			} else {
				status.textContent = (paused ? '已停止。' : '') + '完成 ' + done + ' / ' + queue.length +
					' 张。' + (sending && done ? '核对建议后逐条填入，再预览图片修改。' : '请查看各行提示。');
			}
		} catch (_) {
			ready = [];
			status.textContent = '未收到有效响应，已停止。请重新预览。' + (sending ? '已发送的请求可能计费。' : '');
		} finally {
			busy = false;
			if (sending) samples.replaceChildren();
			controls();
		}
	}
	preview.addEventListener('click', () => batch(false));
	send.addEventListener('click', () => batch(true));
	controls();
})();
