/* One foreground request per reviewed page. Only the existing preview workflow can write metadata. */
(() => {
	'use strict';
	const box = document.querySelector('[data-llq-ai-batch]');
	if (!box || !window.ajaxurl || !window.fetch || !window.AbortController) return;
	const endpoint = new URL(window.ajaxurl, location.href);
	if (endpoint.origin !== location.origin) return;
	const form = box.closest('form');
	const get = key => box.querySelector('[data-' + key + ']');
	const tasks = Array.from(box.querySelectorAll('[data-task]'));
	const ids = () => Array.from(form.querySelectorAll('input[name="ids[]"]:checked')).map(n => Number(n.value));
	const labels = {title:'搜索标题', description:'页面描述'};
	const node = (tag, text = '', cls = '') => {
		const n = document.createElement(tag);
		n.textContent = text;
		if (cls) n.className = cls;
		return n;
	};
	const check = (label, yes) => {
		const b = node('input');
		b.type = 'checkbox';
		b.checked = yes;
		b.setAttribute('aria-label', label);
		return b;
	};
	let entries = [], data, busy = false, paused = false, planning = false;
	let snapshot = [];
	function keepSelection() {
		snapshot = [...tasks, get('fill'), ...form.querySelectorAll('[name="ids[]"],[data-llq-bulk-all]')]
			.map(control => ({control, checked:control.checked, mixed:control.indeterminate}));
	}
	function wouldLoseWork() {
		return entries.some(e => e.done || e.body.value !== e.row.sample.body);
	}
	const plan = () => ({keys:tasks.filter(n => n.checked).map(n => n.dataset.task), fill:get('fill').checked});
	const pending = () => entries.filter(e => !e.done && e.include.checked);
	const chosen = () => entries.filter(e => e.done && e.values.some(v => v.use.checked));
	const msg = (s, err = false) => {
		get('feedback').textContent = s;
		get('feedback').classList.toggle('is-error', err);
	};
	async function post(payload) {
		const controller = new AbortController();
		const timer = setTimeout(() => controller.abort(), 60000);
		try {
			const r = await fetch(endpoint, {method:'POST',mode:'same-origin',credentials:'same-origin',redirect:'error',
				cache:'no-store',signal:controller.signal,body:new URLSearchParams({action:'llq_ai_batch',nonce:box.dataset.nonce,payload:JSON.stringify(payload)})});
			const result = await r.json();
			if (!result.success || !r.ok) {
				if (data && Number.isInteger(result.data?.remaining)) data.remaining = result.data.remaining;
				const error = new Error(result.data?.message || '验证失效，请刷新页面。');
				error.code = result.data?.code || 'rejected';
				error.remaining = result.data?.remaining;
				throw error;
			}
			return result.data;
		} catch (e) {
			if (e.code && typeof e.code === 'string') throw e;
			throw new Error(payload.stage === 'run' ? '未收到有效响应。请求可能已计费，请核对后再试。' : '本站未返回预览，请检查网络或登录状态。');
		} finally { clearTimeout(timer); }
	}
	function budget() {
		let chars = 0;
		const todo = pending();
		for (const e of todo) {
			const txt = Object.values({...e.row.sample,body:e.body.value}).join('');
			const ascii = (txt.match(/[\x00-\x7F]/g) || []).length;
			chars += Math.ceil(ascii / 3) + Array.from(txt).length - ascii;
		}
		const output = data.max_tokens > 0 ? '每页输出上限 ' + data.max_tokens + ' tokens' : '每页输出由模型服务决定';
		return todo.length + ' 页，最多 ' + todo.length + ' 次请求。材料约 ' + chars + ' tokens，不含系统提示。' + output + '。今日剩余 ' + data.remaining + ' 次。';
	}
	function sync() {
		const count = ids().length;
		const todo = pending();
		const total = entries.filter(e => e.done).length;
		get('status').textContent = busy ? '处理中…' : data ? '已生成 ' + total + ' / ' + entries.length + ' 页' : '已选 ' + count + ' 页';
		for (const control of [...tasks,get('fill')]) control.disabled = busy;
		get('prepare').disabled = busy || !count || count > 20 || !plan().keys.length;
		get('review').hidden = !data;
		if (!data) return;
		for (const e of entries) {
			e.include.disabled = busy || e.done;
			e.body.readOnly = busy || e.done;
			for (const v of e.values) {
				v.use.disabled = busy || v.external;
				v.field.readOnly = busy || v.external;
				if (v.list) v.list.disabled = busy;
			}
		}
		const copies = new Map();
		let duplicate = '';
		for (const e of chosen()) {
			for (const v of e.values) {
				if (v.external || !v.use.checked) continue;
				const value = v.field.value.trim().replace(/\s+/gu,' ').toLowerCase();
				const identity = v.key + ':' + value;
				if (value && copies.has(identity)) {
					duplicate = '#' + copies.get(identity) + ' 和 #' + e.row.id + ' 的' + labels[v.key] + '相同，请区分文案或取消其中一项。';
					break;
				}
				copies.set(identity,e.row.id);
			}
		}
		get('duplicate').hidden = !duplicate;
		get('duplicate').textContent = duplicate;
		get('budget').textContent = todo.length ? budget() : total ? '已生成 ' + total + ' 页 · 已选 ' + chosen().length + ' 页写入预览 · 今日剩余 ' + data.remaining + ' 次' : '请勾选需要发送的页面。';
		get('guidance').textContent = total ? '建议可直接编辑，只写入勾选的字段。生成后请在 30 分钟内创建预览。' : '逐页核对发送内容，移除敏感信息。离开本页后需重新选择。';
		get('run').hidden = !todo.length && !busy;
		get('run').disabled = busy || !todo.length;
		get('run').textContent = (total ? '继续分析' : '确认发送并分析') + '（' + todo.length + ' 页）';
		get('pause').hidden = !busy || planning;
		get('pause').disabled = paused;
		get('preview').disabled = busy || !chosen().length || !!duplicate;
		get('preview').textContent = '预览选中修改（' + chosen().length + ' 页）';
	}
	function reset() {
		entries = [];
		snapshot = [];
		data = null;
		get('items').replaceChildren();
		msg('');
		sync();
	}
	function material(row) {
		const el = node('article');
		if (row.skip) {
			el.append(node('p', '#' + row.id + ' · ' + row.skip));
			return el;
		}
		const lines = node('div', '', 'llq-ai-batch-line');
		const title = node('label');
		const include = check('发送 #' + row.id, row.fields.some(k => !row.routes[k]));
		title.append(include, node('strong', '#' + row.id + ' ' + (row.sample.name || '未命名')));
		const state = node('span', row.fields.map(k=>labels[k]).join('、'));
		lines.append(title, state);
		const details = node('details');
		const label = row.parts > 1 ? '摘录仅取第一段，共 ' + row.parts + ' 段' : '核对发送内容';
		details.append(node('summary', label + (row.redacted ? ' · 已作部分遮盖' : '')));
		for (const [key, text] of Object.entries({name:'页面名称',title:'手填标题',description:'手填描述',focus:'目标词'})) {
			details.append(node('p', text + ' · ' + (row.sample[key] || '未手填')));
		}
		const body = node('textarea');
		body.rows = 4;
		body.value = row.sample.body;
		body.placeholder = '未提取到正文。手动填写可公开的纯文本摘录，最多 3200 字。';
		body.setAttribute('aria-label', '正文摘录 #' + row.id);
		if (!body.value.trim()) include.checked = false;
		if (!entries.length || !body.value.trim() || row.truncated || row.redacted) details.open = true;
		details.append(body);
		el.append(lines);
		const external = row.fields.filter(k=>row.routes[k]);
		if (external.length) el.append(node('p',external.map(k=>labels[k] + ' · ' + row.routes[k]).join('，') + '。只供参考，不写入。','llq-ai-batch-warn'));
		const answers = node('div');
		el.append(details, answers);
		entries.push({el,row,include,body,details,state,answers,values:[],done:false});
		return el;
	}
	function suggestions(e, result) {
		e.done = true;
		e.receipt = result.receipt;
		e.state.textContent = result.cached ? '复用缓存' : '已生成' + (Number.isInteger(result.tokens) ? ' · ' + result.tokens + ' tokens' : '');
		e.state.className = 'llq-ai-batch-ok';
		e.details.open = false;
		for (const key of e.row.fields) {
			const values = result.results[key];
			if (!Array.isArray(values) || !values.length) continue;
			const external = !!e.row.routes[key];
			const card = node('div','','llq-ai-batch-result');
			const name = labels[key] + ' #' + e.row.id;
			const label = node('label');
			const use = check('采用' + name,false);
			label.append(use, node('strong', external ? labels[key] + ' · 仅参考' : '采用' + labels[key]));
			card.append(label,node('p','原手填值 · ' + (e.row.sample[key] || '未手填')));
			const field = node('textarea');
			field.setAttribute('aria-label','编辑' + name);
			field.rows = key==='title' ? 2 : 3;
			field.value = values[0];
			let list;
			if (values.length > 1) {
				list = node('select');
				list.setAttribute('aria-label','候选' + name);
				values.forEach((v,i)=>list.add(new Option('建议 ' + (i+1) + ' · ' + v,String(i))));
				list.addEventListener('change',()=>{
					if (field.value!==values[Number(field.dataset.index || 0)] && !window.confirm('切换建议会替换本框的手动修改，是否继续？')) {
						list.value = field.dataset.index || '0'; return;
					}
					field.value = values[list.selectedIndex];
					field.dataset.index = list.value;
					sync();
				});
				card.append(list);
			}
			card.append(field);
			e.values.push({key,field,use,list,external});
			e.answers.append(card);
		}
	}
	get('prepare').addEventListener('click',async()=>{
		const selected = ids();
		if (!selected.length || selected.length > 20 || !plan().keys.length) { sync(); return; }
		if (busy || (entries.length && !window.confirm('重新预览会放弃当前建议和未保存的摘录，是否继续？'))) return;
		reset();
		busy = true;
		lockSelection(true);
		sync();
		msg('正在读取本站已保存内容…');
		try {
			data = await post({stage:'plan',ids:selected,...plan()});
			keepSelection();
			get('service').textContent = data.model + ' · ' + data.base;
			for (const row of data.rows) get('items').append(material(row));
			msg(entries.length ? '请核对勾选的页面和摘录，确认后才会发送。' : '本次没有可分析的页面，请核对选择和仅补未填选项。');
		} catch(e) { msg(e.message,true); }
		finally { busy=false; lockSelection(false); sync(); }
	});
	function lockSelection(on) {
		for (const item of form.querySelectorAll('[name="ids[]"],[data-llq-bulk-all]')) item.disabled=on;
	}
	get('run').addEventListener('click',async()=>{
		const todo = pending();
		if (busy || !todo.length) return;
		for (const e of todo) {
			const len = Array.from(e.body.value.trim()).length;
			if (!len || len > 3200) {
				e.details.open = true;
				e.body.focus();
				return msg('#' + e.row.id + ' 请填写 1 至 3200 字的摘录。',true);
			}
		}
		const confirmText = '向 ' + data.base + ' 发送已勾选页面的名称、手填标题、描述、目标词和核对后的摘录？\n' +
			data.model + ' · ' + plan().keys.map(k=>labels[k]).join('、') + '\n' + budget() + '\n每页单独处理，可能计费。结果需另行预览确认，不自动修改。';
		if (!window.confirm(confirmText)) return;
		msg('正在逐页分析，完成当前请求后可以暂停。');
		busy = true;
		paused = false;
		lockSelection(true);
		sync();
		try {
			for (const e of todo) {
				if (paused || document.hidden || !box.open) { paused=true;break; }
				e.state.textContent = '分析中…';
				e.state.className = '';
				try {
					const result = await post({...plan(),stage:'run',id:e.row.id,stamp:e.row.stamp,confirmed:true,body:e.body.value.trim()});
					data.remaining = result.remaining;
					suggestions(e,result);
				} catch(err) {
					e.state.textContent = err.message;
					e.state.className = 'llq-ai-batch-warn';
					paused = true;
					if (err.remaining!==undefined) data.remaining = err.remaining;
					e.el.scrollIntoView({block:'nearest'});
					break;
				}
				sync();
			}
			msg(paused ? '已暂停。请先核对已生成的建议、错误和额度，继续会再次确认。' : '分析完成。勾选要采用的字段后预览。');
		} finally { busy=false;lockSelection(false);sync(); }
	});
	get('pause').addEventListener('click',()=>{paused=true;sync();msg('当前请求结束后暂停。');});
	document.addEventListener('visibilitychange',()=>{if(document.hidden)paused=true;});
	box.addEventListener('toggle',()=>{if(!box.open)paused=true;});
	get('preview').addEventListener('click',async()=>{
		if (busy || !chosen().length) return;
		const omitted = entries.some(e=>e.done && e.values.some(v=>!v.external && !v.use.checked));
		if ((omitted || pending().length) && !window.confirm('只预览已勾选的字段。离开后其他建议及尚未处理的页面不会保留在本表，是否继续？')) return;
		const rows = chosen().map(e=>({id:e.row.id,stamp:e.row.stamp,receipt:e.receipt,
			values:Object.fromEntries(e.values.filter(v=>v.use.checked&&!v.external).map(v=>[v.key,v.field.value]))}));
		busy=planning=true;
		lockSelection(true);sync();
		try {
			const answer = await post({stage:'preview',rows,...plan()});
			const next = new URL(answer.url,location.href);
			if (next.origin!==location.origin) throw new Error('预览地址无效。');
			location.assign(next.href);
		} catch(e) { msg(e.message,true); }
		finally { busy=planning=false;lockSelection(false);sync(); }
	});
	box.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('input')) e.preventDefault();});
	form.addEventListener('submit',e=>{if(busy || (entries.length && !window.confirm('转到模板预览会离开当前 AI 建议，是否继续？')))e.preventDefault();});
	const changesSelection = target => tasks.includes(target) || target === get('fill') ||
		target.matches('input[name="ids[]"],[data-llq-bulk-all]');
	form.addEventListener('change',e=>{
		if (busy || !changesSelection(e.target) || !wouldLoseWork()) return;
		if (window.confirm('修改选择会清除本次建议和修改过的摘录，已计用量不会退回。是否继续？')) return;
		for (const old of snapshot) {
			old.control.checked = old.checked;
			old.control.indeterminate = old.mixed;
		}
		e.stopImmediatePropagation();
		sync();
	}, true);
	// Validate before the header action, then read the actual rows after it runs.
	form.addEventListener('change',e=>{
		if (busy) { lockSelection(true); return; }
		if (changesSelection(e.target)) {
			const hadPreview = !!data;
			reset();
			if (hadPreview) msg('页面或任务选择已变化，请重新预览。');
		} else if (box.contains(e.target)) sync();
	});
	box.addEventListener('input',()=>{if(data&&!busy) sync();});
	get('controls').hidden=false;
	sync();
})();
