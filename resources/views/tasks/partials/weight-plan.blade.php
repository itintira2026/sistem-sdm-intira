<div data-weight-plan x-show="bulkEnabled" class="p-4 space-y-3 text-sm border border-teal-100 rounded-xl bg-teal-50" aria-live="polite">
    <p class="font-semibold text-teal-900">Pembagian bobot penerima</p>
    <p x-show="!validPeriod() || !divisionScope || !selected.length" class="text-xs">Pilih bulan, tanggal, divisi, dan penerima untuk melihat jatah bobot.</p>
    <p x-show="weightGuidanceLoading" x-cloak>Memuat pembagian...</p>
    <p x-show="weightGuidanceError" x-text="weightGuidanceError" class="text-red-700" x-cloak></p>
    <button type="button" x-show="weightGuidanceError" @click="queueWeightGuidance()" class="px-3 py-3 font-semibold text-teal-800" x-cloak>Muat ulang pembagian</button>
    <template x-if="weightPlan">
        <div class="space-y-4">
            <p class="text-xs" x-text="weightPlan.division + ' / ' + weightPlan.month"></p>
            <p x-show="weightOverflow() && !bulkMode" class="text-amber-900">Bobot baru melebihi jatah. Sesuaikan bobot lama sebelum menyimpan.</p>
            <p x-show="!weightPlan.can_adjust" class="text-amber-900">Penyesuaian bulan sebelumnya hanya tersedia bagi Superadmin.</p>
            <button type="button" x-show="weightPlan.can_adjust && !bulkMode" @click="bulkMode = true" class="px-4 py-3 font-semibold text-white bg-teal-700 rounded-lg">Sesuaikan Bobot Lama</button>
            <button type="button" x-show="bulkMode && !weightOverflow()" @click="bulkMode = false" class="px-3 py-3 font-semibold text-teal-800">Gunakan bobot lama</button>
            <template x-for="(group, index) in weightPlan.groups" :key="group.key">
                <section class="p-3 space-y-3 bg-white border border-teal-100 rounded-lg">
                    <p class="font-semibold" x-text="(index === 0 ? 'Kelompok utama' : 'Perlu diperiksa — pembagian berbeda') + ' · ' + ({fo:'FO',manager:'AM',korwil:'Korwil',staff:'Staff',kadiv:'Kadiv'}[group.role] || 'Penerima') + ' · ' + group.members.length + ' orang'"></p>
                    <details><summary class="py-3 text-xs font-medium cursor-pointer">Lihat penerima</summary><ul class="pl-4 text-xs list-disc max-h-48 overflow-y-auto"><template x-for="member in group.members" :key="member.id"><li x-text="member.name"></li></template></ul></details>
                    <p x-show="group.budget === null" class="text-xs text-amber-900">Komposisi divisi belum diatur. Pembuatan biasa tetap tersedia; penyesuaian massal memerlukan komposisi.</p>
                    <p x-show="group.status === 'legacy'" class="text-xs text-gray-600">Tanpa komposisi: jatah 100% dikurangi bobot divisi lain.</p>
                    <template x-if="group.budget !== null"><p class="text-xs">Jatah tersedia <strong x-text="percent(group.budget)"></strong> · Total <strong x-text="percent(groupTotal(group))"></strong> · Sisa <strong :class="groupRemaining(group) < 0 ? 'text-red-700' : 'text-teal-800'" x-text="percent(groupRemaining(group))"></strong></p></template>
                    <div x-show="bulkMode" class="space-y-3">
                        <div class="hidden sm:grid grid-cols-[minmax(0,1fr)_5rem_6rem] gap-2 text-xs font-semibold"><span>Tugas lama</span><span>Sebelum</span><span>Sesudah (%)</span></div>
                        <template x-for="task in group.tasks" :key="task.task_id"><label class="grid grid-cols-2 sm:grid-cols-[minmax(0,1fr)_5rem_6rem] items-center gap-2 text-xs"><span class="col-span-2 sm:col-span-1 break-words font-medium" x-text="task.title"></span><span><span class="sm:hidden">Sebelum: </span><span x-text="task.weight === null ? 'Belum diatur' : percent(task.weight)"></span></span><span><span class="block mb-1 sm:hidden">Sesudah (%)</span><input type="number" min="0" max="100" step="0.01" x-model="task.newWeight" :aria-label="'Bobot baru ' + task.title" class="w-full border-gray-300 rounded-lg"></span></label></template>
                        <p class="text-xs">Tugas baru: <strong x-text="percent(newWeight || 0)"></strong> (mengikuti bobot default di atas).</p>
                    </div>
                </section>
            </template>
            <p x-show="bulkMode" class="text-xs text-amber-900">Semua kelompok wajib memiliki sisa tepat 0%. Bobot berlaku untuk kontribusi seluruh bulan ini, termasuk laporan yang sudah diterima. Isi dan keputusan laporan tetap utuh.</p>
        </div>
    </template>
    <p x-show="weightSubmitError" x-text="weightSubmitError" role="alert" class="text-red-700" x-cloak></p>
    <input type="hidden" name="weight_plan" :value="weightPlanPayload()">
</div>
