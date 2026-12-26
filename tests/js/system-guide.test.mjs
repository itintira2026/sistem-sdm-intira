import test from 'node:test';
import assert from 'node:assert/strict';
import {filterGuideTopics, resolveGuideAnchor, systemGuide} from '../../resources/js/system-guide.js';

const topics = [
    {id:'isi-entry', title:'Tugas Saya', mode:'duty', group:'pribadi', search:'Tugas saya diisi sendiri atau atasan'},
    {id:'batas-pembanding', title:'Persen pembanding', mode:'duty', group:'hasil', search:'Pengeluaran maksimal 10% dari pendapatan unggahan'},
    {id:'pengantar', title:'Alur tim', mode:'context', group:'konteks', search:'Asal nilai tugas dan hasil'},
];
const groups = [{id:'pribadi',title:'Pekerjaan Saya'},{id:'hasil',title:'Pengaturan Hasil'}];

test('search matches all words across examples without adding unavailable content', () => {
    assert.deepEqual(filterGuideTopics(topics, '  PENDAPATAN   unggahan ').map(t=>t.id), ['batas-pembanding']);
    assert.equal(filterGuideTopics(topics, '').length, 3);
    assert.equal(filterGuideTopics(topics, 'pengeluaran tugas').length, 0);
    assert.equal(filterGuideTopics(topics, '<script>').length, 0);
    assert.equal(filterGuideTopics(topics, 'kelola lampiran').length, 0);
});

test('old anchors resolve only to available journeys and malformed input is safe', () => {
    const aliases = {'cek-entry':'penilaian-tugas','approve-entry':'penilaian-tugas','metode-hasil':'indikator-hasil'};
    const ids = ['penilaian-tugas','indikator-hasil'];
    assert.equal(resolveGuideAnchor('#cek-entry',ids,aliases),'penilaian-tugas');
    assert.equal(resolveGuideAnchor('#approve-entry',ids,aliases),'penilaian-tugas');
    assert.equal(resolveGuideAnchor('#metode-hasil',ids,aliases),'indikator-hasil');
    assert.equal(resolveGuideAnchor('#%70enilaian-tugas',ids,aliases),'penilaian-tugas');
    assert.equal(resolveGuideAnchor('#%E0%A4%A',ids,aliases),null);
    assert.equal(resolveGuideAnchor('#admin',ids,aliases),null);
    assert.equal(resolveGuideAnchor('#cek-entry',['isi-entry'],aliases),null);
});

test('groups show action choices while team context stays separate until requested', () => {
    const guide=systemGuide({groups}); guide.topics=topics;
    assert.equal(guide.visibleTopics.length,0);
    guide.selectGroup('pribadi'); assert.deepEqual(guide.visibleTopics.map(t=>t.id),['isi-entry']);
    assert.equal(guide.groupTitle,'Pekerjaan Saya');
    guide.selectGroup('context'); assert.deepEqual(guide.visibleTopics.map(t=>t.id),['pengantar']);
    assert.equal(guide.groupTitle,'Memahami Alur Tim');
    assert.equal(guide.contextCount,1);
    guide.selectGroup('not-allowed'); assert.equal(guide.activeGroup,'context');
    guide.allGroups(); assert.equal(guide.activeGroup,'');
    const fo=systemGuide({groups:[groups[0]]});fo.topics=topics;fo.activeGroup='context';fo.query='kendala';fo.allGroups();
    assert.equal(fo.activeGroup,'pribadi');assert.equal(fo.query,'');
});

test('search finds one flow across groups and never opens all matching articles', () => {
    const guide=systemGuide({groups}); guide.topics=topics; guide.selectGroup('pribadi');
    guide.query='pendapatan unggahan';
    assert.deepEqual(guide.visibleTopics.map(t=>t.id),['batas-pembanding']);
    assert.equal(guide.cardVisible('isi-entry'),false); assert.equal(guide.active,'');
    guide.query='nothing-found'; assert.equal(guide.visibleTopics.length,0);
});

