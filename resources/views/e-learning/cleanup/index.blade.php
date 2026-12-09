<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>

    @php
        $filesCollection = collect($files);
        $eligibleFiles = $filesCollection->where('eligible', true);
        $protectedFiles = $filesCollection->where('eligible', false);
        $reclaimableKb = $eligibleFiles->sum('size') / 1024;
    @endphp

    <x-slot name="header">
        <div class="w-full max-w-6xl px-4 mx-auto sm:px-6">
            <p class="text-xs font-bold tracking-wider uppercase text-rose-700">Administrasi Sistem &bull; Superadmin</p>
            <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Pembersihan Lampiran E-Learning</h1>
            <p class="mt-1 text-sm text-slate-600">Tinjau berkas privat yang sudah tidak dipakai modul aktif maupun penugasan berjalan sebelum dihapus permanen.</p>
        </div>
    </x-slot>

    <main
        class="max-w-6xl px-4 py-6 mx-auto space-y-5 sm:px-6"
        x-data="{
            selectAllEligible(checked) {
                document.querySelectorAll('input.el-cleanup-checkbox').forEach((cb) => {
                    cb.checked = checked;
                });
            }
        }"
    >
        @include('e-learning.components.ui-shell')

        @if (session('success'))
            <div role="status" class="p-4 text-sm font-medium border rounded-xl border-emerald-200 bg-emerald-50 text-[#0B6B2E]">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif

        {{-- Storage Cleanup Summary Cards --}}
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <article class="p-4 el-card">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Total Berkas Privat</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 tabular-nums">{{ $filesCollection->count() }}</p>
            </article>
            <article class="p-4 el-card border-l-4 border-l-rose-600">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Siap Dihapus (Eligible)</p>
                <p class="mt-1 text-2xl font-bold text-rose-700 tabular-nums">{{ $eligibleFiles->count() }}</p>
            </article>
            <article class="p-4 el-card border-l-4 border-l-amber-500">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Dilindungi Sistem</p>
                <p class="mt-1 text-2xl font-bold text-amber-700 tabular-nums">{{ $protectedFiles->count() }}</p>
            </article>
            <article class="p-4 el-card border-l-4 border-l-[#0B6B2E]">
                <p class="text-xs font-semibold tracking-wide uppercase text-slate-500">Potensi Hemat Ruang</p>
                <p class="mt-1 text-2xl font-bold text-[#0B6B2E] tabular-nums">
                    {{ $reclaimableKb >= 1024 ? number_format($reclaimableKb / 1024, 2).' MB' : number_format($reclaimableKb, 1).' KB' }}
                </p>
            </article>
        </section>

        <div class="p-4 text-sm leading-6 border rounded-xl border-amber-200 bg-amber-50/80 text-amber-950">
            Hanya file fisik yang <strong>eligible</strong> yang dapat dihapus. File yang dipakai modul aktif atau assignment berstatus selain <strong>passed</strong> akan dilindungi dan ditolak server. Riwayat dan record database tetap aman.
        </div>

        <form method="POST" action="{{ route('superadmin.e-learning-lampiran.purge') }}"
            data-el-confirm="Hapus file eligible yang dipilih secara permanen dari private storage? Record dan riwayat database tidak akan dihapus."
            data-el-confirm-title="Konfirmasi Pembersihan Storage"
            data-el-confirm-btn="Ya, Hapus Permanen"
            data-el-confirm-variant="danger"
            class="space-y-4">
            @csrf

            @if ($eligibleFiles->isNotEmpty())
                <div class="flex flex-col justify-between gap-3 p-4 el-card sm:flex-row sm:items-center">
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-800 cursor-pointer">
                            <input type="checkbox" @change="selectAllEligible($event.target.checked)" class="w-4 h-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                            Pilih semua eligible (<span class="tabular-nums">{{ $eligibleFiles->count() }}</span>)
                        </label>
                        <span class="text-xs text-slate-500 tabular-nums">{{ count($files) }} file total dipindai</span>
                    </div>
                    <button type="submit" class="el-btn el-btn-danger">Hapus File Terpilih</button>
                </div>
            @endif

            @forelse ($files as $file)
                <article class="flex flex-col gap-4 p-4 el-card sm:flex-row sm:items-start sm:p-5 {{ $file['eligible'] ? 'border-l-4 border-l-[#0B6B2E]' : 'border-l-4 border-l-amber-400 bg-slate-50/40' }}">
                    <div class="pt-1 shrink-0">
                        @if ($file['eligible'])
                            <input type="checkbox" name="paths[]" value="{{ $file['path'] }}" aria-label="Pilih {{ $file['path'] }}" class="w-5 h-5 rounded el-cleanup-checkbox border-slate-300 text-rose-600 focus:ring-rose-500">
                        @else
                            <span class="inline-flex items-center justify-center w-5 h-5 text-xs font-bold rounded-full bg-amber-100 text-amber-800" title="File terlindungi">!</span>
                        @endif
                    </div>

                    <div class="flex-1 min-w-0 space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 text-xs font-bold border rounded-lg {{ $file['eligible'] ? 'border-emerald-200 bg-emerald-50 text-[#0B6B2E]' : 'border-amber-200 bg-amber-50 text-amber-800' }}">
                                {{ $file['eligible'] ? 'Eligible dihapus' : 'Dilindungi' }}
                            </span>
                            <span class="px-2 py-0.5 text-xs font-medium border rounded-md border-slate-200 bg-white text-slate-600">{{ $file['source'] }}</span>
                        </div>

                        <p class="font-mono text-xs break-all text-slate-800">{{ $file['path'] }}</p>

                        @if ($file['module_titles'])
                            <p class="text-xs text-slate-600">Modul: {{ implode(', ', $file['module_titles']) }}</p>
                        @endif
                        @if ($file['answer_count'])
                            <p class="text-xs text-slate-600 tabular-nums">Direferensikan {{ $file['answer_count'] }} jawaban peserta</p>
                        @endif
                        @if ($file['reasons'])
                            <ul class="text-xs list-disc list-inside text-amber-800">
                                @foreach ($file['reasons'] as $reason)
                                    <li>{{ $reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <dl class="grid grid-cols-2 gap-3 text-xs tabular-nums sm:min-w-48 sm:grid-cols-1">
                        <div>
                            <dt class="text-slate-500">Ukuran</dt>
                            <dd class="font-semibold text-slate-800">{{ number_format($file['size'] / 1024, 1) }} KB</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">Terakhir diubah</dt>
                            <dd class="font-semibold text-slate-800">{{ \Carbon\Carbon::createFromTimestamp($file['modified_at'])->format('d/m/Y H:i') }}</dd>
                        </div>
                    </dl>
                </article>
            @empty
                <section class="p-10 text-center el-card">
                    <h2 class="text-base font-bold text-slate-900">Storage E-Learning kosong</h2>
                    <p class="mt-1 text-sm text-slate-600">Tidak ada lampiran pada direktori privat modul atau jawaban peserta.</p>
                </section>
            @endforelse

            @if ($eligibleFiles->isNotEmpty())
                <div class="flex justify-end">
                    <button type="submit" class="el-btn el-btn-danger">Hapus File Terpilih</button>
                </div>
            @endif
        </form>
    </main>
</x-app-layout>
