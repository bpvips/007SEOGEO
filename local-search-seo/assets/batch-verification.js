/** Only an explicit click starts network sampling. Reopening reads the saved progress. */
(() => {
	'use strict';
	const panel = document.querySelector('[data-llq-batch-verify]');
	if (!panel || !window.fetch || !window.ajaxurl) return;
	const item = key => panel.querySelector('[data-' + key + ']');
	const start = item('start'), run = item('run'), retry = item('retry'), read = item('read');
	const status = item('status'), table = item('report'), rows = table.querySelector('tbody');
	const headings = Array.from(table.querySelectorAll('th'), th => th.textContent);
	let busy = false, paused = false, data;
	const pending = () => data && data.token && data.cursor < data.total;
	function sync() {
		start.disabled = busy || !data || !!pending();
		start.textContent = data?.token ? '重新验收全部' : '开始验收';
		run.hidden = !pending();
		run.disabled = busy && paused;
		run.textContent = busy ? '暂停' : '继续验收';
		retry.hidden = !data?.token || !!pending() || !data.retry?.length;
		retry.disabled = read.disabled = busy;
		if (!retry.hidden) retry.textContent = '重试未通过的 ' + data.retry.length + ' 页';
	}
	function render() {
		if (!data.rows) {
			table.hidden = true;
			item('summary').textContent = '';
			sync();
			return;
		}
		const counts = Object.entries(data.counts).map(([label, n]) => label + ' ' + n + ' 项');
		item('summary').textContent = counts.join(' · ');
		rows.replaceChildren();
		for (const row of data.rows) {
			const line = document.createElement('tr');
			const values = [row.label, row.expected || '不输出', row.actual, row.status, row.time];
			values.forEach((text, index) => {
				const cell = document.createElement('td');
				cell.dataset.label = headings[index];
				if (index === 0 && row.url) {
					const link = document.createElement('a');
					link.href = row.url;
					link.textContent = text;
					link.target = '_blank';
					link.rel = 'noopener noreferrer';
					link.title = '打开单页复检';
					cell.append(link);
				} else if (index === 3) {
					const label = document.createElement('strong');
					label.textContent = text;
					cell.append(label);
					if (row.note) cell.append(document.createElement('br'), document.createTextNode(row.note));
				} else cell.textContent = text;
				line.append(cell);
			});
			rows.append(line);
		}
		table.hidden = !data.token;
		sync();
	}
	async function send(stage) {
		const body = new URLSearchParams({action: 'llq_batch_verify', stage, nonce: panel.dataset.nonce,
			batch: panel.dataset.batch, revision: panel.dataset.revision, token: data?.token || ''});
		const response = await fetch(window.ajaxurl, {method: 'POST', body, credentials: 'same-origin', mode: 'same-origin', redirect: 'error', cache: 'no-store'});
		const result = await response.json();
		if (!response.ok || !result?.success) throw new Error(typeof result?.data === 'string' ? result.data : '请刷新页面后重新核对。');
		data = result.data;
		render();
	}
	function progress() {
		const label = !data.token ? '尚未验收或报告已过期' : !pending() ? '本轮已完成' : paused ? '已暂停' : '正在验收';
		status.textContent = label + ' · ' + data.cursor + ' / ' + data.total + ' 页' + (data.until ? ' · 结果保留至 ' + data.until : '');
	}
	async function execute(stage) {
		if (busy) return;
		busy = true;
		paused = stage === 'read';
		status.textContent = '正在读取进度…';
		sync();
		try {
			if (stage !== 'resume') await send(stage);
			progress();
			while (!paused && pending()) {
				if (!panel.open || document.hidden) { paused = true; break; }
				await send('next');
				progress();
				if (pending() && !paused) await new Promise(resolve => window.setTimeout(resolve, 850));
			}
			progress();
			if (paused && pending() && !data.rows && panel.open && !document.hidden) { await send('read'); progress(); }
		} catch (error) {
			data = null;
			table.hidden = true;
			item('summary').textContent = '';
			status.textContent = (error instanceof TypeError || error instanceof SyntaxError ? '未能读取结果，请检查网络和登录状态。' : error.message) + ' 请重新读取进度。';
		} finally {
			busy = false;
			sync();
		}
	}
	item('controls').hidden = false;
	read.addEventListener('click', () => execute('read'));
	start.addEventListener('click', () => execute('start'));
	retry.addEventListener('click', () => execute('retry'));
	run.addEventListener('click', () => {
		if (!busy) return execute('resume');
		paused = true;
		status.textContent = '当前页完成后暂停。';
		sync();
	});
	document.addEventListener('visibilitychange', () => { if (document.hidden) paused = true; });
	panel.addEventListener('toggle', () => {
		if (!panel.open) paused = true;
		else execute('read');
	});
	if (panel.open) execute('read');
})();
