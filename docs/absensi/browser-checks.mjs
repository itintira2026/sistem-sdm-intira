export function installMocks() {
    const options=JSON.parse(new URL(location.href).searchParams.get('scenario')||'{}');
    const state=window.__attendance={errors:[],alerts:[],forms:[],pending:[],watermarks:[],confirm:true,faceCalls:0,cameraCalls:0,mode:options.mode||'ok',geoMode:options.mode==='gps-denied'?'denied':options.mode==='gps-timeout'?'timeout':'ok'};
    window.addEventListener('error',event=>state.errors.push(event.message));
    window.addEventListener('unhandledrejection',event=>state.errors.push(String(event.reason)));
    window.alert=message=>state.alerts.push(message);
    window.confirm=()=>{throw Error('Legacy checkout confirmation must not be used');};
    state.acceptCheckout=(value='PULANG')=>{
        const dialog=document.querySelector('[data-checkout-dialog]');
        if(!dialog.open)throw Error('Checkout dialog did not open');
        const input=document.getElementById('checkout-confirmation');
        input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));
        dialog.querySelector('[data-checkout-confirm]').click();
    };
    const fillText=CanvasRenderingContext2D.prototype.fillText;
    CanvasRenderingContext2D.prototype.fillText=function(text,...args){state.watermarks.push(String(text));return fillText.call(this,text,...args);};
    Object.defineProperty(navigator,'geolocation',{configurable:true,value:{getCurrentPosition(success,error){
        if(state.geoMode==='hold'){state.pending.push({success,error});return;}
        if(state.geoMode==='denied'||state.geoMode==='timeout'){setTimeout(()=>error({code:state.geoMode==='denied'?1:3}),10);return;}
        const coords={latitude:state.mode==='outside-radius'?-7:-6.2,longitude:106.816};setTimeout(()=>success({coords}),10);
    }}});
    const native=navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
    navigator.mediaDevices.getUserMedia=options=>{
        state.cameraCalls++;
        if(state.mode==='camera-denied')return Promise.reject({name:'NotAllowedError'});
        return native(options);
    };
    window.faceapi={nets:{tinyFaceDetector:{loadFromUri:async()=>{if(state.mode==='model-fail')throw Error('Simulated model failure');}},faceExpressionNet:{loadFromUri:async()=>{}}},TinyFaceDetectorOptions:class{},detectSingleFace:()=>({withFaceExpressions:async()=>({expressions:{happy:state.mode==='unverified'||state.faceCalls++<5?.05:.95}})})};
    HTMLFormElement.prototype.submit=function(){
        const fd=new FormData(this);
        state.forms.push({status:fd.get('status'),photo:fd.get('photo'),latitude:fd.get('latitude'),longitude:fd.get('longitude'),names:[...fd.keys()],files:[...fd].filter(([,v])=>v instanceof File).map(([key,v])=>({key,name:v.name,size:v.size})),categories:fd.getAll('kategori[]')});
    };
}

export async function checkLayout() {
    const assert=(ok,msg)=>{if(!ok)throw Error(msg);};
    const camera=document.querySelector('.attendance-frame');
    const actions=document.querySelector('.attendance-actions');
    const main=document.querySelector('main');
    if(innerWidth<1024)assert(document.querySelector('.app-sidebar').getBoundingClientRect().right<=1,'Closed sidebar covers the attendance UI');
    const rect=el=>el.getBoundingClientRect();
    for(const [label,el] of [['camera',camera],['actions',actions]]){
        const r=rect(el);assert(r.top>=0 && r.bottom<=innerHeight+1 && r.left>=0 && r.right<=innerWidth+1,label+' outside viewport '+JSON.stringify(r));
    }
    assert(rect(camera).height>=95,'Camera too small');
    assert(document.querySelector('.attendance-information').getBoundingClientRect().height>=100,'Information pane is not usable');
    assert(main.scrollHeight<=main.clientHeight+1,'Main page requires scrolling');
    assert(document.documentElement.scrollWidth<=innerWidth+1,'Horizontal overflow');
    const before=rect(camera).top;
    const info=document.querySelector('[data-attendance-panel="overview"]');info.scrollTop=info.scrollHeight;
    assert(Math.abs(rect(camera).top-before)<1,'Camera moved while scrolling information');
    const history=document.querySelector('[data-open-attendance="history"]');history.click();
    const body=document.querySelector('.attendance-history');body.scrollTop=body.scrollHeight;
    assert(Math.abs(rect(camera).top-before)<1,'Camera moved while scrolling history');
    assert(rect(actions).bottom<=innerHeight+1,'Actions moved while viewing details');
    document.querySelector('[data-attendance-panel="history"] [data-close-attendance]').click();
    info.scrollTop=0;
    for(const button of document.querySelectorAll('.attendance-actions button,.attendance-panel-nav button'))assert(rect(button).height>=43.5,'Small touch target');
    assert(document.querySelectorAll('#video').length===1 && document.querySelectorAll('#attendanceForm').length===1,'Duplicate camera/form');
    assert(window.__attendance.errors.length===0,'Runtime errors '+window.__attendance.errors.join(','));
    return {width:innerWidth,height:innerHeight,cameraHeight:Math.round(rect(camera).height),mainScroll:false};
}

