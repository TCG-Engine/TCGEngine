import { chromium } from 'playwright';
import fs from 'fs';
const r = await fetch('http://localhost:3400/TCGEngine/SWUSim/TestSchemaSetup.php',{method:'POST',headers:{'content-type':'application/x-www-form-urlencoded'},body:'schema='+encodeURIComponent(fs.readFileSync(process.argv[2],'utf8'))});
const gn=(await r.json()).gameName; const b=await chromium.launch();
const p=await b.newPage({viewport:{width:1700,height:1000}});
await p.goto(`http://localhost:3400/TCGEngine/NextTurn.php?folderPath=SWUSim&gameName=${gn}&playerID=1&authKey=testschema`);
await p.waitForTimeout(4500);
const clip={x:150,y:440,width:400,height:160};
const px=async(tag)=>{await p.screenshot({path:`/tmp/s3/rect/${tag}.png`,clip});};
await px('c0-base');
const tests={
 'noShadow':"#myLeader-0{box-shadow:none !important}",
 'noAfter':"#myLeader-0::before,#myLeader-0::after{display:none !important}",
 'noTblmat':".swu-tblmat{display:none !important}",
 'noFilter':"#myLeader-0{filter:none !important}",
};
const color=await p.evaluate(()=>{const s=document.getElementById('myLeader-0');return {filter:getComputedStyle(s).filter,before:getComputedStyle(s,'::before').content+'|'+getComputedStyle(s,'::before').backgroundColor+'|'+getComputedStyle(s,'::before').boxShadow,after:getComputedStyle(s,'::after').content+'|'+getComputedStyle(s,'::after').backgroundColor,outline:getComputedStyle(s).outline,bi:getComputedStyle(s).borderImage}});
console.log(JSON.stringify(color));
for (const [k,css] of Object.entries(tests)) {
  const h=await p.addStyleTag({content:css}); await p.waitForTimeout(300); await px('c-'+k);
  await p.evaluate(el=>el.remove(),h);
}
await b.close();
