/* Select existing text only. No marker nodes, canvas edits or changes to post content. */
(() => {
	'use strict';

	const unique = (text, quote) => {
		const start = text.indexOf(quote);
		return start !== -1 && text.lastIndexOf(quote) === start ? start : -1;
	};

	function sourceRange(field, quote) {
		if (!field?.getClientRects().length || field.disabled) return false;
		const start = unique(field.value, quote);
		if (start < 0 || field.value.lastIndexOf('<', start) > field.value.lastIndexOf('>', start) ||
			/<(?:script|style|pre|code|template|form)\b/i.test(field.value)) return false;
		field.focus();
		field.setSelectionRange(start, start + quote.length);
		if (field.scrollHeight > field.clientHeight) {
			const metrics = getComputedStyle(field);
			const probe = document.createElement('textarea');
			probe.tabIndex = -1;
			probe.style.cssText = 'visibility:hidden;position:fixed;top:0;left:0;height:1px;min-height:0;box-sizing:border-box;overflow:hidden;border:0';
			for (const css of ['font', 'letterSpacing', 'padding', 'whiteSpace', 'wordBreak', 'lineHeight', 'tabSize']) probe.style[css] = metrics[css];
			probe.style.width = field.clientWidth + 'px';
			probe.value = field.value.slice(0, start + Math.ceil(quote.length / 2));
			document.body.append(probe);
			field.scrollTop = probe.scrollHeight - field.clientHeight / 2;
			probe.remove();
		}
		field.scrollIntoView({block: 'center'});
		return true;
	}

	function findRange(root, quote) {
		if (!root || root.textContent.length > 524288) return null;
		const doc = root.ownerDocument;
		const walker = doc.createTreeWalker(root, 4); // SHOW_TEXT
		const skip = 'script,style,code,pre,noscript,form,button,textarea,select,svg,template,[hidden],[aria-hidden=true],' +
			'.elementor-element-overlay,.elementor-editor-element-settings,.block-editor-block-list__block-edit .components-popover';
		const nodes = [];
		let text = '', group = null, node;
		while ((node = walker.nextNode())) {
			const parent = node.parentElement;
			if (!node.length || !parent || parent.closest(skip)) continue;
			const block = parent.closest('p,li,h1,h2,h3,h4,h5,h6,blockquote,td,th,[data-block],.elementor-widget');
			if (!block || !root.contains(block)) continue;
			if (group !== block) text += '\n';
			group = block;
			nodes.push({node, offset: text.length});
			text += node.data;
		}
		const start = unique(text, quote);
		if (start < 0) return null;
		const end = start + quote.length;
		const a = nodes.find(item => item.offset + item.node.length > start);
		const b = nodes.find(item => item.offset + item.node.length >= end);
		if (!a || !b) return null;
		const range = doc.createRange();
		range.setStart(a.node, start - a.offset);
		range.setEnd(b.node, end - b.offset);
		return range.toString() === quote && range.getClientRects().length ? range : null;
	}

	window.llqAiLocate = function (quote, mode, postId) {
		if (!quote || !/^\d+$/.test(String(postId)) || mode === 'audit') return false;
		let root, tiny, blocks;
		try {
			if (mode === 'builder') {
				const current = window.elementor?.documents?.getCurrent?.()?.id;
				if (current && String(current) !== String(postId)) return false;
				const doc = document.querySelector('#elementor-preview-iframe')?.contentDocument;
				const roots = doc?.querySelectorAll('[data-elementor-id="' + postId + '"]');
				if (roots?.length !== 1) return false;
				root = roots[0];
			} else if (document.body.classList.contains('block-editor-page')) {
				const data = window.wp?.data;
				if (String(data?.select('core/editor')?.getCurrentPostId()) !== String(postId)) return false;
				const doc = document.querySelector('iframe[name="editor-canvas"]')?.contentDocument || document;
				root = doc.querySelector('.is-root-container') || doc.querySelector('.editor-styles-wrapper');
				blocks = data.dispatch('core/block-editor');
			} else {
				if (String(document.getElementById('post_ID')?.value) !== String(postId)) return false;
				tiny = window.tinymce?.get('content');
				if (!tiny || tiny.isHidden()) return sourceRange(document.getElementById('content'), quote);
				root = tiny.getBody();
			}
			const range = findRange(root, quote);
			if (!range) return false;
			const node = range.startContainer.parentElement;
			if (blocks) {
				const id = node.closest('[data-block]')?.dataset.block;
				if (!id) return false;
				blocks.selectBlock(id);
				node.closest('[contenteditable="true"]')?.focus({preventScroll:true});
			}
			if (tiny) {
				tiny.focus();
				tiny.selection.setRng(range);
			} else {
				const sel = root.ownerDocument.getSelection();
				sel.removeAllRanges();
				sel.addRange(range);
			}
			node.scrollIntoView({block:'center'});
			return root.ownerDocument.getSelection()?.toString() === quote;
		} catch (_) {
			// An editor iframe may be cross-origin or in the middle of a reload.
			return false;
		}
	};
})();
