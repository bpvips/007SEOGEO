'use strict';
// Exercise the real batch verification controls without a browser or outbound requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const js = fs.readFileSync(path.join(__dirname, '../local-search-seo/assets/batch-verification.js'), 'utf8');

function element() {
	return {
		disabled:false, hidden:false, dataset:{}, children:[], handlers:{}, textContent:'',
		addEventListener(name, callback) {this.handlers[name] = callback;},
		append(...children) {this.children.push(...children);},
		replaceChildren() {this.children = [];},
		set innerHTML(value) {throw new Error('HTML insertion is not allowed');}
	};
}
async function scenario(mode) {
	const panel=element(), document=element(), rows=element();
	const window={ajaxurl:'/wp-admin/admin-ajax.php',setTimeout:callback=>callback()};
	const ui=Object.fromEntries(['read','start','run','retry','controls','summary','report','status'].map(k=>[k,element()]));
	panel.dataset={nonce:'abc',batch:'saved',revision:'signature'};
	panel.querySelector=selector=>ui[selector.slice(6,-1)];
	document.querySelector=()=>panel;
	document.createElement=element;
	document.createTextNode=text=>({textContent:text});
	ui.report.querySelector=()=>rows;
	ui.report.querySelectorAll=()=>['Page','Expected','Actual','Status','Time'].map(textContent=>({textContent}));
	let cursor=mode==='resume'?1:0, total=2, serial=cursor, retry=false;
	const requests=[];
	const fetch=async (url, opts)=>{
		const input=Object.fromEntries(opts.body);
		assert.equal(url,window.ajaxurl);
		assert.equal(opts.method,'POST');
		assert.equal(opts.credentials,'same-origin');
		assert.equal(opts.redirect,'error');
		assert.equal(input.batch,'saved');
		assert.equal(input.action,'llq_batch_verify');
		assert.equal(input.revision,'signature');
		assert.equal(input.nonce,'abc');
		assert.equal(ui.start.disabled,true);
		requests.push(input.stage);
		if(input.stage!=='read'){
			assert.equal(input.token,serial?'t'+serial:'');
			++serial;
		}
		if(input.stage==='retry'){retry=true;cursor=0;total=1;}
		if(input.stage==='next'){
			++cursor;
			if(mode==='pause'&&cursor===1)ui.run.handlers.click();
			if(mode==='hide'&&cursor===1){document.hidden=true;document.handlers.visibilitychange();}
			if(mode==='error')return {ok:false,json:async()=>({success:false,data:'已过期'})};
		}
		assert.ok(requests.length<12);
		const data={token:serial?'t'+serial:'',cursor,total,until:'10:00:00'};
		if(serial&&(input.stage==='read'||cursor===total)){
			const failed=mode==='retry'&&!retry;
			Object.assign(data,{
				counts:{[failed?'未生效':'符合预期']:1},retry:failed?[3]:[],
				rows:[{label:'#3 · 标题',url:'https://example.test/wp-admin/review',expected:'<script>',actual:'文本',status:'通过',time:'9:00'}]
			});
		}
		return {ok:true,json:async()=>({success:true,data})};
	};
	window.fetch=fetch;
	vm.runInNewContext(js,{window,document,fetch,URLSearchParams});
	assert.equal(requests.length,0);
	panel.open=true;
	await ui.read.handlers.click();
	assert.deepEqual(requests,['read']);
	if(mode==='resume'){
		assert.match(ui.status.textContent,/已暂停/);
		assert.equal(ui.start.disabled,true);
		await ui.run.handlers.click();
	} else {
		await ui.start.handlers.click();
	}
	// Run handler starts an async operation but does not return the promise.
	await new Promise(resolve=>setImmediate(resolve));
	if(mode==='error'){
		assert.equal(ui.report.hidden,true);
		assert.match(ui.status.textContent,/过期/);
		assert.equal(ui.read.disabled,false);
		assert.equal(ui.start.disabled,true);
		return;
	}
	if(mode==='pause'||mode==='hide'){
		assert.equal(requests.filter(x=>x==='next').length,1);
		assert.match(ui.status.textContent,/已暂停/);
		assert.equal(ui.run.disabled,false);
		document.hidden=false;
		ui.run.handlers.click();
		await new Promise(resolve=>setImmediate(resolve));
	}
	if(mode==='retry'){
		assert.equal(ui.retry.hidden,false);
		await ui.retry.handlers.click();
		assert.deepEqual(requests,['read','start','next','next','retry','next']);
	}
	assert.match(ui.status.textContent,/本轮已完成/);
	assert.match(ui.summary.textContent,/符合预期/);
	assert.equal(ui.report.hidden,false);
	assert.equal(ui.retry.hidden,true);
	assert.equal(rows.children[0].children[1].textContent,'<script>');
	assert.equal(rows.children[0].children[0].children[0].rel,'noopener noreferrer');
	assert.equal(ui.start.disabled,false);
}
(async () => {
	for(const mode of ['normal','pause','hide','resume','retry','error'])await scenario(mode);
	console.log('Batch verification UI: 6 scenarios passed');
})().catch(error=>{console.error(error);process.exitCode=1;});
