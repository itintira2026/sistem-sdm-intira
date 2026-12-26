<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Pengaturan Akta Simpanan
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    Nominal Simpanan Pokok & Wajib bersifat tetap kecuali ada perubahan akta baru. Perubahan hanya berlaku untuk setoran/sync berikutnya.
                </p>
            </div>
            <a href="{{ route('simpanan.index') }}"
                class="px-3.5 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                &larr; Kembali ke Saldo Karyawan
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="mx-auto max-w-4xl sm:px-6 lg:px-8 space-y-6">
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

            <div class="p-6 bg-white border border-gray-200 rounded-xl shadow-sm">
                <h3 class="text-base font-semibold text-gray-800 mb-4">Aturan Aktif Saat Ini</h3>
                <form method="POST" action="{{ route('simpanan.settings.update') }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Simpanan Pokok (Rp)</label>
                            <input type="number" name="nominal_pokok" value="{{ old('nominal_pokok', (int) $setting->nominal_pokok) }}" min="0" step="100" required
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <p class="mt-1 text-xs text-gray-500">Dipungut sekali sampai penuh dan selalu ditahan.</p>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Simpanan Wajib per Bulan (Rp)</label>
                            <input type="number" name="nominal_wajib" value="{{ old('nominal_wajib', (int) $setting->nominal_wajib) }}" min="0" step="100" required
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <p class="mt-1 text-xs text-gray-500">Sisanya otomatis dialokasikan ke Simpanan Sukarela.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nomor / Referensi Akta</label>
                            <input type="text" name="nomor_akta" value="{{ old('nomor_akta', $setting->nomor_akta) }}" placeholder="Contoh: Akta Perubahan No. 02/2026"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Berlaku Mulai</label>
                            <input type="date" name="berlaku_mulai" value="{{ old('berlaku_mulai', $setting->berlaku_mulai?->toDateString() ?? now()->toDateString()) }}"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-200 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">No. WhatsApp Admin Tujuan</label>
                            <input type="text" name="wa_admin" value="{{ old('wa_admin', $setting->wa_admin) }}" placeholder="Contoh: 081234567890 atau 6281234567890"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <p class="mt-1 text-xs text-gray-500">Tujuan pengiriman draft pengajuan penarikan karyawan via WhatsApp.</p>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Verifikator Finance (di Dokumen PDF)</label>
                            <input type="text" name="nama_verifikator_finance" value="{{ old('nama_verifikator_finance', $setting->nama_verifikator_finance) }}" placeholder="Contoh: Siska Agustina"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            <p class="mt-1 text-xs text-gray-500">Opsional. Tampil di kolom tanda tangan Verifikasi Finance pada PDF.</p>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-teal-600 rounded-lg hover:bg-teal-700">
                            Simpan Perubahan Akta
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h3 class="text-base font-semibold text-gray-800">Riwayat Perubahan Akta</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Berlaku Mulai</th>
                                <th class="px-4 py-3 text-left">Referensi Akta</th>
                                <th class="px-4 py-3 text-right">Pokok</th>
                                <th class="px-4 py-3 text-right">Wajib / Bulan</th>
                                <th class="px-4 py-3 text-left">Diubah Oleh</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($history as $item)
                                <tr>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $item->berlaku_mulai?->format('d/m/Y') ?? $item->created_at->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3">{{ $item->nomor_akta ?: '-' }}</td>
                                    <td class="px-4 py-3 text-right">Rp {{ number_format($item->nominal_pokok, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right">Rp {{ number_format($item->nominal_wajib, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $item->updater?->name ?? 'Sistem' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
