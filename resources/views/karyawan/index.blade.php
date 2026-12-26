<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Data Karyawan
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Master biodata karyawan, masa kerja otomatis, pencatatan resign, dan keterhubungan ke akun login &amp; simpanan.
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($unlinkedUsers->count() > 0)
                    <form method="POST" action="{{ route('karyawan.sync-users') }}"
                        onsubmit="return confirm('Tarik {{ $unlinkedUsers->count() }} akun User yang belum terdaftar ke Data Karyawan?')">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-indigo-700 bg-indigo-100 rounded-lg hover:bg-indigo-200">
                            Tarik dari User
                            <span class="px-1.5 py-0.5 text-xs font-bold text-white bg-indigo-600 rounded-full">
                                {{ $unlinkedUsers->count() }}
                            </span>
                        </button>
                    </form>
                @endif

                <button type="button" onclick="document.getElementById('modalImportKaryawan').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-green-700 bg-green-100 rounded-lg hover:bg-green-200">
                    Import Excel
                </button>

                <button type="button" onclick="document.getElementById('modalCreateKaryawan').classList.remove('hidden')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                    + Tambah Karyawan
                </button>
            </div>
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

            {{-- Kartu Statistik --}}
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="p-4 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Total Karyawan</p>
                    <p class="mt-1 text-2xl font-bold text-gray-800">{{ $stats['total'] }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Aktif</p>
                    <p class="mt-1 text-2xl font-bold text-green-700">{{ $stats['aktif'] }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Non Aktif</p>
                    <p class="mt-1 text-2xl font-bold text-gray-600">{{ $stats['non_aktif'] }}</p>
                </div>
                <div class="p-4 bg-white border border-gray-200 rounded-xl shadow-sm">
                    <p class="text-xs font-semibold text-gray-500 uppercase">Tercatat Resign</p>
                    <p class="mt-1 text-2xl font-bold text-rose-600">{{ $stats['resign'] }}</p>
                </div>
            </div>

            {{-- Filter & Tabel --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm">
                <div class="p-5 border-b border-gray-200">
                    <form method="GET" action="{{ route('karyawan.index') }}" class="flex flex-wrap items-center gap-3">
                        <input type="text" name="search" value="{{ request('search') }}"
                            placeholder="Cari ID Karyawan, NIK, Nama, Jabatan, No. Rekening..."
                            class="flex-1 min-w-[240px] px-3.5 py-2 text-sm border border-gray-300 rounded-lg">

                        <select name="status" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="">Semua Status</option>
                            <option value="AKTIF" {{ request('status') === 'AKTIF' ? 'selected' : '' }}>AKTIF</option>
                            <option value="NON AKTIF" {{ request('status') === 'NON AKTIF' ? 'selected' : '' }}>NON AKTIF</option>
                            <option value="RESIGN" {{ request('status') === 'RESIGN' ? 'selected' : '' }}>RESIGN</option>
                        </select>

                        <select name="wilayah" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="">Semua Wilayah</option>
                            @foreach ($wilayahList as $wil)
                                <option value="{{ $wil }}" {{ request('wilayah') === $wil ? 'selected' : '' }}>{{ $wil }}</option>
                            @endforeach
                        </select>

                        <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            Filter
                        </button>

                        @if (request()->hasAny(['search', 'status', 'wilayah']))
                            <a href="{{ route('karyawan.index') }}"
                                class="px-3 py-2 text-sm text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Reset</a>
                        @endif
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">ID Karyawan</th>
                                <th class="px-4 py-3 text-left">Nama &amp; NIK</th>
                                <th class="px-4 py-3 text-left">Wilayah &amp; Jabatan</th>
                                <th class="px-4 py-3 text-left">Rekening</th>
                                <th class="px-4 py-3 text-left">Tgl Masuk &amp; Masa Kerja</th>
                                <th class="px-4 py-3 text-center">Status</th>
                                <th class="px-4 py-3 text-center">Simpanan</th>
                                <th class="px-4 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @forelse ($karyawans as $k)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-mono text-xs font-semibold whitespace-nowrap">
                                        {{ $k->kode_karyawan }}
                                        @if ($k->user_id)
                                            <span class="block text-[10px] font-sans font-normal text-teal-600">User: {{ $k->user?->username }}</span>
                                        @else
                                            <span class="block text-[10px] font-sans font-normal text-gray-400">Tanpa akun login</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $k->nama }}</div>
                                        <div class="text-xs text-gray-500">NIK: {{ $k->nik ?: '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-gray-800">{{ $k->wilayah ?: '-' }}</div>
                                        <div class="text-xs text-gray-500">{{ $k->jabatan ?: '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-mono text-xs text-gray-800">{{ $k->no_rekening ?: '-' }}</div>
                                        <div class="text-[11px] text-gray-500">{{ $k->nama_bank ?: '' }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="text-xs text-gray-800">{{ $k->tanggal_masuk ? $k->tanggal_masuk->format('d/m/Y') : '-' }}</div>
                                        <div class="text-xs font-medium text-teal-700">{{ $k->masa_kerja }}</div>
                                        @if ($k->tanggal_resign)
                                            <div class="text-[11px] text-rose-600">Resign: {{ $k->tanggal_resign->format('d/m/Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($k->status === 'AKTIF')
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-green-700 bg-green-100 rounded-full">AKTIF</span>
                                        @elseif ($k->tanggal_resign)
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-rose-700 bg-rose-100 rounded-full">RESIGN</span>
                                        @else
                                            <span class="px-2.5 py-0.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-full">NON AKTIF</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($k->simpananAccount)
                                            <a href="{{ route('simpanan.show', $k->simpananAccount) }}"
                                                class="text-xs font-semibold text-teal-700 hover:underline">
                                                Rp {{ number_format($k->simpananAccount->total_saldo, 0, ',', '.') }}
                                            </a>
                                        @else
                                            <span class="text-xs text-gray-400">Belum ada</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @php
                                            $editPayload = [
                                                'action' => route('karyawan.update', $k),
                                                'kode_karyawan' => $k->kode_karyawan,
                                                'user_id' => $k->user_id,
                                                'nik' => $k->nik,
                                                'nama' => $k->nama,
                                                'wilayah' => $k->wilayah,
                                                'jabatan' => $k->jabatan,
                                                'nama_bank' => $k->nama_bank,
                                                'no_rekening' => $k->no_rekening,
                                                'tanggal_masuk' => $k->tanggal_masuk?->format('Y-m-d'),
                                                'tanggal_resign' => $k->tanggal_resign?->format('Y-m-d'),
                                                'alasan_resign' => $k->alasan_resign,
                                                'status' => $k->status,
                                            ];
                                        @endphp
                                        <div class="inline-flex gap-1.5">
                                            <button type="button"
                                                onclick='openEditKaryawan(@json($editPayload))'
                                                class="px-2.5 py-1 text-xs font-medium text-blue-700 bg-blue-50 rounded-lg hover:bg-blue-100">
                                                Edit
                                            </button>

                                            @if ($k->status === 'AKTIF')
                                                <button type="button"
                                                    onclick="openResignModal('{{ route('karyawan.resign', $k) }}', '{{ addslashes($k->nama) }}')"
                                                    class="px-2.5 py-1 text-xs font-medium text-rose-700 bg-rose-50 rounded-lg hover:bg-rose-100">
                                                    Resign
                                                </button>
                                            @else
                                                <form method="POST" action="{{ route('karyawan.reactivate', $k) }}"
                                                    onsubmit="return confirm('Aktifkan kembali {{ addslashes($k->nama) }}?')">
                                                    @csrf
                                                    <button type="submit"
                                                        class="px-2.5 py-1 text-xs font-medium text-green-700 bg-green-50 rounded-lg hover:bg-green-100">
                                                        Aktifkan
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-4 py-10 text-center text-gray-500">
                                        Belum ada data karyawan. Klik <strong>Download Template</strong> lalu <strong>Import Excel</strong>, atau klik <strong>+ Tambah Karyawan</strong>.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="p-4 border-t border-gray-200">
                    {{ $karyawans->links() }}
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Import Karyawan --}}
    <div id="modalImportKaryawan" class="fixed inset-0 z-50 hidden bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-lg bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-800">Import Data Karyawan (Excel)</h3>
                <button type="button" onclick="document.getElementById('modalImportKaryawan').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form method="POST" action="{{ route('karyawan.import') }}" enctype="multipart/form-data" class="p-6 space-y-4">
                @csrf
                <div class="p-3.5 text-xs bg-teal-50 border border-teal-200 rounded-lg text-teal-900">
                    Download template terlebih dahulu — daftar karyawan dari tabel User (beserta <strong>Username</strong>) sudah terisi otomatis sehingga saat di-import kembali langsung terhubung ke akun User.
                    <div class="mt-2 flex flex-wrap gap-2">
                        <a href="{{ route('karyawan.template', ['scope' => 'all']) }}" class="inline-block px-3 py-1.5 font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            Download Semua Karyawan
                        </a>
                        <a href="{{ route('karyawan.template', ['scope' => 'incomplete']) }}" class="inline-block px-3 py-1.5 font-semibold text-amber-900 bg-amber-200 rounded-lg hover:bg-amber-300">
                            Download Belum Terisi Saja
                        </a>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">File Excel (.xlsx / .xls / .csv)</label>
                    <input type="file" name="file" required accept=".xlsx,.xls,.csv" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalImportKaryawan').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700">
                        Proses Import
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tambah Karyawan --}}
    <div id="modalCreateKaryawan" class="fixed inset-0 z-50 hidden overflow-y-auto bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-xl bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-800">Tambah Data Karyawan</h3>
                <button type="button" onclick="document.getElementById('modalCreateKaryawan').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form method="POST" action="{{ route('karyawan.store') }}" class="p-6 space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Hubungkan ke Akun User (Opsional)</label>
                    <select name="user_id"
                        onchange="var opt=this.options[this.selectedIndex]; if(opt.dataset.name){ document.getElementById('add_nama').value=opt.dataset.name; }"
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        <option value="">-- Tidak terhubung / Historis --</option>
                        @foreach ($unlinkedUsers as $u)
                            <option value="{{ $u->id }}" data-name="{{ $u->name }}">{{ $u->name }} ({{ $u->username }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">ID Karyawan</label>
                        <input type="text" name="kode_karyawan" placeholder="Kosongkan = Auto KRY" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                        <select name="status" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="AKTIF">AKTIF</option>
                            <option value="NON AKTIF">NON AKTIF</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama *</label>
                        <input type="text" name="nama" id="add_nama" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">NIK</label>
                        <input type="text" name="nik" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Wilayah</label>
                        <input type="text" name="wilayah" placeholder="HEAD OFFICE / Kalimantan Selatan" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jabatan</label>
                        <input type="text" name="jabatan" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama Bank</label>
                        <input type="text" name="nama_bank" placeholder="BSI / BCA" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">No. Rekening</label>
                        <input type="text" name="no_rekening" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Masuk</label>
                        <input type="date" name="tanggal_masuk" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-xs text-gray-700 pt-1">
                    <input type="checkbox" name="buat_rekening_simpanan" value="1" checked class="rounded border-gray-300 text-teal-600">
                    Sekaligus buatkan rekening Simpanan Karyawan
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modalCreateKaryawan').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Karyawan --}}
    <div id="modalEditKaryawan" class="fixed inset-0 z-50 hidden overflow-y-auto bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-xl bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-800">Edit Data Karyawan</h3>
                <button type="button" onclick="document.getElementById('modalEditKaryawan').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form id="formEditKaryawan" method="POST" class="p-6 space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">ID Karyawan *</label>
                        <input type="text" name="kode_karyawan" id="edit_kode" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                        <select name="status" id="edit_status" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <option value="AKTIF">AKTIF</option>
                            <option value="NON AKTIF">NON AKTIF</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama *</label>
                        <input type="text" name="nama" id="edit_nama" required class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">NIK</label>
                        <input type="text" name="nik" id="edit_nik" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Wilayah</label>
                        <input type="text" name="wilayah" id="edit_wilayah" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jabatan</label>
                        <input type="text" name="jabatan" id="edit_jabatan" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama Bank</label>
                        <input type="text" name="nama_bank" id="edit_bank" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">No. Rekening</label>
                        <input type="text" name="no_rekening" id="edit_rek" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Masuk</label>
                        <input type="date" name="tanggal_masuk" id="edit_tgl_masuk" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal Resign</label>
                        <input type="date" name="tanggal_resign" id="edit_tgl_resign" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Alasan Resign</label>
                        <input type="text" name="alasan_resign" id="edit_alasan_resign" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                    </div>
                </div>
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modalEditKaryawan').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Catat Resign --}}
    <div id="modalResign" class="fixed inset-0 z-50 hidden bg-gray-900 bg-opacity-50 flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-xl shadow-xl">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 class="text-base font-semibold text-gray-800">Catat Resign Karyawan</h3>
                <button type="button" onclick="document.getElementById('modalResign').classList.add('hidden')" class="text-gray-400">&times;</button>
            </div>
            <form id="formResign" method="POST" class="p-6 space-y-4">
                @csrf
                <p id="resignInfo" class="text-sm text-rose-800 bg-rose-50 p-3 rounded-lg border border-rose-200"></p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Resign *</label>
                    <input type="date" name="tanggal_resign" value="{{ now()->toDateString() }}" required
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alasan Resign</label>
                    <textarea name="alasan_resign" rows="2" placeholder="Contoh: Mengundurkan diri / Pindah domisili"
                        class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 text-xs text-gray-700">
                    <input type="checkbox" name="nonaktifkan_user" value="1" checked class="rounded border-gray-300 text-rose-600">
                    Sekaligus nonaktifkan akun login User (jika terhubung)
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalResign').classList.add('hidden')"
                        class="px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-lg">Batal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-semibold text-white bg-rose-600 rounded-lg hover:bg-rose-700">
                        Simpan Status Resign
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditKaryawan(data) {
            document.getElementById('formEditKaryawan').action = data.action;
            document.getElementById('edit_kode').value = data.kode_karyawan || '';
            document.getElementById('edit_user_id').value = data.user_id || '';
            document.getElementById('edit_nama').value = data.nama || '';
            document.getElementById('edit_nik').value = data.nik || '';
            document.getElementById('edit_wilayah').value = data.wilayah || '';
            document.getElementById('edit_jabatan').value = data.jabatan || '';
            document.getElementById('edit_bank').value = data.nama_bank || '';
            document.getElementById('edit_rek').value = data.no_rekening || '';
            document.getElementById('edit_tgl_masuk').value = data.tanggal_masuk || '';
            document.getElementById('edit_tgl_resign').value = data.tanggal_resign || '';
            document.getElementById('edit_alasan_resign').value = data.alasan_resign || '';
            document.getElementById('edit_status').value = data.status || 'AKTIF';
            document.getElementById('modalEditKaryawan').classList.remove('hidden');
        }

        function openResignModal(action, nama) {
            document.getElementById('formResign').action = action;
            document.getElementById('resignInfo').innerText = `Catat status resign untuk ${nama}? Status karyawan akan berubah menjadi NON AKTIF dan perhitungan masa kerja berhenti di tanggal resign.`;
            document.getElementById('modalResign').classList.remove('hidden');
        }
    </script>
</x-app-layout>
