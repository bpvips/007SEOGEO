(function () {
	'use strict';

	const form = document.querySelector('.llq-inspection [data-llq-lookup]');
	if (!form) return;
	const modes = form.querySelectorAll('input[name="lookup"]');
	const ids = form.elements.ids;
	const url = form.elements.url;
	const selectedPage = form.querySelector('[data-llq-selected-page]');
	function sync() {
		const byUrl = form.elements.lookup.value === 'url';
		form.querySelector('[data-llq-product-compare]').hidden = byUrl;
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
