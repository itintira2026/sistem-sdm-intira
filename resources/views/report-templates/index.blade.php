<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
    <x-slot name="header"><div class="kpi-page-heading"><span class="kpi-heading-icon"><x-kpi.icon name="chart" /></span><div class="min-w-0 flex-1"><h2 class="text-xl font-semibold text-gray-900">Indikator KPI Hasil per Role</h2><p class="mt-1 text-sm text-gray-500">Pilih indikator, bagikan bobot asli, lalu aktifkan untuk periode penilaian.</p></div></div></x-slot>
    @php
        $ctxSubject="role:{$role}"; $ctxDivision=$divisionKey;
        $compositionSetting=app(\App\Services\KpiCompositionService::class)->settings($ctxSubject,$month)->get($ctxDivision);
        $resultBudget=$compositionSetting ? 100-$compositionSetting->task_percent : 100;
        $ctx=['role'=>$role,'month'=>$month->format('Y-m'),'division'=>$divisionKey];
        $divisionLabel=$divisions[$divisionKey]; $contextLabel=$roles[$role];
        $mode='role'; $personMode=false; $routePrefix='report-templates';
        $sel='w-full px-3 py-2 text-sm border border-gray-300 rounded-lg disabled:bg-gray-50 disabled:text-gray-500';
        $stepLinks=[1=>route('kpi-compositions.index',$ctx),2=>route('report-templates.index',$ctx),3=>route('report-targets.index',$ctx)];
    @endphp
    <div class="max-w-7xl mx-auto p-4 sm:p-6 space-y-5">@include('kpi-settings.template-editor')</div>
</x-app-layout>
