import { chromium } from 'playwright';
import fs from 'fs';
const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync(process.argv[2],'utf8'))});
const gn=(await r.json()).gameName; const b=await chromium.launch();
const p=await b.newPage({viewport:{width:1700,height:1000}});
await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
await p.waitForTimeout(4500);
const o=await p.evaluate(()=>{const s=document.getElementById('myLeader-0');const c=getComputedStyle(s);
 const rules=[];for(const sh of document.styleSheets){let rs;try{rs=sh.cssRules}catch(e){continue}for(const r of rs){const t=r.cssText||'';if(r.selectorText&&s.matches(r.selectorText)&&/box-shadow|background/.test(t))rules.push(r.cssText.slice(0,300));}}
 return {bs:c.boxShadow,bg:c.background.slice(0,120),w:c.width,minw:c.minWidth,flex:c.flex,rules, parentClass:s.parentElement.className, pcs:getComputedStyle(s.parentElement).display}});
console.log(JSON.stringify(o,null,1));
await b.close();
