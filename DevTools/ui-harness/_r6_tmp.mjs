import { chromium } from 'playwright';
import fs from 'fs';
const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync('../../SWUSim/Tests/Visual/TwinSuns_3P_PerSeatPlaymats.md','utf8'))});
const gn=(await r.json()).gameName; const b=await chromium.launch(); const errs=[];
for (const [w,h] of [[1700,1000],[1366,768]]) {
 const p=await b.newPage({viewport:{width:w,height:h}}); p.on('pageerror',e=>errs.push(String(e)));
 await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
 await p.waitForTimeout(4500);
 const o=await p.evaluate(()=>{const R=e=>{const r=e.getBoundingClientRect();return [Math.round(r.left),Math.round(r.top),Math.round(r.width),Math.round(r.height)]};
  const out={};for(const id of ['myLeader-0','myLeader-1','myBase-0']){const s=document.getElementById(id);out[id]={span:R(s),card:R(s.querySelector('a'))}}
  const ptr=document.querySelector('.swu-turn-ptr.is-on');out.ptr=ptr?R(ptr):null;return out});
 console.log(w+'x'+h,JSON.stringify(o));
 await p.screenshot({path:`/tmp/s3/rect/after-${w}x${h}.png`});
 await p.close();
}
console.log('errors',errs.length); await b.close();
