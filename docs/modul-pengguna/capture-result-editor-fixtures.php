<?php
// The actual shared editor with synthetic locked, draft and unused indicators.
$director=$person(990,'Direktur Contoh','direktur_utama');
Illuminate\Support\Facades\Auth::setUser($director);
request()->setRouteResolver(fn()=>Illuminate\Support\Facades\Route::getRoutes()->getByName('user-templates.index'));
Illuminate\Support\Facades\DB::table('kpi_compositions')->updateOrInsert(['subject_key'=>'user:'.$kadiv->id,'period_month'=>'2026-11-01','division'=>'finance'],['task_percent'=>10]);
$editorCategory=(new App\Models\ReportCategory)->forceFill(['id'=>990,'name'=>'KPI Finance','code'=>'kpi_finance']);
$editorFields=collect([601=>'Rekap biaya',602=>'Evaluasi dokumen',603=>'Indikator belum digunakan'])->map(function($name,$id) use($editorCategory,$division){
    return (new App\Models\ReportField)->forceFill(['id'=>$id,'owner_division_id'=>$division->id,'name'=>$name,'code'=>'example_'.$id,'input_type'=>'number','input_source'=>'upload','formula'=>'ratio','direction'=>'higher_better','collect_mode'=>'sum','level'=>'user','is_active'=>true])->setRelation('category',$editorCategory);
});
$editorItems=collect([
    601=>new App\Models\ReportTemplateItem(['field_id'=>601,'is_kpi'=>true,'weight'=>40,'activated_at'=>now(),'rollup'=>'self']),
    602=>new App\Models\ReportTemplateItem(['field_id'=>602,'is_kpi'=>true,'weight'=>30,'rollup'=>'self']),
]);
$editorData=['kind'=>'kadiv','kinds'=>['kadiv'=>'Kadiv'],'subjects'=>collect([$kadiv]),'subject'=>$kadiv,'month'=>Carbon\Carbon::parse('2026-11-01'),
    'fields'=>$editorFields,'items'=>$editorItems,'editable'=>true,'isSuperadmin'=>false,'divisionLabel'=>'Finance','draftCount'=>1,'activeCount'=>1,
    'canCreateIndicator'=>true,'templateStatuses'=>[$kadiv->id=>App\Support\KpiTemplateStatus::counts(1,1)]];
$write('director-template',view('user-templates.index',$editorData)->render());
$editorItems[602]->weight=50;
$write('director-template-ready',view('user-templates.index',$editorData)->render());
$catalogFields=$editorFields->take(2)->map(function($field) use($division) {
    return (clone $field)->forceFill(['order'=>0,'details_count'=>0,'targets_count'=>0,'daily_entries_count'=>0,'daily_attachments_count'=>0,
        'template_items_count'=>1,'locked'=>false,'used_in_template'=>true,'deletable'=>false,'can_manage'=>true])
        ->setRelation('ownerDivision',$division);
});
$catalogFields[602]->archived_at=now();
Illuminate\Support\Facades\Auth::setUser($kadiv);
request()->setRouteResolver(fn()=>Illuminate\Support\Facades\Route::getRoutes()->getByName('master.fields.index'));
$write('catalog-fields',view('master.fields.index',[
    'fields'=>$catalogFields,'categories'=>collect([$editorCategory]),'inputTypes'=>config('daily_report_fo.input_types'),
    'divisions'=>collect([$division]),'myDivision'=>$division,'isSuper'=>false,
    'filters'=>['q'=>'','category_id'=>null,'source'=>null,'status'=>null,'catalog'=>'all','data'=>null,'division'=>null,'sort'=>'default'],
])->render());
request()->setRouteResolver(fn()=>null);
