export async function verifyWeightBoard(scene) {
    const assert = (ok, label) => { if (!ok) throw Error(label); };
    const tick = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    await tick();
    if (scene === 'create-task') {
        const form = document.querySelector('main form'), data = Alpine.$data(form), requests = [];
        const makePreview = fingerprint => ({ fingerprint, division: 'Finance', month: 'November 2026', can_adjust: true, groups: [{
            key: 'same-fo', role: 'fo', status: 'configured', budget: 20, existing_weight: 20,
            members: Array.from({ length: 205 }, (_, i) => ({ id: i + 1, name: `FO Contoh ${i + 1}` })),
            tasks: [{ task_id: 99, title: 'Pemeriksaan dokumen lama', weight: 20 }],
        }] });
        const originalFetch = window.fetch;
        window.fetch = (url, options) => String(url).includes('/tasks/weight-plan')
            ? new Promise(resolve => requests.push({ url, options, resolve })) : originalFetch(url, options);
        data.kpiMonth = '2026-11'; data.repeatMode = 'once'; data.taskDate = '2026-11-13'; data.selected = ['101']; data.newWeight = 5;
        await tick(); clearTimeout(data.guidanceTimer);
        let version = ++data.guidanceRequest;
        const first = data.loadWeightGuidance(version);
        data.divisionScope = String(data.divisionScope); await tick(); clearTimeout(data.guidanceTimer);
        version = ++data.guidanceRequest;
        const second = data.loadWeightGuidance(version);
        requests[1].resolve({ ok: true, json: async () => makePreview('latest') }); await second;
        requests[0].resolve({ ok: true, json: async () => makePreview('stale') }); await first;
        await tick();
        assert(data.weightPlan.fingerprint === 'latest', 'Ignore stale response');
        assert(requests[0].options.method === 'POST' && !String(requests[0].url).includes('?'), 'JSON POST preview');
        assert(data.weightBlocked(), 'Overflow blocks normal save');
        data.bulkMode = true; data.weightPlan.groups[0].tasks[0].newWeight = '15'; await tick();
        assert(!data.weightBlocked(), 'Balanced old and new weights can save');
        const payload = JSON.parse(new FormData(form).get('weight_plan'));
        assert(payload.groups['same-fo']['99'] === '15', 'Actual grouped hidden form payload');
        assert(!JSON.stringify(payload).includes('members'), 'Form does not duplicate recipient lists');
        assert(document.querySelectorAll('[data-weight-plan] input[type="number"]').length === 1, 'One old-weight input for 205 identical people');
        data.selected = []; await tick(); clearTimeout(data.guidanceTimer);
        assert(data.weightPlan === null && new FormData(form).get('weight_plan') === '', 'Recipient changes invalidate preview and payload');
        // Leave a useful balanced example visible for visual inspection.
        data.selected = ['101']; await tick(); clearTimeout(data.guidanceTimer);
        const shown = makePreview('display'); shown.groups[0].tasks[0].newWeight = '15';
        data.weightPlan = shown; data.bulkMode = true; data.weightGuidanceLoading = false;
        await tick();
    } else {
        const today = document.querySelector('[data-board-section="today"]');
        assert(today && today.querySelectorAll('[data-today-entry]').length === 3, 'Submitted reports visible with all statuses');
        assert(today.textContent.includes('Menunggu keputusan: 1') && today.textContent.includes('Tidak diterima: 1'), 'Summary counts');
        const old = [...today.querySelectorAll('a')].find(a => a.href.includes('tab=history') && a.href.includes('status=pending'));
        assert(old && old.href.includes('month=10'), 'Previous pending link preserves KPI month');
        const filter = today.querySelector('nav a[href*="today_status=approved"]');
        assert(filter && !filter.href.includes('today_page='), 'Filter resets independent pagination');
        assert([...document.querySelectorAll('[data-board-section]')].map(el => el.dataset.boardSection).join() === 'active,today,upcoming', 'Mobile reading order');
        assert(document.querySelector('[data-board-section="upcoming"]').textContent.includes('Evaluasi dokumen tanggal 20'), 'Upcoming preserved');
    }
    assert(document.documentElement.scrollWidth <= innerWidth + 1, 'No horizontal overflow');
    return { scene, width: innerWidth, passed: true };
}
