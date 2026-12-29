(function () {
	'use strict';
	const panel = document.querySelector('[data-llq-archive]');
	if (!panel || !window.ajaxurl || !window.fetch) return;
	const input = name => panel.querySelector('[data-' + name + ']');
	const scan = input('scan'), stop = input('stop'), note = input('note');
	const address = input('address'), pages = input('pages'), suffix = input('suffix'), description = input('description');
	let stopped = false;
	scan.disabled = false;
	stop.addEventListener('click', () => {
		stopped = true;
		stop.disabled = true;
		note.textContent = '当前请求完成后停止。';
	});
	document.addEventListener('visibilitychange', () => { if (document.hidden) stopped = true; });
	scan.addEventListener('click', async () => {
		if (!address.value.trim() || !address.reportValidity()) { address.focus(); return; }
		if (!pages.reportValidity()) return;
		stopped = false;
		scan.disabled = address.disabled = pages.disabled = suffix.disabled = true;
		if (description) description.disabled = true;
		stop.disabled = stop.hidden = false;
		let job;
		try {
			note.textContent = '正在识别归档与输出分工…';
			while (!stopped) {
				const body = new URLSearchParams({
					action: 'llq_archive_check', nonce: panel.dataset.proof, stage: job ? 'next' : 'start',
					ticket: job ? job.ticket : '', url: address.value.trim(), total: pages.value, suffix: suffix.checked ? 'scoped' : '0',
					description: description && description.checked ? '1' : '0'
				});
				const response = await fetch(window.ajaxurl, {method: 'POST', credentials: 'same-origin', body});
				const result = await response.json();
				if (!response.ok || !result.success) throw Error(typeof result.data === 'string' ? result.data : '请刷新设置后重试。');
				job = result.data;
				if (stopped) break;
				note.textContent = '已核对 ' + job.checked + ' / ' + job.total + ' 页';
				if (job.done) {
					const next = new URL(job.redirect, window.location.href);
					if (next.origin !== window.location.origin) throw Error('预览地址发生变化，请重新打开设置。');
					window.location.assign(next.href);
					return;
				}
				await new Promise(resolve => window.setTimeout(resolve, 850));
			}
			note.textContent = '已停止，未修改设置。可重新开始检查。';
		} catch (err) {
			note.textContent = (err instanceof SyntaxError ? '未能读取检查结果。' : err.message) + ' 未修改设置。';
		} finally {
			scan.disabled = address.disabled = pages.disabled = suffix.disabled = false;
			if (description) description.disabled = false;
			stop.hidden = true;
		}
	});
})();
