(() => {
	'use strict';
	document.querySelectorAll('.llq-serp').forEach(root => {
		const editor = root.dataset.mode === 'editor';
		const parent = editor ? root.closest('.llq-editor-fields') : root.closest('form');
		if (!parent) return;
		const title = root.querySelector('[data-title]');
		const desc = root.querySelector('[data-description]');
		const note = root.querySelector('[data-measure]');
		const expand = root.querySelector('[data-full]');
		const identity = Array.from(root.querySelectorAll('.llq-serp-site b, .llq-serp-site small'));
		const names = {editor:['#local-seo-title','#local-seo-description','#local-seo-noindex'],home:['#local-seo-home-title','#local-seo-home-description'],term:['[name="llq_term[title]"]','[name="llq_term[description]"]','[name="llq_term[noindex]"]']};
		const [t,d,index] = names[root.dataset.mode].map(key => parent.querySelector(key));
		const defaults = [title.textContent,desc.textContent];
		if(title.dataset.empty==='1') defaults[0]='';
		if(desc.dataset.empty==='1') defaults[1]='';
		const initial=[t?.value,d?.value];
		const length = str => Array.from(str).length;
		let titleLength = length(defaults[0]);
		let descriptionLength = length(defaults[1]);
		let frame;
		const measure = (immediate=false) => {
			cancelAnimationFrame(frame);
			const update = () => {
				if (!root.clientWidth) return;
				let msg = '标题 ' + titleLength + ' 字 · 描述 ' + descriptionLength + ' 字';
				if (root.dataset.engine === 'baidu' && titleLength>32) msg += ' · 超过百度模式 32 字参考值';
				const cuts = [title,desc].filter(el=>el.scrollHeight>el.clientHeight+1).map(el=>el===title?'标题':'描述');
				if (root.dataset.expanded !== 'true') {
					// The compact Baidu preview also omits the URL by design.
					const shortSite = identity.some(el => el.scrollWidth > el.clientWidth + 1);
					expand.hidden = !cuts.length && !shortSite && root.dataset.engine !== 'baidu';
				}
				if (cuts.length) msg += ' · ' + cuts.join('、') + '可能截断';
				if (root.dataset.phase) msg += ' · ' + root.dataset.phase;
				note.dataset.cut=String(cuts.length>0);
				note.textContent=msg;
			};
			if(immediate===true)update();else frame=requestAnimationFrame(update);
		};
		function sync() {
			if (!t || !d) return;
			const clean=el=>el.value.replace(/<[^>]+>/g,'').trim().replace(/\s+/g,' ');
			title.textContent=clean(t) || (editor ? '等待应用默认标题' : (root.dataset.mode==='home' && initial[0] ? '清空后将重新生成标题' : (defaults[0]||'标题待填写')));
			desc.textContent=clean(d) || (editor ? '等待应用默认描述' : (root.dataset.mode==='home' && initial[1] ? '清空后将重新生成摘要' : (defaults[1]||'描述待补充')));
			titleLength=clean(t)?length(clean(t)):(root.dataset.mode==='term'?length(defaults[0]):0);
			descriptionLength=clean(d)?length(clean(d)):(root.dataset.mode==='term'?length(defaults[1]):0);
			root.dataset.phase=editor?'正在核对':(!clean(t)||!clean(d))?'留空项为默认示意':'';
			if(index)root.querySelector('[data-index]').hidden=!(index.type==='checkbox'?index.checked:index.value==='1');
			measure();
		}
		root.querySelectorAll('.llq-serp-switch button').forEach(btn=>btn.addEventListener('click',()=>{
			const key = btn.dataset.engine ? 'engine' : 'view';
			root.dataset[key]=btn.dataset[key];
			btn.parentNode.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b===btn)));
			measure(true);
		}));
		expand.addEventListener('click',()=>{
			const open = root.dataset.expanded!=='true';
			root.dataset.expanded=String(open);
			expand.setAttribute('aria-expanded',String(open));
			expand.textContent=open?'收起全文':'查看全文';
			measure();
		});
		[t,d,index].filter(Boolean).forEach(el=>el.addEventListener('input',sync));
		if(editor)parent.addEventListener('llq:preview',e=>{
			if(!e.detail){root.dataset.phase='未能核对默认值'; measure();return;}
			title.textContent=e.detail.title || '标题待填写';
			desc.textContent=e.detail.description || '描述待补充';
			titleLength=length(e.detail.title||'');
			descriptionLength=length(e.detail.description||'');
			root.dataset.phase=e.detail.source || '';
			measure();
		});
		if(!editor)sync();
		if(index)root.querySelector('[data-index]').hidden=!(index.type==='checkbox'?index.checked:index.value==='1');
		if(window.ResizeObserver)new ResizeObserver(measure).observe(root.querySelector('.llq-serp-result'));
		else window.addEventListener('resize',measure);
		measure();
	});
})();
