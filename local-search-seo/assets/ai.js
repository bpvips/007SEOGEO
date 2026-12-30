(() => {
	'use strict';
	const form = document.getElementById('llq-ai-form');
	if (!form || !window.fetch || !window.AbortController) return;
	const field = name => form.elements.namedItem(name);
	const find = name => form.querySelector('[data-ai-' + name + ']');
	const action = op => form.querySelector('[data-ai-action="' + op + '"]');
	const enabled = field('enabled'), key = field('key'), model = field('model'), base = field('base');
	const list = form.querySelector('#llq-ai-select');
	const preferences = find('preferences');
	const limit = field('daily_limit');
	const tokenLimits = find('tokens');
	const caps = Array.from(tokenLimits.querySelectorAll('[data-preset]'), input => {
		const mode = field(input.name + '_mode');
		return {input, mode, value: () => mode.value === 'model' ? 0 : input.valueAsNumber};
	});
	const switches = Array.from(preferences.querySelectorAll('input[name="features[]"]'));
	const operators = Array.from(preferences.querySelectorAll('input[name="operators[]"]'));
	const operatorKeys = () => operators.filter(item => item.checked).map(item => item.value);
	const selected = () => switches.filter(item => item.checked).map(item => item.value);
	const result = find('result');
	let saved = JSON.parse(form.dataset.saved), busy = false;
	const provider = () => field('provider').value;
	function endpoint() {
		if (provider() === 'official') return form.dataset.official;
		const value = base.value.trim().replace(/\/$/, '').replace(/\/(models|chat\/completions)$/, '');
		if (!value) return '';
		return value.replace(/^https:\/\/([^/]+)/i, (_, host) => 'https://' + host.toLowerCase().replace(/:443$/, ''))
			.replace(/^(https:\/\/[^/]+)$/, '$1/v1');
	}
	const common = ['title', 'description', 'diagnosis'];
	const validTarget = url => /^https:\/\/[a-z0-9.-]+(?:\/[a-z0-9._-]+)+$/i.test(url)
		&& !/\/sk-[a-z0-9_-]{8,}/i.test(url) && !(key.value.trim() && url.includes(key.value.trim()));
	let testState = '';

	function feedback(message = '', kind = '', atConnection = false) {
		const slot = atConnection ? find('request-note') : form.querySelector('.llq-ai-footer-note');
		if (result.parentNode !== slot) slot.prepend(result);
		find('request-note').hidden = !atConnection || !message;
		find('save-hint').hidden = !atConnection && !!message;
		result.dataset.kind = kind;
		result.textContent = message;
	}
	function clearModels() {
		find('list').hidden = true;
		list.replaceChildren();
	}
	function syncCaps(active) {
		let invalid = false;
		tokenLimits.disabled = busy || !active;
		for (const {input, mode} of caps) {
			const custom = mode.value === 'custom';
			input.hidden = !custom;
			input.disabled = !custom || busy || !active;
			const bad = active && custom && (!/^[0-9]+$/.test(input.value) ||
				input.valueAsNumber < 1 || input.valueAsNumber > Number(input.max));
			input.setAttribute('aria-invalid', String(bad));
			invalid = invalid || bad;
		}
		find('token-error').hidden = !invalid;
		return invalid;
	}
	function sync() {
		const active = enabled.checked;
		const invalidCap = syncCaps(active);
		const target = endpoint();
		const matches = provider() === saved.service && target === saved.base;
		const hasKey = !!key.value.trim() || (matches && saved.hasKey);
		const choices = selected();
		const extras = operatorKeys();
		const missing = extras.includes('batch') && !choices.includes('title') && !choices.includes('description');
		const preferencesChanged = extras.join(',') !== (saved.operators || []).join(',') || choices.join(',') !== saved.features.join(',') ||
			limit.value !== String(saved.daily_limit) || invalidCap || caps.some(cap => cap.value() !== saved[cap.input.name]);
		const dirty = active !== saved.enabled || (active && (preferencesChanged || !matches || model.value.trim() !== saved.model || key.value !== ''));
		const ready = active && hasKey && validTarget(target) && !!model.value.trim();
		const count = choices.length + extras.length;
		find('dependency').hidden = !active || !missing;
		find('batch-links').hidden = !ready || dirty || !extras.length || busy;
		find('batch-link').hidden = !extras.includes('batch');
		find('image-link').hidden = !extras.includes('alt');
		let guide;
		if (!active) guide = saved.enabled ? '保存后停用，保留上次保存的密钥与功能选择。' : '打开总开关，配置模型并选择要用的功能。';
		else if (!ready) guide = '填写服务与模型，选择要在编辑器中使用的功能。';
		else if (!count) guide = '尚未选择功能。选好并保存后，编辑器才会显示「AI 页面分析」。';
		else if (missing) guide = '批量优化需要标题或描述建议。';
		else if (!choices.length) guide = '图片说明请从「批量修改 → 图片说明」进入。';
		else guide = dirty ? '保存后刷新已打开的编辑器，新的选择才会生效。' : '打开文章、页面或商品，在「AI 页面分析」里核对并发送。';
		form.dataset.mode = !active ? 'off' : !ready ? 'setup' : !count ? 'empty' : 'ready';
		form.dataset.dirty = dirty ? 'true' : 'false';
		find('guide').textContent = guide;
		find('selected').textContent = count + ' / ' + (switches.length + operators.length);
		find('selected').setAttribute('aria-label', '已选 ' + count + ' 项，共 ' + (switches.length + operators.length) + ' 项');
		find('state').textContent = dirty ? '未保存' : saved.enabled ? '已启用' : '未启用';
		find('state').dataset.state = dirty ? 'pending' : saved.enabled ? 'on' : 'off';
		find('target').textContent = !target ? '待填写' : validTarget(target) ? target : '地址待核对';
		find('custom').hidden = provider() !== 'custom';
		find('fields').disabled = busy || !active;
		preferences.disabled = busy || !active;
		limit.disabled = busy || !active;
		base.disabled = provider() !== 'custom';
		key.placeholder = matches && saved.hasKey ? '留空沿用，输入新密钥可替换' : '填写服务商提供的 API 密钥';
		find('key-note').textContent = key.value ? '待保存' : matches && saved.hasKey ? '已加密保存' : saved.hasKey ? '新接口需重填' : '';
		const test = find('test-state');
		test.textContent = !active ? '已停用' : testState === 'passed' ? '本次测试通过' : testState === 'failed' ? '测试未通过' : !ready ? '待配置' : '本次未测试';
		test.dataset.kind = testState;
		enabled.disabled = busy;
		action('test').disabled = busy || !active;
		action('save').disabled = busy || !dirty || invalidCap || (active && missing);
		action('save').textContent = !active && saved.enabled ? '保存并停用' : '保存设置';
		action('reset').disabled = busy;
		action('reset').hidden = !saved.hasKey;
		find('discard').hidden = !dirty;
		find('discard').disabled = busy;
		find('common').disabled = common.every(k => choices.includes(k));
		find('clear').disabled = count === 0;
		if (find('start')) {
			find('start').hidden = dirty || !ready || !choices.length || busy;
			if (find('start').hidden) find('start').open = false;
		}
		find('save-hint').textContent = invalidCap ? '请检查单次输出 Token 上限。' : active && !count ? '未选功能时，仅保留接入配置。' :
			dirty ? '有未保存的更改，保存不会调用模型。' : '仅在确认发送时调用模型。';
		const usage = find('used');
		if (usage) {
			const used = Number(usage.dataset.aiUsed);
			const available = Math.max(0, saved.daily_limit - used);
			const meter = usage.querySelector('progress');
			meter.max = saved.daily_limit;
			meter.value = Math.min(saved.daily_limit, used);
			meter.setAttribute('aria-valuetext', '今日已用 ' + used + ' 次，上限 ' + saved.daily_limit + ' 次');
			usage.dataset.exhausted = available === 0 ? 'yes' : 'no';
			find('remaining').textContent = available ? '还可分析 ' + available + ' 次' : '已达今日上限';
			find('limit-note').textContent = limit.value !== String(saved.daily_limit) && active
				? '用量按已保存的上限 ' + saved.daily_limit + ' 次计算。'
				: !available ? '明天按站点时区重置，仍可查看已有记录。'
					: '按站点时区每天重置，读取模型和测试连接不占次数。';
		}
	}
	function restore() {
		form.dataset.configured = saved.enabled && saved.hasKey && saved.model ? 'yes' : 'no';
		enabled.checked = saved.enabled;
		field('provider').value = saved.service;
		base.value = saved.service === 'custom' ? saved.base : '';
		model.value = saved.model;
		for (const item of switches) item.checked = saved.features.includes(item.value);
		for (const item of operators) item.checked = (saved.operators || []).includes(item.value);
		limit.value = String(saved.daily_limit);
		for (const {input, mode} of caps) {
			const cap = saved[input.name];
			mode.value = cap ? 'custom' : 'model';
			input.value = cap ? String(cap) : input.dataset.preset;
		}
		key.value = '';
		clearModels();
		sync();
	}
	function changed(e) {
		const el = e.target;
		const preference = preferences.contains(el) || el === limit || tokenLimits.contains(el);
		if (!preference) testState = '';
		if (el === list) {
			if (list.value) {
				model.value = list.value;
				list.value = '';
				list.options[0].text = '切换模型（' + (list.options.length - 1) + '）';
			}
		} else if (el !== model && !preference) {
			clearModels();
			if (el.name === 'provider' || el === base) {
				key.value = '';
				model.value = provider() === saved.service && endpoint() === saved.base ? saved.model : '';
			}
			if (el === enabled && !enabled.checked) key.value = '';
		}
		feedback();
		sync();
	}
	function invalid(el, message) {
		feedback(message, 'error', true);
		el.focus();
	}
	async function run(op) {
		if (busy) return;
		if (op === 'save' && syncCaps(enabled.checked)) {
			tokenLimits.querySelector('[aria-invalid="true"]').focus();
			return;
		}
		const remote = op === 'models' || op === 'test';
		const target = endpoint();
		let question = '';
		if (op === 'reset') {
			question = '删除本站 AI 密钥、接口与模型设置，并重置功能选择及上限？服务商的密钥仍然有效。';
		} else if (op === 'disable') {
			question = '停用全部 AI 功能并保留上次保存的配置？本次未保存的输入将放弃。';
		} else {
			if (!enabled.checked) return;
			if (!validTarget(target)) return invalid(base, '请填写 HTTPS 接口地址，不含密钥或查询参数。');
			if (!key.value.trim() && !(saved.hasKey && provider() === saved.service && target === saved.base)) return invalid(key, '请填写当前接口的 API 密钥。');
			if (op !== 'models' && !model.value.trim()) return invalid(model, '请读取模型后选择，或手填模型 ID。');
			if (op !== 'models' && (/^sk-[a-z0-9_-]{8,}$/i.test(model.value.trim()) || (key.value.trim() && model.value.includes(key.value.trim())))) return invalid(model, '请检查模型 ID，密钥只应填在 API 密钥框。');
			if (remote) {
				question = op === 'test'
					? '向 ' + target + '/chat/completions 发送密钥并调用 ' + model.value.trim() + '？\n只发送固定测试消息，可能产生费用。'
					: '向 ' + target + '/models 发送密钥，读取此账号的模型列表？';
			} else if (saved.hasKey && (provider() !== saved.service || target !== saved.base || key.value)) {
				question = '用当前配置替换已保存的密钥和模型？';
			}
		}
		if (question && !window.confirm(question)) return;
		const body = new URLSearchParams({action:'llq_ai_connection', nonce:form.dataset.nonce, stamp:saved.stamp, operation:op, confirmed:question ? 'yes' : ''});
		if (op !== 'reset' && op !== 'disable') {
			body.set('enabled', 'yes');
			body.set('provider', provider());
			body.set('base', provider() === 'official' ? '' : base.value.trim());
			body.set('key', key.value.trim());
			if (op !== 'models') body.set('model', model.value.trim());
			if (op === 'save') {
				body.set('features', selected().join(','));
				body.set('operators', operatorKeys().join(','));
				body.set('daily_limit', String(limit.valueAsNumber));
				for (const cap of caps) body.set(cap.input.name, String(cap.value()));
			}
		}
		if (op === 'models') clearModels();
		if (op === 'test') testState = '';
		busy = true;
		form.setAttribute('aria-busy', 'true');
		sync();
		feedback(op === 'models' ? '正在读取模型…' : op === 'test' ? '正在测试连接…' : '正在保存…', '', remote);
		const controller = new AbortController();
		const timer = setTimeout(() => controller.abort(), 40000);
		try {
			const response = await fetch(form.action, {signal:controller.signal, method:'POST', body, credentials:'same-origin', mode:'same-origin', redirect:'error', cache:'no-store'});
			const reply = await response.json();
			if (!reply || !reply.data || typeof reply.data.message !== 'string') throw new Error();
			if (!response.ok || !reply.success) {
				if (op === 'test') testState = 'failed';
				feedback(reply.data.message, 'error', remote);
				return;
			}
			if (reply.data.saved) {
				if (op === 'reset' || op === 'disable') testState = '';
				saved = reply.data.saved;
				restore();
			}
			if (reply.data.models) {
				list.append(new Option('选择账号模型（' + reply.data.models.length + '）', ''));
				reply.data.models.forEach(id => list.append(new Option(id, id)));
				find('list').hidden = false;
			}
			if (op === 'test') testState = 'passed';
			const note = op === 'save' && !saved.features.length && !saved.operators?.length ? '已保存接入配置。尚未选择功能，编辑器暂不显示分析面板。' : reply.data.message;
			feedback(note, 'success', remote);
		} catch (error) {
			if (op === 'test') testState = 'failed';
			feedback('未收到有效响应，请先核对网络和登录状态。请求不会自动重试。', 'error', remote);
		} finally {
			clearTimeout(timer);
			busy = false;
			form.removeAttribute('aria-busy');
			sync();
			if (op === 'models' && !find('list').hidden) list.focus();
		}
	}
	const menu = find('start');
	if (menu) {
		document.addEventListener('click', event => {
			if (menu.open && !menu.contains(event.target)) menu.open = false;
		});
		menu.addEventListener('focusout', event => {
			if (event.relatedTarget && !menu.contains(event.relatedTarget)) menu.open = false;
		});
		menu.addEventListener('keydown', event => {
			if (event.key === 'Escape' && menu.open) {
				menu.open = false;
				menu.querySelector('summary').focus();
			}
		});
	}
	find('common').addEventListener('click', () => {
		if (busy || !enabled.checked) return;
		for (const item of switches) if (common.includes(item.value)) item.checked = true;
		feedback();
		sync();
	});
	find('clear').addEventListener('click', () => {
		if (busy || !enabled.checked) return;
		for (const item of [...switches, ...operators]) item.checked = false;
		feedback();
		sync();
	});
	find('discard').addEventListener('click', () => {
		if (busy) return;
		if (key.value && !window.confirm('放弃刚填入的密钥和未保存的更改？')) return;
		testState = '';
		restore();
		feedback('已恢复上次保存的设置。', 'success');
		enabled.focus({preventScroll:true});
	});
	form.addEventListener('input', changed);
	form.addEventListener('submit', e => { e.preventDefault(); run(enabled.checked ? 'save' : 'disable'); });
	for (const op of ['models','test','reset']) action(op).addEventListener('click', () => run(op));
	restore();
})();