export function checkAvailability(state) {
    const expected={before:['CHECK_IN'],after:['CHECK_OUT','ISTIRAHAT_OUT'],break:['ISTIRAHAT_IN'],returned:['CHECK_OUT','ISTIRAHAT_OUT'],complete:[],many:['CHECK_OUT','ISTIRAHAT_OUT'],long:['CHECK_IN'],'no-branch':['CHECK_IN']}[state];
    const buttons=[...document.querySelectorAll('.absen-btn')];
    const rendered=buttons.map(b=>b.dataset.attendanceAction);
    if(JSON.stringify(rendered)!==JSON.stringify(expected))throw Error('Rendered actions '+state+' '+rendered);
    const enabled=buttons.filter(b=>!b.disabled).map(b=>b.dataset.attendanceAction);
    if(JSON.stringify(enabled)!==JSON.stringify(expected))throw Error('Availability '+state+' '+enabled);
    const completed=document.querySelector('.attendance-complete');
    if(state==='complete'){
        if(!completed?.textContent.includes('Absensi hari ini selesai')||!completed.getClientRects().length)throw Error('Completion message missing');
    }else{
        if(completed)throw Error('Completion message shown before checkout');
        const grid=document.querySelector('.attendance-action-grid').getBoundingClientRect();
        const first=buttons[0].getBoundingClientRect();
        if(buttons.length===1 && Math.abs(first.width-grid.width)>1)throw Error('Single action must fill the row');
        if(buttons.length===2){
            const second=buttons[1].getBoundingClientRect();
            if(Math.abs(first.top-second.top)>1 || Math.abs(first.width-second.width)>1)throw Error('Two actions must share one row');
        }
    }
    const form=document.getElementById('attendanceForm');
    for(const input of document.querySelectorAll('input[type="file"],select[name="kategori[]"]'))if(input.form!==form)throw Error('Upload escaped attendance form');
    if(document.querySelectorAll('input[type="file"]').length!==(state==='after'||state==='returned'||state==='many'?1:state==='before'||state==='long'||state==='no-branch'?1:0))throw Error('Duplicate upload controls');
    return {enabled,files:document.querySelectorAll('input[type="file"]').length};
}

