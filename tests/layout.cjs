const fs=require('node:fs');
const assert=require('node:assert/strict');
const {chromium,webkit}=require('playwright');
const source=fs.readFileSync('JVWLEDLightControl/module.html','utf8');
const device={on:true,bri:180,col:[255,102,0,0],cct:242};
const state={reason:'',fault:'',notice:'Istzustände bestätigt',writeEnabled:true,linked:false,token:'one',probe:{devices:{Front:device,Rear:{...device,col:[0,0,255,0]}}}};
(async()=>{
 for(const [name,engine] of [['Chromium',chromium],['WebKit',webkit]]){
  const browser=await engine.launch({headless:true});
  try{
   for(const [w,h,top] of [[360,640,110],[390,844,125],[1029,1081,190],[844,390,75],[320,568,105]]){
    const page=await browser.newPage({viewport:{width:w,height:h}});
    await page.setContent('<style>html,body{margin:0}#host{position:fixed;top:'+top+'px;left:0;right:0;bottom:0;overflow:auto;padding:0 6px}</style><div id="host">'+source.replace('__INITIAL__',JSON.stringify(state))+'</div><script>window.sent=[];window.requestAction=(a,b)=>sent.push([a,b]);</script>');
    // Initial script runs before the SDK stub. Explicitly deliver the state again.
    await page.evaluate(s=>window.handleMessage(s),state);
    await page.waitForTimeout(100);
    const m=await page.evaluate(()=>{
      const r=id=>document.getElementById(id).getBoundingClientRect();
      let host=document.getElementById('host'),root=r('jvwl'),stage=r('jvwl-stage'),wheel=r('jvwl-wheel'),copy=r('jvwl-copy');
      return {scroll:host.scrollHeight-host.clientHeight,root:root.height,wheel:wheel.width,wheelHeight:wheel.height,
       available:stage.width-parseFloat(getComputedStyle(document.getElementById('jvwl-stage')).paddingLeft)-parseFloat(getComputedStyle(document.getElementById('jvwl-stage')).paddingRight),copyBottom:copy.bottom,hostBottom:host.getBoundingClientRect().bottom};
    });
    assert(m.scroll<=1,JSON.stringify({name,w,h,m}));
    assert(Math.abs(m.wheel-m.wheelHeight)<=1,JSON.stringify(m));
    assert(m.wheel<=m.available+2,JSON.stringify(m));
    if(w===390)assert(m.wheel>=m.available-3,JSON.stringify(m));
    assert(m.copyBottom<=m.hostBottom,JSON.stringify(m));
    assert(m.wheel>=100,JSON.stringify(m));
    await page.locator('#jvwl-Rear-tab').click();
    assert.match(await page.locator('#jvwl-copy').textContent(),/vorne/);
    await page.locator('#jvwl-copy').click();
    assert.equal(await page.evaluate(()=>JSON.parse(sent[0][1]).side),'Rear');
    await page.evaluate(s=>window.handleMessage({...s,token:'two',linked:true}),state);
    assert(await page.locator('#jvwl-tabs').isHidden());
    assert(await page.locator('#jvwl-copy').isHidden());
    await page.evaluate(s=>window.handleMessage({...s,token:'three',reason:'Ampel aktiv',writeEnabled:false}),state);
    assert(await page.locator('#jvwl-main').isDisabled());
    assert(await page.locator('#jvwl-alert').isVisible());
    await page.waitForTimeout(100);
    assert(await page.evaluate(()=>document.getElementById('host').scrollHeight-document.getElementById('host').clientHeight<=1));
    console.log(name,w,h,Math.round(m.wheel)+'px wheel, no scroll');
    await page.close();
   }
   const page=await browser.newPage({viewport:{width:390,height:844}});
   await page.setContent('<iframe id="tile" style="width:330px;height:176px;border:0"></iframe>');
   const frame=page.frames()[1];
   await frame.setContent('<style>html,body{margin:0}</style>'+source.replace('__INITIAL__',JSON.stringify(state)));
   await frame.waitForTimeout(100);
   const inner=await frame.evaluate(()=>({wheel:document.getElementById('jvwl-wheel').getBoundingClientRect().width,copy:document.getElementById('jvwl-copy').getBoundingClientRect().bottom,root:document.getElementById('jvwl').getBoundingClientRect().height}));
   assert(inner.wheel>=220,JSON.stringify(inner));assert(inner.copy<=inner.root+2,JSON.stringify(inner));assert(inner.root>176,JSON.stringify(inner));
   console.log(name,'short SDK frame retains intrinsic wheel',inner);
   await page.close();
  }finally{await browser.close();}
 }
})().catch(e=>{console.error(e);process.exit(1);});
