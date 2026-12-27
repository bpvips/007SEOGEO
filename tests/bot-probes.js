/* Test the production browser decision functions against the PHP fixtures. */
'use strict';
const fs = require('fs');
const assert = require('assert').strict;
const path = require('path');
const vm = require('vm');
const {execFileSync} = require('child_process');
const {rules, headers, checks} = JSON.parse(execFileSync('php', [path.join(__dirname,'bot-probes.php')], {encoding:'utf8'}));
const js = fs.readFileSync(path.join(__dirname,'../local-search-seo/assets/visibility.js'),'utf8');
const api = vm.runInNewContext(js.slice(js.indexOf('function crawlMatchKey'),js.indexOf('function inspectHead')) +
	'\n({robotsAllows,headerBlocks})', {TextEncoder});
let total = checks;
for (const [text, agent, url, expected] of rules) {
	assert.equal(api.robotsAllows(text,agent,url),expected,agent+' '+url);
	total++;
}
for (const [header, general, specific] of headers) {
	const scopes = new Set();
	assert.equal(api.headerBlocks(header,scopes),general || specific,header);
	assert.equal(scopes.has('robots'),general,header);
	total += 2;
}
assert.equal(api.robotsAllows('x'.repeat(512001),'Googlebot','/'),null);
console.log('Robots probes: '+(total+1)+' passed');
