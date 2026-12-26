<?php
// Included after the other fixture files; all models remain unsaved and synthetic.
Carbon\Carbon::setTestNow('2026-11-15 10:00:00');
$boardProgress = new class extends App\Services\TaskProgressService {
    public function currentPercentage(App\Models\TaskAssignee $a): float { return (float) ($a->getAttribute('example_percentage') ?? 0); }
};
foreach (['fo'=>'fo', 'am'=>'manager', 'korwil'=>'korwil', 'staff'=>'staff'] as $key=>$rawRole) {
    $owner=$person(900, strtoupper($key).' Contoh', $rawRole);
    if ($key === 'korwil') $owner->setRelation('roles',new Illuminate\Database\Eloquent\Collection([new Spatie\Permission\Models\Role(['name'=>'manager','guard_name'=>'web']),new Spatie\Permission\Models\Role(['name'=>'korwil','guard_name'=>'web'])]));
    Illuminate\Support\Facades\Auth::setUser($owner);
    request()->setRouteResolver(fn()=>Illuminate\Support\Facades\Route::getRoutes()->getByName('tasks.my-tasks'));
    $makeBoardAssignment=function($id,$title,$mode,$start,$end,$rows=[],$input='self') use($owner,$division) {
        $task=(new App\Models\Task)->forceFill(['id'=>$id,'title'=>$title,'repeat_mode'=>$mode,'period_start'=>$start,'period_end'=>$end,
            'status'=>'active','has_weight'=>true,'input_by'=>$input,'tracking_mode'=>'numeric','unit_type'=>'number','unit'=>'dokumen','attachment_policy'=>'optional']);
        $task->setRelation('division',$division);
        $a=(new App\Models\TaskAssignee)->forceFill(['id'=>$id,'user_id'=>$owner->id,'individual_target'=>10,'example_percentage'=>$id===901?25:0]);
        $a->setRelation('task',$task)->setRelation('user',$owner);
        $entries=collect($rows)->map(function($row,$n) use($id,$a) {
            $entry=(new App\Models\TaskEntry)->forceFill(['id'=>$id*10+$n,'validation_status'=>'pending']+$row);
            // Array union above intentionally supplies the default; override explicit decisions below.
            if(isset($row['validation_status']))$entry->validation_status=$row['validation_status'];
            $entry->setRelation('taskAssignee',$a)->setRelation('attachments',collect())->setRelation('corrections',collect());
            return $entry;
        });
        return $a->setRelation('entries',$entries);
    };
    $items=collect([
        $makeBoardAssignment(901,'Rekap dokumen harian','daily_split','2026-11-12','2026-11-30',[
            ['entry_date'=>'2026-11-12','value_number'=>10,'validation_status'=>'approved'],
            ['entry_date'=>'2026-11-13','value_number'=>8,'validation_status'=>'rejected','rejected_reason'=>'Dokumen contoh belum lengkap'],
            ['entry_date'=>'2026-11-15'],
        ]),
        $makeBoardAssignment(902,'Evaluasi dokumen tanggal 20','once','2026-11-20','2026-11-20',[[]]),
        $makeBoardAssignment(903,'Pemeriksaan oleh atasan','once','2026-11-15','2026-11-15',[[]],'supervisor'),
        $makeBoardAssignment(904,'Pengumpulan dokumen bulanan','cumulative','2026-11-01','2026-11-30',[
            ['value_number'=>8,'submitted_at'=>now()],
        ]),
    ]);
    $todayExamples=collect([
        $items->last()->entries->first(),
        $makeBoardAssignment(905,'Laporan diterima hari ini','once','2026-11-15','2026-11-15',[
            ['value_number'=>10,'submitted_at'=>now(),'validation_status'=>'approved']
        ])->entries->first(),
        $makeBoardAssignment(906,'Laporan tidak diterima hari ini','once','2026-11-15','2026-11-15',[
            ['value_number'=>0,'submitted_at'=>now(),'validation_status'=>'rejected']
        ])->entries->first(),
    ]);
    $board=(new App\Support\MyTaskBoard)->build($items,collect(['2026-11-12','2026-11-13','2026-11-14','2026-11-15','2026-11-16']), '2026-11-15','2026-11',$boardProgress);
    $pagination=fn($rows,$perPage,$pageName)=>new Illuminate\Pagination\LengthAwarePaginator($rows,$rows->count(),$perPage,1,['path'=>'/tasks/my-tasks','pageName'=>$pageName]);
    $month=Carbon\Carbon::parse('2026-11-01');
    request()->setRouteResolver(fn()=>null);
    $boardHtml=view('tasks.my-tasks',[
        'todayEntries'=>$pagination($todayExamples,5,'today_page'),'todayCounts'=>['pending'=>1,'approved'=>1,'corrected'=>0,'rejected'=>1],'todayStatus'=>'all',
        'previousPending'=>collect([(object)['kpi_month'=>'2026-10','total'=>2]]),
        'activeAssignees'=>$board['active'],'upcomingAssignees'=>$board['upcoming'], 'history'=>$pagination($board['history'],8,'selesai_page'),
        'selfRecordAssignees'=>$pagination(collect(),5,'self_record_page'), 'startOfMonth'=>$month,
        'taskDivisionOptions'=>collect([$task->division])->filter(),
        'prevMonth'=>$month->copy()->subMonth(),'nextMonth'=>$month->copy()->addMonth(), 'month'=>11,'year'=>2026,
    ])->render();
    $write($key.'-task-board',$boardHtml);
    $write($key.'-shell',$boardHtml,true);
    $kpiRoute=Illuminate\Support\Facades\Route::getRoutes()->getByName('tasks.my-kpi');
    $kpiRoute->bind(request());
    request()->setRouteResolver(fn()=>$kpiRoute);
    $write($key.'-task-history', view('tasks.my-kpi', [
        'tab'=>'history', 'history'=>$pagination($board['history'],8,'history_page'),
        'historyDivisions'=>collect([$task->division])->filter(), 'selectedDivision'=>null,
        'month'=>$month->month, 'year'=>$month->year,
        'startOfMonth'=>$month, 'prevMonth'=>$month->copy()->subMonth(), 'nextMonth'=>$month->copy()->addMonth(),
    ])->render());
}
request()->setRouteResolver(fn()=>null);
Carbon\Carbon::setTestNow();
