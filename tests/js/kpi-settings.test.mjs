import test from 'node:test';
import assert from 'node:assert/strict';
import { summarizeResultWeights, resultIndicator } from '../../resources/js/kpi-settings.js';

test('summary uses original weights and the selected result budget', () => {
    const rows = [45,27,18].map(weight => ({kpi:true,weight:String(weight)}));
    const result = summarizeResultWeights(rows,90,true);
    assert.equal(result.total,90); assert.equal(result.remaining,0);
    assert.match(result.message,/sudah sesuai/);
    assert.equal(summarizeResultWeights([...rows,{kpi:false,weight:100}],90,true).total,90);
    assert.equal(summarizeResultWeights(rows,80,true).remaining,-10);
});

test('missing weights explain composed and legacy periods differently', () => {
    assert.match(summarizeResultWeights([{kpi:true,weight:''}],90,true).message,/Isi bobot asli/);
    assert.match(summarizeResultWeights([{kpi:true,weight:''}],100,false).message,/sama rata/);
    assert.match(summarizeResultWeights([{kpi:true,weight:'45'},{kpi:true,weight:''}],90,true).message,/belum diisi/);
    assert.equal(summarizeResultWeights([],0,true).remaining,0);
});

test('effective explanations inherit defaults without changing submitted overrides', () => {
    const row=resultIndicator({formula:'',direction:'',collect:'',level:'',autoSource:'',master:{formula:'threshold',direction:'lower_better',collect:'sum',level:'user',source:'upload'}});
    assert.equal(row.effectiveFormula,'threshold'); assert.match(row.example,/1,2 juta/);
    assert.equal(row.formula,''); assert.equal(row.direction,'');
    row.direction='higher_better'; assert.match(row.example,/capaian 80/);
    row.autoSource='attendance'; assert.match(row.sourceLabel,/otomatis/);
});

test('unsupported options remain visible and are explained honestly', () => {
    const row=resultIndicator({formula:'green_count',direction:'',collect:'',level:'',autoSource:'',master:{source:'form',collect:'sum'}});
    assert.equal(row.unsupported,true);
    row.formula='ratio'; assert.equal(row.unsupported,false);
    row.collect='latest'; assert.equal(row.unsupported,true);
});
