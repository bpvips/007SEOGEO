(function () {
	'use strict';
	const box = document.querySelector('.llq-visibility');
	const label = {pass:'通过', fail:'需处理', unknown:'未确认', blocked:'已限制'};
	const icon = {pass:'yes-alt', fail:'warning', unknown:'info-outline', blocked:'lock'};
	function badge(element, status) {
		const mark = document.createElement('span');
		mark.className = 'dashicons dashicons-' + icon[status];
		mark.setAttribute('aria-hidden', 'true');
		element.className = 'llq-result llq-' + status;
		element.replaceChildren(mark, document.createTextNode(' ' + label[status]));
	}
	async function read(address, limit) {
		const url = new URL(address);
		if (url.origin !== location.origin) throw Error('地址与后台不同源，请手动核对。');
		const abort = new AbortController();
		const timer = setTimeout(() => abort.abort(), 6500);
		try {
			const res = await fetch(url, {credentials:'omit', mode:'same-origin', cache:'no-store', redirect:'error', signal:abort.signal});
			if (res.status !== 200) return {res, text:''};
			const reader = res.body.getReader();
			const decoder = new TextDecoder('utf-8',{fatal:true});
			let size = 0, text = '';
			for (;;) {
				const part = await reader.read();
				if (part.done) break;
				size += part.value.length;
				if (size > limit) { abort.abort(); throw Error('响应过大，请手动核对。'); }
				text += decoder.decode(part.value, {stream:true});
			}
			return {res, text:text + decoder.decode()};
		} finally { clearTimeout(timer); }
	}
	// Keep path normalization and precedence paired with index-review.php.
	function crawlMatchKey(value) {
		return value.replace(/%[0-9a-f]{2}|[^\x00-\x7f]+/gi, (token) => {
			if (token[0] !== '%') return encodeURIComponent(token);
			const byte = String.fromCharCode(parseInt(token.slice(1),16));
			return /[a-zA-Z0-9._~-]/.test(byte) ? byte : token.toUpperCase();
		});
	}
	function robotsAllows(text, agent, path) {
		text = text.replace(/^\uFEFF/, '');
		if (new TextEncoder().encode(text).length > 512000 || /<\s*(?:!doctype|html|body)\b|^\s*<[a-z][\w:-]*\b|\0/im.test(text)) return null;
		path = crawlMatchKey(path);
		agent = agent.toLowerCase();
		const slurp = agent === 'slurp';
		let group = 0, selected = 0, priority = 0, rank = 0, longest = -1;
		let allowed = true, started = false, recognized = false, nonempty = false, complex = false;
		const lines = text.split(/[\r\n]+/,32769);
		if (lines.length > 32768) return null;
		for (let line of lines) {
			line = line.split('#',1)[0].trim();
			if (!line) continue;
			nonempty = true;
			const posColon = line.indexOf(':');
			if (posColon < 1) continue;
			const key = line.slice(0,posColon).trim().toLowerCase();
			const value = line.slice(posColon+1).trim();
			if (key === 'sitemap') recognized = true;
			if (key === 'user-agent') {
				if (started) {group++;rank=0;started=false;}
				if (!value) continue;
				recognized = true;
				const token = value.toLowerCase();
				if (token === agent || (slurp && token.includes('slurp'))) rank=2;
				else if (token === '*' && !rank) rank=1;
				continue;
			}
			if (key !== 'allow' && key !== 'disallow') continue;
			started = true;
			if (!rank || rank < priority || (slurp && rank === priority && selected !== group)) continue;
			if (rank > priority) {priority=rank;selected=group;complex=false;longest=-1;allowed=true;}
			if (!value) continue;
			if (value[0] !== '/' || new TextEncoder().encode(value).length > 2048 || value.split('*').length > 9) {
				complex = true;
				continue;
			}
			const end = value.endsWith('$');
			const pattern = crawlMatchKey(end ? value.slice(0,-1) : value);
			const parts = pattern.split('*');
			if (!path.startsWith(parts[0])) continue;
			let pos = parts[0].length, fits = true;
			for (let i=1;i<parts.length;i++) {
				const index = (end && i===parts.length-1) ? (path.endsWith(parts[i]) ? path.length-parts[i].length : -1) : path.indexOf(parts[i],pos);
				if (index<pos) {fits=false;break;}
				pos=index+parts[i].length;
			}
			if (!fits || (end && pos!==path.length)) continue;
			const n = pattern.length + Number(end);
			if (n>longest || (n===longest && key==='allow')) {longest=n; allowed=key==='allow';}
		}
		return complex || (nonempty && !recognized) ? null : allowed;
	}
	const agentNames = new Map([
		['googlebot','Googlebot'],['bingbot','Bingbot'],['baiduspider','Baiduspider'],['slurp','Yahoo Slurp'],['googlebot-news','Google 新闻']
	]);
	function headerBlocks(header, scopes = new Set(), meta = '') {
		let scope = meta || 'robots';
		for (let token of header.toLowerCase().replace(/\s*:\s*/g,':').split(/[,\s]+/)) {
			const pair = /^([a-z*][\w*-]*):(.*)$/.exec(token);
			if (pair) {
				if (pair[1] === 'unavailable_after') scopes.add('expiry');
				if (meta || ['max-snippet','max-image-preview','max-video-preview','unavailable_after'].includes(pair[1])) continue;
				scope = pair[1] === '*' ? 'robots' : pair[1];
				token = pair[2];
			}
			if (token === 'noindex' || token === 'none') scopes.add(scope);
		}
		return Array.from(scopes).some(code => code === 'robots' || agentNames.has(code));
	}
	function inspectHead(res, text) {
		if (!/text\/html/i.test(res.headers.get('content-type') || '') || !/<\/head\s*>/i.test(text)) throw Error();
		const scopes = new Set();
		headerBlocks(res.headers.get('x-robots-tag') || '', scopes);
		const head = document.createElement('template');
		const body = document.createElement('template');
		const split = /<\/head\s*>/i.exec(text);
		head.innerHTML = text.slice(0,split.index);
		body.innerHTML = text.slice(split.index + split[0].length);
		let total = 0;
		for (const section of [head,body]) {
			for (const el of section.content.querySelectorAll('meta[name]')) {
				if (el.closest('template,noscript,svg,math,textarea,script,style')) continue;
				let name = el.name.trim().toLowerCase();
				if (name !== 'robots' && !agentNames.has(name)) continue;
				if (section === body) {
					if (name === 'robots') name = 'googlebot';
					if (!['googlebot','googlebot-news'].includes(name)) continue;
				}
				if (++total > 128 || new TextEncoder().encode(el.content).length > 12000) throw Error();
				headerBlocks(el.content,scopes,name);
			}
		}
		const blocked = scopes.has('robots');
		const names = Array.from(scopes).filter(scope => scope !== 'robots' && scope !== 'expiry').map(scope => agentNames.get(scope) || scope.slice(0,64));
		const note = [names.length ? '专用 noindex（' + names.slice(0,8).join('、') + '）' : '',scopes.has('expiry') ? '请核对 unavailable_after 截止时间' : ''].filter(Boolean).join('。');
		return {blocked, note, title:head.content.querySelector('title')?.textContent.trim() || '（空）'};
	}
	const crawlers = [['google','googlebot'],['baidu','baiduspider'],['bing','bingbot'],['yahoo','slurp'],['openai','oai-searchbot']];
	function crawlResult(res,text,agent,path) {
		const code = res.status;
		if (code === 404 || code === 410) return ['pass','未提供 robots.txt（HTTP '+code+'），未见文件级限制。'];
		if (code === 429 || code >= 500) return ['unknown','HTTP '+code+' · 服务异常，爬虫可能暂停或沿用缓存，请稍后复查。'];
		if (code >= 400 && code < 500 && agent === 'googlebot') return ['unknown','HTTP '+code+' · Google 按无规则处理，实际抓取未确认。'];
		if (code !== 200 || /text\/html/i.test(res.headers.get('content-type') || '')) return ['unknown','HTTP '+code+'，无法确认文件规则。'];
		const allowed = robotsAllows(text,agent,path);
		if (allowed === null) return ['unknown','文件格式、大小或规则复杂度超出核对范围。'];
		return allowed ? ['pass','未见匹配的抓取限制。'] : [agent==='oai-searchbot'?'blocked':'fail','规则限制抓取。'];
	}
	document.querySelectorAll('[data-llq-page-test]').forEach(button => {
		button.hidden = false;
		button.addEventListener('click', async () => {
			const output = button.nextElementSibling;
			button.disabled = true;
			output.textContent = '正在读取本站公开页面…';
			try {
				const {res,text} = await read(button.dataset.llqPageTest,2097152);
				if (res.status !== 200) {
					output.textContent = '优先核对：未登录访问返回 HTTP ' + res.status + '。';
					return;
				}
				const {blocked:noindex, title, note} = inspectHead(res, text);
				output.textContent = (noindex ? (button.dataset.priority === '1' ? '优先处理：重点页实际响应含不索引指令。' : '当前响应含不索引指令，请核对页面意图。') : note ? '待核对。'+note : '本站检测通过：HTTP 200，未发现不索引指令。') + ' 页面返回的标题：' + title;
			} catch (e) {
				output.textContent = '未确认：可能是跳转、跨域、超时或响应格式异常。请打开页面核对。';
			} finally { button.disabled = false; }
		});
	});
	document.querySelectorAll('.llq-inspection [data-llq-robots-path]').forEach(button => {
		button.hidden = false;
		button.addEventListener('click', async () => {
			const output = button.nextElementSibling;
			button.disabled = true;
			output.textContent = '读取 robots.txt…';
			try {
				const page = new URL(button.dataset.llqRobotsPath);
				const {res,text} = await read(new URL('/robots.txt', page),512000);
				output.textContent = crawlers.map(([,agent]) => {
					const [state] = crawlResult(res,text,agent,page.pathname+page.search);
					return (agentNames.get(agent) || 'OAI-SearchBot') + ' ' + (state === 'pass' ? '未见限制' : state === 'unknown' ? '未确认' : '限制');
				}).join(' · ') + '。仅核对路径规则，实际抓取情况未知。';
			} catch (error) {
				output.textContent = '未验证。无法从后台同源读取本站 robots.txt。';
			} finally { button.disabled = false; }
		});
	});
	if (!box) return;
	const again = box.querySelector('[data-retest]');
	async function run() {
		const states = {};
		function report(id,status,message) {
			states[id]=status;
			const row=box.querySelector('[data-check="'+id+'"]');
			row.querySelector('[data-detail]').textContent=message;
			badge(row.querySelector('[data-outcome]'),status);
		}
		const overall=box.querySelector('[data-overall]');
		overall.className='llq-result'; overall.textContent='检测中…';
		again.hidden=false; again.disabled=true;
		box.querySelectorAll('[data-detail],[data-outcome]').forEach(el=>{el.textContent='检测中…';});
		report('public',box.dataset.public==='1'?'pass':'fail',box.dataset.public==='1'?'阅读设置允许索引。':'全站已建议搜索引擎不索引。');
		async function task(ids, fn) {
			try { await fn(); } catch(e) {
				for(const id of ids) report(id,'unknown','未能验证本站响应（连接、跳转、超时或内容格式），请手动核对。');
			}
		}
		await task(['home'],async()=>{
				const {res,text}=await read(box.dataset.home,2097152);
				if(res.status!==200) return report('home','fail','首页返回 HTTP '+res.status+'。');
				const {blocked,note}=inspectHead(res,text);
				report('home',blocked?'fail':note?'unknown':'pass',blocked?'首页响应含通用 noindex。':note||'首页返回 HTTP 200，未发现适用的不索引指令。');
			});
		await task(crawlers.map(([id])=>id),async()=>{
				const {res,text}=await read(box.dataset.robots,512000);
				const url=new URL(box.dataset.home);
				for(const [id,agent] of crawlers) {
					report(id,...crawlResult(res,text,agent,url.pathname+url.search));
				}
			});
		const visible=['public','home','google','baidu','bing','yahoo'].map(k=>states[k]);
		badge(overall,visible.includes('fail')?'fail':visible.includes('unknown')?'unknown':'pass');
		again.disabled=false;
	}
	again.addEventListener('click',run);
	const panel = box.closest('details');
	if (panel && !panel.open) {
		const start = () => {
			if (!panel.open) return;
			panel.removeEventListener('toggle', start);
			run();
		};
		panel.addEventListener('toggle', start);
	} else {
		run();
	}
})();
