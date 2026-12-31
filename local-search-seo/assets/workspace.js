(function () {
	'use strict';

	document.querySelectorAll('[data-llq-facts]').forEach(function (group) {
		const button = group.querySelector('[data-llq-add-fact]');
		const rows = () => group.querySelectorAll('.llq-fact-row');
		button.hidden = rows().length >= 12;
		button.addEventListener('click', function () {
			const index = rows().length;
			if (index >= 12) return;
			const row = rows()[0].cloneNode(true);
			row.querySelectorAll('input').forEach(function (input) {
				input.name = input.name.replace(/\[\d+\]/, '[' + index + ']');
				input.value = '';
			});
			button.before(row);
			button.hidden = index + 1 >= 12;
			row.querySelector('input').focus();
		});
	});
	const details = document.querySelector('[data-llq-schema-details]');
	const type = document.querySelector('[name="local_search_seo[schema_kind]"]');
	if (details && type) {
		function updateDetails() {
			for (const group of details.querySelectorAll('fieldset')) {
				group.hidden = group.disabled = group.dataset.type !== (type.value || details.dataset.default);
				if (group.hidden) continue;
				const business = group.querySelector('[name$="[business]"]');
				const hours = group.querySelector('[name$="[openingHours]"]');
				if (hours) {
					hours.disabled = !business.value;
					hours.closest('label').hidden = hours.disabled;
					group.querySelector('[name$="[address]"]').required = !!business.value;
					group.querySelector('[data-schema-note]').textContent = !business.value && hours.value ? '保存普通地点后不再保留营业时间。' : '';
				}
				const start = group.querySelector('[name$="[startDate]"]');
				const end = group.querySelector('[name$="[endDate]"]');
				const note = group.querySelector('[data-schema-note]');
				if (end) {
					end.min = start.value;
					note.textContent = end.value && (!start.value || end.value < start.value) ? '请核对开始和结束日期。' : '';
				}
			}
		}
		type.addEventListener('change',updateDetails);
		details.addEventListener('input',updateDetails);
		updateDetails();
	}
	document.querySelectorAll('[data-llq-media-alt]').forEach(button => {
		button.addEventListener('click', () => {
			const row = button.closest('.llq-image-line');
			const field = row.querySelector('input[type="text"]');
			if (field.value && field.value !== button.dataset.llqMediaAlt && !window.confirm('替换这一行尚未提交的图片说明？')) return;
			field.value = button.dataset.llqMediaAlt;
			row.querySelector('[type="checkbox"]').checked = false;
			field.focus();
		});
	});

	const publisher = document.querySelector('[data-llq-publisher]');
	if (publisher) {
		const syncSetup = () => {
			publisher.form.querySelectorAll('[data-setup-for]').forEach(label => {
				label.hidden = !label.dataset.setupFor.split(' ').includes(publisher.value);
				const field = label.querySelector('input');
				field.disabled = label.hidden;
				field.required = !label.hidden && publisher.value !== 'auto';
			});
		};
		const graph = publisher.form.querySelector('input[type="checkbox"][name="schema"]');
		const trail = publisher.form.querySelector('input[type="checkbox"][name="schema_breadcrumbs"]');
		if (graph && trail) {
			const syncTrail = () => { trail.disabled = !graph.checked; };
			graph.addEventListener('change', syncTrail);
			syncTrail();
		}
		publisher.addEventListener('change', syncSetup);
		syncSetup();
	}

	const subject = document.querySelector('[data-llq-subject]');
	if (subject) {
		const sync = () => { document.querySelector('[data-llq-person]').hidden = subject.value !== 'person'; };
		subject.addEventListener('change', sync);
		sync();
	}
	document.querySelectorAll('.llq-geo-compose').forEach(function (area) {
		const select = area.querySelector('select[name="kind"]');
		if (!select) return;
		function sync() {
			area.querySelectorAll('[data-llq-kind]').forEach(function (panel) {
				panel.hidden = panel.dataset.llqKind !== select.value;
				if (panel.tagName === 'FIELDSET') panel.disabled = panel.hidden;
			});
			area.querySelectorAll('.llq-optional-facts').forEach(function (details) {
				details.hidden = !details.querySelector('fieldset:not([hidden])');
			});
		}
		select.addEventListener('change', sync);
		sync();
	});

	document.querySelectorAll('[data-llq-route-code]').forEach(select => {
		const target = select.form.elements.target;
		const sync = () => {
			target.required = select.value !== '410';
			target.disabled = !target.required;
			target.closest('p').hidden = target.disabled;
		};
		select.addEventListener('change', sync);
		sync();
	});
	const scope = '.llq-workspace, .llq-editor-fields';
	// Repeated WordPress nonce and submit helpers reuse IDs. Keep form names and unique IDs intact.
	const localIds = new Set();
	document.querySelectorAll('.llq-workspace input[id]').forEach(input => {
		if (!['hidden','submit'].includes(input.type)) return;
		if (localIds.has(input.id)) input.removeAttribute('id');
		else localIds.add(input.id);
	});
	const supportsDialog = typeof window.HTMLDialogElement !== 'undefined'
		&& typeof window.HTMLDialogElement.prototype.showModal === 'function';

	document.querySelectorAll('[data-llq-tabs]').forEach(function (workspace) {
		const tabs = Array.from(workspace.querySelectorAll('[data-llq-tab]'));
		const panels = Array.from(workspace.querySelectorAll('[data-llq-tab-panel]'));
		if (!tabs.length || !panels.length) return;
		const restoreTab = ['settings', 'paths'].includes(workspace.dataset.llqTabs);

		function select(key) {
			tabs.forEach(function (tab) {
				if (tab.dataset.llqTab === key) tab.setAttribute('aria-current', 'page');
				else tab.removeAttribute('aria-current');
			});
			panels.forEach(function (panel) { panel.hidden = panel.dataset.llqTabPanel !== key; });
		}

		function sync() {
			const target = document.getElementById(window.location.hash.slice(1));
			const panel = target && target.closest('[data-llq-tab-panel]');
			select(panel && workspace.contains(panel) ? panel.dataset.llqTabPanel : tabs[0].dataset.llqTab);
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function (event) {
				if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
				event.preventDefault();
				select(tab.dataset.llqTab);
				if (restoreTab && window.location.hash !== tab.hash) window.history.pushState(null, '', tab.hash);
			});
		});
		if (workspace.dataset.llqTabs === 'editor' && ['seo', 'social', 'schema', 'geo'].includes(workspace.dataset.llqEntry)) {
			// The block editor can rewrite the URL fragment during startup.
			const target = tabs.find(tab => tab.dataset.llqTab === workspace.dataset.llqEntry);
			if (target) {
				select(target.dataset.llqTab);
				// Follow an explicit edit link through the native collapsible meta-box pane.
				function reveal() {
					let opened = false;
					const observer = new MutationObserver(focusEntry);
					function focusEntry() {
						if (!target.hasAttribute('aria-current')) { observer.disconnect(); return; }
						if (document.body.classList.contains('modal-open')) return;
						const pane = workspace.closest('.edit-post-meta-boxes-main');
						const toggle = pane && pane.querySelector('.edit-post-meta-boxes-main__presenter > button[aria-expanded="false"]');
						if (toggle && !opened) {
							opened = true;
							toggle.click();
							return;
						}
						if (!target.getClientRects().length) return;
						observer.disconnect();
						target.focus({preventScroll: true});
						target.scrollIntoView({block: 'center'});
					}
					observer.observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['hidden', 'class', 'aria-expanded']});
					setTimeout(() => observer.disconnect(), 30000);
					focusEntry();
				}
				if (document.readyState === 'complete') reveal();
				else window.addEventListener('load', reveal, {once: true});
				return;
			}
		}
		if (restoreTab) {
			window.addEventListener('hashchange', sync);
			window.addEventListener('popstate', sync);
		}
		if (workspace.dataset.llqTabs === 'settings') {
			workspace.addEventListener('submit', function (event) {
				const referer = event.target.elements && event.target.elements._wp_http_referer;
				if (referer && window.location.hash) referer.value = referer.value.split('#')[0] + window.location.hash;
			});
		}
		sync();
	});

	document.querySelectorAll('[data-llq-evidence]').forEach(function (group) {
		const links = Array.from(group.querySelectorAll('[data-llq-evidence-link]'));
		const sections = Array.from(group.querySelectorAll('[data-llq-evidence-pane]'));
		if (!links.length) return;

		function activate(link, moveFocus) {
			links.forEach(function (item) {
				if (item === link) item.setAttribute('aria-current', 'true');
				else item.removeAttribute('aria-current');
			});
			sections.forEach(function (section) {
				section.hidden = '#' + section.id !== link.hash;
				if (!section.hidden && moveFocus) section.focus();
			});
		}
		links.forEach(function (link) {
			link.addEventListener('click', function (event) { event.preventDefault(); activate(link, true); });
		});
		activate(links.find(function (link) { return link.hash === window.location.hash; }) || links[0], false);
	});

	document.querySelectorAll('.llq-insert-variable').forEach(group => {
		const field = group.parentElement.querySelector('input');
		if (!field || field.readOnly) return;
		const message = group.querySelector('[role="status"]');
		for (const button of group.querySelectorAll('button')) {
			button.addEventListener('click', () => {
				if (field.hidden || field.readOnly || field.disabled) return;
				const start = field.selectionStart ?? field.value.length;
				const end = field.selectionEnd ?? start;
				const left = field.value.slice(0, start), right = field.value.slice(end);
				const token = (left.endsWith('}') ? ' | ' : '') + button.dataset.insertSeo + (right.startsWith('{') ? ' | ' : '');
				if (field.maxLength > 0 && left.length + token.length + right.length > field.maxLength) {
					message.textContent = '模板已达长度上限。';
					return;
				}
				field.setRangeText(token, start, end, 'end');
				message.textContent = '';
				field.dispatchEvent(new Event('input', {bubbles:true}));
				field.focus();
			});
		}
		group.hidden = false;
	});

	document.querySelectorAll('[data-llq-bulk-fields]').forEach(function (fields) {
		const form = fields.closest('form');
		const control = form.querySelector('[data-llq-bulk-all]');
		const rows = Array.from(form.querySelectorAll('input[name="ids[]"]'));
		const count = form.querySelector('[data-llq-selected]');
		const modes = Array.from(fields.querySelectorAll('select'));
		const preview = form.querySelector('[type="submit"]');
		const hint = form.querySelector('[data-llq-bulk-hint]');
		function update() {
			const selected = rows.filter(function (row) { return row.checked; }).length;
			if (control) {
				control.checked = rows.length > 0 && selected === rows.length;
				control.indeterminate = selected > 0 && selected < rows.length;
				control.disabled = rows.length === 0;
			}
			if (count) count.textContent = '已选 ' + selected + ' / ' + rows.length + ' 条';
			modes.forEach(function (mode) {
				const input = mode.closest('div').querySelector('input');
				input.hidden = !['fill', 'set'].includes(mode.value);
				input.required = !input.hidden;
				const group = input.parentElement.querySelector('.llq-insert-variable');
				if (group) group.hidden = input.hidden;
			});
			const unchanged = modes.every(mode => mode.value === 'keep');
			preview.disabled = !selected || unchanged;
			hint.textContent = !selected ? '请先勾选要修改的页面。' : (unchanged ? '请至少选择一项修改方式。' : '');
		}
		if (control) {
			control.hidden = false;
			control.addEventListener('change', function () {
				rows.forEach((row) => { row.checked = control.checked; });
				update();
			});
		}
		form.addEventListener('change', update);
		update();
	});

	// Keep one local shortcut next to the selected row on tall lists. It never submits a form.
	document.querySelectorAll('.llq-workspace .llq-audit-report, .llq-workspace .llq-g-index, .llq-workspace [data-llq-bulk-fields]').forEach(panel => {
		const geo = panel.matches('.llq-g-index');
		const editing = panel.matches('[data-llq-bulk-fields]');
		const area = editing ? panel.closest('form') : panel;
		const selector = geo ? '[data-geo-select]' : 'input[name="ids[]"]';
		const destination = editing ? panel : area.querySelector(geo ? '[data-geo-compare]' : '#llq-audit-selection');
		if (!destination || !area.querySelector(selector)) return;
		const jump = document.createElement('button');
		jump.type = 'button';
		jump.className = 'button-link llq-selection-jump';
		const update = event => {
			const picked = area.querySelectorAll(selector + ':checked');
			const count = geo ? destination.querySelector('[name=ids]').value.split(',').filter(Boolean).length : picked.length;
			const row = event?.target?.matches(selector + ':checked') ? event.target : [...picked].find(item => item.getClientRects().length);
			const cell = geo ? row?.closest('.llq-g-name')?.querySelector('div') : row?.closest('tr')?.querySelector('th[scope=row], td:nth-child(2)');
			const bounds = destination.getBoundingClientRect();
			if (!count || !cell || (bounds.top > 48 && bounds.bottom < window.innerHeight)) { jump.remove(); return; }
			jump.textContent = '已选 ' + count + ' · ' + (geo ? '去复检' : editing ? '设置修改方式' : '查看批量操作') + ' ↓';
			if (cell !== jump.parentNode) cell.append(jump);
		};
		jump.addEventListener('click', () => {
			const first = destination.querySelector('select:not(:disabled), button[type="submit"]:not(:disabled)') || destination;
			if (first === destination) destination.tabIndex = -1;
			first.focus({preventScroll:true});
			destination.scrollIntoView({block:'center'});
		});
		area.addEventListener('change', e => {
			if (e.target.matches(selector + ', #llq-audit-select-all, [data-llq-bulk-all], [data-geo-filter] input')) requestAnimationFrame(() => update(e));
		});
		if (geo) area.addEventListener('click', e => {
			if (e.target.closest('[data-geo-reset], [data-geo-picked] button')) requestAnimationFrame(() => update());
		});
		requestAnimationFrame(() => update());
	});

	document.querySelectorAll('.llq-workspace table.widefat').forEach(function (table) {
		const headings = table.tHead && table.tHead.rows[0] ? table.tHead.rows[0].cells : [];
		Array.from(table.tBodies).forEach(function (body) {
			Array.from(body.rows).forEach(function (row) {
				Array.from(row.cells).forEach(function (cell, index) {
					const heading = headings[index];
					if (heading && !cell.hasAttribute('data-label') && !cell.classList.contains('check-column')) {
						cell.dataset.label = heading.textContent.trim();
					}
				});
			});
		});
	});

	function dialogShell(kind, title) {
		const dialog = document.createElement('dialog');
		const heading = document.createElement('h2');
		dialog.className = 'llq-dialog ' + kind;
		dialog.setAttribute('aria-label', title);
		heading.className = 'llq-dialog-title';
		heading.textContent = title;
		dialog.append(heading);
		return {dialog, heading};
	}

	if (supportsDialog) {
		document.querySelectorAll('form[data-llq-confirm]').forEach(function (form) {
			if (!form.closest(scope) || typeof form.requestSubmit !== 'function') return;
			const {dialog} = dialogShell('llq-confirm-dialog', form.dataset.llqConfirmTitle || '确认操作');
			const text = document.createElement('p');
			const controls = document.createElement('form');
			const cancel = document.createElement('button');
			const proceed = document.createElement('button');
			text.textContent = form.dataset.llqConfirm;
			controls.method = 'dialog';
			cancel.className = 'button';
			cancel.value = 'cancel';
			cancel.textContent = '取消';
			cancel.autofocus = true;
			proceed.className = 'button button-primary';
			proceed.value = 'proceed';
			proceed.textContent = '确认继续';
			controls.append(cancel, proceed);
			dialog.append(text, controls);
			form.after(dialog);
			let approved = false;
			let submitter;
			form.addEventListener('submit', function (event) {
				if (approved) { approved = false; return; }
				event.preventDefault();
				if (dialog.open || pending) return;
				submitter = event.submitter;
				dialog.returnValue = 'cancel';
				dialog.showModal();
			});
			let pending = false;
			dialog.addEventListener('close', async function () {
				if (dialog.returnValue !== 'proceed' || pending) return;
				const button = submitter;
				const fields = new FormData(form);
				if (button && button.name) fields.append(button.name,button.value);
				fields.set('_llq_prepare','1');
				pending = true;
				form.setAttribute('aria-busy','true');
				try {
					const res = await fetch(form.getAttribute('action'),{method:'POST',body:new URLSearchParams(fields),credentials:'same-origin',mode:'same-origin',redirect:'error'});
					const response = await res.json();
					if (!res.ok || !response.success || !response.data?.token) throw new Error();
					const marker = document.createElement('input');
					marker.type='hidden';marker.name='_llq_approved';marker.value=response.data.token;
					form.append(marker);
					approved = true;
					try { if (button) form.requestSubmit(button); else form.requestSubmit(); }
					finally { approved=false;marker.remove(); }
				} catch (_) {
					let error=form.querySelector('[data-confirm-error]');
					if(!error){error=document.createElement('p');error.setAttribute('role','alert');error.dataset.confirmError='1';form.append(error);}
					error.textContent='未能确认操作，未提交。请刷新后重试。';
				} finally {pending=false;form.removeAttribute('aria-busy');}
			});
		});

		document.querySelectorAll('.llq-workspace details[data-llq-evidence-drawer]').forEach(function (detail) {
			const trigger = detail.querySelector('summary');
			const evidence = detail.querySelector('.llq-evidence-value');
			if (!trigger || !evidence) return;
			trigger.addEventListener('click', function (event) {
				event.preventDefault();
				const {dialog, heading} = dialogShell('llq-drawer', trigger.textContent.trim());
				const head = document.createElement('div');
				const close = document.createElement('button');
				head.className = 'llq-drawer-head';
				close.type = 'button';
				close.className = 'button';
				close.textContent = '关闭';
				head.append(heading, close);
				detail.open = true;
				detail.append(dialog);
				dialog.append(head, evidence);
				close.addEventListener('click', () => dialog.close());
				dialog.addEventListener('close', function () {
					dialog.before(evidence);
					dialog.remove();
					detail.open = false;
					trigger.focus();
				}, {once: true});
				dialog.showModal();
				close.focus();
			});
		});
	}

	document.querySelectorAll('form[data-llq-loading]').forEach(function (form) {
		if (!form.closest(scope)) return;
		let message = form.querySelector('[data-llq-loading-status]');
		if (!message) {
			message = document.createElement('p');
			message.setAttribute('role', 'status');
			message.setAttribute('data-llq-loading-status', '');
			message.hidden = true;
			form.append(message);
		}
		form.addEventListener('submit', function (event) {
			if (event.defaultPrevented) return;
			form.setAttribute('aria-busy', 'true');
			message.hidden = false;
			message.textContent = form.dataset.llqLoading;
		});
		window.addEventListener('pageshow', function () {
			form.removeAttribute('aria-busy');
			message.hidden = true;
		});
	});

	document.querySelectorAll('.llq-workspace a[href^="#"]').forEach(function (link) {
		link.addEventListener('click', function (event) {
			if (event.defaultPrevented) return;
			const target = document.getElementById(link.hash.slice(1));
			const detail = target && target.closest('details');
			if (detail && detail.closest(scope)) detail.open = true;
		});
	});

	const initialTarget = document.getElementById(window.location.hash.slice(1));
	if (initialTarget && initialTarget.matches('.llq-workspace details')) initialTarget.open = true;

	const summary = document.querySelector('[data-llq-visibility-summary]');
	const visibility = document.querySelector('.llq-visibility [data-overall]');
	if (summary && visibility && window.MutationObserver) {
		const sync = function () {
			summary.replaceChildren(...Array.from(visibility.childNodes, node => node.cloneNode(true)));
			summary.className = visibility.className;
		};
		new MutationObserver(sync).observe(visibility, {childList: true, characterData: true, subtree: true});
		sync();
	}
})();
