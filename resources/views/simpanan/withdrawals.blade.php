<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Approval Penarikan Simpanan
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Setujui atau tolak pengajuan penarikan karyawan. Saat disetujui, sistem memotong Sukarela dulu lalu Wajib (Simpanan Pokok tetap ditahan).
                </p>
            </div>
            <a href="{{ route('simpanan.index') }}"
                class="px-3.5 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                &larr; Kembali ke Saldo Karyawan
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 text-sm text-green-800 bg-green-100 border border-green-200 rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 text-sm text-red-800 bg-red-100 border border-red-200 rounded-lg">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Tabs Status --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    @php
                        $tabs = [
                            'pending' => ['label' => 'Pending', 'count' => $counts['pending']],
                            'approved' => ['label' => 'Disetujui', 'count' => $counts['approved']],
                            'rejected' => ['label' => 'Ditolak', 'count' => $counts['rejected']],
                            'all' => ['label' => 'Semua', 'count' => $counts['all']],
                        ];
                    @endphp
                    @foreach ($tabs as $key => $tab)
                        <a href="{{ route('simpanan.withdrawals.index', ['status' => $key]) }}"
                            class="px-3.5 py-2 text-sm font-medium rounded-lg {{ $status === $key ? 'bg-teal-600 text-white' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-50' }}">
                            {{ $tab['label'] }}
                            <span class="ml-1 px-1.5 py-0.5 text-xs rounded-full {{ $status === $key ? 'bg-teal-700 text-white' : 'bg-gray-100 text-gray-600' }}">
                                {{ $tab['count'] }}
                            </span>
                        </a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('simpanan.withdrawals.index') }}" class="flex gap-2">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode / nama..."
                        class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg">
                    <button type="submit" class="px-3.5 py-1.5 text-sm font-medium text-white bg-gray-800 rounded-lg">Cari</button>
                </form>
            </div>

            {{-- Tabel Pengajuan --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Kode & Tanggal</th>
                                <th class="px-4 py-3 text-left">Karyawan</th>
                                <th class="px-4 py-3 text-left">No. Rekening Tujuan</th>
                                <th class="px-4 py-3 text-right">Jumlah Diajukan</th>
                                <th class="px-4 py-3 text-left">Alasan</th>
                                <th class="px-4 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($withdrawals as $wd)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-mono text-xs font-semibold text-gray-900">{{ $wd->kode_pengajuan }}</div>
                                        <div class="text-xs text-gray-500">{{ $wd->created_at->format('d/m/Y H:i') }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <a href="{{ route('simpanan.show', $wd->account) }}" class="font-medium text-teal-700 hover:underline">
                                            {{ $wd->account->nama }}
                                        </a>
                                        <div class="text-xs text-gray-500">
                                            {{ $wd->account->kode_karyawan }} &middot; Bisa ditarik: Rp {{ number_format($wd->account->saldo_bisa_ditarik_kotor, 0, ',', '.') }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-gray-700 whitespace-nowrap">{{ $wd->no_rekening_tujuan ?: '-' }}</td>
                                    <td class="px-4 py-3 text-right font-bold text-gray-900 whitespace-nowrap">
                                        Rp {{ number_format($wd->jumlah_diajukan, 0, ',', '.') }}
                                        @if ($wd->status === 'approved')
                                            <div class="text-[11px] font-normal text-gray-500">
                                                Sukarela: {{ number_format($wd->potong_sukarela, 0, ',', '.') }} | Wajib: {{ number_format($wd->potong_wajib, 0, ',', '.') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600 max-w-xs">{{ $wd->alasan ?: '-' }}</td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($wd->status === 'pending')
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-amber-800 bg-amber-100 rounded-full">Pending</span>
                                        @elseif ($wd->status === 'approved')
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-green-800 bg-green-100 rounded-full">Disetujui</span>
                                        @elseif ($wd->status === 'rejected')
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-red-800 bg-red-100 rounded-full">Ditolak</span>
                                        @else
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-full">Dibatalkan</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($wd->status === 'pending')
                                            <div class="inline-flex gap-1.5">
                                                <a href="{{ route('simpanan.withdrawals.pdf', $wd) }}" target="_blank"
                                                    class="px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-100 rounded-lg hover:bg-indigo-200">
                                                    PDF
                                                </a>
                                                <button type="button"
                                                    onclick="openApproveModal('{{ route('simpanan.withdrawals.approve', $wd) }}', '{{ $wd->kode_pengajuan }}', '{{ addslashes($wd->account->nama) }}', 'Rp {{ number_format($wd->jumlah_diajukan, 0, ',', '.') }}')"
                                                    class="px-2.5 py-1 text-xs font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">
                                                    Approve
                                                </button>
                                                <button type="button"
                                                    onclick="openRejectModal('{{ route('simpanan.withdrawals.reject', $wd) }}', '{{ $wd->kode_pengajuan }}', '{{ addslashes($wd->account->nama) }}')"
                                                    class="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 rounded-lg hover:bg-rose-700">
                                                    Tolak
                                                </button>
                                            </div>
                                        @else
                                            <div class="text-xs text-gray-500">
                                                {{ $wd->approver?->name ?? '-' }}
                                                <div>
                                                    <a href="{{ route('simpanan.withdrawals.pdf', $wd) }}" target="_blank" class="text-indigo-600 hover:underline">
                                                        Lihat PDF
                                                    </a>
                                                </div>
                                                @php
                                                    $docs = array_values(array_filter([
                                                        $wd->bukti_transfer,
                                                        $wd->dokumen_ttd,
                                                        $wd->dokumen_instruksi,
                                                    ]));
                                                @endphp
                                                @foreach ($docs as $idx => $docPath)
                                                    <div>
                                                        <a href="{{ asset('storage/' . $docPath) }}" target="_blank" class="text-teal-600 hover:underline">
                                                            Lampiran {{ $idx + 1 }}
                                                        </a>
                                                    </div>
                                                @endforeach
                                                @if ($wd->catatan_admin)
                                                    <div class="text-[11px] text-gray-400">{{ $wd->catatan_admin }}</div>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-8 text-center text-gray-500">Belum ada data pengajuan penarikan.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-gray-200">
                    {{ $withdrawals->links() }}
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Approve --}}
    <div id="modalApprove" class="fixed inset-0 z-50 hidden bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-xl shadow-xl">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h3 class="text-base font-semibold text-gray-800">Setujui Penarikan</h3>
                <button type="button" onclick="document.getElementById('modalApprove').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form id="formApprove" method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <p id="approveInfo" class="text-sm text-gray-700 bg-green-50 p-3 rounded-lg border border-green-200"></p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Lampiran Bukti Transfer &amp; Scan Form Bertanda Tangan
                    </label>
                    <p class="text-xs text-gray-500 mb-2">
                        Instruksi: Unggah <strong>Bukti Transfer</strong> dan <strong>Scan Formulir Pengajuan yang sudah bertanda tangan</strong> (bisa 1 file PDF gabungan atau drag/pilih maksimal 3 file — JPG/PNG/PDF, maks 4MB/file).
                    </p>
                    <div id="approveDropzone"
                        onclick="document.getElementById('approveFilesInput').click()"
                        class="flex flex-col items-center justify-center px-4 py-6 border-2 border-dashed border-gray-300 rounded-xl bg-gray-50 hover:border-teal-500 hover:bg-teal-50 cursor-pointer transition text-center">
                        <svg class="w-8 h-8 text-gray-400 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                        </svg>
                        <p class="text-xs font-medium text-gray-700">
                            Tarik &amp; lepaskan file ke sini, atau <span class="text-teal-600 underline">klik untuk memilih file</span>
                        </p>
                        <p class="text-[11px] text-gray-400 mt-1">JPG, PNG, atau PDF (maks. 3 file)</p>
                        <ul id="approveFileList" class="mt-2 space-y-1 text-xs text-teal-700 font-medium"></ul>
                    </div>
                    <input type="file" id="approveFilesInput" name="lampiran[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="hidden">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan Admin (Opsional)</label>
                    <textarea name="catatan_admin" rows="2" placeholder="Misal: Ditransfer via BSI"
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalApprove').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">
                        Ya, Setujui & Potong Saldo
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Reject --}}
    <div id="modalReject" class="fixed inset-0 z-50 hidden bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-xl shadow-xl">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                <h3 class="text-base font-semibold text-gray-800">Tolak Pengajuan Penarikan</h3>
                <button type="button" onclick="document.getElementById('modalReject').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form id="formReject" method="POST" class="p-6 space-y-4">
                @csrf
                <p id="rejectInfo" class="text-sm text-gray-700 bg-rose-50 p-3 rounded-lg border border-rose-200"></p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alasan Penolakan *</label>
                    <textarea name="catatan_admin" rows="3" required placeholder="Tuliskan alasan penolakan..."
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalReject').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-rose-600 rounded-lg hover:bg-rose-700">
                        Tolak Pengajuan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openApproveModal(action, kode, nama, jumlah) {
            document.getElementById('formApprove').action = action;
            document.getElementById('approveInfo').innerText = `Setujui penarikan ${kode} atas nama ${nama} sebesar ${jumlah}?`;
            const input = document.getElementById('approveFilesInput');
            if (input) input.value = '';
            const list = document.getElementById('approveFileList');
            if (list) list.innerHTML = '';
            document.getElementById('modalApprove').classList.remove('hidden');
        }
        function openRejectModal(action, kode, nama) {
            document.getElementById('formReject').action = action;
            document.getElementById('rejectInfo').innerText = `Tolak penarikan ${kode} atas nama ${nama}?`;
            document.getElementById('modalReject').classList.remove('hidden');
        }

        (function initApproveDropzone() {
            const dropzone = document.getElementById('approveDropzone');
            const input = document.getElementById('approveFilesInput');
            const list = document.getElementById('approveFileList');
            if (!dropzone || !input || !list) return;

            function renderFiles(files) {
                list.innerHTML = '';
                Array.from(files).slice(0, 3).forEach((f, idx) => {
                    const li = document.createElement('li');
                    li.textContent = `${idx + 1}. ${f.name}`;
                    list.appendChild(li);
                });
            }

            input.addEventListener('change', () => renderFiles(input.files));

            ['dragenter', 'dragover'].forEach(evt => {
                dropzone.addEventListener(evt, e => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.add('border-teal-600', 'bg-teal-50');
                });
            });

            ['dragleave', 'drop'].forEach(evt => {
                dropzone.addEventListener(evt, e => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.remove('border-teal-600', 'bg-teal-50');
                });
            });

            dropzone.addEventListener('drop', e => {
                const dt = new DataTransfer();
                Array.from(e.dataTransfer.files).slice(0, 3).forEach(f => dt.items.add(f));
                input.files = dt.files;
                renderFiles(input.files);
            });
        })();
    </script>
</x-app-layout>
