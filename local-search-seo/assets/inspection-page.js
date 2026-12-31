(function () {
	'use strict';

	const form = document.querySelector('.llq-inspection [data-llq-lookup]');
	if (!form) return;
	const modes = form.querySelectorAll('input[name="lookup"]');
	const ids = form.elements.ids;
	const url = form.elements.url;
	const selectedPage = form.querySelector('[data-llq-selected-page]');
	const help = form.querySelector('[data-llq-product-compare]');
	const instructions = help.textContent;
	const tooLarge = value => {
		const max = ids.dataset.idMax;
		return !!max && (value.length > max.length || (value.length === max.length && value > max));
	};
	function checkIds(active) {
		const values = active ? ids.value.trim().split(/[\s,，]+/u).filter(Boolean) : [];
		const num = new Set(values.map(value => value === '0' ? ids.dataset.frontId : value)).size;
		let error = '';
		if (values.length > 3) error = '一次最多填写 3 个编号，请分批复检。';
		else if ((active && ids.value && !values.length) || values.some(v => !/^(0|[1-9][0-9]*)$/.test(v) || tooLarge(v))) {
			error = '请输入有效的数字编号。首页填 0，多个编号用逗号分隔。';
		}
		ids.setCustomValidity(error);
		ids.setAttribute('aria-invalid', error ? 'true' : 'false');
		help.textContent = error || (num < values.length ? '有重复页面，将合并为 ' + num + ' 页复检。' : instructions);
		help.classList.toggle('llq-input-error', !!error);
	}
	function sync() {
		const byUrl = form.elements.lookup.value === 'url';
		help.hidden = byUrl;
		checkIds(!byUrl);
		ids.parentElement.hidden = byUrl;
		url.parentElement.hidden = !byUrl;
		if (selectedPage) selectedPage.hidden = byUrl || ids.value !== ids.defaultValue;
		ids.disabled = byUrl;
		ids.required = !byUrl;
		url.disabled = !byUrl;
		url.required = byUrl;
	}
	ids.addEventListener('input', sync);
	modes.forEach((mode) => mode.addEventListener('change', sync));
	sync();

	document.querySelectorAll('.llq-inspection-comparison').forEach(function (panel) {
		const extra = panel.querySelectorAll('[data-llq-technical]');
		const toggle = panel.querySelector('.llq-technical-toggle');
		if (!extra.length || !toggle) return;

		function expand(open) {
			extra.forEach((row) => { row.hidden = !open; });
			toggle.setAttribute('aria-expanded', String(open));
			toggle.textContent = open ? '收起其他检查项' : '查看其他 ' + extra.length + ' 项技术细节';
		}
		expand(false);
		toggle.hidden = false;
		toggle.addEventListener('click', () => expand(toggle.getAttribute('aria-expanded') !== 'true'));
	});
})();
