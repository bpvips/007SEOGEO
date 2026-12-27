/* The globe and routes are decorative artwork, never traffic or ranking data. */
(function () {
	'use strict';
	const shell = document.querySelector('.llq-workspace.llq-home');
	const stage = shell && shell.querySelector('.llq-orbit');
	const sky = stage && stage.querySelector('canvas');
	if (!sky || !sky.getContext('2d')) return;
	const host = stage.parentNode;
	const layer = document.createElement('canvas');
	const ctx = sky.getContext('2d');
	const fx = layer.getContext('2d');
	if (!fx) return;
	stage.appendChild(layer);
	const tau = Math.PI * 2, rad = tau / 360;
	const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
	let width = 0, height = 0, radius, cx, cy, paths = [], points = [];
	let visible = true, frame = 0, elapsed = 0, last = 0, resize = 0, lastWidth = 0, lastHeight = 0, lastRatio = 0;
	let aimX = 0, aimY = 0, x = 0, y = 0;

	// Hand-drawn silhouettes in longitude / latitude, projected as a stippled sphere.
	const shapes = [
		[-10,36,-9,43,-3,44,-5,49,3,51,9,54,10,57,6,58,6,62,14,67,23,71,33,69,42,67,43,64,57,69,69,72,72,69,83,74,101,77,116,74,120,71,131,72,146,70,156,72,172,69,183,66,170,61,163,59,158,54,162,52,158,50,155,53,152,60,143,58,136,54,140,49,141,43,134,42,129,40,130,34,126,34,124,40,121,39,121,37,118,36,122,32,120,26,115,22,109,21,107,18,109,13,106,9,102,11,100,14,99,8,104,2,101,1,96,8,96,16,91,22,87,21,82,17,79,9,76,8,73,16,70,21,66,24,60,25,54,26,50,31,48,30,51,25,56,26,60,22,57,17,51,15,44,12,41,17,38,22,35,29,36,35,29,36,26,38,26,41,22,40,23,36,20,36,16,41,14,44,17,39,15,37,12,43,8,44,3,42,-1,37],
		[-17,14,-15,23,-10,28,-6,35,1,36,10,37,12,33,20,31,24,32,31,31,35,23,41,13,43,12,51,12,48,5,43,1,41,-4,40,-12,36,-18,32,-26,26,-34,18,-34,16,-29,12,-18,13,-12,9,-5,9,4,2,6,-4,5,-10,6,-15,10],
		[-8,50,-6,55,-8,58,-4,59,-2,56,0,53,2,51],[-11,51,-10,55,-6,55,-6,52],
		[117,4,119,1,117,-4,111,-3,108,2,115,7],[95,6,103,1,106,-5,103,-5,97,1],
		[105,-6,111,-6,115,-8,110,-9,106,-8],[119,-2,121,2,124,1,122,-1,123,-5,119,-5],
		[126,34,133,34,138,37,141,42,143,43,145,44,143,41,141,35,138,34,131,32,130,30],
		[121,25,122,24,121,22,120,21,120,23],[120,19,123,18,123,13,121,12,120,15],[123,11,127,10,126,6,124,6],
		[80,9,82,7,81,5,79,6],[131,-1,141,-3,151,-10,145,-10,138,-6,134,-5],
		[113,-23,120,-18,124,-14,130,-12,136,-12,140,-17,142,-11,146,-18,152,-26,148,-36,140,-37,134,-32,122,-34,114,-31],
		[47,-13,50,-15,48,-25,44,-23,45,-17],[140,54,143,53,144,46,142,47],
		[-53,59,-45,60,-22,72,-16,80,-43,83,-66,81,-70,74,-55,71]
	];
	function land(lon, lat) {
		for (const coords of shapes) {
			let inside = false;
			for (let i = 0, j = coords.length - 2; i < coords.length; j = i, i += 2) {
				const a = coords[i+1], b = coords[j+1];
				if ((a > lat) !== (b > lat) && lon < (coords[j] - coords[i]) * (lat - a) / (b - a) + coords[i]) inside = !inside;
			}
			if (inside) return true;
		}
		return false;
	}
	function project(lon, lat) {
		const a = (lon-81)*rad, b = lat*rad, tilt = 30*rad, twist = -.21;
		const xx = Math.cos(b)*Math.sin(a);
		const yy = Math.sin(tilt)*Math.cos(b)*Math.cos(a) - Math.cos(tilt)*Math.sin(b);
		const z = Math.sin(tilt)*Math.sin(b)+Math.cos(tilt)*Math.cos(b)*Math.cos(a);
		return [cx+radius*(xx*Math.cos(twist)-yy*Math.sin(twist)),cy+radius*(yy*Math.cos(twist)+xx*Math.sin(twist)),z];
	}
	function dot(c, x0, y0, r, fill) {
		c.fillStyle = fill; c.beginPath(); c.arc(x0,y0,r,0,tau); c.fill();
	}
	function halo(c, x0, y0, r, fill) {
		const g = c.createRadialGradient(x0,y0,0,x0,y0,r);
		g.addColorStop(0,fill); g.addColorStop(1,'rgba(0,144,255,0)');
		c.fillStyle = g; c.fillRect(x0-r,y0-r,2*r,2*r);
	}
	function stroke(c, pen, size) { c.strokeStyle = pen; c.lineWidth = size; c.stroke(); }
	function grid(start,end,pair) {
		let prev = false;
		ctx.beginPath();
		for (let j=start; j<=end; j+=2) {
			const [a,b,z] = project(...pair(j));
			if (z >= 0) {
				if (prev) ctx.lineTo(a,b); else ctx.moveTo(a,b);
			}
			prev = z>=0;
		}
		stroke(ctx,'#69cdf84d',.68);
	}
	function curve(path,t) {
		const [a,b,c] = path, s = 1-t;
		return [s*s*a[0]+2*t*s*b[0]+t*t*c[0],s*s*a[1]+2*t*s*b[1]+t*t*c[1]];
	}
	function trace(c,path) {
		c.beginPath(); c.moveTo(path[0][0],path[0][1]);
		c.quadraticCurveTo(...path[1],path[2][0],path[2][1]);
	}
	function backdrop() {
		let seed = 673;
		function random() { seed=(seed*16807)%2147483647;return seed/2147483647; }
		ctx.clearRect(0,0,width,height);
		for (let i=0; i<190; i++) {
			const px=random()*width, py=random()*height;
			dot(ctx,px,py,.38+random()*.84,'rgba(151,222,255,' + (.1+random()*.5) + ')');
		}
		const r = radius;
		halo(ctx,cx,cy,r*1.57,'#148afedb');
		// The wide contour follows the sweep of the product mark.
		for (let i=0;i<4;i++) {
			ctx.beginPath();ctx.ellipse(cx,cy-r*.24,r*(1.55+i*.25),r*(.58+i*.11),-.29,0,tau);
			ctx.setLineDash(i%2 ? [2,6] : []);
			stroke(ctx,'#65bfff4d',.9);
		}
		ctx.setLineDash([]);
		const sphere=ctx.createRadialGradient(cx+r*.27,cy+r*.15,r*.1,cx,cy,r);
		sphere.addColorStop(0,'#041d58'); sphere.addColorStop(.72,'#074181');
		sphere.addColorStop(.94,'#116cc0'); sphere.addColorStop(.99,'#339be8'); sphere.addColorStop(1,'#9feeff');
		ctx.shadowColor='#46d8ff';ctx.shadowBlur=23;
		dot(ctx,cx,cy,r,sphere);ctx.shadowBlur=0;
		ctx.save();ctx.clip();
		for (let i=-60;i<=75;i+=15) grid(-110,270,a=>[a,i]);
		for (let i=-90;i<270;i+=15) grid(-90,90,b=>[i,b]);
		const step = Math.max(1.09, 179/r);
		for (let lat=-56;lat<83;lat+=step) {
			const delta=step/Math.cos(lat*rad);
			for (let lon=-44;lon<190;lon+=delta) {
				const [px,py,z]=project(lon,lat);
				if (z<.06 || py>height+8 || !land(lon,lat)) continue;
				const blue=Math.round(157+78*(1-z)+random()*28);
				dot(ctx,px,py,Math.max(.53,1.04*Math.sqrt(z)),'rgba(85,'+blue+',255,'+(.47+.53*random())+')');
			}
		}
		halo(ctx,cx-.48*r,cy-.84*r,.81*r,'#28d4ff77');
		ctx.restore();
		halo(ctx,cx-.5*r,cy-.866*r,.33*r,'#afedffb5');
		points = [[3,49],[27,41],[45,24],[78,28],[104,2],[121,31],[140,36],[100,55],[116,40]].map(p=>project(...p));
		paths = [[0,3,.32],[1,8,.5],[3,8,.24],[2,4,.3],[5,6,.2],[5,4,.22],[7,6,.27]].map(([a,b,alt])=>[
			points[a],[(points[a][0]+points[b][0])/2,Math.min(points[a][1],points[b][1])-alt*r],points[b]
		]);
		paths.push([[cx-r*2.2,cy+r*.36],[cx+r*.24,cy+.08*r],[cx+r*1.95,cy-1.13*r]]);
		for(const [i,path] of paths.entries()){
			trace(ctx,path);
			const g=ctx.createLinearGradient(path[0][0],path[0][1],path[2][0],path[2][1]);
			g.addColorStop(0,'#1e98ff4d');g.addColorStop(.5,i===7?'#b2fcff':'#91e8ffbd');g.addColorStop(1,'#42cbfb70');
			stroke(ctx,g,i===7?1.85:1);
		}
		for (const [px,py] of points) {
			halo(ctx,px,py,16,'#1de5ff');dot(ctx,px,py,2.6,'white');
			ctx.beginPath();ctx.arc(px,py,5.7,0,tau);stroke(ctx,'#a3fcff9e',.9);
		}
	}
	function lights() {
		fx.clearRect(0,0,width,height);
		for(const [i,path] of paths.entries()){
			const t=(elapsed/(4400+i*290)+i*.173+.32)%1;
			const pos=curve(path,t);
			fx.globalAlpha=Math.min(1,t*10,(1-t)*10);
			halo(fx,...pos,i===7?19:10,'#36eaffd4');
			fx.beginPath();
			for (let j=0;j<=10;j++)fx.lineTo(...curve(path,Math.max(0,t-(10-j)*.006)));
			const start=curve(path,Math.max(0,t-.06));
			const g=fx.createLinearGradient(...start,...pos);
			g.addColorStop(0,'#4ae7ff00');g.addColorStop(1,'#fcffff');
			stroke(fx,g,i===7?2.4:1.5);
			dot(fx,...pos,i===7?3:1.75,'#f0ffff');
		}
		fx.globalAlpha=1;
	}
	function paint() {
		const rect=stage.getBoundingClientRect();
		width=rect.width; height=rect.height;
		if(!width || !height) return;
		const ratio=Math.min(2,Math.max(1.35,window.devicePixelRatio || 1));
		if (width === lastWidth && height === lastHeight && ratio === lastRatio) return;
		lastWidth=width; lastHeight=height; lastRatio=ratio;
		for(const c of [ctx,fx]){
			c.canvas.width=Math.round(width*ratio); c.canvas.height=Math.round(height*ratio);
			c.setTransform(ratio,0,0,ratio,0,0);
		}
		cx=width*.6; radius=Math.min(height*.92,width*.335); cy=radius+height*.115;
		if(width<340){cx=width*.66; cy=height*.1+radius;}
		backdrop(); lights();
	}
	function step(now) {
		frame=requestAnimationFrame(step);
		if(now-last<42) return;
		elapsed+=Math.min(70,now-last);last=now;
		x+=(aimX-x)*.18;y+=(aimY-y)*.18;
		if (Math.abs(aimX-x)+Math.abs(aimY-y)>.02) {
			stage.style.transform='translate3d('+x.toFixed(2)+'px,'+y.toFixed(2)+'px,0)';
		}
		lights();
	}
	function sync() {
		cancelAnimationFrame(frame);
		if (!document.hidden && visible && shell.dataset.motion==='on' && !reduce.matches) {
			last=performance.now();frame=requestAnimationFrame(step);
		} else {stage.style.removeProperty('transform');}
	}
	host.addEventListener('pointermove', e=>{
		if(e.pointerType!=='mouse' || shell.dataset.motion!=='on')return;
		const rect=host.getBoundingClientRect();
		aimX=((e.clientX-rect.left)/rect.width-.5)*14;
		aimY=((e.clientY-rect.top)/rect.height-.5)*10;
	},{passive:true});
	host.addEventListener('pointerleave',()=>{aimX=aimY=0;});
	shell.addEventListener('llq:motion',sync);
	document.addEventListener('visibilitychange',sync);
	if(window.IntersectionObserver) new IntersectionObserver(entries=>{visible=entries[0].isIntersecting;sync();}).observe(host);
	const schedule=()=>{cancelAnimationFrame(resize);resize=requestAnimationFrame(paint);};
	if(window.ResizeObserver)new ResizeObserver(schedule).observe(stage);
	else window.addEventListener('resize',schedule);
	paint();sync();
})();
