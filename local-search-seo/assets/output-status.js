(function () {
	'use strict';

	var settings = document.querySelector('[data-llq-output-settings]');
	if (settings) {
		var switches = settings.querySelectorAll('[data-llq-output-switch]');
		var preview = settings.querySelector('[data-llq-owner-preview]');
		var handoffs = Array.from(settings.querySelectorAll('input[name="llq_output_settings[external][]"]'));
		function changes() {
			return handoffs.filter(function (box) { return box.checked !== box.defaultChecked; })
				.map(function (box) { return box.parentNode.textContent.trim() + (box.checked ? '交给其他组件' : '取消手工让权'); });
		}
		function showConflicts() {
			switches.forEach(function (control) {
				var field = control.dataset.llqOutputSwitch;
				var warning = settings.querySelector('[data-llq-output-conflict="' + field + '"]');
				var delegated = settings.querySelector('input[name="llq_output_settings[external][]"][value="' + field + '"]');
				if (!delegated || !warning) return;
				warning.hidden = !control.checked || !(control.dataset.llqProvider || delegated.checked);
				var assign = settings.querySelector('[data-llq-assign="' + field + '"]');
				if (assign) assign.hidden = !control.checked || !delegated.checked;
				var line = settings.querySelector('[data-llq-owner-line="' + field + '"]');
				if (line) line.hidden = control.checked !== control.defaultChecked || delegated.checked !== delegated.defaultChecked;
			});
			if (preview) {
				var edits = changes();
				preview.textContent = edits.length ? '待保存的全站变更：' + edits.join('、') + '。保存后仍需核对单页规则并复检。' : '';
			}
		}
		settings.addEventListener('click', function (event) {
			var btn = event.target.closest('[data-llq-assign]');
			if (!btn) return;
			handoffs.forEach(function (box) { if (box.value === btn.dataset.llqAssign) box.checked = false; });
			showConflicts();
			if (preview) preview.scrollIntoView({ block: 'nearest' });
		});
		settings.addEventListener('submit', function (event) {
			var edits = changes();
			if (edits.length && !window.confirm('将更改全站输出分工：' + edits.join('、') + '。请确认没有其他组件重复输出。是否保存？')) event.preventDefault();
		});
		settings.addEventListener('change', showConflicts);
		showConflicts();
	}

	document.addEventListener('input', function (event) {
		if (event.target.id !== 'local-seo-title') {
			return;
		}
		var preview = document.querySelector('[data-llq-title-preview]');
		if (!preview) {
			return;
		}
		preview.textContent = event.target.value.trim() || preview.dataset.llqFallback;
		var hint = document.querySelector('[data-llq-baidu-hint]');
		var characters = Array.from(preview.textContent);
		if (hint) {
			hint.textContent = characters.length > 32
				? '标题超过 32 字，请按需精简并保留重要型号和限定条件。'
				: '32 字仅为编辑参考，请优先准确表达主题。';
		}
	});
})();
