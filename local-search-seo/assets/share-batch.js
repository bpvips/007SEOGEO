(function () {
	'use strict';

	const root = document.querySelector('[data-llq-share-batch]');
	if (!root || !window.fetch || !window.ajaxurl) return;
	const find = (name) => root.querySelector('[data-' + name + ']');
	const run = find('run');
	const start = find('start');
	const apply = find('apply');
	const all = find('all');
	const input = find('ids');
	const recent = find('recent');
	const rows = find('rows');
	const history = find('history');
	const status = find('status');
	const choices = () => Array.from(rows.querySelectorAll('input[type="checkbox"]'));
	const chosen = () => choices().filter((box) => box.checked);
	const labels = {scan: '检查分享标签', preview: '预览完成', apply: '开启并复检', undo: '撤回', done: '处理结束'};
	let data = {phase: 'idle', token: ''};
	let busy = false;
	let paused = false;
	let loaded = false;

	function node(tag, text) {
		const element = document.createElement(tag);
		element.textContent = text;
		return element;
	}

	function ongoing() {
		return ['scan', 'apply', 'undo'].includes(data.phase);
	}

	function controls() {
		start.disabled = input.disabled = busy || !loaded;
		if (recent) recent.disabled = input.disabled;
		find('refresh').disabled = busy;
		run.hidden = !ongoing();
		run.textContent = busy ? (paused ? '正在暂停…' : '暂停') : '继续';
		run.disabled = busy && paused;
		const total = choices().length;
		const count = chosen().length;
		find('preview').hidden = data.phase !== 'preview' || !total;
		all.checked = total > 0 && count === total;
		all.indeterminate = count > 0 && count < total;
		all.disabled = busy || !loaded;
		choices().forEach((box) => { box.disabled = busy || !loaded; });
		apply.disabled = busy || !loaded || !count;
		apply.textContent = count ? '确认开启 ' + count + ' 组并复检' : '确认开启所选并复检';
		history.querySelectorAll('button').forEach((button) => { button.disabled = busy || !loaded; });
	}

	function render() {
		rows.replaceChildren();
		history.replaceChildren();
		for (const row of data.rows) {
			const item = document.createElement('div');
			item.append(node('strong', '#' + row.id + ' ' + row.title), node('span', row.message));
			for (const [key, option] of Object.entries(row.choices)) {
				const detail = document.createElement('details');
				const box = document.createElement('input');
				box.type = 'checkbox';
				box.value = row.id + ':' + key;
				const label = node('label', ' ' + option.label);
				label.prepend(box);
				detail.append(node('summary', '查看 ' + option.label + ' 的标签值'));
				for (const [name, value] of Object.entries(option.tags)) detail.append(node('p', name + ' · ' + value));
				item.append(label, detail);
			}
			rows.append(item);
		}
		if (data.history.length) {
			history.append(node('strong', '最近 5 个开启批次 · 只撤回未被后续编辑的授权'));
			for (const batch of data.history) {
				const line = document.createElement('p');
				const ids = batch.ids.join('、');
				const undo = node('button', '撤回本批');
				undo.type = 'button';
				undo.className = 'button';
				undo.addEventListener('click', () => {
					const replace = ongoing() || data.phase === 'preview' ? '此操作将结束当前进度。\n' : '';
					if (window.confirm(replace + '撤回 ' + batch.time + ' 的分享授权？\n页面编号 ' + ids + '\n已变化的页面会跳过。')) {
						execute('undo', {batch: batch.id, confirm: 'yes'});
					}
				});
				line.append(node('span', batch.time + ' · 编号 ' + ids), undo);
				history.append(line);
			}
		}
		controls();
	}

	async function request(stage, fields) {
		const payload = new URLSearchParams({action: 'llq_share_batch', nonce: root.dataset.nonce, stage, token: data.token});
		for (const [key, value] of Object.entries(fields || {})) {
			if (Array.isArray(value)) value.forEach((v) => payload.append(key + '[]', v));
			else payload.set(key, value);
		}
		const response = await fetch(window.ajaxurl, {method: 'POST', credentials: 'same-origin', body: payload});
		const result = await response.json();
		if (!response.ok || !result.success) throw new Error(typeof result.data === 'string' ? result.data : '验证失效，请刷新页面。');
		data = result.data;
		loaded = true;
		render();
	}

	function progress() {
		const prefix = paused && ongoing() ? '已暂停 · ' : '';
		status.textContent = data.phase === 'idle' ? '暂无进行中的批次。' :
			prefix + labels[data.phase] + ' · ' + data.cursor + ' / ' + data.total + ' 页';
	}

	async function execute(stage, fields) {
		if (busy) return;
		busy = true;
		paused = false;
		controls();
		status.textContent = '正在读取…';
		try {
			if (stage !== 'continue') await request(stage, fields);
			// Refreshing the page never resumes a confirmed write without a click.
			if (stage === 'read' && ongoing()) paused = true;
			progress();
			while (!paused && ongoing()) {
				if (document.hidden || !root.open) { paused = true; break; }
				await request('next');
				progress();
				if (ongoing() && !paused) await new Promise((resolve) => window.setTimeout(resolve, 800));
			}
			progress();
		} catch (error) {
			loaded = false;
			status.textContent = (error instanceof SyntaxError ? '未能读取结果。' : error.message) + ' 请先读取进度，再决定是否继续。';
		} finally {
			busy = false;
			controls();
			if (!loaded) run.hidden = true;
		}
	}

	find('controls').hidden = false;
	if (recent) recent.addEventListener('click', () => {
		input.value = recent.dataset.recent;
		input.focus();
		status.textContent = '已填入本次复检编号。请核对后再检查。';
	});
	start.addEventListener('click', () => {
		if (!input.value.trim()) { input.focus(); status.textContent = '请填写内容编号。'; return; }
		if ((ongoing() || data.phase === 'preview') && !window.confirm('结束当前进度并开始新预览？已开启的标签不会撤回。')) return;
		execute('start', {ids: input.value});
	});
	rows.addEventListener('change', controls);
	all.addEventListener('change', () => { choices().forEach((box) => { box.checked = all.checked; }); controls(); });
	run.addEventListener('click', () => {
		if (busy) { paused = true; controls(); status.textContent = '当前页面完成后暂停。'; }
		else if (loaded) execute('continue');
	});
	find('refresh').addEventListener('click', () => execute('read'));
	apply.addEventListener('click', () => {
		const selection = chosen().map((box) => box.value);
		const pages = new Set(selection.map((value) => value.split(':')[0]));
		if (selection.length && window.confirm('为 ' + pages.size + ' 页开启 ' + selection.length + ' 组分享标签并逐页复检？\n仅补充所选缺失组，失败页会尝试恢复原授权。')) {
			execute('apply', {chosen: selection, confirm: 'yes'});
		}
	});
	root.addEventListener('toggle', () => {
		if (!root.open) paused = true;
		else if (!loaded) execute('read');
	});
	document.addEventListener('visibilitychange', () => { if (document.hidden) paused = true; });
	if (root.open) execute('read');
	else if (window.location.hash === '#llq-share-batch') root.open = true;
})();
