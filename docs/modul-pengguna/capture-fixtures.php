<?php
// Render real application views with isolated, synthetic data. Never reads the live database.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge();
Illuminate\Support\Facades\Schema::create('kpi_compositions', function ($t) { $t->id(); $t->string('subject_key'); $t->date('period_month'); $t->string('division'); $t->float('task_percent'); });
Illuminate\Support\Facades\DB::table('kpi_compositions')->insert(['subject_key' => 'role:fo', 'period_month' => '2026-11-01', 'division' => 'finance', 'task_percent' => 40]);
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$division = (new App\Models\Division)->forceFill(['id' => 1, 'name' => 'Finance', 'code' => 'finance']);
$branch = (new App\Models\Branch)->forceFill(['id' => 1, 'name' => 'Cabang Contoh', 'timezone' => 'WIB']);
$person = function ($id, $name, $role) use ($division, $branch) {
    $u = (new App\Models\User)->forceFill(['id' => $id, 'name' => $name, 'username' => 'contoh'.$id, 'email' => 'contoh'.$id.'@example.test', 'division_id' => 1, 'is_active' => true]);
    $u->setRelation('roles', new Illuminate\Database\Eloquent\Collection([new Spatie\Permission\Models\Role(['name' => $role, 'guard_name' => 'web'])]));
    $u->setRelation('division', $division)->setRelation('branches', collect([$branch]));
    return $u;
};
$fo = $person(101, 'FO Contoh', 'fo');
$kadiv = $person(201, 'Kadiv Finance Contoh', 'kadiv');
$out = storage_path('framework/testing/module-fixtures');
Illuminate\Support\Facades\File::ensureDirectoryExists($out);
$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
$write = function ($name, $html, $showShell = false) use ($out, $manifest) {
    $html = preg_replace('~<script[^>]+src="https?://[^\"]+"[^>]*></script>~', '', $html);
    $html = preg_replace('~<link[^>]+href="https?://[^\"]+"[^>]*>~', '', $html);
    $html = preg_replace('~https?://[^/\"\s]+/(build/|assets/)~', '/$1', $html);
    $html = preg_replace('~https?://[^/\"\s]+(?=/tugas-diberikan/pembuat/)~', '', $html);
    $assets = '<link rel="stylesheet" href="/build/'.$manifest['resources/css/app.css']['file'].'"><script type="module" src="/build/'.$manifest['resources/js/app.js']['file'].'"></script>';
    // Capture only the content panel; the source controls and text are unchanged.
    $html = str_replace('</head>', $assets.'<style>.app-sidebar{display:none!important}main{margin:0!important;width:100%!important;height:auto!important;overflow:visible!important}body{overflow:auto!important}.module-cue{display:inline-block;background:#0f766e;color:white;font:700 16px sans-serif;border-radius:50%;width:25px;height:25px;text-align:center;line-height:25px;margin-right:7px}</style></head>', $html);
    if ($showShell) $html = preg_replace('~<style>\.app-sidebar.*?</style>~s', '', $html);
    file_put_contents($out.'/'.$name.'.html', $html);
};
Illuminate\Support\Facades\Auth::setUser($kadiv);
$write('composition', view('kpi-compositions.index', ['role' => 'fo', 'roles' => ['fo'=>'FO','manager'=>'AM','korwil'=>'Korwil','staff'=>'Staff'], 'person'=>null, 'people'=>collect(), 'division'=>'finance', 'month'=>Carbon\Carbon::parse('2026-11-01'), 'setting'=>new App\Models\KpiComposition(['task_percent'=>40])])->render());
$write('create-task', view('tasks.create', ['divisions'=>collect([$division]), 'branches'=>collect([$branch]), 'previousTasks'=>collect(), 'eligibleAssignees'=>collect([$fo, $person(102, 'FO Contoh Kedua', 'fo')])])->render());
$field = (new App\Models\ReportField)->forceFill(['id'=>7,'name'=>'Pengeluaran Operasional','code'=>'pengeluaran','input_type'=>'number','formula'=>'ratio','direction'=>'lower_better','collect_mode'=>'sum','level'=>'user','input_source'=>'upload']);
$field->setRelation('category', (new App\Models\ReportCategory)->forceFill(['id'=>1,'name'=>'Keuangan']));
$base = clone $field; $base->id=8; $base->name='Pendapatan'; $base->code='pendapatan';
$item = new App\Models\ReportTemplateItem(['field_id'=>7,'is_kpi'=>true,'weight'=>24,'formula'=>'threshold','direction'=>'lower_better','collect_mode'=>'sum','level'=>'user','limit_value'=>10,'limit_mode'=>'percent_of','limit_base_field_id'=>8,'rollup'=>'self']);
$write('result-settings', view('report-templates.index', ['role'=>'fo','roles'=>['fo'=>'FO','manager'=>'AM','korwil'=>'Korwil'],'month'=>Carbon\Carbon::parse('2026-11-01'),'divisionKey'=>'finance','divisions'=>['finance'=>'Finance'],'fields'=>(new Illuminate\Database\Eloquent\Collection([$field,$base]))->keyBy('id'),'items'=>collect([7=>$item]),'editable'=>true,'isSuperadmin'=>false,'draftCount'=>1,'activeCount'=>0])->render());
Illuminate\Support\Facades\Auth::setUser($fo);
$task = (new App\Models\Task)->forceFill(['id'=>1,'title'=>'Kunjungan Nasabah Contoh','tracking_mode'=>'numeric','input_by'=>'self','unit'=>'kunjungan','unit_type'=>'number','attachment_policy'=>'optional','repeat_mode'=>'cumulative','period_start'=>'2026-11-01','period_end'=>'2026-11-30']);
$assignee = (new App\Models\TaskAssignee)->forceFill(['id'=>1,'user_id'=>101,'individual_target'=>10]);
$assignee->setRelation('user',$fo)->setRelation('task',$task)->setRelation('entries',collect());
$entry = (new App\Models\TaskEntry)->forceFill(['id'=>1,'entry_date'=>'2026-11-15','value_number'=>8]);
$entry->setRelation('taskAssignee',$assignee)->setRelation('attachments',collect())->setRelation('corrections',collect());
$write('fill-task', '<!doctype html><html><head><meta charset="utf-8"></head><body class="kpi-ui"><div class="kpi-standalone" style="max-width:800px;margin:32px auto;padding:30px;border:1px solid #ddd;border-radius:12px"><h1 style="font-size:24px;font-weight:bold;margin-bottom:20px">Isi Tugas: Kunjungan Nasabah Contoh</h1>'.view('components.entry-fill-form',['entry'=>$entry])->render().'</div></body></html>');
$month=Carbon\Carbon::parse('2026-11-01');
$entry->validation_status='approved'; $entry->value_number=8;
$assignee->setRelation('entries',collect([$entry]));
$personalSummary = require __DIR__.'/personal-summary-fixture.php';
$write('my-kpi', view('tasks.my-kpi', $personalSummary + ['showTaskWeights'=>true,'month'=>$month->month,'year'=>$month->year,'startOfMonth'=>$month,'prevMonth'=>$month->copy()->subMonth(),'nextMonth'=>$month->copy()->addMonth(),'monthlyKpi'=>null,'breakdown'=>collect([['task'=>$task,'assignee'=>$assignee,'weight'=>24,'percentage'=>80,'contribution'=>19.2]]),'composition'=>['total'=>.86,'task'=>.8,'result'=>.9,'task_weight'=>.4,'result_weight'=>.6]])->render());
$write('fo-report', view('daily-reports-fo.index', ['branch'=>$branch,'branchTime'=>Carbon\Carbon::parse('2026-11-15 09:00'),'needShiftSelection'=>true])->render());
$cards=[];
foreach(App\Support\GuideModuleRoles::LABELS as $key=>$label) {
    $available=in_array($key,App\Support\GuidePdfDocument::ROLES,true);
    $module=(new App\Models\GuideModule)->forceFill(['role'=>$key,'version'=>$available?'1.3':null,'file_size'=>400000,'published_at'=>now()]);
    $module->setRelation('uploader',null);
    $cards[]=['role'=>$key,'label'=>$label,'available'=>$available,'module'=>$module];
}
$write('guide-library', view('panduan-sistem.index', (new App\Support\SystemGuide)->forRoles(['fo'])+['modules'=>[$cards[0]]])->render());
Illuminate\Support\Facades\Auth::setUser($person(301,'Admin Contoh','superadmin'));
$write('admin-library', view('guide-modules.index',['modules'=>$cards,'installed'=>true])->render());
require __DIR__.'/capture-role-fixtures.php';
require __DIR__.'/capture-staff-admin-fixtures.php';
require __DIR__.'/capture-task-board-fixtures.php';
require __DIR__.'/capture-result-editor-fixtures.php';
require __DIR__.'/capture-task-management-fixtures.php';
echo 'Synthetic view fixtures: '.$out.PHP_EOL;
