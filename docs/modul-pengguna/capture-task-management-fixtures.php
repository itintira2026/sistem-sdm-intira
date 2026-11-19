<?php
// Additional review scenes. All identities, reports and corrections are unsaved synthetic models.
Carbon\Carbon::setTestNow('2026-11-19 10:00:00');
$admin=$person(9900,'Superadmin Contoh','superadmin');
Illuminate\Support\Facades\Auth::setUser($admin);
$detailTask=(new App\Models\Task)->forceFill(['id'=>9001,'title'=>'Pendapatan Harian Contoh','tracking_mode'=>'numeric','numeric_scoring'=>'proportional','unit_type'=>'currency','has_weight'=>true,'repeat_mode'=>'daily_split','input_by'=>'self','attachment_policy'=>'optional','status'=>'active','period_start'=>'2026-11-14','period_end'=>'2026-11-30','assignees_count'=>1,'unweighted_count'=>0,'created_by'=>$kadiv->id]);
$detailTask->setRelation('creator',$kadiv)->setRelation('division',$division)->setRelation('referenceTask',null);
$recipient=(new App\Models\TaskAssignee)->forceFill(['id'=>9001,'task_id'=>9001,'user_id'=>$fo->id,'individual_target'=>1000000,'weight_percent'=>10]);
$recipient->setRelation('task',$detailTask)->setRelation('user',$fo);
$detailEntries=collect([
    [14,'pending',null],[15,'rejected',500000],[16,'approved',800000],[17,'pending',800000],[18,'pending',null],[19,'pending',null],[20,'pending',null],
])->map(function($row) use($recipient){
    [$day,$status,$value]=$row;
    return (new App\Models\TaskEntry)->forceFill(['id'=>9000+$day,'entry_date'=>'2026-11-'.$day,'validation_status'=>$status,'value_number'=>$value,'rejected_reason'=>$status==='rejected'?'Bukti belum sesuai':null])
        ->setRelation('taskAssignee',$recipient)->setRelation('attachments',collect())->setRelation('corrections',collect());
});
$recipient->setRelation('entries',$detailEntries);
$paginator=fn($rows,$size,$pageName)=>new Illuminate\Pagination\LengthAwarePaginator($rows,$rows->count(),$size,1,['path'=>'/tugas-diberikan','pageName'=>$pageName]);
$write('task-detail-review',view('tasks.show',['task'=>$detailTask,'assigneesData'=>collect([['assignee'=>$recipient,'percentage'=>13.333333]]),'assignees'=>$paginator(collect([$recipient]),15,'page'),'canManage'=>true])->render());
$creator=clone $kadiv;$creator->month_tasks_count=1;
$emptyCreator=$person(9901,'Kadiv Tanpa Tugas Contoh','kadiv');$emptyCreator->month_tasks_count=0;
$month=Carbon\Carbon::parse('2026-11-01');
$write('assigned-review',view('tasks.assigned',['team'=>$paginator(collect([$fo]),15,'people_page'),'weightTotals'=>collect([$fo->id=>(object)['total'=>10,'expected'=>10,'jumlah'=>1,'belum_diatur'=>0,'status'=>'complete']]),'tasks'=>$paginator(collect(),15,'tasks_page'),'creators'=>$paginator(collect([$creator,$emptyCreator]),25,'creators_page'),'startOfMonth'=>$month,'prevMonth'=>$month->copy()->subMonth(),'nextMonth'=>$month->copy()->addMonth()])->render());
$write('creator-task-list',view('tasks.partials.creator-tasks',['tasks'=>$paginator(collect([$detailTask]),15,'page'),'creator'=>$creator])->render());
$metric=(new App\Models\ReportField)->forceFill(['id'=>1,'code'=>'mb_omset','name'=>'Omset']);
$validationReports=collect(['pending','checked','approved','rejected'])->map(function($status,$i) use($fo,$branch,$metric){
    $detail=(new App\Models\DailyReportFODetail)->forceFill(['field_id'=>1,'value_number'=>800000])->setRelation('field',$metric);
    return (new App\Models\DailyReportFo)->forceFill(['id'=>9500+$i,'user_id'=>$fo->id,'branch_id'=>$branch->id,'tanggal'=>'2026-11-19','shift'=>'pagi','slot'=>$i+1,'slot_time'=>'10:00:00','uploaded_at'=>'2026-11-19 10:05:00','validation_status'=>$status])->setRelation('user',$fo)->setRelation('branch',$branch)->setRelation('details',collect([$detail]));
});
$write('validation-review',view('daily-reports-fo.validation.index',['accessibleBranches'=>collect([$branch]),'selectedBranch'=>null,'isAllBranches'=>true,'branchIdParam'=>'all','tanggal'=>'2026-11-19','reports'=>$paginator($validationReports,25,'page'),'groupedUserIds'=>collect([$fo->id]),'stats'=>['total'=>4,'pending'=>1,'checked'=>1,'approved'=>1,'rejected'=>1,'total_omset'=>800000,'total_revenue'=>0,'total_akad'=>0,'total_nasabah_baru'=>0,'total_nasabah_lama'=>0],'metrikFields'=>collect([$metric]),'metrikTotals'=>collect(['mb_omset'=>800000]),'canCheck'=>true,'canApprove'=>true,'isSuperadmin'=>true])->render());
Carbon\Carbon::setTestNow();
