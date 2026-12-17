<?php
// Included by capture-fixtures.php after Laravel is isolated on SQLite :memory:.
$am=$person(401,'AM Contoh','manager');
$korwil=$person(501,'Korwil Contoh','korwil');
$korwil->setRelation('roles',new Illuminate\Database\Eloquent\Collection(array_map(fn($r)=>new Spatie\Permission\Models\Role(['name'=>$r,'guard_name'=>'web']),['manager','korwil'])));
$director=$person(601,'Direktur Contoh','direktur_utama');
$makeEntries=function($worker,$input) use($task,$branch) {
    $rows=[];
    foreach([1,2] as $id){
        $t=clone $task; $t->id=10+$id; $t->input_by=$input;
        $t->title=$input==='supervisor'?'Pemeriksaan Operasional Harian Contoh':'Rekap Kunjungan Contoh';
        $t->tracking_mode=$input==='supervisor'?'checklist':'numeric';
        $t->repeat_mode=$input==='supervisor'?'daily_split':'once';
        $u=clone $worker; $u->id=$worker->id+$id; $u->name=$worker->name.' '.$id;
        $a=(new App\Models\TaskAssignee)->forceFill(['id'=>$id,'task_id'=>$t->id,'user_id'=>$u->id,'individual_target'=>$input==='supervisor'?null:10]);
        $a->setRelation('user',$u)->setRelation('task',$t);
        $e=(new App\Models\TaskEntry)->forceFill(['id'=>$id,'task_assignee_id'=>$id,'entry_date'=>'2026-11-15','value_number'=>$input==='supervisor'?null:($id===1?10:8),'validation_status'=>'pending','comparison'=>null]);
        $e->setRelation('taskAssignee',$a)->setRelation('attachments',collect())->setRelation('corrections',collect());
        $rows[]=$e;
    }
    return collect($rows);
};
foreach(['am'=>[$am,$fo],'korwil'=>[$korwil,$am],'director'=>[$director,$kadiv]] as $prefix=>[$actor,$worker]){
    Illuminate\Support\Facades\Auth::setUser($actor);
    $queueItems=$makeEntries($worker,'self');
    $queuePaginator=new Illuminate\Pagination\LengthAwarePaginator($queueItems,$queueItems->count(),15,1,['path'=>'/task-approve-queue']);
    $write($prefix.'-approval',view('task-entries.approve-queue',['entries'=>$queuePaginator,'queueCounts'=>['pending'=>1,'checked'=>0],'divisions'=>collect([$task->division])->filter(),'branches'=>collect([$branch])])->render());
    if($prefix==='director')continue;
    $supEntries=$makeEntries($worker,'supervisor');
    $supGroups=$supEntries->map(fn($e)=>['label'=>$e->taskAssignee->user->name,'subtitle'=>$branch->name,'entries'=>collect([$e])])->values();
    $write($prefix.'-supervisor',view('task-entries.supervisor',['entries'=>$supEntries,'groups'=>$supGroups,'branches'=>collect([$branch]),'divisions'=>collect([$task->division])->filter(),'groupBy'=>'person'])->render());
    $report=(object)['id'=>1,'user'=>$fo,'branch'=>$branch,'shift_label'=>'Shift Pagi','slot'=>1,'slot_time'=>'12:00','uploaded_at'=>Carbon\Carbon::parse('2026-11-15 12:05'),
        'fo_window_start'=>Carbon\Carbon::parse('2026-11-15 12:00'),'fo_window_end'=>Carbon\Carbon::parse('2026-11-15 13:00'),
        'manager_window_start'=>Carbon\Carbon::parse('2026-11-15 13:00'),'manager_window_end'=>Carbon\Carbon::parse('2026-11-15 14:00'),'validation_status'=>'pending','validation'=>null];
    $metric=(new App\Models\ReportField)->forceFill(['id'=>81,'code'=>'pendapatan','name'=>'Pendapatan Contoh','input_type'=>'number']);
    $write($prefix.'-validation',view('daily-reports-fo.validation.show',['report'=>$report,'managerWindowStatus'=>'open','canCheck'=>$prefix==='am','canApprove'=>$prefix==='korwil','isSuperadmin'=>false,
        'metrikFields'=>collect([$metric]),'metrikDetails'=>collect(['pendapatan'=>(object)['value_number'=>1000000]]),'detailsByCategory'=>collect(),'validationActions'=>collect([(object)['id'=>1,'name'=>'Sesuai bukti']])])->render());
    $dailyNumber=(new App\Models\ReportField)->forceFill(['id'=>71,'code'=>'aktivitas','name'=>'Aktivitas Harian Contoh','input_type'=>'number','input_source'=>'form','is_required'=>true]);
    $dailyFile=(new App\Models\ReportField)->forceFill(['id'=>72,'code'=>'bukti','name'=>'Bukti Laporan Pribadi','input_type'=>'file','input_source'=>'form','is_required'=>true]);
    $dailyItems=collect([$dailyNumber,$dailyFile])->map(function($f){$f->setRelation('category',(new App\Models\ReportCategory)->forceFill(['name'=>'Laporan Pribadi']));return (new App\Models\ReportTemplateItem)->setRelation('field',$f);});
    $write($prefix.'-daily',view('role-daily.form',['today'=>Carbon\Carbon::parse('2026-11-15'),'tz'=>'Asia/Jakarta','secondsLeft'=>3600,'report'=>null,'entries'=>collect(),'items'=>$dailyItems,
        'attendance'=>['done'=>10,'total'=>12,'ratio'=>10/12],'fileKind'=>fn($f)=>'any'])->render());
}
Illuminate\Support\Facades\Auth::setUser($director);
$write('director-composition',view('kpi-compositions.index',['role'=>'kadiv','roles'=>['kadiv'=>'Kadiv'],'person'=>$kadiv,'people'=>collect([$kadiv]),'division'=>'finance','month'=>$month,'setting'=>new App\Models\KpiComposition(['task_percent'=>40])])->render());
$write('director-task',view('tasks.create',['divisions'=>collect([$division]),'branches'=>collect([$branch]),'previousTasks'=>collect(),'eligibleAssignees'=>collect([$kadiv,$korwil])])->render());
Illuminate\Support\Facades\DB::table('kpi_compositions')->insert(['subject_key'=>'user:201','period_month'=>'2026-11-01','division'=>'finance','task_percent'=>40]);
$write('director-results',view('user-templates.index',['kind'=>'kadiv','kinds'=>['kadiv'=>'Kadiv'],'subjects'=>collect([$kadiv]),'subject'=>$kadiv,'month'=>$month,'divisionKey'=>'finance','divisionLabel'=>'Finance',
    'fields'=>(new Illuminate\Database\Eloquent\Collection([$field,$base]))->keyBy('id'),'items'=>collect([7=>$item]),'editable'=>true,'isSuperadmin'=>false,'draftCount'=>1,'activeCount'=>0])->render());
