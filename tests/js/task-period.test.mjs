import test from 'node:test';
import assert from 'node:assert/strict';
import { monthBounds, dateInMonth, taskPeriod } from '../../resources/js/task-period.js';

test('KPI month boundaries include leap years and year changes', () => {
    for (const [month, end] of [['2027-02',28],['2028-02',29],['2100-02',28],['2000-02',29],['2026-11',30],['2026-12',31],['2027-01',31]]) {
        assert.equal(monthBounds(month).end, `${month}-${end}`);
        assert.equal(dateInMonth(`${month}-${end}`, month), true);
        assert.equal(dateInMonth(`${month}-${end + 1}`, month), false);
    }
    assert.equal(monthBounds('2026-13'), null);
});
test('month changes clear old dates; mode changes require their own complete period', () => {
    const form = taskPeriod({ month:'2026-11', mode:'once', taskDate:'2026-11-20', periodStart:'2026-11-01', periodEnd:'2026-11-30' });
    assert.equal(form.validPeriod(), true);
    form.kpiMonth = '2026-12'; form.clearOutsideMonth();
    assert.deepEqual([form.taskDate,form.periodStart,form.rangeEnd], ['','','']);
    assert.equal(form.validPeriod(), false);
    form.taskDate = '2026-12-20';
    assert.equal(form.effectiveEnd(), '2026-12-20');
    form.repeatMode = 'daily_split';
    assert.equal(form.validPeriod(), false);
    form.periodStart = '2026-12-15'; form.rangeEnd = '2026-12-31';
    assert.equal(form.validPeriod(), true);
    form.periodStart = '2027-01-01';
    assert.equal(form.validPeriod(), false);
});