test('opening exactly one flow keeps search and group for returning to the choices', t => {
    const history=[]; const scroll=[];
    globalThis.location={hash:'',pathname:'/panduan-sistem',search:'?from=menu'};
    globalThis.history={pushState:(_a,_b,url)=>history.push(url)};
    t.after(()=>{delete globalThis.location;delete globalThis.history;});
    const guide=systemGuide({groups}); guide.topics=topics;guide.activeGroup='hasil';guide.query='pendapatan';guide.scrollTo=(...args)=>scroll.push(args);
    guide.go('batas-pembanding');
    assert.equal(guide.active,'batas-pembanding'); assert.equal(guide.query,'pendapatan');
    assert.deepEqual(history,['#batas-pembanding']);
    guide.go('isi-entry'); assert.equal(guide.active,'isi-entry');
    guide.go('not-allowed'); assert.equal(guide.active,'isi-entry');
    guide.backToList(); assert.equal(guide.active,''); assert.equal(guide.query,'pendapatan');assert.equal(guide.activeGroup,'hasil');
    assert.equal(history.at(-1),'/panduan-sistem?from=menu');
    assert.deepEqual(scroll.at(-1),['guide-picker',false]);
});

test('hash navigation and browser back do not create extra history entries', t => {
    const replacements=[];const scroll=[];
    globalThis.location={hash:'#setting-tugas'};
    globalThis.history={replaceState:(_a,_b,url)=>replacements.push(url),pushState:()=>assert.fail('No new entry on history navigation')};
    t.after(()=>{delete globalThis.location;delete globalThis.history;});
    const guide=systemGuide({aliases:{'setting-tugas':'isi-entry'}});guide.topics=topics;guide.scrollTo=(...args)=>scroll.push(args);
    guide.onHash(false);assert.equal(guide.active,'isi-entry');assert.deepEqual(replacements,['#isi-entry']);
    location.hash='#batas-pembanding';guide.onHash();assert.equal(guide.active,'batas-pembanding');
    location.hash='';guide.onHash();assert.equal(guide.active,'');assert.deepEqual(scroll.at(-1),['guide-picker',true]);
    location.hash='#admin';guide.onHash();assert.equal(guide.active,'');assert.match(guide.notice,/tidak tersedia/);
});

test('navigation waits for revealed templates and scrolls only the app content area', async t => {
    const calls=[];const frames=[];
    globalThis.requestAnimationFrame=fn=>{frames.push(fn);return frames.length;};
    globalThis.cancelAnimationFrame=()=>{};
    globalThis.window={matchMedia:()=>({matches:true})};
    globalThis.document={getElementById:id=>({querySelector:()=>({focus:opts=>calls.push(['focus',id,opts])}),getBoundingClientRect:()=>({top:800}),scrollIntoView:()=>assert.fail('Must not scroll the outer page')})};
    t.after(()=>{delete globalThis.requestAnimationFrame;delete globalThis.cancelAnimationFrame;delete globalThis.window;delete globalThis.document;});
    const guide=systemGuide();guide.$nextTick=fn=>Promise.resolve().then(fn);
    guide.scroller={scrollTop:320,getBoundingClientRect:()=>({top:136}),scrollTo:opts=>calls.push(opts),removeEventListener:()=>{}};
    guide.scrollTo('flow-isi-entry',true);await Promise.resolve();assert.deepEqual(calls,[]);
    frames.shift()();assert.deepEqual(calls,[]);frames.shift()();
    assert.deepEqual(calls,[['focus','flow-isi-entry',{preventScroll:true}],{top:968,behavior:'auto'}]);
    guide.destroy();
});

test('a newer selection cancels an older scheduled scroll', async t => {
    const frames=[];const focused=[];
    globalThis.requestAnimationFrame=fn=>{frames.push(fn);return frames.length;};globalThis.cancelAnimationFrame=()=>{};
    globalThis.window={matchMedia:()=>({matches:false})};
    globalThis.document={getElementById:id=>({querySelector:()=>({focus:()=>focused.push(id)}),scrollIntoView:()=>{}})};
    t.after(()=>{delete globalThis.requestAnimationFrame;delete globalThis.cancelAnimationFrame;delete globalThis.window;delete globalThis.document;});
    const guide=systemGuide();guide.$nextTick=fn=>Promise.resolve().then(fn);
    guide.scrollTo('old-flow',false);guide.scrollTo('new-flow',false);await Promise.resolve();
    while(frames.length)frames.shift()();
    assert.deepEqual(focused,['new-flow']);guide.destroy();
});
