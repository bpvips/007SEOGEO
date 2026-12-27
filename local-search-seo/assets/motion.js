(function () {
	'use strict';
	const workspace = document.querySelector('.llq-workspace');
	const toggle = workspace && workspace.querySelector('[data-llq-motion-switch]');
	if (!toggle || !window.matchMedia) return;

	const key = 'local-search-seo-motion';
	const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
	const feedback = toggle.querySelector('[role="tooltip"]');
	let enabled = true;
	try { enabled = window.localStorage.getItem(key) !== 'off'; } catch (error) { /* session only */ }
	function motion() {
		const active = enabled && !reduce.matches;
		workspace.dataset.motion = active ? 'on' : 'off';
		toggle.setAttribute('aria-pressed', String(active));
		toggle.setAttribute('aria-disabled', String(reduce.matches));
		const text = reduce.matches ? '已遵循系统的减少动态效果设置' : active ? '关闭界面动效' : '开启界面动效';
		feedback.textContent = text;
		toggle.setAttribute('aria-description', text);
		workspace.dispatchEvent(new CustomEvent('llq:motion'));
	}
	toggle.hidden = false;
	motion();
	toggle.addEventListener('click', function () {
		if (reduce.matches) return;
		enabled = !enabled;
		try { window.localStorage.setItem(key, enabled ? 'on' : 'off'); } catch (error) { /* session only */ }
		motion();
	});
	if (reduce.addEventListener) reduce.addEventListener('change', motion);
	else if (reduce.addListener) reduce.addListener(motion);
	window.addEventListener('storage', function (event) {
		if (event.key !== key) return;
		enabled = event.newValue !== 'off';
		motion();
	});

	if (workspace.dataset.motion === 'on') {
		const panels = workspace.querySelectorAll(':scope > .llq-panel, :scope > .llq-page-intro, .llq-overview-grid > * > section, .llq-home-side > nav');
		Array.from(panels).slice(0,7).forEach((item, i) => {
			item.style.animationDelay = (i * 42) + 'ms';
			item.classList.add('llq-enter');
			window.setTimeout(function () {
				item.classList.remove('llq-enter');
				item.style.removeProperty('animation-delay');
			}, 760);
		});
	}
	const tabs = workspace.querySelectorAll('[data-llq-tab-panel]');
	if (tabs.length && window.MutationObserver) {
		const observer = new MutationObserver(function (records) {
			for (const record of records) {
				const panel = record.target;
				panel.classList.toggle('llq-reveal', !panel.hidden && workspace.dataset.motion === 'on');
			}
		});
		tabs.forEach(panel => observer.observe(panel, {attributes:true,attributeFilter:['hidden']}));
	}
})();
