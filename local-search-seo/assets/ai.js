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
	const switches = Array.from(preferences.querySelectorAll('input[name="features[]"]'));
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
	function feedback(message = '', kind = '') {
		result.dataset.kind = kind;
		result.textContent = message;
	}
	function clearModels() {
		find('list').hidden = true;
		list.replaceChildren();
	}
	function sync() {
		const active = enabled.checked;
		const target = endpoint();
		const matches = provider() === saved.service && target === saved.base;
		const preferencesChanged = selected().join(',') !== saved.features.join(',') || limit.value !== String(saved.daily_limit);
		const dirty = active !== saved.enabled || (active && (preferencesChanged || !matches || model.value.trim() !== saved.model || key.value !== ''));
		find('state').textContent = dirty ? '未保存' : saved.enabled ? '已启用' : '未启用';
		find('state').dataset.state = dirty ? 'pending' : saved.enabled ? 'on' : 'off';
		find('target').textContent = target || '待填写';
		find('custom').hidden = provider() !== 'custom';
		find('fields').disabled = busy || !active;
		preferences.disabled = busy || !active;
		base.disabled = provider() !== 'custom';
		key.placeholder = matches && saved.hasKey ? '留空沿用，输入新密钥可替换' : '填写服务商提供的 API 密钥';
		find('key-note').textContent = matches && saved.hasKey ? '已加密保存' : saved.hasKey ? '新接口需重填' : '';
		enabled.disabled = busy;
		action('test').disabled = busy || !active;
		action('save').disabled = busy || (!active && !saved.enabled);
		action('save').textContent = !active && saved.enabled ? '保存并停用' : '保存设置';
		action('reset').disabled = busy;
		action('reset').hidden = !saved.hasKey;
	}
	function restore() {
		enabled.checked = saved.enabled;
		field('provider').value = saved.service;
		base.value = saved.service === 'custom' ? saved.base : '';
		model.value = saved.model;
		for (const item of switches) item.checked = saved.features.includes(item.value);
		limit.value = String(saved.daily_limit);
		key.value = '';
		clearModels();
		sync();
	}
	function changed(e) {
		const el = e.target;
		if (el === list) {
			if (list.value) {
				model.value = list.value;
				list.value = '';
				list.options[0].text = '切换模型（' + (list.options.length - 1) + '）';
			}
		} else if (el !== model && !preferences.contains(el)) {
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
		feedback(message, 'error');
		el.focus();
	}
	async function run(op) {
		if (busy) return;
		const remote = op === 'models' || op === 'test';
		const target = endpoint();
		let question = '';
		if (op === 'reset') {
			question = '删除本站 AI 密钥、接口与模型设置，并重置功能选择及上限？服务商的密钥仍然有效。';
		} else if (op === 'disable') {
			question = '停用全部 AI 功能并保留上次保存的配置？本次未保存的输入将放弃。';
		} else {
			if (!enabled.checked) return;
			if (!target || !/^https:\/\/[a-z0-9.-]+(?:\/[a-z0-9._-]+)+$/i.test(target)) return invalid(base, '请填写 HTTPS 接口地址，不含密钥或查询参数。');
			if (!key.value.trim() && !(saved.hasKey && provider() === saved.service && target === saved.base)) return invalid(key, '请填写当前接口的 API 密钥。');
			if (op !== 'models' && !model.value.trim()) return invalid(model, '请读取模型后选择，或手填模型 ID。');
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
				body.set('daily_limit', String(limit.valueAsNumber));
			}
		}
		if (op === 'models') clearModels();
		busy = true;
		form.setAttribute('aria-busy', 'true');
		sync();
		feedback(op === 'models' ? '正在读取模型…' : op === 'test' ? '正在测试连接…' : '正在保存…');
		const controller = new AbortController();
		const timer = setTimeout(() => controller.abort(), 40000);
		try {
			const response = await fetch(form.action, {signal:controller.signal, method:'POST', body, credentials:'same-origin', mode:'same-origin', redirect:'error', cache:'no-store'});
			const reply = await response.json();
			if (!reply || !reply.data || typeof reply.data.message !== 'string') throw new Error();
			if (!response.ok || !reply.success) {
				feedback(reply.data.message, 'error');
				return;
			}
			if (reply.data.saved) {
				saved = reply.data.saved;
				restore();
			}
			if (reply.data.models) {
				list.append(new Option('选择账号模型（' + reply.data.models.length + '）', ''));
				reply.data.models.forEach(id => list.append(new Option(id, id)));
				find('list').hidden = false;
			}
			feedback(reply.data.message, 'success');
		} catch (error) {
			feedback('未收到有效响应，请先核对网络和登录状态。请求不会自动重试。', 'error');
		} finally {
			clearTimeout(timer);
			busy = false;
			form.removeAttribute('aria-busy');
			sync();
			if (op === 'models' && !find('list').hidden) list.focus();
		}
	}
	form.addEventListener('input', changed);
	form.addEventListener('submit', e => { e.preventDefault(); run(enabled.checked ? 'save' : 'disable'); });
	for (const op of ['models','test','reset']) action(op).addEventListener('click', () => run(op));
	restore();
})();
