<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>
    <x-slot name="header">
        <div class="mx-auto w-full max-w-4xl px-4 sm:px-6">
            <p class="text-sm font-semibold text-teal-700">Validasi Internal</p>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Verifikasi Sertifikat</h1>
            <p class="mt-1 text-sm text-slate-600">Masukkan kode pada sertifikat untuk memeriksa keabsahan data kelulusan.</p>
        </div>
    </x-slot>
    <main class="mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6">
        <div class="flex items-center gap-3 rounded-xl border border-emerald-100 bg-white p-4 shadow-sm">
            @if (is_file(public_path('assets/logo-kspps.png')))
                <img src="{{ asset('assets/logo-kspps.png') }}" alt="KSPP Syariah Intira" class="h-10 w-auto">
            @endif
            <div><p class="font-bold text-emerald-900">KSPP Syariah Intira</p><p class="text-xs tracking-wide text-slate-500">INOVASI PASTI NUSANTARA</p></div>
        </div>
        <form method="GET" action="{{ route('e-learning-karyawan.certificates.verify') }}" class="el-card flex flex-col gap-3 p-5 sm:flex-row">
            <label class="sr-only" for="certificate_code">Kode sertifikat</label>
            <input id="certificate_code" name="certificate_code" value="{{ $code }}" required maxlength="64" placeholder="CERT-INTIRA-YYYY-XXXXXX" class="el-input min-h-[46px] flex-1 font-mono uppercase">
            <button class="el-btn el-btn-primary min-h-[46px]" type="submit">Verifikasi</button>
        </form>
        @if ($searched && ! $assignment)
            <div role="status" class="rounded-xl border border-rose-200 bg-rose-50 p-5 text-sm font-semibold text-rose-800">Sertifikat tidak ditemukan atau kode tidak valid.</div>
        @elseif ($details)
            <section class="el-card space-y-4 p-5 sm:p-6">
                <div class="flex items-center gap-3"><span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 text-lg font-bold text-emerald-700">✓</span><div><h2 class="font-bold text-emerald-800">Sertifikat resmi dan valid</h2><p class="font-mono text-xs text-slate-500">{{ $details['certificateCode'] }}</p></div></div>
                <dl class="grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                    <div><dt class="text-xs text-slate-500">Peserta</dt><dd class="font-semibold text-slate-900">{{ $details['participantName'] }} · {{ $details['participantRole'] }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Materi / Event</dt><dd class="font-semibold text-slate-900">{{ $details['title'] }} @if ($details['eventTitle'] && $details['eventTitle'] !== $details['title'])<span class="block text-sm font-normal text-slate-600">{{ $details['eventTitle'] }}</span>@endif</dd></div>
                    <div><dt class="text-xs text-slate-500">Nilai akhir</dt><dd class="font-semibold text-slate-900">{{ $details['finalScore'] !== null ? number_format($details['finalScore'], 1).'%' : '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Tanggal kelulusan</dt><dd class="font-semibold text-slate-900">{{ $details['completedAt']?->format('d/m/Y') ?? '—' }}</dd></div>
                </dl>
                @if (!empty($details['divisionBreakdown']))
                    <div class="border-t border-slate-100 pt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Rincian Nilai per Divisi</h3>
                        <div class="mt-2.5 grid grid-cols-1 gap-2.5 sm:grid-cols-2 md:grid-cols-3">
                            @foreach ($details['divisionBreakdown'] as $divItem)
                                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3">
                                    <p class="text-xs font-semibold text-slate-800">{{ $divItem['divisionName'] }}</p>
                                    <div class="mt-1 flex items-baseline justify-between gap-2 tabular-nums">
                                        <span class="text-xs text-slate-500">{{ $divItem['passedCount'] }}/{{ $divItem['modulesCount'] }} Modul</span>
                                        <span class="text-sm font-bold text-[#0B6B2E]">{{ $divItem['scoreDisplay'] }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <a class="el-btn el-btn-secondary" href="{{ route('e-learning-karyawan.certificates.download', $assignment) }}">Unduh Salinan Sertifikat PDF</a>
            </section>
        @endif
    </main>
</x-app-layout>
