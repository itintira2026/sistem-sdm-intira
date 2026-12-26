@once
<div
    x-data="{
        open: false,
        action: '',
        participantLabel: '',
        reason: '',
        init() {
            window.addEventListener('el-excuse', (event) => {
                const d = event.detail || {};
                this.action = d.action || '';
                this.participantLabel = d.participant || 'penugasan ini';
                this.reason = '';
                this.open = true;
            });
        },
        close() {
            this.open = false;
            this.reason = '';
        }
    }"
    @keydown.escape.window="if (open) close()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[1px]"
    role="dialog"
    aria-modal="true"
    aria-labelledby="el-excuse-title"
>
    <div
        x-show="open"
        @click.outside="close()"
        class="w-full max-w-md p-6 bg-white border shadow-xl rounded-2xl border-slate-200/90"
    >
        <h3 id="el-excuse-title" class="text-base font-bold text-slate-900">Tandai Kendala / Kecualikan</h3>
        <p class="mt-1 text-xs leading-relaxed text-slate-600">
            Menandai <strong x-text="participantLabel"></strong> sebagai <strong>Dikecualikan — Kendala Materi</strong> akan menghapus status terlambat dan mengecualikannya dari penalti KPI/rata-rata nilai.
        </p>

        <form method="POST" :action="action" class="mt-4 space-y-3">
            @csrf
            <div>
                <label for="el-excused-reason" class="block mb-1 text-xs font-semibold text-slate-700">
                    Alasan Pengecualian <span class="text-rose-600">*</span>
                </label>
                <textarea
                    id="el-excused-reason"
                    name="excused_reason"
                    x-model="reason"
                    required
                    minlength="5"
                    maxlength="500"
                    rows="3"
                    placeholder="Contoh: Video YouTube bermasalah / privat sebelum tenggat..."
                    class="w-full el-input !text-sm"
                ></textarea>
            </div>

            <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                <button type="button" @click="close()" class="el-btn el-btn-secondary !min-h-[40px]">
                    Batal
                </button>
                <button type="submit" class="el-btn !min-h-[40px] border border-amber-400 bg-amber-500 text-white hover:bg-amber-600 font-semibold">
                    Simpan Pengecualian
                </button>
            </div>
        </form>
    </div>
</div>
@endonce
