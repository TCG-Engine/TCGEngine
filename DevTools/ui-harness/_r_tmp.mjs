import { chromium } from 'playwright';
import fs from 'fs';
const fx = process.argv[2];
const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync(fx,'utf8'))});
const gn=(await r.json()).gameName; const b=await chromium.launch(); const errs=[];
const p=await b.newPage({viewport:{width:1700,height:1000}}); p.on('pageerror',e=>errs.push(String(e)));
await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
await p.waitForTimeout(4500);
const o=await p.evaluate(()=>{
  const R=e=>{const r=e.getBoundingClientRect();return [Math.round(r.left),Math.round(r.top),Math.round(r.width),Math.round(r.height)]};
  const pt=document.elementsFromPoint(380,520).slice(0,8).map(e=>({tag:e.tagName,id:e.id,cls:(e.className&&e.className.baseVal===undefined?e.className:'').toString().slice(0,80),rect:R(e),bg:getComputedStyle(e).backgroundColor,bgi:getComputedStyle(e).backgroundImage.slice(0,60),sh:getComputedStyle(e).boxShadow.slice(0,50)}));
  const lead=document.querySelector('#swuTableLeft [data-trow="centers"], #swuTableLeft .swu-m-centers-row');
  return {pt, leadRow: lead? {rect:R(lead), kids:[...lead.children].map(c=>({id:c.id,cls:c.className.toString().slice(0,60),rect:R(c),html:c.innerHTML.slice(0,160)}))}:null};
});
console.log(JSON.stringify(o,null,1));
console.log('errors',errs.length);
await p.screenshot({path:'/tmp/s3/rect/before-1700.png'});
await b.close();
