<div class="p-4 border-2 border-teal-200 rounded-xl bg-teal-50 space-y-2" data-numeric-scoring>
    <input type="hidden" name="numeric_scoring" :value="trackingMode === 'numeric' && repeatMode !== 'cumulative' && proportional ? 'proportional' : 'threshold'">
    <template x-if="trackingMode === 'numeric' && repeatMode !== 'cumulative'">
        <div>
            <label class="flex items-start gap-3 cursor-pointer text-sm font-semibold text-teal-950">
                <input type="checkbox" x-model="proportional" class="mt-1 w-5 h-5 rounded border-teal-400 text-teal-600">
                <span>Hitung nilai secara proporsional<span class="block mt-1 text-xs font-normal">Aktif: capaian ÷ target, maksimal 100%. Wajib target lebih dari nol untuk setiap penerima.</span></span>
            </label>
            <p class="mt-3 text-sm text-teal-900" x-show="proportional">Contoh target Rp1 juta, capaian Rp800 ribu dan diterima atasan → <strong>80%</strong>.</p>
            <p class="mt-3 text-sm text-teal-900" x-show="!proportional">Tercapai / tidak tercapai: kurang dari target → <strong>0%</strong>; mencapai target → <strong>100%</strong>.</p>
        </div>
    </template>
    <p x-show="trackingMode === 'checklist'" class="text-sm text-teal-900">Checklist mengikuti keputusan atasan: diterima 100%, tidak diterima 0%.</p>
    <p x-show="trackingMode === 'text'" x-cloak class="text-sm text-teal-900">Teks mengikuti keputusan atasan: diterima 100%, tidak diterima 0%.</p>
    <p x-show="trackingMode === 'numeric' && repeatMode === 'cumulative'" class="text-sm text-teal-900">Kumulatif memakai capaian ÷ target, maksimal 100%.</p>
    <p class="text-xs text-teal-800">Isian menunggu keputusan belum dihitung. Untuk harian, capaian dirata-ratakan berdasarkan hari kerja yang dihitung.</p>
</div>
