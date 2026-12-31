(function () {
	'use strict';
	window.llqCanvasEditor = function (shell, id, schedule) {
		const form = shell.querySelector('aside');
		const open = shell.querySelector('.llq-builder-open');
		const close = shell.querySelector('[data-close]');
		const save = shell.querySelector('[data-save]');
		const status = shell.querySelector('[data-save-state]');
		const field = key => form.querySelector('#local-seo-' + key);
		const priority = form.querySelector('[name="local_search_seo[priority]"]');
		const keys = ['title','description','focus','related','intent','canonical','noindex'];
		const labels = {title:'搜索标题',description:'页面描述',focus:'目标词',related:'相关目标词',intent:'读者意图',canonical:'规范网址',noindex:'索引设置',priority:'重点页'};
		const values = () => Object.assign(Object.fromEntries(keys.map(key => [key,field(key).value])),{priority:priority.checked?'1':''});
		let baseline = values(), connected = null, frame = null, saving = false, activeRoot = null;
		const watch = new MutationObserver(() => { if (!form.hidden) schedule(); });

		function canvas() {
			try {
				const current = window.elementor?.documents?.getCurrent?.();
				if (current?.id && Number(current.id) !== id) return null;
				const doc = document.querySelector('#elementor-preview-iframe')?.contentDocument;
				const roots = doc?.querySelectorAll('[data-elementor-id="' + id + '"]');
				return roots?.length === 1 ? roots[0] : null;
			} catch (e) { return null; }
		}
		function controls() {
			save.disabled = saving || !activeRoot || JSON.stringify(values()) === JSON.stringify(baseline);
		}
		function attach() {
			if (form.hidden) return;
			const iframe = document.querySelector('#elementor-preview-iframe');
			if (iframe !== frame) {
				frame?.removeEventListener('load',attach);
				frame = iframe;
				frame?.addEventListener('load',attach);
			}
			const root = canvas();
			if (activeRoot !== root || connected !== root?.ownerDocument) {
				activeRoot = root;
				connected = root?.ownerDocument;
				watch.disconnect();
				if (root) watch.observe(root,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['href','alt','hidden','aria-hidden']});
				controls();
				schedule();
			}
		}
		let timer;
		function toggle(show) {
			form.hidden = !show;
			open.hidden = show;
			open.setAttribute('aria-expanded',String(show));
			clearInterval(timer);
			if (show) {
				attach();
				timer = setInterval(attach,1000);
				close.focus();
			} else {
				watch.disconnect();
				frame?.removeEventListener('load',attach);
				frame = connected = activeRoot = null;
				open.focus();
			}
			shell.dispatchEvent(new Event('llq-visibility'));
		}
		open.addEventListener('click',()=>toggle(true));
		close.addEventListener('click',()=>toggle(false));
		form.addEventListener('keydown',event=>{
			if (event.key === 'Escape') { event.stopPropagation(); toggle(false); }
		});
		for (const type of ['input','change']) form.addEventListener(type,()=>{
			status.textContent = '';
			controls();
			schedule();
		});

		// Reconstruct only content and semantic tags. Never submit the iframe, widget configuration or form values.
		function snapshot() {
			const root = canvas();
			if (!root || root !== activeRoot) return null;
			const nodes = {image:[],heading:[],paragraph:[]};
			const parts = [];
			const escape = text => text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
			function visit(node) {
				if (node.nodeType === 3) { parts.push(escape(node.nodeValue.replace(/\u200b/g,''))); return; }
				if (node.nodeType !== 1 || node.matches('script,style,template,svg,noscript,form,button,input,select,textarea,iframe,[hidden],[aria-hidden="true"],.elementor-element-overlay,.elementor-empty-view,.elementor-add-section,.elementor-editor-element-settings')) return;
				const tag = node.tagName.toLowerCase();
				if (tag === 'img') {
					nodes.image.push(node);
					parts.push(node.hasAttribute('alt') ? '<img alt="">' : '<img>');
					return;
				}
				if (tag === 'br') { parts.push(' '); return; }
				if (tag === 'p') nodes.paragraph.push(node);
				if (/^h[1-6]$/.test(tag)) nodes.heading.push(node);
				const keep = /^(p|h[1-6]|li|pre|code|a|td|th|blockquote)$/.test(tag);
				let attr = '';
				if (tag === 'a') {
					const link = node.getAttribute('href') || '';
					if (link && !link.startsWith('#')) {
						try {
							const url = new URL(link,shell.dataset.base);
							if (url.origin === new URL(shell.dataset.base).origin) {
								const query = /^\?(?:p|page_id|cat|tag_id)=\d+$/.test(url.search) ? url.search : '';
								attr = ' href="' + escape(url.pathname + query) + '"';
							}
						} catch (e) { /* Ignore invalid editor placeholders. */ }
					}
				}
				if (keep) parts.push('<'+tag+attr+'>');
				for (const child of node.childNodes) visit(child);
				if (keep) parts.push('</'+tag+'>');
				if (keep || /^(div|section|article)$/.test(tag)) parts.push(' ');
			}
			visit(root);
			return {body:parts.join('').trim(),nodes};
		}
		function read() {
			const doc = snapshot();
			if (!doc) return null;
			const settings = window.elementor?.settings?.page?.model;
			const name = settings?.get?.('post_title');
			const excerpt = settings?.get?.('post_excerpt');
			return {body:doc.body,name:typeof name==='string'?name:shell.dataset.name,
				excerpt:typeof excerpt==='string'?excerpt:shell.dataset.excerpt,...values()};
		}
		function locate(point) {
			const node = snapshot()?.nodes[point.kind]?.[point.index-1];
			if (!node || (point.text && !node.textContent.trim().replace(/\s+/g,' ').startsWith(point.text))) return false;
			if (point.kind==='image' && node.hasAttribute('alt')) return false;
			if (point.kind==='heading' && node.tagName!=='H'+point.level) return false;
			node.scrollIntoView({block:'center'});
			if (node.animate) node.animate([{outline:'3px solid #2271b1',outlineOffset:'4px'},{outline:'3px solid transparent',outlineOffset:'4px'}],{duration:2200});
			toggle(false);
			return true;
		}
		save.addEventListener('click',async()=>{
			if (saving || !activeRoot || activeRoot!==canvas()) return;
			const next = values();
			const changed = Object.keys(next).filter(key=>next[key]!==baseline[key]);
			if (!changed.length) return;
			const summary = changed.map(key=>{
				const value = key==='intent' ? field(key).selectedOptions[0].textContent : key==='priority' ? (next[key]?'是':'否') :
					key==='noindex' ? (next[key]?'建议不索引':'跟随默认') : next[key]||'清空或跟随默认';
				return labels[key]+'：'+value;
			}).join('\n');
			const local = (form.querySelector('[data-routed]')?.dataset.routed || '').split(' ');
			const reminder = changed.some(key=>local.includes(key)) ? '标记为仅保存的字段不会由本站插件输出。' : '';
			if (!window.confirm('只保存当前页面的 SEO 设置。画布内容不会一并保存。'+reminder+'\n\n'+summary)) return;
			saving = true;
			controls();
			status.textContent = '正在保存…';
			const controller = new AbortController();
			const deadline = setTimeout(()=>controller.abort(),15000);
			try {
				const body = new URLSearchParams({...next,action:'llq_builder_seo',id,nonce:shell.dataset.ticket,signature:shell.dataset.signature,confirm:'1'});
				form.querySelectorAll('[data-ai-picked]').forEach(input => {
					if (changed.includes(input.dataset.aiPicked)) body.set(input.name, input.value);
				});
				const response = await fetch(shell.dataset.endpoint,{method:'POST',body,credentials:'same-origin',redirect:'error',signal:controller.signal});
				const result = await response.json();
				if (!response.ok || !result.success) {
					status.textContent = typeof result.data==='string'?result.data:'无法保存，请确认权限和登录状态。';
					return;
				}
				shell.dataset.signature = result.data.signature;
				const now = values();
				baseline = result.data.values;
				form.dispatchEvent(new CustomEvent('llq:seo-saved'));
				for (const key of keys) if (now[key]===next[key]) field(key).value = baseline[key];
				status.textContent = JSON.stringify(values())===JSON.stringify(baseline)?'SEO 设置已保存。'+reminder:'已保存，仍有新的修改。';
				schedule();
			} catch (e) { status.textContent='未能确认保存结果，请刷新核对。'; }
			finally { clearTimeout(deadline); saving=false; controls(); }
		});
		shell.hidden = false;
		return {read,locate};
	};
})();
