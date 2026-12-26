// Functions run inside the fixture page through CDP; no live requests or writes.
export async function verifyCreation() {
    const form = document.querySelector('main form');
    const data = Alpine.$data(form);
    const tick = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const assert = (value, label) => { if (!value) throw Error(label); };
    const originalFetch = window.fetch;
    window.fetch = async (url, options) => {
        if (String(url).includes('weight-plan')) {
            const context = JSON.parse(options.body);
            await new Promise(resolve => setTimeout(resolve,100));
            return {ok:true,json:async()=>({month:context.period_end.slice(0,7),division:'Finance',fingerprint:'fixture',can_adjust:true,groups:[]})};
        }
        if (String(url).includes('weight-guidance')) {
            const end = new URL(url,location.href).searchParams.get('period_end');
            await new Promise(resolve => setTimeout(resolve,100));
            return {ok:true,json:async()=>({month:end.slice(0,7),division:'Finance',budgets:[]})};
        }
        return {ok:true,json:async()=>({data:{title:'Template contoh',tracking_mode:'numeric',repeat_mode:'once',division_scope:1,period_start:'2025-01-01',period_end:'2025-01-31'}})};
    };
    try {
        data.kpiMonth='2026-11';data.repeatMode='once';data.taskDate='2026-11-20';data.selected=['101'];
        await tick();
        const once = new FormData(form);
        assert(once.get('task_date')==='2026-11-20' && !once.has('period_start') && !once.has('period_end'),'Once payload must contain one date');
        await new Promise(resolve=>setTimeout(resolve,280));
        data.kpiMonth='2026-12';await tick();
        assert(data.taskDate==='' && data.weightGuidance===null,'Month change must clear invalid date and guidance');
        await new Promise(resolve=>setTimeout(resolve,180));
        assert(data.weightGuidance===null,'Old in-flight guidance must stay discarded');
        for (const [month,end] of [['2027-02','28'],['2028-02','29'],['2026-11','30'],['2026-12','31'],['2027-01','31']]) {
            data.kpiMonth=month;await tick();
            assert(form.querySelector('[name="task_date"]').max===month+'-'+end,'Date max '+month);
        }
        data.repeatMode='daily_split';data.periodStart='2027-01-16';data.rangeEnd='2027-01-31';await tick();
        const daily = new FormData(form);
        assert(daily.get('period_start')==='2027-01-16' && daily.get('period_end')==='2027-01-31' && !daily.has('task_date'),'Daily payload');
        data.repeatMode='cumulative';await tick();assert(data.validPeriod(),'Cumulative range');
        await data.applyTemplate(1);await tick();
        assert(data.kpiMonth==='2027-01' && data.taskDate==='' && data.periodStart==='2027-01-16','Copy must preserve selected month and never copy old dates');
        assert(!data.validPeriod() && data.weightGuidance===null,'Mode copied to once requires its own date');
        data.kpiMonth='2026-11';data.taskDate='2026-11-20';data.selected=[];await tick();
        assert(document.documentElement.scrollWidth<=innerWidth+1,'Creation mobile overflow');
        return {payloads:true,boundaries:true,monthAndMode:true,copy:true,staleGuidance:true,width:innerWidth};
    } finally { window.fetch=originalFetch; }
}

export async function verifyBoard() {
    const assert=(value,label)=>{if(!value)throw Error(label);};
    const active=document.querySelector('[data-board-section="active"]');
    const upcoming=document.querySelector('[data-board-section="upcoming"]');
    assert(active.textContent.includes('Menunggu pengisian atasan'),'Supervisor input label');
    assert(upcoming.textContent.includes('Belum dimulai') && !upcoming.querySelector('button'),'No early fill');
    assert(!document.querySelector('[data-board-section="history"]'),'History belongs to KPI Saya');
    assert(document.querySelector('a[href*="tab=history"]'),'Link to KPI history');
    const button=active.querySelector('button');assert(button,'Active fill button');button.click();
    await new Promise(resolve=>setTimeout(resolve,250));
    const modal=[...document.querySelectorAll('body > div.fixed')].find(el=>getComputedStyle(el).display!=='none');
    assert(modal?.querySelector('input[name="value_number"]'),'Existing fill modal opens');
    const panel=modal.querySelector('.kpi-modal-panel');
    const bounds=panel.getBoundingClientRect();
    assert(bounds.top>=0 && bounds.bottom<=innerHeight+1,'Modal must fit reduced mobile viewport');
    modal.querySelector('input[name="value_number"]').focus();
    panel.scrollTop=panel.scrollHeight;
    assert(modal.querySelector('form button').getBoundingClientRect().bottom<=innerHeight+1,'Submit remains reachable by scrolling');
    modal.querySelector('button').click();
    await new Promise(resolve=>setTimeout(resolve,250));
    assert(document.documentElement.scrollWidth<=innerWidth+1,'Board mobile overflow');
    return {sections:true,statuses:true,details:true,fillModal:true,width:innerWidth};
}

