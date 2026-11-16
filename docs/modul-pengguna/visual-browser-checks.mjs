// Browser assertions exercise rendered UI with isolated fixtures, never live data.
export async function verifyVisual({ shell = false } = {}) {
    const assert=(ok,label)=>{if(!ok)throw Error(label);};
    const tick=()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
    assert(document.body.classList.contains('kpi-ui'),'KPI visual theme missing');
    assert(document.documentElement.scrollWidth<=innerWidth+1,'Horizontal page overflow '+JSON.stringify([...document.querySelectorAll('main input,main select,main form,main section')].filter(el=>el.getClientRects().length && el.getBoundingClientRect().right>innerWidth+1).slice(0,6).map(el=>({name:el.name||el.tagName,width:Math.round(el.getBoundingClientRect().width)}))));
    const before=[...document.forms].map(form=>[...new FormData(form).keys()]);
    const overflow=[...document.querySelectorAll('main input,main select,main textarea,main article,main section')].filter(el=>{
        if(!el.getClientRects().length || el.closest('[x-cloak]') || el.closest('.overflow-x-auto,.kpi-table-scroll'))return false;
        const r=el.getBoundingClientRect();return r.width>0 && (r.right>innerWidth+2 || r.left < -1);
    });
    assert(!overflow.length,'Clipped content '+overflow.slice(0,3).map(el=>el.name||el.tagName).join(','));
    for(const button of document.querySelectorAll('main button:not([disabled]),.app-mobile-bar button')) {
        const r=button.getBoundingClientRect();
        if(r.width && r.height) assert(r.height>=43.5,'Touch target too short: '+button.textContent.trim().slice(0,40));
    }
    for(const label of document.querySelectorAll('main label.flex.items-center')) {
        const r=label.getBoundingClientRect();
        if(r.width && r.height)assert(r.height>=43.5,'Choice label touch area too short');
    }
    if(innerWidth<640) {
        for(const el of document.querySelectorAll('main input[type="number"],main input[type="date"],main select')) {
            if(el.getClientRects().length)assert(parseFloat(getComputedStyle(el).fontSize)>=16,'Small mobile input');
        }
        for(const el of document.querySelectorAll('.kpi-mobile-flow'))assert(getComputedStyle(el).position==='static','Mobile toolbar overlaps fields');
    }
    if(shell && innerWidth<1024) {
        const root=document.querySelector('.app-shell');
        const state=Alpine.$data(root);
        assert(!state.sidebarOpen,'Drawer must start closed');
        document.querySelector('.app-mobile-bar button').click();await tick();
        assert(state.sidebarOpen,'Drawer did not open');
        const drawer=document.querySelector('.app-sidebar');
        await new Promise(resolve=>setTimeout(resolve,350));
        assert(drawer.getBoundingClientRect().left>=-1,'Drawer off screen');
        drawer.querySelector('button.lg\\:hidden').click();await tick();
        assert(!state.sidebarOpen,'Drawer did not close');
    }
    if(shell) {
        const active=[...document.querySelectorAll('.app-sidebar a')].find(a=>a.textContent.includes('Tugas Saya'));
        assert(active?.classList.contains('bg-teal-50'),'Current sidebar destination must stay highlighted');
    }
    const after=[...document.forms].map(form=>[...new FormData(form).keys()]);
    assert(JSON.stringify(before)===JSON.stringify(after),'Visual navigation changed form payload');
    return {width:innerWidth,theme:true,overflow:false,touchTargets:true,forms:before.length,shell};
}
