// Local-only screenshots of actual Blade controls populated by capture-fixtures.php.
import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import {spawn} from 'node:child_process';
import {installMocks,checkLayout,checkAvailability,checkFiles,checkFailure,checkSubmission,checkCheckoutDialog} from './browser-checks.mjs';

const root=process.cwd(),output=path.join(root,'storage/framework/testing/attendance-review');
await fs.mkdir(output,{recursive:true});
const server=http.createServer(async(req,res)=>{
  try {
    const url=new URL(req.url,'http://localhost');
    let file;
    if(/^\/fixture\/[a-z-]+$/.test(url.pathname)) file=path.join(root,'storage/framework/testing/attendance-fixtures',url.pathname.split('/').at(-1)+'.html');
    else {file=path.resolve(root,'public','.'+decodeURIComponent(url.pathname)); if(!file.startsWith(path.join(root,'public')+path.sep)) throw Error('Invalid path');}
    res.setHeader('Content-Type',({'.html':'text/html; charset=utf-8','.css':'text/css','.js':'text/javascript','.png':'image/png'})[path.extname(file)]||'application/octet-stream');
    res.end(await fs.readFile(file));
  } catch {res.writeHead(404);res.end();}
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));
const chrome=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--use-fake-device-for-media-stream','--use-fake-ui-for-media-stream','--disable-gpu','--no-first-run','--disable-background-networking','--disable-component-update','--disable-extensions','--disable-sync','--remote-debugging-port=0',`--user-data-dir=${path.join(root,'storage/framework/testing/attendance-chrome-'+Date.now())}`,'about:blank'],{windowsHide:true,stdio:['ignore','ignore','pipe']});
let socket;
try {
  const debug=await new Promise((resolve,reject)=>{let out='';const timer=setTimeout(()=>reject(Error('Chrome timeout '+out.slice(-500))),15000);chrome.on('error',reject);chrome.stderr.on('data',buf=>{out+=buf;const m=out.match(/DevTools listening on ws:\/\/127\.0\.0\.1:(\d+)/);if(m){clearTimeout(timer);resolve('http://127.0.0.1:'+m[1]);}});});
  const target=await(await fetch(debug+'/json/new?about:blank',{method:'PUT'})).json();
  socket=new WebSocket(target.webSocketDebuggerUrl);await new Promise(r=>socket.addEventListener('open',r,{once:true}));
  let id=0;const pending=new Map();
  socket.addEventListener('message',e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p?.reject(Error(JSON.stringify(m.error))):p?.resolve(m.result);}});
  const send=(method,params={})=>new Promise((resolve,reject)=>{const n=++id,t=setTimeout(()=>reject(Error('CDP timeout '+method)),10000);pending.set(n,{resolve:r=>{clearTimeout(t);resolve(r);},reject});socket.send(JSON.stringify({id:n,method,params}));});
  const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(r.exceptionDetails.exception?.description);return r.result.value;};
  await send('Page.enable');await send('Runtime.enable');await send('Emulation.setDeviceMetricsOverride',{width:1000,height:850,deviceScaleFactor:1,mobile:false});
  await send('Page.addScriptToEvaluateOnNewDocument',{source:'('+installMocks.toString()+')()'});
  const go=async(source,width,height,options={})=>{
    await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
    await send('Page.navigate',{url:`http://127.0.0.1:${server.address().port}/fixture/${source}?scenario=${encodeURIComponent(JSON.stringify(options))}`});
    for(let i=0;i<100;i++){
      if(await evaluate('document.readyState==="complete" && !!window.attendanceUi && !!window.Alpine'))break;
      await new Promise(resolve=>setTimeout(resolve,100));
    }
    const errors=await evaluate('window.__attendance.errors');if(errors.length)throw Error(JSON.stringify(errors));
    if(!await evaluate('!!window.attendanceUi'))throw Error('Page assets did not initialize');
    // Let the existing sidebar entrance transition finish before checking occlusion/capturing.
    await new Promise(resolve=>setTimeout(resolve,350));
  };
  const run=async(fn,...args)=>evaluate('('+fn.toString()+')('+args.map(a=>JSON.stringify(a)).join(',')+')');
  const snap=async name=>{const r=await send('Page.captureScreenshot',{format:'png'});await fs.writeFile(path.join(output,name+'.png'),Buffer.from(r.data,'base64'));};
  const camera=async()=>{
    await evaluate('initCamera()');
    for(let i=0;i<100;i++){if(await evaluate('cameraReady && smileDetected'))break;await new Promise(r=>setTimeout(r,100));}
    if(!await evaluate('cameraReady && smileDetected && video.videoWidth>0'))throw Error('Fake camera did not verify');
  };
  for(const [width,height] of [[1280,720],[1366,768],[1440,900],[360,640],[390,844],[412,915],[844,390]]){
    await go('before',width,height);await camera();
    console.log('PASS viewport',JSON.stringify(await run(checkLayout)));
    await snap('before-'+width+'x'+height);
    await run(checkSubmission,'CHECK_IN');
    const photo=await evaluate('document.getElementById("photo").value');
    await fs.writeFile(path.join(output,`camera-${width}x${height}.jpg`),Buffer.from(photo.split(',')[1],'base64'));
    await snap('sending-'+width+'x'+height);console.log('PASS capture/payload',width,height);
  }
  for(const state of ['before','after','break','returned','complete','many','long','no-branch']){
    for(const [width,height] of [[390,844],[1366,768],[844,390]]){
      await go(state,width,height);console.log('PASS states',state,width,height,JSON.stringify(await run(checkAvailability,state)));
      await run(checkLayout);await snap(state+'-'+width+'x'+height);
    }
  }
  await go('before',390,844);await run(checkFiles,'outfit');console.log('PASS outfit persists');
  for(const panel of ['outfit','closing']){
    await go('error-'+panel,390,844);await run(checkLayout);
    await evaluate(`window.attendanceUi.open(${JSON.stringify(panel)})`);
    if(!await evaluate(`!document.querySelector('[data-attendance-panel="${panel}"]').hidden && !!document.querySelector('.attendance-notices [role="alert"]').getClientRects().length`))throw Error('Server upload error was hidden');
    await snap('error-'+panel);console.log('PASS server upload error',panel);
  }
  await go('after',390,844);await camera();await run(checkFiles,'closing');console.log('PASS closing persists and validates');await snap('closing-mobile');
  for(const [width,height] of [[1366,768],[390,844],[844,390],[360,360]]){
    await go('after',width,height);await camera();
    await evaluate(`window.__checkoutClosed=window.attendanceUi.confirmCheckout(document.querySelector('[data-attendance-action="CHECK_OUT"]')); true`);
    await snap('checkout-dialog-'+width+'x'+height);
    await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
    await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
    await evaluate('window.__checkoutClosed');
    if(await evaluate('document.querySelector("[data-checkout-dialog]").open'))throw Error('Native Escape did not cancel dialog');
    await run(checkCheckoutDialog);console.log('PASS typed checkout confirmation',width,height);
  }
  await go('after',1366,768);await camera();await run(checkSubmission,'CHECK_OUT');console.log('PASS checkout payload');
  for(const status of ['ISTIRAHAT_OUT','ISTIRAHAT_IN']){
    await go(status==='ISTIRAHAT_OUT'?'after':'break',390,844);await camera();await run(checkSubmission,status);console.log('PASS action',status);
  }
  for(const mode of ['camera-denied','model-fail','unverified','gps-denied','gps-timeout','capture-fail','capture-zero-height','capture-empty','capture-corrupt','outside-radius']){
    await go('before',390,844,{mode});await run(checkFailure,mode);console.log('PASS recovery',mode);await snap(mode);
  }
  console.log('All attendance browser checks passed. No attendance requests were sent.');
} finally {socket?.close();chrome.kill();await new Promise(r=>server.close(r));}
