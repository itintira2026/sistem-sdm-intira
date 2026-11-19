import test from 'node:test';
import assert from 'node:assert/strict';
import { taskWeightPlan } from '../../resources/js/task-weight-plan.js';

const make = () => ({ ...taskWeightPlan({ enabled: true, previewUrl: '/preview', guidanceUrl: '/legacy', csrf: 'fixture' }),
    selected: ['1'], divisionScope: 1, periodEnd: '2026-11-13', newWeight: 5, validPeriod: () => true,
    $nextTick: fn => fn(), $el: { querySelector: () => null } });
const preview = (fingerprint = 'current') => ({ fingerprint, can_adjust: true, groups: [{ key: 'g', role: 'fo', budget: 20,
    existing_weight: 20, members: [{ id: 1, name: 'Synthetic' }], tasks: [{ task_id: 7, weight: 20, newWeight: 20 }] }] });

test('bulk plan requires exact cents for every group and keeps one shared new weight', () => {
    const data = make(); data.weightPlan = preview();
    assert.equal(data.weightOverflow(), true); assert.equal(data.weightBlocked(), true);
    data.bulkMode = true; data.weightPlan.groups[0].tasks[0].newWeight = '15';
    assert.equal(data.weightBlocked(), false);
    data.newWeight = 4.55; data.weightPlan.groups[0].tasks[0].newWeight = '15.45';
    assert.equal(data.groupRemaining(data.weightPlan.groups[0]), 0); assert.equal(data.weightBlocked(), false);
    const payload = JSON.parse(data.weightPlanPayload());
    assert.deepEqual(payload, { fingerprint: 'current', groups: { g: { 7: '15.45' } } });
    assert.ok(!data.weightPlanPayload().includes('Synthetic'));
    for (const invalid of ['', -1, 100.01, '15.451', 'no']) {
        data.weightPlan.groups[0].tasks[0].newWeight = invalid; assert.equal(data.weightBlocked(), true);
    }
});

test('normal creation permits under budget; missing composition cannot use bulk', () => {
    const data = make(); data.weightPlan = preview(); data.weightPlan.groups[0].existing_weight = 10;
    assert.equal(data.weightBlocked(), false); assert.equal(data.weightPlanPayload(), '');
    data.weightPlan.groups[0].budget = null;
    assert.equal(data.weightBlocked(), false); data.bulkMode = true; assert.equal(data.weightBlocked(), true);
});

test('JSON POST avoids large URLs and ignores delayed stale preview responses', async () => {
    const original = global.fetch, pending = [];
    global.fetch = (url, options) => new Promise(resolve => pending.push({ url, options, resolve }));
    try {
        const data = make(); data.selected = Array.from({ length: 205 }, (_, i) => String(i + 1));
        data.guidanceRequest = 1; const first = data.loadWeightGuidance(1);
        data.guidanceRequest = 2; const second = data.loadWeightGuidance(2);
        assert.equal(pending[0].url, '/preview'); assert.equal(pending[0].options.method, 'POST');
        assert.equal(JSON.parse(pending[0].options.body).assignee_ids.length, 205);
        pending[1].resolve({ ok: true, json: async () => preview('latest') }); await second;
        pending[0].resolve({ ok: true, json: async () => preview('stale') }); await first;
        assert.equal(data.weightPlan.fingerprint, 'latest');
        data.selected = []; data.queueWeightGuidance();
        assert.equal(data.weightPlan, null); assert.equal(data.weightPlanPayload(), ''); assert.equal(data.weightBlocked(), true);
    } finally { global.fetch = original; }
});

test('preview errors block submission; legacy creators keep guidance endpoint', async () => {
    const original = global.fetch;
    try {
        global.fetch = async () => ({ ok: false, json: async () => ({ message: 'Month final' }) });
        const data = make(); data.guidanceRequest = 1; await data.loadWeightGuidance(1);
        let prevented = false; data.guardWeightSubmit({ preventDefault: () => { prevented = true; } });
        assert.equal(prevented, true); assert.equal(data.weightSubmitError, 'Month final');
        let request;
        global.fetch = async (url, options) => { request = { url, options }; return { ok: true, json: async () => ({ budgets: [] }) }; };
        const legacy = { ...make(), ...taskWeightPlan({ enabled: false, guidanceUrl: '/legacy', csrf: 'x' }) };
        legacy.guidanceRequest = 1; await legacy.loadWeightGuidance(1);
        assert.ok(request.url.startsWith('/legacy?')); assert.deepEqual(legacy.weightGuidance, { budgets: [] });
        assert.equal(legacy.weightBlocked(), false);
    } finally { global.fetch = original; }
});
