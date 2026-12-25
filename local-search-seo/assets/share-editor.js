(function () {
	'use strict';
	const clean = value => String(value || '').replace(/\s+/g, ' ').trim();
	const local = value => {
		if (!value) return '';
		try {
			const u = new URL(value, location.href);
			return u.origin === location.origin && !u.username && !u.password && !u.search && !u.hash ? u.href : '';
		} catch (_) { return ''; }
	};
	function showImage(img, url) {
		img.hidden = !url;
		if (url && img.src !== url) img.src = url;
		if (!url) img.removeAttribute('src');
	}
	function render(root) {
		const primary = root.querySelector('[data-primary] [data-picker]').dataset.url;
		root.querySelectorAll('[data-format]').forEach(panel => {
			const sources = [
				['专用图', panel.querySelector('[data-picker]').dataset.url],
				['本页代表图', primary], ['特色图', root.dataset.feature], ['站点默认图', root.dataset.global]
			];
			const picked = sources.find(pair => local(pair[1]));
			showImage(panel.querySelector('.llq-social-example img'), picked ? local(picked[1]) : '');
			panel.querySelector('[data-source]').textContent = picked ? '图片来源 · ' + picked[0] :
				(panel.dataset.format === 'og' ? '没有可用图片，暂不生成 Open Graph。' : '未选图，将使用文字摘要。');
			panel.querySelectorAll('[data-copy]').forEach(input => {
				const field = input.dataset.copy;
				const seo = document.getElementById('local-seo-' + field);
				const text = clean(input.value) || clean(seo && seo.value) || input.placeholder;
				panel.querySelector('[data-preview="' + field + '"]').textContent = text;
			});
		});
	}
	document.querySelectorAll('.llq-social[data-social]').forEach(root => {
		const tabs = root.querySelectorAll('[data-show]');
		const switchTab = value => {
			tabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.show === value)));
			root.querySelectorAll('[data-format]').forEach(panel => { panel.hidden = panel.dataset.format !== value; });
		};
		tabs.forEach(btn => btn.addEventListener('click', () => switchTab(btn.dataset.show)));
		switchTab('og');
		root.addEventListener('input', () => render(root));
		['title', 'description'].forEach(key => {
			const seo = document.getElementById('local-seo-' + key);
			if (seo) seo.addEventListener('input', () => render(root));
		});
		render(root);
	});
	document.querySelectorAll('.llq-pick[data-picker]').forEach(picker => {
		const set = (id, url) => {
			picker.dataset.url = url;
			picker.querySelector('input').value = String(id);
			picker.querySelector('input').dispatchEvent(new Event('change', { bubbles: true }));
			showImage(picker.querySelector('img'), url);
			picker.querySelector('[data-remove]').hidden = !id;
			const root = picker.closest('[data-social]');
			if (root) render(root);
		};
		picker.querySelector('[data-remove]').addEventListener('click', () => set(0, ''));
		picker.querySelector('[data-pick]').addEventListener('click', () => {
			if (!window.wp || !wp.media) { window.alert('请刷新后重试，媒体库未加载。'); return; }
			const frame = wp.media({ title: '选择本站图片', multiple: false, library: { type: 'image' }, button: { text: '使用此图片' } });
			frame.on('select', () => {
				const photo = frame.state().get('selection').first().toJSON();
				const url = local(photo.url);
				if (!url || !photo.id) { window.alert('请选择不含临时参数的本站图片。'); return; }
				set(photo.id, url);
			});
			frame.open();
		});
	});
})();
