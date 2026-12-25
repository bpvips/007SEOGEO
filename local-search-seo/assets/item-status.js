(function () {
	'use strict';

	// Keep the ordinary edit link as the fallback, including Ctrl/Cmd-click.
	document.addEventListener('click', function (event) {
		const link = event.target.closest('a.llq-light-open');
		if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
		const template = link.nextElementSibling;
		if (!template || !template.matches('template.llq-light-template')) return;
		const dialog = document.createElement('dialog');
		if (!dialog.showModal) return;
		event.preventDefault();
		dialog.className = 'llq-light-modal';
		dialog.setAttribute('aria-labelledby', 'llq-light-title');
		dialog.appendChild(template.content.cloneNode(true));
		dialog.querySelector('.llq-light-close').addEventListener('click', function () { dialog.close(); });
		dialog.addEventListener('close', function () {
			dialog.remove();
			link.focus();
		});
		dialog.addEventListener('click', function (e) {
			if (e.target !== dialog) return;
			const box = dialog.getBoundingClientRect();
			if (e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom) dialog.close();
		});
		document.body.appendChild(dialog);
		dialog.showModal();
	});

	// Independent of the SEO snapshot. Only process rows in view, including quick-edit replacements.
	function watchRows(table) {
		const pending = new Set();
		let busy = false;
		async function readBatch() {
			if (busy || !pending.size) return;
			busy = true;
			const cells = Array.from(pending).slice(0, 8);
			const body = new URLSearchParams({action: 'llq_geo_lights', nonce: window.llqItemStatus.nonce});
			cells.forEach(function (cell) {
				pending.delete(cell);
				body.append('ids[]', cell.dataset.llqGeoId);
			});
			const controller = new AbortController();
			const timer = setTimeout(function () { controller.abort(); }, 18000);
			try {
				const response = await fetch(window.ajaxurl, {
					method: 'POST', credentials: 'same-origin', body: body, signal: controller.signal
				});
				const result = await response.json();
				if (!response.ok || !result.success) throw new Error('Unavailable');
				cells.forEach(function (cell) {
					const markup = result.data[cell.dataset.llqGeoId];
					if (typeof markup !== 'string') throw new Error('Missing result');
					if (cell.isConnected) cell.innerHTML = markup;
				});
			} catch (error) {
				cells.forEach(function (cell) {
					const link = cell.querySelector('a:not(.llq-light-open)');
					if (link) {
						link.textContent = '读取失败';
						link.title = '点击打开 GEO 核验，或刷新列表重试。';
					}
				});
			} finally {
				clearTimeout(timer);
				busy = false;
				readBatch();
			}
		}
		function enqueue(cell) {
			cell.querySelector('a').textContent = '核验中…';
			pending.add(cell);
		}
		const visible = window.IntersectionObserver && new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					visible.unobserve(entry.target);
					enqueue(entry.target);
				}
			});
			readBatch();
		}, {rootMargin: '150px'});
		function watch(row) {
			row.querySelectorAll('.llq-geo-cell').forEach(function (cell) {
				if (visible) visible.observe(cell);
				else enqueue(cell);
			});
			readBatch();
		}
		watch(table);
		new MutationObserver(function (changes) {
			changes.forEach(function (entry) {
				entry.addedNodes.forEach(function (node) {
					if (node.nodeType === 1) watch(node);
				});
			});
		}).observe(table, {childList: true});
	}

	// Filenames, lazy thumbnails and replacement previews must not cover or remove the light.
	function watchGrid(grid) {
		const selector = '.attachment[data-id]';
		function mark(tile) {
			if (!tile || !tile.dataset.id || !tile.isConnected) return;
			const model = wp.media.attachment(tile.dataset.id);
			const nonces = model.get('nonces');
			const alt = model.get('alt');
			let badge = tile.querySelector('.llq-alt-marker');
			if (!nonces || !nonces.update || model.get('type') !== 'image' || model.get('uploading') || typeof alt !== 'string') {
				if (badge) { badge.remove(); tile.removeAttribute('aria-description'); }
				return;
			}
			const ready = alt.trim() !== '';
			if (!badge) {
				badge = document.createElement('span');
				badge.appendChild(document.createElement('span'));
				badge.appendChild(document.createTextNode(''));
				tile.appendChild(badge);
			}
			badge.className = 'llq-alt-marker llq-light llq-light--' + (ready ? 'good' : 'review');
			badge.lastChild.nodeValue = ready ? 'Alt 已填' : 'Alt 待核对';
			tile.setAttribute('aria-description', ready ? '已填写图片替代文字' : '替代文字为空，装饰图片可留空');
		}
		new MutationObserver(function (changes) {
			const tiles = new Set();
			changes.forEach(function (entry) {
				const tile = entry.target.closest(selector);
				if (tile) tiles.add(tile);
				entry.addedNodes.forEach(function (node) {
					if (node.nodeType !== 1) return;
					if (node.matches(selector)) tiles.add(node);
					else node.querySelectorAll(selector).forEach(function (item) { tiles.add(item); });
				});
			});
			tiles.forEach(mark);
		}).observe(grid, {childList: true, subtree: true, attributes: true, attributeFilter: ['data-id']});
		grid.querySelectorAll(selector).forEach(mark);
	}

	function start() {
		const table = document.querySelector('.wp-list-table #the-list');
		if (table && window.llqItemStatus && window.ajaxurl) watchRows(table);
		const grid = document.getElementById('wp-media-grid');
		if (grid && window.wp && wp.media && typeof wp.media.attachment === 'function') watchGrid(grid);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
	else start();
})();
