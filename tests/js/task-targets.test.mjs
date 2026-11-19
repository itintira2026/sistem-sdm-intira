import test from 'node:test';
import assert from 'node:assert/strict';
import { taskTargets } from '../../resources/js/task-targets.js';

const form = () => Object.assign(taskTargets(), {
    selected: [], targets: {}, trackingMode: 'numeric', repeatMode: 'once', proportional: true, unitType: 'currency',
});

test('bulk targets fill 205 selected recipients without overwriting exceptions, zero, or unselected data', () => {
    const data = form();
    data.selected = Array.from({ length: 205 }, (_, i) => String(i + 1));
    data.targets = { 1: '1500000', 2: 0, 3: '0', 4: null, 5: ' ', 999: '2000000' };
    data.bulkTarget = '1000000,50'; data.applyBulkTarget();
    assert.equal(data.missingTargetCount(), 0);
    assert.equal(data.targets[1], '1500000'); assert.equal(data.targets[2], 0); assert.equal(data.targets[3], '0');
    assert.equal(data.targets[999], '2000000');
    assert.equal(Object.values(data.targets).filter(v => v === '1000000.50').length, 202);
    assert.equal(data.bulkTargetMessage, 'Target diterapkan ke 202 orang; 3 target sebelumnya dipertahankan.');
    data.targets[10] = '1250000'; data.bulkTarget = '2000000'; data.applyBulkTarget();
    assert.equal(data.targets[10], '1250000'); assert.equal(data.targets[11], '1000000.50');
    data.selected.push('206'); assert.equal(data.targets[206], undefined);
    data.applyBulkTarget(); assert.equal(data.targets[206], '2000000');
    assert.equal(data.bulkTargetMessage, 'Target diterapkan ke 1 orang; 205 target sebelumnya dipertahankan.');
});

test('invalid general targets change no personal targets and preserve existing scoring rules', () => {
    const data = form(); data.selected = ['1', '2']; data.targets = { 1: '55', 2: null };
    for (const invalid of ['', ' ', '-1', '0', '1.000.000', '1.005', 'NaN', 'Infinity']) {
        data.bulkTarget = invalid; data.applyBulkTarget();
        assert.deepEqual(data.targets, { 1: '55', 2: null }); assert.ok(data.bulkTargetError);
    }
    data.unitType = 'percent'; data.bulkTarget = '100.01'; data.applyBulkTarget();
    assert.equal(data.targets[2], null); assert.ok(data.bulkTargetError);
    data.bulkTarget = '80,25'; data.applyBulkTarget(); assert.equal(data.targets[2], '80.25');
    data.targets[2] = ''; data.proportional = false; data.bulkTarget = '0'; data.applyBulkTarget();
    assert.equal(data.targets[2], '0');
    data.targets[2] = null; data.proportional = true; data.repeatMode = 'cumulative'; data.applyBulkTarget();
    assert.equal(data.targets[2], '0', 'Cumulative keeps the current optional-target rule');
    data.targets[2] = null; data.trackingMode = 'checklist'; data.applyBulkTarget();
    assert.equal(data.targets[2], null);
});
