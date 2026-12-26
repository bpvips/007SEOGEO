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
			const decoder = new TextDecoder();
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
	function robotsAllows(text, agent, path) {
		const groups = [];
		let agents = [], rules = [], directives = false;
		function finish() { if (agents.length) groups.push({agents, rules}); agents = []; rules = []; directives = false; }
		for (const line of text.split(/\r\n?|\n/)) {
			const match = /^\s*([\w-]+)\s*:\s*(.*?)\s*$/.exec(line.split('#')[0]);
			if (!match) continue;
			const [, key, value] = match;
			if (key.toLowerCase() === 'user-agent') {
				if (directives) finish();
				if (value) agents.push(value.toLowerCase());
			} else if (agents.length && /^(allow|disallow)$/i.test(key)) {
				directives = true;
				if (value) rules.push({allow:key.toLowerCase()==='allow', value});
			}
		}
		finish();
		const specific = groups.filter(g => g.agents.includes(agent));
		const chosen = specific.length ? specific : groups.filter(g => g.agents.includes('*'));
		let longest = -1, allowed = true;
		for (const g of chosen) for (const rule of g.rules) {
			const end = rule.value.endsWith('$');
			const pattern = end ? rule.value.slice(0,-1) : rule.value;
			const parts = pattern.split('*');
			// 逐段比较，避免将站点提供的通配规则作为正则表达式执行。
			if (!path.startsWith(parts[0])) continue;
			let pos = parts[0].length, fits = true;
			for (let i=1;i<parts.length;i++) {
				const index = (end && i===parts.length-1) ? (path.endsWith(parts[i]) ? path.length-parts[i].length : -1) : path.indexOf(parts[i],pos);
				if (index<pos) {fits=false;break;}
				pos=index+parts[i].length;
			}
			if (!fits || (end && pos!==path.length)) continue;
			const n = parts.join('').length;
			if (n>longest || (n===longest && rule.allow)) {longest=n; allowed=rule.allow;}
		}
		return allowed;
	}
	function headerBlocks(header) {
		let applies=true;
		return header.split(',').some(part => {
			const scoped=/^\s*([\w-]+)\s*:\s*(.*)$/.exec(part);
			if (scoped) applies=['googlebot','baiduspider','robots','*'].includes(scoped[1].toLowerCase());
			return applies && /(?:^|\s)(noindex|none)(?:\s|$)/i.test(scoped ? scoped[2].trim() : part.trim());
		});
	}
	function inspectHead(res, text) {
		if (!/text\/html/i.test(res.headers.get('content-type') || '') || !/<\/head\s*>/i.test(text)) throw Error();
		const head = document.createElement('template');
		head.innerHTML = text.split(/<\/head\s*>/i)[0];
		const blocked = headerBlocks(res.headers.get('x-robots-tag') || '') || Array.from(head.content.querySelectorAll('meta[name]')).some(el =>
			/^(robots|googlebot|baiduspider)$/i.test(el.name.trim()) && /(?:^|[\s,])(noindex|none)(?:$|[\s,])/i.test(el.content));
		return {blocked, title:head.content.querySelector('title')?.textContent.trim() || '（空）'};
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
				const {blocked:noindex, title} = inspectHead(res, text);
				output.textContent = (noindex ? (button.dataset.priority === '1' ? '优先处理：重点页实际响应含不索引指令。' : '当前响应含不索引指令，请核对页面意图。') : '本站检测通过：HTTP 200，未发现不索引指令。') + ' 页面返回的标题：' + title;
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
				if ([404,410].includes(res.status)) {
					output.textContent = '本站未提供 robots.txt，未发现文件级限制。';
					return;
				}
				if (res.status !== 200 || /^\s*</.test(text) || /text\/html/i.test(res.headers.get('content-type') || '')) throw Error();
				output.textContent = ['Googlebot','Baiduspider','OAI-SearchBot'].map(agent =>
					agent + (robotsAllows(text,agent.toLowerCase(),page.pathname+page.search) ? ' 允许' : ' 限制')
				).join(' · ') + '。仅核对路径规则，实际抓取情况未知。';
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
				const {blocked}=inspectHead(res,text);
				report('home',blocked?'fail':'pass',blocked?'首页响应含不索引指令。':'首页返回 HTTP 200，未发现适用的不索引指令。');
			});
		await task(['google','baidu','openai'],async()=>{
				const {res,text}=await read(box.dataset.robots,512000);
				if(res.status!==200 && res.status!==404 && res.status!==410) throw Error();
				if(res.status===200 && (/^\s*</.test(text)||/text\/html/i.test(res.headers.get('content-type')||''))) throw Error();
				const url=new URL(box.dataset.home);
				for(const [id,agent] of [['google','googlebot'],['baidu','baiduspider'],['openai','oai-searchbot']]) {
					const ok=robotsAllows(text,agent,url.pathname+url.search);
					report(id,ok?'pass':(id==='openai'?'blocked':'fail'),res.status!==200?'未设置 robots.txt（HTTP '+res.status+'）。':(ok?'规则允许抓取首页路径。':'规则禁止抓取首页路径。'));
				}
			});
		const visible=['public','home','google','baidu'].map(k=>states[k]);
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