export async function checkFiles(kind) {
    const assert=(ok,msg)=>{if(!ok)throw Error(msg);};
    const tick=()=>new Promise(r=>setTimeout(r,50));
    const file=()=>{const bytes=atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j3ioAAAAASUVORK5CYII=');return new File([Uint8Array.from(bytes,c=>c.charCodeAt(0))],'example.png',{type:'image/png'});};
    const setFile=input=>{const dt=new DataTransfer;dt.items.add(file());input.files=dt.files;input.dispatchEvent(new Event('change',{bubbles:true}));};
    document.querySelector(`[data-open-attendance="${kind}"]`).click();
    if(kind==='outfit'){
        const input=document.querySelector('#photo_outfit');setFile(input);await tick();
        document.querySelector('[data-attendance-panel="outfit"] [data-close-attendance]').click();
        document.querySelector('[data-open-attendance="outfit"]').click();
        assert(input.files[0]?.name==='example.png' && new FormData(input.form).get('photo_outfit').name==='example.png','Outfit selection lost');
        assert(!document.getElementById('outfitPreviewContainer').classList.contains('hidden'),'Outfit preview missing');
        return;
    }
    document.getElementById('toggleFotoClosing').click();
    setFile(document.querySelector('input[name="foto[]"]'));
    document.querySelector('[data-attendance-panel="closing"] [data-close-attendance]').click();
    const button=document.querySelector('[data-attendance-action="CHECK_OUT"]');
    await prepareSubmit(button,'CHECK_OUT');await tick();
    assert(!document.querySelector('[data-attendance-panel="closing"]').hidden,'Invalid closing category must reopen its panel');
    assert(document.activeElement?.name==='kategori[]','Invalid category not focused');
    assert(!window.__attendance.forms.length,'Invalid category submitted');
    document.querySelector('select[name="kategori[]"]').value='laci';
    document.querySelector('select[name="kategori[]"]').dispatchEvent(new Event('change',{bubbles:true}));
    addClosingRow();const rows=document.querySelectorAll('.closing-row');
    rows[1].querySelector('select').value='gudang';setFile(rows[1].querySelector('input[type="file"]'));await tick();
    document.querySelector('[data-attendance-panel="closing"] [data-close-attendance]').click();
    document.querySelector('[data-open-attendance="closing"]').click();
    let fd=new FormData(document.getElementById('attendanceForm'));
    assert(fd.getAll('foto[]').length===2 && fd.getAll('kategori[]').join(',')==='laci,gudang','Closing pairs not preserved');
    document.getElementById('toggleFotoClosing').click();fd=new FormData(document.getElementById('attendanceForm'));
    assert(!fd.has('foto[]') && !fd.has('kategori[]'),'Disabled closing must not submit');
    document.getElementById('toggleFotoClosing').click();
    assert(document.querySelector('input[name="foto[]"]').files[0]?.name==='example.png','Closing selection lost on toggle');
    removeClosingRow(rows[1].querySelector('button'));assert(document.querySelectorAll('.closing-row').length===1,'Closing removal failed');
    const sending=prepareSubmit(button,'CHECK_OUT');
    window.__attendance.acceptCheckout();
    await sending;await tick();
    assert(window.__attendance.forms.length===1,'Valid closing not submitted');
    assert(window.__attendance.forms[0].categories.join(',')==='laci','Closing category changed');
}

export async function checkSubmission(status) {
    const assert=(ok,msg)=>{if(!ok)throw Error(msg);};
    const state=window.__attendance;
    const button=document.querySelector(`[data-attendance-action="${status}"]`);
    document.getElementById('latitude').value='';document.getElementById('longitude').value='';
    state.geoMode='hold';
    const sending=prepareSubmit(button,status);
    if(status==='CHECK_OUT')state.acceptCheckout();
    await new Promise(r=>setTimeout(r,80));
    const image=document.getElementById('attendanceCapturedPreview');
    assert(!document.getElementById('cameraActive').classList.contains('hidden'),'Live preview missing while waiting for GPS');
    assert(!document.getElementById('loadingOverlay').classList.contains('hidden'),'Processing indicator missing');
    assert([...document.querySelectorAll('.absen-btn')].every(b=>b.disabled),'Submission must disable actions');
    assert(button.getClientRects().length>0,'Processing must keep the action visible');
    const frame=document.querySelector('.attendance-frame').getBoundingClientRect();
    assert(frame.top>=0 && frame.bottom<=innerHeight+1,'Capture preview outside viewport');
    state.pending.splice(0).forEach(p=>p.success({coords:{latitude:-6.2,longitude:106.816}}));
    await sending;
    assert(!image.classList.contains('hidden') && image.src===document.getElementById('photo').value,'Captured preview differs from submitted photo');
    assert(state.forms.length===1 && state.forms[0].status===status,'Wrong or duplicate submission');
    const payload=state.forms[0];
    assert(payload.photo.startsWith('data:image/jpeg;base64,') && payload.photo.length>1000,'Capture missing');
    assert(Number(payload.latitude)===-6.2 && Number(payload.longitude)===106.816,'GPS payload changed');
    assert(document.getElementById('canvas').width===480,'Capture resolution changed');
    assert(state.watermarks.some(line=>line.includes('-6.200000') && line.includes('106.816000')) && !state.watermarks.some(line=>line.includes('NaN')),'Watermark captured before GPS was ready');
    await prepareSubmit(button,status);assert(state.forms.length===1,'Repeated tap submitted again');
    assert(state.cameraCalls===1,'Camera was restarted by presentation');
    assert(document.querySelector('.attendance-information').getBoundingClientRect().height>=70,'Processing hid information pane');
}

export async function checkFailure(mode) {
    const assert=(ok,msg)=>{if(!ok)throw Error(msg);};
    const state=window.__attendance;
    await initCamera();
    if(mode==='camera-denied'){
        assert(!cameraReady && !document.getElementById('cameraError').classList.contains('hidden'),'Camera denial not visible');
        state.mode='ok';await initCamera();
    }
    for(let i=0;i<50;i++){
        if(cameraReady && (smileDetected || mode==='unverified'))break;
        await new Promise(r=>setTimeout(r,100));
    }
    const button=document.querySelector('[data-attendance-action="CHECK_IN"]');
    const disabled=[...document.querySelectorAll('.absen-btn')].map(b=>b.disabled);
    const originalDataUrl=canvas.toDataURL;
    if(mode==='capture-zero-height')Object.defineProperty(video,'videoHeight',{get:()=>0});
    if(mode==='capture-empty')canvas.toDataURL=()=> 'data:,';
    if(mode==='capture-corrupt')canvas.toDataURL=()=> 'data:image/jpeg;base64,/9j/4AAQSkZJRgA=';
    if(mode==='capture-fail'){
        const original=capturePhoto;capturePhoto=()=>Promise.reject(Error('Simulated capture failure'));
        await prepareSubmit(button,'CHECK_IN');capturePhoto=original;
    }else if(['unverified','gps-denied','gps-timeout','capture-zero-height','capture-empty','capture-corrupt'].includes(mode)){
        await prepareSubmit(button,'CHECK_IN');
    }else{
        if(mode==='model-fail')assert(document.getElementById('faceVerifyStatus').textContent.includes('tidak tersedia'),'Existing model fallback missing');
        if(mode==='outside-radius')assert(document.getElementById('nearestBranchInfo').textContent.includes('150m'),'Radius warning missing');
        await prepareSubmit(button,'CHECK_IN');
        assert(state.forms.length===1,'Existing fallback/flow changed');
    }
    if(['capture-fail','capture-zero-height','capture-empty','capture-corrupt','gps-denied','gps-timeout','unverified'].includes(mode)){
        assert(!state.forms.length && state.alerts.length>0,'Failed validation was submitted');
        assert(JSON.stringify(disabled)===JSON.stringify([...document.querySelectorAll('.absen-btn')].map(b=>b.disabled)),'Error enabled an originally forbidden action');
        assert(document.getElementById('loadingOverlay').classList.contains('hidden'),'Processing did not recover');
        assert(document.getElementById('attendanceCapturedPreview').classList.contains('hidden'),'Live preview did not return');
    }
    assert(!state.errors.length,'Runtime errors '+state.errors.join(','));
    if(['capture-empty','capture-corrupt'].includes(mode)){
        assert(document.getElementById('photo').value==='','Invalid capture left a stale photo');
        canvas.toDataURL=originalDataUrl;
        await prepareSubmit(button,'CHECK_IN');
        assert(state.forms.length===1,'Fresh capture could not be submitted after decode failure');
    }
}

export async function checkCheckoutDialog() {
    const assert=(ok,msg)=>{if(!ok)throw Error(msg);};
    const state=window.__attendance;
    const dialog=document.querySelector('[data-checkout-dialog]');
    const input=document.getElementById('checkout-confirmation');
    const confirm=dialog.querySelector('[data-checkout-confirm]');
    const button=document.querySelector('[data-attendance-action="CHECK_OUT"]');
    const tick=()=>new Promise(r=>setTimeout(r,30));
    const type=value=>{input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));};
    window.attendanceUi.open('closing',document.querySelector('[data-open-attendance="closing"]'));
    document.getElementById('toggleFotoClosing').click();
    document.querySelector('select[name="kategori[]"]').value='laci';
    const fileInput=document.querySelector('input[name="foto[]"]');
    const files=new DataTransfer();files.items.add(new File(['example'],'closing.jpg',{type:'image/jpeg'}));
    fileInput.files=files.files;
    let sending=prepareSubmit(button,'CHECK_OUT');
    assert(dialog.open && document.activeElement===input,'Dialog must focus its input: '+JSON.stringify({open:dialog.open,focus:document.activeElement?.id,alerts:state.alerts}));
    const rect=dialog.getBoundingClientRect();
    assert(rect.top>=0 && rect.bottom<=innerHeight+1 && rect.left>=0 && rect.right<=innerWidth+1,'Dialog exceeds viewport');
    for(const b of dialog.querySelectorAll('button'))assert(b.getBoundingClientRect().height>=44,'Small dialog touch target');
    await prepareSubmit(button,'CHECK_OUT');
    assert(dialog.open && !state.forms.length,'Repeated click must keep a single pending dialog');
    for(const value of ['', 'PULAN', 'PU LANG', 'PULANG!']){
        type(value);input.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true,cancelable:true}));
        assert(confirm.disabled && dialog.open && !state.forms.length,'Invalid confirmation accepted: '+value);
    }
    for(const value of ['pulang', ' PULANG ', 'PuLaNg']){
        type(value);assert(!confirm.disabled,'Valid confirmation rejected: '+value);
    }
    dialog.querySelector('[data-checkout-cancel]').click();await sending;
    assert(!dialog.open && document.activeElement===button,'Cancel must restore focus');
    assert(!document.querySelector('[data-attendance-panel="closing"]').hidden && fileInput.files[0]?.name==='closing.jpg','Cancellation changed panel or file');
    sending=prepareSubmit(button,'CHECK_OUT');
    assert(input.value==='' && confirm.disabled,'Reopen must clear the confirmation');
    input.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}));
    dialog.dispatchEvent(new Event('cancel',{cancelable:true}));await sending;
    assert(!document.querySelector('[data-attendance-panel="closing"]').hidden,'Escape switched the underlying panel');
    sending=prepareSubmit(button,'CHECK_OUT');
    dialog.dispatchEvent(new MouseEvent('click',{clientX:0,clientY:0,bubbles:true}));await sending;
    assert(!dialog.open && !state.forms.length,'Backdrop must cancel without submitting');
    const capture=capturePhoto;
    for(const failure of ['denied','timeout','capture']){
        document.getElementById('latitude').value='';document.getElementById('longitude').value='';
        state.geoMode=failure==='capture'?'ok':failure;
        if(failure==='capture')capturePhoto=()=>Promise.reject(Error('Simulated checkout capture failure'));
        sending=prepareSubmit(button,'CHECK_OUT');state.acceptCheckout(' pulang ');await sending;
        assert(!state.forms.length && !button.disabled && !dialog.open,'Checkout did not recover after '+failure);
        assert(document.getElementById('loadingOverlay').classList.contains('hidden'),'Processing stuck after '+failure);
        const retry=prepareSubmit(button,'CHECK_OUT');
        assert(dialog.open && input.value==='' && confirm.disabled,'Retry must require a new confirmation');
        dialog.querySelector('[data-checkout-cancel]').click();await retry;
        capturePhoto=capture;state.geoMode='ok';
    }
    sending=prepareSubmit(button,'CHECK_OUT');type(' pulang ');
    input.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true,cancelable:true}));
    await sending;await tick();
    assert(state.forms.length===1 && state.forms[0].status==='CHECK_OUT','Confirmed Enter must submit once');
    assert(!state.forms[0].names.includes('checkout-confirmation'),'Confirmation text must not be submitted');
    assert(state.forms[0].files.some(f=>f.name==='closing.jpg') && state.forms[0].categories[0]==='laci','Confirmation lost closing upload');
    await prepareSubmit(button,'CHECK_OUT');assert(state.forms.length===1,'Double submission');
    assert(state.cameraCalls===1 && !state.errors.length,'Confirmation restarted camera or caused runtime errors');
}
