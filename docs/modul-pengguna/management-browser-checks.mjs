export async function verifyManagement(scene) {
    const assert=(ok,label)=>{if(!ok)throw Error(label);};
    const tick=()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
    await tick();
    if(scene==='create-task') {
        const form=document.querySelector('main form');const data=Alpine.$data(form);
        assert(data.proportional===true,'New task defaults to proportional');
        data.trackingMode='numeric';data.repeatMode='once';data.selected=['101'];await tick();
        assert(new FormData(form).get('numeric_scoring')==='proportional','Proportional form payload');
        assert(form.querySelector('[name="individual_targets[101]"]').required,'Selected recipient needs target');
        const checkbox=form.querySelector('[data-numeric-scoring] input[type="checkbox"]');checkbox.click();await tick();
        assert(new FormData(form).get('numeric_scoring')==='threshold','Unchecked uses threshold');
        assert(!form.querySelector('[name="individual_targets[101]"]').required,'Threshold keeps optional legacy target');
        data.trackingMode='checklist';await tick();assert(!form.querySelector('[data-numeric-scoring] input[type="checkbox"]'),'Checklist has no ratio option');
        data.trackingMode='numeric';data.proportional=true;data.selected=['101','102'];data.unitType='currency';
        data.targets={'101':'','102':'1500000'};data.search='kedua';await tick();clearTimeout(data.guidanceTimer);
        const bulk=document.querySelector('[data-bulk-target]'), input=bulk.querySelector('input'), apply=bulk.querySelector('button');
        const setBulk=async value=>{input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));await tick();};
        await setBulk('1000000,50');apply.click();await tick();
        assert(data.targets['101']==='1000000.50' && data.targets['102']==='1500000','Fill selected hidden recipient and preserve personal target');
        assert(data.filledTargets===2 && data.missingTargetCount()===0,'Target counters update');
        assert(new FormData(form).get('individual_targets[101]')==='1000000.50','Bulk target uses existing personal-target payload');
        assert(!input.name,'General target is not submitted as a new backend field');
        assert(data.bulkTargetMessage.includes('1 orang; 1 target'),'Success explains applied and preserved counts');
        data.targets['101']='';await tick();
        for(const invalid of ['','-1','0','1.005','1.000.000']) {
            await setBulk(invalid);apply.click();await tick();
            assert(data.targets['101']==='' && data.targets['102']==='1500000' && data.bulkTargetError,'Invalid helper changes nobody');
            assert(input.checkValidity(),'Unused helper value cannot block saving personal targets');
        }
        data.unitType='percent';await setBulk('100.01');apply.click();await tick();
        assert(data.targets['101']==='' && data.bulkTargetError,'Percent maximum checked before bulk fill');
        await setBulk('80,25');apply.click();await tick();assert(data.targets['101']==='80.25','Percent decimals fill correctly');
        data.proportional=false;data.targets['101']='';await setBulk('0');apply.click();await tick();
        assert(data.targets['101']==='0' && data.filledTargets===2,'Zero remains a filled target');
        data.selected=['102'];data.targets['101']='';await tick();clearTimeout(data.guidanceTimer);
        data.selected=['101','102'];await tick();clearTimeout(data.guidanceTimer);
        assert(data.targets['101']==='' && data.missingTargetCount()===1,'Selecting a new recipient does not auto-fill');
        data.trackingMode='checklist';await tick();
        assert(!bulk.getClientRects().length && input.disabled,'Checklist hides and disables helper');
        data.trackingMode='numeric';data.unitType='currency';data.proportional=true;data.search='';await tick();
        await setBulk('1000000');apply.click();await tick();
    } else if(scene==='task-detail-review') {
        for(const [id,tone] of [[9016,'success'],[9017,'warning'],[9018,'danger'],[9019,'neutral'],[9020,'neutral']]) assert(document.querySelector(`[data-entry-id="${id}"]`).dataset.entryTone===tone,'Detail status '+id);
        assert(document.querySelector('[data-entry-id="9016"]').textContent.includes('80,00%'),'Accepted partial displays score');
        assert(document.querySelector('[data-recipient-filter]'),'Recipient filters');
    } else if(scene==='assigned-review') {
        assert(!window.__creatorRequests,'Creator tasks must not load before expansion');
        const details=document.querySelector('[data-creator-id]');details.open=true;
        for(let i=0;i<30 && !details.querySelector('[data-creator-tasks]');i++) await new Promise(resolve=>setTimeout(resolve,50));
        assert(details.querySelector('[data-creator-tasks]'),'Expand loads real Blade partial');
        const count=window.__creatorRequests;details.open=false;await tick();details.open=true;await tick();
        assert(window.__creatorRequests===count,'Reopening loaded creator does not refetch');
        assert(document.querySelector('[name="people_role"]') && document.querySelector('[name="weight_status"]'),'Weight filters');
    } else if(scene==='am-approval') {
        const form=document.querySelector('main form');
        const checkbox=form.querySelector('input[name$="[enabled]"]');assert(checkbox,'Optional correction toggle');checkbox.click();await tick();
        const number=form.querySelector('[name="corrections[1][value_number]"]');
        assert(number.required && !number.disabled,'Enabled correction is editable');
        assert(new FormData(form).has('corrections[1][reason]'),'Correction reason in payload');
        const panel=checkbox.closest('[data-number-correction]'), state=Alpine.$data(panel);
        const other=document.querySelector('[data-number-correction="2"]'), otherState=Alpine.$data(other);
        const original=state.original, otherValue=otherState.correctionValue;
        const setValue=async value=>{number.value=value;number.dispatchEvent(new Event('input',{bubbles:true}));await tick();};
        const shown=()=>panel.querySelector('[data-correction-value]').textContent;
        assert(panel.querySelector('[data-correction-preview]').getClientRects().length,'Enabled preview visible');
        state.unitType='currency';await setValue('800000.25');
        assert(shown()==='Rp 800.000,25','Live Rupiah preview preserves decimals');
        assert(new FormData(form).get('corrections[1][value_number]')==='800000.25','Preview preserves raw numeric submission');
        assert(panel.querySelector('[data-correction-original]').textContent!=='' && state.original===original,'Original value remains unchanged');
        assert(otherState.correctionValue===otherValue && !otherState.correcting,'Rows keep separate correction state');
        await setValue('0');assert(shown()==='Rp 0','Zero is valid');
        for(const invalid of ['', '-1', '1.001']) {await setValue(invalid);assert(shown()==='—','Invalid or empty preview is neutral');}
        state.unitType='percent';await setValue('80.5');assert(shown()==='80,5%','Percent task unit formatting');
        state.unitType='number';state.unit='dokumen';await setValue('8.25');assert(shown()==='8,25 dokumen','Number and custom unit formatting');
        const previewBounds=panel.querySelector('[data-correction-preview]').getBoundingClientRect();
        assert(previewBounds.right<=innerWidth+1,'Correction preview fits viewport');
        checkbox.click();await tick();assert(!new FormData(form).has('corrections[1][value_number]'),'Disabled correction excluded');
        assert(!panel.querySelector('[data-correction-preview]').getClientRects().length,'Disabled correction hides preview');
        checkbox.click();await tick();assert(new FormData(form).get('corrections[1][value_number]')==='8.25','Toggling keeps unsaved correction');
        panel.querySelector('[data-correction-preview]').scrollIntoView({block:'center'});await tick();
    } else if(scene==='validation-review') {
        assert([...document.querySelector('[name="per_page"]').options].map(o=>o.value).join(',')==='25,50','Bounded page sizes');
        assert(document.querySelector('[name="search"]'),'Validation FO search');
    } else if(scene==='admin-finalization') {
        assert(document.querySelector('[name="search"]'),'Reconciliation name search');
        assert(document.querySelector('form[action$="/finalize"]').getAttribute('onsubmit').includes('Staff'),'Confirmation covers all roles');
    }
    assert(document.documentElement.scrollWidth<=innerWidth+1,'Page horizontal overflow');
    return {scene,width:innerWidth,passed:true};
}