export async function verifyHistory() {
    const assert=(value,label)=>{if(!value)throw Error(label);};
    assert(!document.querySelector('[data-board-section="active"]'),'History must not duplicate active work');
    assert(document.querySelector('[aria-current="page"]').textContent.includes('Riwayat Tugas'),'History tab active');
    const history=document.querySelector('[data-board-section="history"]');
    for(const status of ['Menunggu keputusan','Diterima','Tidak diterima','Terlewat'])assert(history.textContent.includes(status),'History status '+status);
    assert(history.querySelector('input[name="tab"]').value==='history','Filter keeps tab');
    assert(history.querySelector('select[name="status"]'),'Status filter');
    assert(!history.querySelector('.kpi-task-progress'),'Do not confuse report status with score');
    const detail=history.querySelector('details');detail.open=false;detail.querySelector('summary').click();assert(detail.open,'Daily details expand');
    assert(document.documentElement.scrollWidth<=innerWidth+1,'History overflows viewport');
    return {history:true,statuses:true,filters:true,width:innerWidth};
}

export async function verifyResultEditor() {
    const assert=(value,label)=>{if(!value)throw Error(label);};
    const tick=()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
    const root=document.querySelector('[data-result-editor]');
    const data=Alpine.$data(root);await tick();
    const rowOrder=[...root.querySelectorAll('[data-field-row]')].map(row=>row.id).join(',');
    const ready=location.pathname.endsWith('-ready');
    const activate=root.querySelector('[data-activate-template]');
    assert(data.summary.total===(ready?90:70),'Initial total must include locked and draft indicators');
    assert(activate.disabled===!ready,'Saved activation availability');
    assert(root.querySelector('[data-weight-summary]').getBoundingClientRect().top<root.querySelector('[data-field-row]').getBoundingClientRect().top,'Counter must precede indicators');
    assert(root.querySelector('[data-template-state]').textContent.includes('Aktif dengan tambahan draf'),'Mixed status visible');
    const weight=root.querySelector('[name="items[602][weight]"]');weight.value='50';weight.dispatchEvent(new Event('input',{bubbles:true}));await tick();
    assert(data.summary.total===90 && data.summary.valid,'Nested input must update the total for all rows');
    assert(data.dirty && activate.disabled,'Unsaved edits must block activation');
    const unused=root.querySelector('#indicator-603');
    unused.querySelector('.kpi-cb').checked=true;unused.querySelector('.kpi-cb').dispatchEvent(new Event('change',{bubbles:true}));
    const unusedWeight=unused.querySelector('[data-indicator-weight]');unusedWeight.value='99';unusedWeight.dispatchEvent(new Event('input',{bubbles:true}));await tick();
    assert(data.summary.total===90,'Unused KPI checkbox must not consume budget');
    const use=unused.querySelector('[data-indicator-use]');use.checked=true;use.dispatchEvent(new Event('change',{bubbles:true}));await tick();
    assert(data.summary.total===189 && data.summary.remaining===-99 && !data.summary.valid,'Excess budget must be live');
    assert(JSON.stringify(data.selectionOrder)===JSON.stringify(['603']),'Positive clicks tracked once per indicator');
    const payload=new FormData(root.querySelector('[data-template-save]'));
    assert(payload.getAll('selection_order[]').join(',')==='603','Saved payload preserves selection order');
    assert([...root.querySelectorAll('[data-field-row]')].map(row=>row.id).join(',')===rowOrder,'No row movement while editing');
    use.checked=false;use.dispatchEvent(new Event('change',{bubbles:true}));weight.value='';weight.dispatchEvent(new Event('input',{bubbles:true}));await tick();
    assert(data.summary.total===40 && !data.summary.valid,'Missing weight must remain incomplete');
    assert(root.querySelector('[name="items[601][weight]"]').disabled,'Active indicator must remain locked');
    const form=document.querySelector('[data-create-indicator] form');assert(form && !form.querySelector('[name="owner_division_id"]'),'Director creation must follow subject division');
    assert(form.querySelector('[name="new_indicator[input_source]"]').value==='upload','Default source is upload');
    assert(document.documentElement.scrollWidth<=innerWidth+1,'Editor horizontal overflow');
    return {width:innerWidth,locked:true,liveTotal:true,unused:true,dirtyGuard:true,status:true};
}

export async function verifyCatalog() {
    const assert=(value,label)=>{if(!value)throw Error(label);};
    assert(document.querySelector('[name="catalog"]').value==='all','Catalog filter state');
    assert(document.querySelector('form[action$="/archive"]'),'Archive action');
    assert(document.querySelector('form[action$="/restore"]'),'Restore action');
    const row=document.querySelector('tbody tr');
    row.querySelector('button[onclick]').click();
    const form=document.querySelector('#fieldForm');
    const active=document.querySelector('#fInputActive');
    assert(active.checked && active.disabled,'Referenced active field cannot be deactivated');
    assert(new FormData(form).get('is_active')==='1','Locked active status must survive normal edit submission');
    assert(!document.querySelector('#activeLockNote').classList.contains('hidden'),'Explain why status is locked');
    resetFieldForm();
    assert(!active.disabled && active.checked,'New field active state editable');
    assert(new FormData(form).getAll('is_active').join(',')==='1','Reset must not duplicate hidden active state');
    assert(document.documentElement.scrollWidth<=innerWidth+1,'Catalog horizontal overflow');
    return {width:innerWidth,archive:true,restore:true,activeLock:true,normalEdit:true,reset:true};
}
