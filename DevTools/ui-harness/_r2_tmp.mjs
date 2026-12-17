import { chromium } from 'playwright';
import fs from 'fs';
const fx = process.argv[2]; const pt=process.argv[3]||'myLeader-0';
const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync(fx,'utf8'))});
const gn=(await r.json()).gameName; const b=await chromium.launch();
const p=await b.newPage({viewport:{width:1700,height:1000}});
await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
await p.waitForTimeout(4500);
const o=await p.evaluate((id)=>{
  const R=e=>{const r=e.getBoundingClientRect();return [Math.round(r.left),Math.round(r.top),Math.round(r.width),Math.round(r.height)]};
  const s=document.getElementById(id); if(!s) return 'none';
  const par=s.parentElement;
  const d=e=>{const c=getComputedStyle(e);return {tag:e.tagName,id:e.id,cls:e.className.toString().slice(0,60),rect:R(e),display:c.display,bg:c.backgroundColor,bgi:c.backgroundImage.slice(0,80),w:c.width,h:c.height,pos:c.position,zoom:c.zoom,of:c.objectFit}};
  return {span:d(s),kids:[...s.querySelectorAll('*')].slice(0,12).map(d),parent:d(par),parentKids:[...par.children].map(d),grand:d(par.parentElement)};
},pt);
console.log(JSON.stringify(o,null,1));
await b.close();
