/* GEO controls only. No editor writes, remote calls or model requests. */
(() => {
	'use strict';
	const list = document.querySelector('.llq-g-index');
	const picker = document.querySelector('.llq-g-picker');
	if (picker) {
		document.addEventListener('click', e => { if (!picker.contains(e.target)) picker.open = false; });
		picker.addEventListener('keydown', e => {
			if (e.key === 'Escape') { picker.open = false; picker.querySelector('summary').focus(); }
		});
	}
	if (list) {
		const filter = list.querySelector('[data-geo-filter]');
		const form = list.querySelector('[data-geo-compare]');
		const options = Array.from(list.querySelectorAll('[data-geo-select]'));
		const rows = Array.from(list.querySelectorAll('[data-geo-tone]'));
		const titles = JSON.parse(list.dataset.geoCarried || '[]');
		const initial = form?.querySelector('[name=ids]').defaultValue || '';
		const picked = new Map(initial ? initial.split(',').map((id, i) => [id, titles[i]]) : []);
		const bar = list.querySelector('.llq-g-bar');
		const address = new URL(location.href);
		const review = filter?.querySelector('input');
		const links = document.querySelectorAll('.llq-g-tabs a, .llq-g-index a[href]');
		const values = (params, name, value) => {
			if (value) params.set(name, value);
			else params.delete(name);
		};
		const carry = (target, name, value) => {
			let field = target.elements.namedItem(name);
			if (!value) { field?.remove(); return; }
			if (!field) {
				field = document.createElement('input');
				field.name = name;
				field.type = 'hidden';
				target.append(field);
			}
			field.value = value;
		};
		const refresh = () => {
			const issues = review?.checked ? '1' : '';
			const ids = Array.from(picked.keys()).join(',');
			const count = picked.size;
			rows.forEach(row => {
				row.hidden = !!issues && !['urgent','review'].includes(row.dataset.geoTone);
			});
			const empty = list.querySelector('[data-geo-none]');
			if (empty) empty.hidden = rows.some(row => !row.hidden);
			for (const link of links) {
				const url = new URL(link.href);
				if (url.origin !== location.origin || url.searchParams.get('page') !== 'local-search-seo-geo-compose') continue;
				values(url.searchParams, 'geo_review', link.hasAttribute('data-geo-clear-search') ? '' : issues);
				values(url.searchParams, 'geo_ids', ids);
				link.href = url.href;
			}
			for (const target of bar.querySelectorAll('form')) {
				carry(target, 'geo_ids', ids);
				carry(target, 'geo_review', issues);
				if (!target.classList.contains('llq-g-search')) {
					carry(target, 'geo_search', address.searchParams.get('geo_search'));
					carry(target, 'geo_page', address.searchParams.get('geo_page'));
				}
			}
			values(address.searchParams, 'geo_ids', ids);
			values(address.searchParams, 'geo_review', issues);
			if (location.href !== address.href) history.replaceState(history.state, '', address);
			if (!form) return;
			options.forEach(node => {
				node.checked = picked.has(node.value);
				node.disabled = count >= 3 && !node.checked;
			});
			form.querySelector('[name=ids]').value = ids;
			form.querySelector('button[type=submit]').disabled = !count || count > 3;
			form.querySelector('span').textContent = count ? '已选 ' + count + ' / 3 页' : '最多选 3 页对比';
			form.querySelector('[data-geo-reset]').hidden = !count;
			const group = form.querySelector('[data-geo-picked]');
			group.replaceChildren();
			for (const [id, title] of picked) {
				const remove = document.createElement('button');
				remove.type = 'button';
				remove.textContent = '#' + id + ' ' + title + ' ×';
				remove.title = title;
				remove.setAttribute('aria-label', '移除 #' + id + ' ' + title);
				remove.addEventListener('click', () => {
					picked.delete(id);
					refresh();
					(group.querySelector('button') || options.find(n => n.value === id) || review)?.focus();
				});
				group.append(remove);
			}
			form.hidden = !options.length && !count;
		};
		if (filter) filter.hidden = false;
		list.addEventListener('change', e => {
			const option = e.target;
			if (option === review) return refresh();
			if (!option.matches('[data-geo-select]')) return;
			if (!option.checked) picked.delete(option.value);
			else if (picked.size < 3) picked.set(option.value, option.dataset.title);
			refresh();
		});
		form?.querySelector('[data-geo-reset]').addEventListener('click', () => {
			picked.clear();
			refresh();
			(review || options[0])?.focus();
		});
		window.addEventListener('pageshow', e => { if (e.persisted) refresh(); });
		refresh();
	}
	const reveal = () => {
		if (location.hash === '#llq-geo-compose') {
			const target = document.getElementById('llq-geo-compose');
			if (!target) return;
			target.open = true;
			target.scrollIntoView({block:'start'});
		}
	};
	window.addEventListener('hashchange', reveal);
	document.querySelector('a[href="#llq-geo-compose"]')?.addEventListener('click', () => setTimeout(reveal, 0));
	reveal();

	const panel = document.querySelector('#llq-editor-geo [data-geo-post]');
	if (!panel) return;
	// Classic/table blocks may redraw on focus or contain several cells. Only select a unique matching block.
	function locateBlock(quote) {
		const store = window.wp?.data;
		if (!document.body.classList.contains('block-editor-page') ||
			String(store?.select('core/editor')?.getCurrentPostId()) !== panel.dataset.geoPost) return null;
		const canvas = document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
		const root = canvas.querySelector('.is-root-container') || canvas.querySelector('.editor-styles-wrapper');
		if (!root || root.textContent.length > 524288) return null;
		const compact = value => value.replace(/\s+/g, '');
		const key = compact(quote);
		const text = compact(root.textContent);
		if (!key || !text.includes(key) || text.indexOf(key) !== text.lastIndexOf(key)) return null;
		const matches = Array.from(root.querySelectorAll('[data-block]')).filter(el => compact(el.textContent).includes(key));
		const node = matches.pop();
		if (!node || !node.dataset.block || !store.select('core/block-editor')?.getBlock(node.dataset.block)) return null;
		store.dispatch('core/block-editor').selectBlock(node.dataset.block);
		return node;
	}
	const locate = button => {
		const row = button.closest('.llq-g-item');
		const details = row.closest('details');
		if (details) details.open = true;
		const quote = button.dataset.geoQuote;
		const found = window.llqAiLocate?.(quote, 'editor', panel.dataset.geoPost);
		let block;
		if (!found) {
			try { block = locateBlock(quote); } catch (_) { /* a cross-origin or still loading editor */ }
		}
		const label = found ? '已选中原文。' : block ? '已定位所在区块，请在区块内核对原文。' : '无法唯一定位，请按上方原文核对编辑器或构造器。';
		row.querySelector('[role=status]').textContent = label;
		if (!found && !block) {
			row.scrollIntoView({block:'center'});
			return;
		}
		const pane = panel.closest('.edit-post-meta-boxes-main');
		if (pane && pane.getBoundingClientRect().height > window.innerHeight / 2) {
			pane.querySelector('.edit-post-meta-boxes-main__presenter > button[aria-expanded="true"]')?.click();
		}
		if (block) requestAnimationFrame(() => block.scrollIntoView({block:'center'}));
	};
	panel.addEventListener('click', event => {
		const button = event.target.closest('[data-geo-quote]');
		if (button) locate(button);
	});
	const key = new URLSearchParams(location.search).get('llq_geo_line');
	if (!key || !/^[a-f0-9]{16}$/.test(key)) return;
	const button = panel.querySelector('[data-geo-key="' + key + '"]');
	if (!button) {
		const note = document.createElement('p');
		note.textContent = '未找到同一条原文，内容可能已更新，请重新检查。';
		panel.prepend(note);
		return;
	}
	// The WP meta-box and the editor iframe mount separately. Only follow explicit deep links.
	const ready = () => {
		const deadline = Date.now() + 15000;
		let opened = false;
		function selectWhenReady() {
			if (Date.now() > deadline || !button.isConnected) return;
			const pending = () => setTimeout(selectWhenReady, 180);
			if (document.body.classList.contains('modal-open')) return pending();
			const box = panel.closest('.postbox');
			if (box?.classList.contains('closed') && !opened) {
				opened = true;
				box.querySelector('.handlediv')?.click();
			}
			if (!panel.getClientRects().length) return pending();
			if (document.body.classList.contains('block-editor-page')) {
				const doc = document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
				const canvas = doc.querySelector('.is-root-container') || doc.querySelector('.editor-styles-wrapper');
				if (!canvas?.querySelector('[data-block]') || !canvas.textContent.trim()) return pending();
				// Yield to the user if editing has already started.
				if (window.wp?.data?.select('core/editor')?.isEditedPostDirty?.()) return;
			}
			locate(button);
		}
		selectWhenReady();
	};
	if (document.readyState === 'complete') ready();
	else window.addEventListener('load', ready, {once:true});
})();
