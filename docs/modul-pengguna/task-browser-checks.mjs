// Functions run inside the fixture page through CDP; no live requests or writes.
export async function verifyCreation() {
    const form = document.querySelector('main form');
    const data = Alpine.$data(form);
    const tick = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const assert = (value, label) => { if (!value) throw Error(label); };
    const originalFetch = window.fetch;
    window.fetch = async url => {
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
