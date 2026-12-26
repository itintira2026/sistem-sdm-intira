// Local-only screenshots of actual Blade controls populated by capture-fixtures.php.
import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import {spawn} from 'node:child_process';
import {verifyCreation,verifyBoard,verifyHistory,verifyResultEditor,verifyCatalog} from './task-browser-checks.mjs';
import {verifyVisual} from './visual-browser-checks.mjs';
import {verifyManagement} from './management-browser-checks.mjs';
import {verifyWeightBoard} from './weight-board-browser-checks.mjs';
const review=process.argv.includes('--visual-review');
const root=process.cwd(), library=process.argv.includes('--library'), output=path.join(root,review?'storage/framework/testing/visual-review':library?'storage/framework/testing/module-ui-review':'docs/modul-pengguna/gambar');
await fs.mkdir(output,{recursive:true});
const server=http.createServer(async(req,res)=>{
  try {
    const url=new URL(req.url,'http://localhost');
    let file;
    if(/^\/fixture\/[a-z-]+$/.test(url.pathname)) file=path.join(root,'storage/framework/testing/module-fixtures',url.pathname.split('/').at(-1)+'.html');
    else {file=path.resolve(root,'public','.'+decodeURIComponent(url.pathname)); if(!file.startsWith(path.join(root,'public')+path.sep)) throw Error('Invalid path');}
    res.setHeader('Content-Type',({'.html':'text/html; charset=utf-8','.css':'text/css','.js':'text/javascript','.png':'image/png'})[path.extname(file)]||'application/octet-stream');
    res.end(await fs.readFile(file));
  } catch {res.writeHead(404);res.end();}
});
await new Promise(r=>server.listen(0,'127.0.0.1',r));
const chrome=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--disable-gpu','--no-first-run','--disable-background-networking','--disable-component-update','--disable-extensions','--disable-sync','--remote-debugging-port=0',`--user-data-dir=${path.join(root,'storage/framework/testing/module-chrome-'+Date.now())}`,'about:blank'],{windowsHide:true,stdio:['ignore','ignore','pipe']});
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
  const roleShots=[
    ...['fo','am','korwil','staff'].map(role=>({name:role+'-task-board',selector:'[data-task-board]',viewportWidth:1100,endSelector:'nav',cues:['[data-board-section="active"] h3','[data-board-section="upcoming"] h3','nav div p'],height:1800})),
    ...['fo','am','korwil','staff'].map(role=>({name:role+'-task-history',selector:'[data-my-kpi]',viewportWidth:1100,cues:['[aria-current="page"]','h3','summary'],height:1800})),
    {name:'create-task-period',source:'create-task',selector:'[data-task-period]',cues:['input[name="kpi_month"]','input[name="repeat_mode"]','input[name="task_date"]'],height:1050},
    ...['am','korwil','director'].map(role=>({name:role+'-approval',selector:'main form[method="POST"]',cues:['input[name="entry_ids[]"]','input[name="result"]','button[type="submit"]'],height:800})),
    ...['am','korwil'].flatMap(role=>[
      {name:role+'-supervisor',selector:'main [x-data]',cues:['input[type="search"]','input[name="entries[1][result]"]','form button'],height:1000},
      {name:role+'-validation',selector:'main',cues:['.text-yellow-700',role==='am'?'input[name="check_status"]':'input[name="status"]','textarea[name="catatan"]'],height:1150},
      {name:role+'-daily',selector:'main',cues:['#countdown','input[name="file_72[]"]','button[type="submit"]'],height:1100},
    ]),
    {name:'director-composition',selector:'main',cues:['select[name="role"]','select[name="user_id"]','input[name="task_percent"]'],height:850},
    {name:'director-task',selector:'main form',cues:['input[name="title"]','select[name="input_by"]','input[name="repeat_mode"]'],height:1300},
    {name:'director-results',selector:'main',endSelector:'[data-field-row]',cues:['select[name="user_id"]','section strong','form[action$="/activate"] button'],height:1050},
    {name:'director-result-detail',source:'director-results',selector:'[data-field-row]',cues:['input[name="items[7][weight]"]','select[name="items[7][formula]"]','input[name="items[7][limit]"]'],height:1100},
    {name:'staff-fill',selector:'body > div',cues:['input[name="value_number"]','input[type="file"]','button'],height:850},
    {name:'staff-daily',selector:'main',cues:['#countdown','input[name="file_72[]"]','button[type="submit"]'],height:1100},
    {name:'staff-kpi',selector:'main',cues:['[aria-current="page"]','.text-4xl','[data-kpi-task-details]'],height:1400},
    {name:'admin-user',selector:'main form',viewportWidth:1100,cues:['input[name="name"]','select[name="role"]','button[type="submit"]'],height:1300},
    {name:'admin-calendar',selector:'main',cues:['span.font-semibold','button[data-capture-date="16"]','span[x-text="selected.length"]'],height:1050},
    {name:'admin-composition',selector:'main',cues:['select[name="division"]','input[name="task_percent"]','form[method="POST"] button'],height:900},
    {name:'admin-correction',selector:'main form',cues:['input[name="value_number"]','select[name="validation_status"]','textarea[name="reason"]'],height:900},
    {name:'admin-finalization',selector:'main',cues:['input[type="month"]','select[name="role"]','form[action$="/finalize"] button'],height:1100},
    {name:'admin-modules',selector:'#module-superadmin',cues:['h2','input[name="version"]','button'],height:950},
  ];
  const reviewSources=['fo-task-board','fo-task-history','am-task-history','korwil-task-history','staff-task-history','create-task','composition','result-settings','director-results','am-supervisor','am-approval','my-kpi','guide-library','admin-library','admin-calendar','admin-correction','admin-finalization','staff-kpi'];
  const reviewShots=[...reviewSources,...['fo','am','korwil','staff'].map(r=>r+'-shell')].flatMap(source=>[360,390,768,1280,1440].map(viewportWidth=>({name:source+'-review-'+viewportWidth,source,selector:source.endsWith('-shell')?'.app-shell':'main',shell:source.endsWith('-shell'),cues:[],height:1400,viewportWidth})));
  const shots=review?reviewShots:process.argv.includes('--roles')?roleShots:library ? [{name:'guide-library',selector:'main',cues:[]},{name:'admin-library',selector:'main',cues:[]}] : [
    {name:'composition',selector:'main',cues:['select[name="role"]','input[name="task_percent"]','form[method="POST"] button']},
    {name:'create-task',selector:'main form',cues:['input[name="title"]','select[name="tracking_mode"]','select[name="input_by"]']},
    {name:'result-settings',selector:'[data-field-row]',cues:['input[name="items[7][weight]"]','select[name="items[7][formula]"]','input[name="items[7][limit]"]']},
    {name:'fill-task',selector:'body > div',cues:['input[name="value_number"]','input[type="file"]','button']},
    {name:'my-kpi',selector:'main',cues:['[aria-current="page"]','.text-4xl','h3'],height:1400},
    {name:'fo-report',selector:'.fixed.inset-0 > div',cues:['input[value="pagi"]','input[value="siang"]','form button']},
  ];
  if(process.argv.includes('--verify-tasks')) shots.push({name:'create-task-mobile',source:'create-task',selector:'[data-task-period]',cues:[],viewportWidth:390,height:1100},{name:'fo-task-board-mobile',source:'fo-task-board',selector:'[data-task-board]',cues:[],viewportWidth:390,height:2100});
  if(process.argv.includes('--verify-templates')) {
    shots.length=0;
    for(const source of ['director-template','director-template-ready']) for(const viewportWidth of [390,1366]) shots.push({name:source+'-'+viewportWidth,source,selector:'main',cues:[],viewportWidth,height:1800});
  }
  if(process.argv.includes('--verify-catalog')) {
    shots.length=0;
    for(const viewportWidth of [390,1366]) shots.push({name:'catalog-fields-'+viewportWidth,source:'catalog-fields',selector:'main',cues:[],viewportWidth,height:1800});
  }
  if(process.argv.includes('--verify-management')) {
    shots.length=0;
    for(const source of ['create-task','task-detail-review','assigned-review','am-approval','validation-review','admin-finalization']) for(const viewportWidth of [390,1366]) shots.push({name:source+'-'+viewportWidth,source,selector:'main',cues:[],viewportWidth,height:source==='create-task'?3200:1800});
  }
  const only=process.argv.find(a=>a.startsWith('--only='))?.slice(7).split(',');
  if(process.argv.includes('--verify-weight-board')) {
    shots.length=0;
    for(const source of ['create-task','fo-task-board']) for(const viewportWidth of [390,1366]) shots.push({name:source+'-weight-board-'+viewportWidth,source,selector:'main',cues:[],viewportWidth,height:2200});
  }
  for(const shot of shots.filter(s=>!only||only.includes(s.name))){
    if(!library)await send('Emulation.setDeviceMetricsOverride',{width:shot.viewportWidth||1000,height:850,deviceScaleFactor:1,mobile:false});
    if(library) await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
    await send('Page.navigate',{url:`http://127.0.0.1:${server.address().port}/fixture/${shot.source||shot.name}`});
    for(let n=0;n<60;n++){if(await evaluate('document.readyState === "complete" && !!window.Alpine'))break;await new Promise(r=>setTimeout(r,100));}
    if(!await evaluate(`document.readyState==='complete' && !!window.Alpine && [...document.querySelectorAll('link[rel="stylesheet"]')].every(l=>l.sheet)`)) throw Error('Assets not loaded: regenerate capture-fixtures.php after npm build.');
    if(process.argv.includes('--verify-management')) await evaluate(`window.__creatorRequests=0;const originalFetch=window.fetch;window.fetch=(url,options)=>{if(String(url).includes('/tugas-diberikan/pembuat/')){window.__creatorRequests++;return originalFetch('/fixture/creator-task-list',options);}return originalFetch(url,options);}`);
    if(!review || !shot.shell)
    await evaluate(`document.querySelectorAll('details:not([data-creator-id])').forEach(d=>d.open=true);document.querySelectorAll('form').forEach(f=>f.addEventListener('submit',e=>e.preventDefault()));document.querySelectorAll('.sticky').forEach(e=>e.style.position='static');let el=document.querySelector('main');while(el){el.style.overflow='visible';el.style.height='auto';el.style.maxHeight='none';el=el.parentElement;}`);
    if(process.argv.includes('--verify-weight-board')) console.log('PASS weight-board',await evaluate('('+verifyWeightBoard.toString()+')('+JSON.stringify(shot.source)+')'));
    if(review && !process.argv.includes('--verify-catalog') && shot.source!=='validation-review') console.log('PASS visual',shot.name,await evaluate('('+verifyVisual.toString()+')('+JSON.stringify({shell:!!shot.shell})+')'));
    if(process.argv.includes('--verify-management')) console.log('PASS management',await evaluate('('+verifyManagement.toString()+')('+JSON.stringify(shot.source)+')'));
    if(process.argv.includes('--verify-templates')) console.log('PASS editor',await evaluate('('+verifyResultEditor.toString()+')()'));
    if(process.argv.includes('--verify-catalog')) console.log('PASS catalog',await evaluate('('+verifyCatalog.toString()+')()'));
    if(process.argv.includes('--verify-tasks') && ['create-task-period','create-task-mobile'].includes(shot.name)) console.log('PASS creation',await evaluate('('+verifyCreation.toString()+')()'));
    if(process.argv.includes('--verify-tasks') && shot.name.includes('task-history')) console.log('PASS history',await evaluate('('+verifyHistory.toString()+')()'));
    if(process.argv.includes('--verify-tasks') && shot.name.includes('task-board')) {
      if(shot.viewportWidth===390) await send('Emulation.setDeviceMetricsOverride',{width:390,height:480,deviceScaleFactor:1,mobile:false});
      console.log('PASS board',await evaluate('('+verifyBoard.toString()+')()'));
      if(shot.viewportWidth===390) await send('Emulation.setDeviceMetricsOverride',{width:390,height:850,deviceScaleFactor:1,mobile:false});
    }
    if(['director-results','my-kpi','staff-kpi'].includes(shot.name))await evaluate(`document.querySelectorAll('details').forEach(d=>d.open=false)`);
    if(library){
      const checks=await evaluate(`({width:document.documentElement.scrollWidth,viewport:innerWidth,downloads:document.querySelectorAll('a[href*="/modul/fo/download"]').length,forms:[...document.querySelectorAll('form')].filter(f=>f.querySelector('input[type="file"]')).length})`);
      if(checks.width>checks.viewport+1 || checks.downloads!==1 || checks.forms!==(shot.name==='admin-library'?9:0)) throw Error('Module UI regression '+JSON.stringify(checks));
      console.log('PASS mobile library',shot.name,checks);
    }
    if(shot.name==='create-task-period')await evaluate(`const data=Alpine.$data(document.querySelector('main form'));data.kpiMonth='2026-11';data.taskDate='2026-11-20';data.repeatMode='once';`);
    if(shot.name==='create-task')await evaluate(`document.querySelector('[name="title"]').value='Kunjungan Nasabah Contoh'`);
    if(shot.name==='director-task')await evaluate(`document.querySelector('[name="title"]').value='Evaluasi Bulanan Divisi Contoh'`);
    if(shot.name==='admin-user')await evaluate(`document.querySelector('[name="name"]').value='Staff Contoh Baru';document.querySelector('[name="username"]').value='staff.contoh';document.querySelector('[name="email"]').value='staff.contoh@example.test';document.querySelector('[name="role"]').value='staff';`);
    if(shot.name==='admin-calendar')await evaluate(`const day=[...document.querySelectorAll('main button')].find(b=>b.textContent.trim()==='16');if(!day)throw Error('Day 16 absent');day.dataset.captureDate='16';`);
    if((shot.source||shot.name).endsWith('-supervisor'))await evaluate(`(async()=>{const node=document.querySelector('main [x-data]');Alpine.$data(node).rows['1'].result='approved';Alpine.$data(node).rows['2'].result='rejected';document.querySelector('[name="entries[2][reason]"]').value='Pekerjaan belum sesuai ketentuan contoh';await new Promise(r=>requestAnimationFrame(r));})()`);
    if(shot.name.endsWith('-approval'))await evaluate(`const node=document.querySelector('main [x-data]');Alpine.$data(node).selected=['1','2'];`);
    const info=await evaluate(`(()=>{const panel=document.querySelector(${JSON.stringify(shot.selector)})||document.querySelector('main')||document.body;const selectors=${JSON.stringify(shot.cues)};selectors.forEach((s,i)=>{const el=panel.querySelector(s);if(!el)throw Error('Missing screenshot cue '+s);const cue=document.createElement('span');cue.className='module-cue';cue.textContent=i+1;if(el.matches('button[data-capture-date]')){el.style.position='relative';cue.style.cssText='position:absolute;left:2px;top:2px;margin:0;font-size:12px;width:18px;height:18px;line-height:18px';el.appendChild(cue);}else if(el.closest('.kpi-personal-tabs')){el.prepend(cue);}else{el.parentNode.insertBefore(cue,el);}});const r=panel.getBoundingClientRect();const end=${JSON.stringify(shot.endSelector||null)};const height=end?panel.querySelector(end).getBoundingClientRect().bottom-r.top:r.height;return {x:Math.max(0,r.x),y:Math.max(0,r.y+scrollY),width:Math.min(r.width,${shot.viewportWidth||1000}),height:Math.min(height,shotHeight())};function shotHeight(){return ${shot.height|| (shot.name==='result-settings'?1100:shot.name==='create-task'?920:740)}}})()`);
    const image=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{...info,scale:1}});
    await fs.writeFile(path.join(output,shot.name+'.png'),Buffer.from(image.data,'base64'));console.log(shot.name,info);
  }
} finally {socket?.close();chrome.kill();await new Promise(r=>server.close(r));}
