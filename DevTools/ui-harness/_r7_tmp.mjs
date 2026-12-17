import { chromium } from 'playwright';
import fs from 'fs';
const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync('../../SWUSim/Tests/Visual/TwinSuns_3P_PerSeatPlaymats.md','utf8'))});
const gn=(await r.json()).gameName; const b=await chromium.launch();
const p=await b.newPage({viewport:{width:1700,height:1000}});
await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
await p.waitForTimeout(4500);
const o=await p.evaluate(()=>{const s=document.getElementById('myLeader-0');const c=getComputedStyle(s);const R=e=>{const r=e.getBoundingClientRect();return [Math.round(r.left),Math.round(r.top),Math.round(r.width),Math.round(r.height)]};
 const rules=[];for(const sh of document.styleSheets){let rs;try{rs=sh.cssRules}catch(e){continue}const walk=(list)=>{for(const r of list){if(r.cssRules&&!r.selectorText){walk(r.cssRules);continue}if(r.selectorText&&s.matches(r.selectorText)&&/width|margin|justify|grid|flex|place|align/.test(r.cssText))rules.push(r.cssText.slice(0,260))}};walk(rs)}
 const root=document.getElementById('swuMobileRoot');const rc=getComputedStyle(root);
 return {self:{jself:c.justifySelf,w:c.width,ml:c.marginLeft,mr:c.marginRight,gc:c.gridColumn,gr:c.gridRow},parentDisp:getComputedStyle(s.parentElement).display,gpDisp:getComputedStyle(s.parentElement.parentElement).display,gpCls:s.parentElement.parentElement.className,gpRect:R(s.parentElement.parentElement),rules,cols:rc.gridTemplateColumns,areas:rc.gridTemplateAreas.slice(0,200)}});
console.log(JSON.stringify(o,null,1));
await b.close();
