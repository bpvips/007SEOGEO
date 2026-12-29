(function () {
	'use strict';

	function bindCoverage(coverage) {
		if (!coverage || !window.fetch || !window.FormData) return;
		const next = coverage.querySelector('[type="submit"]');
		const stop = coverage.querySelector('[data-stop]');
		const restart = coverage.querySelector('[name="restart"]');
		const status = coverage.querySelector('[role="status"]');
		const meter = coverage.querySelector('progress');
		let paused = false;
		stop.addEventListener('click', () => {
			paused = true;
			stop.disabled = true;
			status.textContent = '完成当前批次后暂停…';
		});
		coverage.addEventListener('submit', async event => {
			event.preventDefault();
			if (next.disabled) return;
			const form = new FormData(coverage);
			if (event.submitter && event.submitter === restart) form.set('command', 'start');
			if (event.submitter?.name === 'advance') form.set('command','advance');
			paused = false;
			next.disabled = true;
			if (restart) restart.disabled = true;
			stop.hidden = false;
			status.textContent = '正在读取公开网址…';
			try {
				do {
					const response = await fetch(window.ajaxurl, {method: 'POST', credentials: 'same-origin', body: form});
					const result = await response.json();
					if (!response.ok || !result.success) {
						throw new Error(typeof result.data === 'string' ? result.data : '会话已过期，请刷新页面。');
					}
					const {run, cursor, total} = result.data;
					form.set('command', 'next');
					form.set('run', run);
					form.set('cursor', cursor);
					meter.max = Math.max(1, total);
					meter.value = cursor;
					status.textContent = '已处理 ' + cursor + ' / ' + total + ' 项';
					if (paused || cursor >= total) break;
					await new Promise(resolve => window.setTimeout(resolve, 750));
				} while (!paused);
				window.location.assign(coverage.dataset.report);
			} catch (error) {
				stop.hidden = true;
				status.textContent = (error instanceof SyntaxError ? '请求未完成。' : error.message) + ' ';
				const back = document.createElement('a');
				back.href = coverage.dataset.report;
				back.textContent = '刷新并查看已保存进度';
				status.appendChild(back);
			}
		});
	}

	bindCoverage(document.querySelector('[data-llq-coverage]'));

	function bindSampler(sampler) {
		if (!sampler || !window.fetch || !window.FormData) return;
		const panel = sampler.parentElement;
		const report = panel.closest('[data-llq-links-run]');
		const health = report?.querySelector('[data-llq-coverage] [type="submit"]');
		const message = panel.querySelector('[role="status"]');
		const results = panel.querySelector('ol');
		const refresh = panel.querySelector('[data-link-results]');
		const submit = sampler.querySelector('button[type="submit"]');
		const stop = sampler.querySelector('[data-stop]');
		let stopping = false;
		stop.addEventListener('click', () => {
			stopping = true;
			stop.disabled = true;
		});
		const picker = panel.querySelector('[data-entry-picker]');
		const start = panel.querySelector('[data-entry-start]');
		const refreshItems = Array.from(panel.querySelectorAll('[data-entry-retry]'));
		const address = sampler.querySelector('input[type="url"]');
		const follow = sampler.querySelector('input[name="follow"]');
		const selected = () => Array.from(picker.querySelectorAll('input:checked'));
		function toggle(busy) {
			submit.disabled = busy;
			stop.hidden = !busy;
			stop.disabled = false;
			address.readOnly = busy;
			follow.disabled = busy;
			if (health) health.disabled = busy;
			if (picker) picker.disabled = busy;
			refreshItems.forEach(item => { item.disabled = busy; });
		}
		// Re-read the saved report only. Never submit another probe to calculate counts.
		async function updateReport() {
			const controller = new AbortController();
			const timeout = setTimeout(() => controller.abort(), 15000);
			try {
				const response = await fetch(refresh.href, {cache:'no-store', mode:'same-origin', credentials:'same-origin', redirect:'error', signal:controller.signal});
				if (!response.ok) return false;
				const html = new DOMParser().parseFromString(await response.text(), 'text/html');
				const updated = html.querySelector('[data-llq-links-run]');
				const next = updated?.querySelector('[data-llq-links]');
				if (!next || updated.dataset.llqLinksRun !== report.dataset.llqLinksRun || updated.querySelector('script,iframe,object,embed')) return false;
				const area = next.parentElement;
				area.open = panel.open;
				area.querySelector('ol').replaceWith(results);
				const live = area.querySelector('[role="status"]');
				live.textContent = message.textContent + ' 已更新内链统计和列表。';
				next.querySelector('[name="url"]').value = address.value;
				next.querySelector('[name="follow"]').checked = follow.checked;
				const urls = new Set(picker ? selected().map(input => input.value) : []);
				area.querySelectorAll('[data-entry-picker] input').forEach(input => { input.checked = urls.has(input.value); });
				const focused = report.contains(document.activeElement) || document.activeElement === document.body;
				report.replaceWith(updated);
				bindCoverage(updated.querySelector('[data-llq-coverage]'));
				bindSampler(next);
				if (focused && area.open) live.focus({preventScroll:true});
				return true;
			} finally { clearTimeout(timeout); }
		}
		async function run(entries, manual) {
			if (submit.disabled || health?.disabled || !entries.length) return;
			const data = new FormData(sampler);
			results.textContent = '';
			refresh.hidden = true;
			stopping = false;
			toggle(true);
			let count = 0;
			let failed = 0;
			let attempts = 0;
			const notes = new Set();
			const append = (text, row) => {
				const li = document.createElement('li');
				li.textContent = text;
				if (row && !row.fresh && sampler.dataset.recheck) {
					const url = new URL(sampler.dataset.recheck, location.href);
					url.searchParams.set('target', row.url);
					const link = document.createElement('a');
					link.href = url.href;
					link.textContent = '单页复检';
					li.append(' ', link);
				}
				results.append(li);
			};
			try {
				// The server issues one continuation per administrator. Finish one listing before starting the next.
				for (const entry of entries) {
					if (stopping || attempts >= 20) break;
					data.set('url', entry.url);
					data.set('follow', entry.follow ? '1' : '0');
					data.delete('token');
					let token = '';
					do {
						++attempts;
						message.textContent = '正在检查第 ' + attempts + ' 页 · ' + entry.url;
						const response = await fetch(sampler.getAttribute('action'), { method: 'POST', credentials: 'same-origin', body: data });
						const result = await response.json();
						if (!response.ok || !result.success) {
							const reason = typeof result.data === 'string' && result.data !== '-1' ? result.data : '请求未完成，请刷新页面后重试。';
							if (response.status !== 422 || manual) throw new Error(reason);
							failed++;
							append((entry.last || entry.url) + ' · ' + reason);
							break;
						}
						const row = result.data;
						count++;
						append(row.url + ' · ' + (row.sampled || '') + ' · ' + row.count + ' 个本站目标 · ' +
							(row.fresh ? '已验证' : '时效未验证 ' + (row.evidence || '')) +
							(row.limited ? ' · 达到单页上限' : '') + (row.canonical ? '' : ' · 未见规范网址，请核对归档或分页策略') +
							(row.note ? ' · ' + row.note : ''), row);
						token = row.token;
						if (row.next) {
							entry.last = row.next;
							if (manual || stopping || attempts >= 20) address.value = row.next;
						}
						if (token) data.set('token', token);
					} while (token && !stopping && attempts < 20);
				}
				if (attempts >= 20) notes.add('已达本轮 20 页上限，可单独检查其余入口。');
				message.textContent = (stopping ? '已停止' : '抽查完成') + '，已读取 ' + count + ' 页。' +
					(failed ? failed + ' 页未能读取。' : '') + Array.from(notes).join(' ');
			} catch (err) {
				message.textContent = '已完成 ' + count + ' 页。' + (err instanceof SyntaxError ? '响应无法解析，请刷新后台并检查登录状态。' : err.message);
			} finally {
				if (report && attempts) {
					stop.hidden = true;
					report.setAttribute('aria-busy', 'true');
					if (!await updateReport().catch(() => false)) {
						report.removeAttribute('aria-busy');
						message.textContent += ' 当前统计和列表尚未更新，请刷新结果。';
						refresh.hidden = false;
					}
				} else if (count || failed) refresh.hidden = false;
				toggle(false);
			}
		}
		if (start) {
			const update = () => {
				const total = selected().length;
				start.disabled = total === 0;
				start.textContent = total ? '检查所选入口（' + total + '）' : '请先选择入口';
			};
			picker.addEventListener('change', update);
			update();
			start.addEventListener('click', () => run(selected().map(item => ({ url: item.value, follow: item.dataset.follow === '1' })), false));
		}
		refreshItems.forEach(button => button.addEventListener('click', () => {
			message.scrollIntoView({block: 'nearest'});
			run([{ url: button.dataset.entryRetry, follow: false }], true);
		}));
		sampler.addEventListener('submit', event => {
			event.preventDefault();
			run([{ url: address.value, follow: follow.checked }], true);
		});
	}
	bindSampler(document.querySelector('[data-llq-links]'));

	const copy = document.querySelector('[data-llq-copy-destination]');
	if (copy) copy.addEventListener('click', async () => {
		const input = copy.previousElementSibling.querySelector('input');
		const message = copy.nextElementSibling;
		try {
			await navigator.clipboard.writeText(input.value);
			message.textContent = '已复制';
		} catch {
			input.select();
			message.textContent = '请手动复制选中的网址';
		}
	});
	const selection = document.getElementById('llq-audit-selection');
	if (selection) {
		const rows = Array.from(selection.elements).filter((field) => field.name === 'ids[]' && !field.disabled);
		const all = document.getElementById('llq-audit-select-all');
		const count = document.getElementById('llq-audit-selected');
		const bulk = document.getElementById('llq-audit-bulk');
		const images = document.getElementById('llq-audit-images');
		const inspect = document.getElementById('llq-audit-public');
		function update() {
			const selected = rows.filter((field) => field.checked).length;
			count.textContent = '已选 ' + selected + ' 条' + (selected > 20 ? ' · 每批最多 20 条' : '');
			bulk.disabled = selected === 0 || selected > 20;
			if (images) images.disabled = bulk.disabled;
			if (inspect) inspect.disabled = selected === 0 || selected > 3;
			all.checked = rows.length > 0 && selected === rows.length;
			all.indeterminate = selected > 0 && selected < rows.length;
		}
		all.disabled = rows.length === 0;
		all.addEventListener('change', () => {
			rows.forEach((field) => { field.checked = all.checked; });
			update();
		});
		rows.forEach((field) => field.addEventListener('change', update));
		update();
	}
	document.querySelectorAll('#llq-audit-page-size, #llq-audit-sort').forEach((field) => {
		field.addEventListener('change', () => field.form.submit());
	});
	const menus = Array.from(document.querySelectorAll('.llq-site-audit .llq-audit-more'));
	if (menus.length) {
		document.addEventListener('click', (event) => {
			menus.forEach((menu) => { if (menu.open && !menu.contains(event.target)) menu.open = false; });
		});
		document.addEventListener('keydown', (event) => {
			if (event.key !== 'Escape') return;
			const menu = document.activeElement && document.activeElement.closest('.llq-audit-more[open]');
			if (menu) {
				menu.open = false;
				menu.querySelector('summary').focus();
			}
		});
	}

	const controls = document.getElementById('llq-audit-controls');
	const sample = controls && controls.querySelector('[data-sample-token]');
	if (sample && window.fetch && window.URLSearchParams) {
		const token = sample.dataset.sampleToken;
		window.history.replaceState(null, '', controls.dataset.report);
		(async () => {
			let message = '抽查未完成，可稍后单独复检。';
			try {
				for (let i = 0; i < 3; i++) {
					if (document.hidden) break;
					sample.textContent = '站内检查已完成，正在抽查第 ' + (i + 1) + ' 页…';
					const body = new URLSearchParams({
						action: 'llq_audit_sample', token, position: String(i),
						_llq_audit_nonce: controls.querySelector('[name="_llq_audit_nonce"]').value
					});
					const response = await fetch(controls.dataset.url, {method: 'POST', credentials: 'same-origin', body});
					const result = await response.json();
					if (!response.ok || !result.success || !result.data.read) break;
					if (!result.data.more) {
						message = '已抽查 ' + (i + 1) + ' 页。';
						break;
					}
					await new Promise(resolve => setTimeout(resolve, 350));
				}
			} catch (error) {
				message = '抽查连接中断。';
			}
			const link = document.createElement('a');
			link.href = controls.dataset.report;
			link.textContent = '刷新结果';
			sample.textContent = message + ' ';
			sample.appendChild(link);
		})();
	}
	if (!controls || controls.dataset.auto !== '1' || !window.fetch || !window.URLSearchParams) {
		return;
	}

	const pause = document.getElementById('llq-audit-pause');
	const progress = document.getElementById('llq-audit-progress');
	const percent = document.getElementById('llq-audit-percent');
	const total = document.getElementById('llq-audit-page-count');
	const meter = document.getElementById('llq-audit-meter');
	const arc = document.getElementById('llq-progress-arc');
	const form = controls.querySelector('.llq-audit-run-form');
	const run = Number(controls.dataset.run);
	let paused = false;

	// 刷新或重新打开页面时只显示已保存进度，交由管理员决定何时继续。
	window.history.replaceState(null, '', controls.dataset.report);
	form.hidden = true;
	pause.hidden = false;
	progress.textContent = '检查中';
	pause.addEventListener('click', function () {
		paused = true;
		pause.disabled = true;
		progress.textContent = '正在保存当前批次，随后将暂停。';
	});

	const request = new URLSearchParams();
	request.set('action', 'local_search_seo_audit_next');
	request.set('_llq_audit_nonce', form.elements._llq_audit_nonce.value);
	request.set('run', String(run));

	async function checkNextBatch() {
		try {
			while (!paused) {
				const response = await fetch(controls.dataset.url, {
					method: 'POST',
					credentials: 'same-origin',
					body: request
				});
				const result = await response.json();
				if (!response.ok || !result.success) {
					if (result.data && result.data.code === 'audit_memory') {
						progress.textContent = result.data.message || '可用内存不足，已保留进度。请核对服务器限额后手动继续。';
						pause.hidden = true;
						form.hidden = false;
						return;
					}
					throw new Error(result.data && result.data.message || '连接中断或登录已过期，请刷新后继续。');
				}
				const state = result.data;
				if (state.status !== 'running' || Number(state.run) !== run) {
					const target = new URL(controls.dataset.report, location.href);
					if (state.sample_token) target.searchParams.set('sample_token', state.sample_token);
					window.location.replace(target.href);
					return;
				}
				const done = Math.min(state.processed, state.total);
				const value = state.total > 0 ? Math.floor(done * 100 / state.total) : 0;
				if (percent) percent.textContent = value + '%';
				if (arc) arc.setAttribute('stroke-dashoffset', String(100 - value));
				if (total) total.textContent = done + ' / ' + state.total + ' 页';
				if (meter) meter.value = value;
				if (!paused) {
					progress.textContent = '检查中';
					await new Promise(resolve => setTimeout(resolve, 180));
				}
			}
			progress.textContent = '检查已暂停，进度已保存。';
		} catch (error) {
			progress.textContent = '检查已停止。' + (error.message || '请刷新后继续。');
		}
		pause.hidden = true;
		form.hidden = false;
	}

	checkNextBatch();
})();

