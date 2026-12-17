import { chromium } from 'playwright';
import fs from 'fs';
const b=await chromium.launch();
for (const fx of ['TwinSuns_3P_PerSeatPlaymats','TwinSuns_4P_PerSeatPlaymats','TeamSuns_4P_BoardMatchesTwinSuns']) {
 const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync('../../SWUSim/Tests/Visual/'+fx+'.md','utf8'))});
 const gn=(await r.json()).gameName;
 const p=await b.newPage({viewport:{width:1700,height:1000}});
 await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
 await p.waitForTimeout(4500);
 const o=await p.evaluate(()=>{const R=e=>{const r=e.getBoundingClientRect();return [Math.round(r.left),Math.round(r.top),Math.round(r.width),Math.round(r.height)]};
  const out=[];for(const id of ['myLeader-0','myLeader-1','myBase-0','theirLeader-0']){const s=document.getElementById(id);if(!s)continue;const a=s.querySelector('a');out.push({id,cls:s.className,span:R(s),card:a?R(a):null,shadow:getComputedStyle(s).boxShadow!=='none'})}
  const slot=document.getElementById('myLeaderSlot');const c=slot?getComputedStyle(slot):null;
  return {out,slot:slot?{rect:R(slot),disp:c.display,jc:c.justifyContent,cls:slot.className}:null}});
 console.log(fx,JSON.stringify(o)); await p.close();
}
await b.close();
