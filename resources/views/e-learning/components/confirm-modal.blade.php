@once
<div
    x-data="{
        open: false,
        title: 'Konfirmasi Tindakan',
        message: 'Apakah Anda yakin ingin melanjutkan tindakan ini?',
        confirmLabel: 'Ya, Lanjutkan',
        cancelLabel: 'Batal',
        variant: 'primary',
        hasAttemptsInput: false,
        additionalAttempts: 1,
        pendingForm: null,
        onConfirmCallback: null,
        init() {
            window.addEventListener('el-confirm', (event) => {
                const d = event.detail || {};
                this.title = d.title || 'Konfirmasi Tindakan';
                this.message = d.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
                this.confirmLabel = d.confirmLabel || 'Ya, Lanjutkan';
                this.cancelLabel = d.cancelLabel || 'Batal';
                this.variant = d.variant || 'primary';
                this.hasAttemptsInput = Boolean(d.hasAttemptsInput);
                this.additionalAttempts = Number(d.additionalAttempts) || 1;
                this.pendingForm = d.form || null;
                this.onConfirmCallback = typeof d.onConfirm === 'function' ? d.onConfirm : null;
                this.open = true;
            });

            document.addEventListener('submit', (event) => {
                const form = event.target;
                if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-el-confirm')) {
                    return;
                }
                if (form.dataset.elConfirmed === '1') {
                    delete form.dataset.elConfirmed;
                    return;
                }
                event.preventDefault();
                window.dispatchEvent(new CustomEvent('el-confirm', {
                    detail: {
                        title: form.getAttribute('data-el-confirm-title') || 'Konfirmasi Tindakan',
                        message: form.getAttribute('data-el-confirm') || 'Apakah Anda yakin ingin melanjutkan?',
                        confirmLabel: form.getAttribute('data-el-confirm-btn') || 'Ya, Lanjutkan',
                        variant: form.getAttribute('data-el-confirm-variant') || 'primary',
                        hasAttemptsInput: form.hasAttribute('data-el-confirm-attempts'),
                        additionalAttempts: Number(form.getAttribute('data-el-confirm-attempts')) || 1,
                        form,
                    }
                }));
            });
        },
        close() {
            this.open = false;
            this.hasAttemptsInput = false;
            this.additionalAttempts = 1;
            this.pendingForm = null;
            this.onConfirmCallback = null;
        },
        proceed() {
            if (this.pendingForm) {
                const form = this.pendingForm;
                if (this.hasAttemptsInput) {
                    const count = Math.max(1, Math.min(10, Math.round(Number(this.additionalAttempts) || 1)));
                    let input = form.querySelector('input[name=&quot;additional_attempts&quot;]');
                    if (!input) {
                        input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'additional_attempts';
                        form.appendChild(input);
                    }
                    input.value = String(count);
                }
                this.open = false;
                this.pendingForm = null;
                form.dataset.elConfirmed = '1';
                HTMLFormElement.prototype.submit.call(form);
                return;
            }
            if (this.onConfirmCallback) {
                const cb = this.onConfirmCallback;
                this.close();
                cb();
                return;
            }
            this.close();
        }
    }"
    @keydown.escape.window="if (open) close()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[1px]"
    role="dialog"
    aria-modal="true"
    aria-labelledby="el-confirm-title"
>
    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95 translate-y-1"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-1"
        @click.outside="close()"
        class="w-full max-w-md p-6 bg-white border shadow-xl rounded-2xl border-slate-200/90"
    >
        <div class="flex items-start gap-3.5">
            <div
                class="flex items-center justify-center w-10 h-10 border rounded-xl shrink-0"
                :class="variant === 'danger' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-[#0B6B2E]'"
            >
                <svg x-show="variant === 'danger'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM10.29 3.86 1.82 18a1.75 1.75 0 0 0 1.5 2.625h17.36a1.75 1.75 0 0 0 1.5-2.625L13.71 3.86a1.75 1.75 0 0 0-3.42 0z"/>
                </svg>
                <svg x-show="variant !== 'danger'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/>
                </svg>
            </div>
            <div class="flex-1 min-w-0">
                <h3 id="el-confirm-title" class="text-base font-bold text-slate-900" x-text="title"></h3>
                <p class="mt-1.5 text-sm leading-6 text-slate-600" x-text="message"></p>
            </div>
        </div>

        {{-- Optional +N Tambah Percobaan Selector --}}
        <div x-show="hasAttemptsInput" x-cloak class="p-3.5 mt-4 space-y-2.5 border rounded-xl border-slate-200 bg-slate-50">
            <label for="el-confirm-attempts-input" class="block text-xs font-bold tracking-wide uppercase text-slate-600">
                Jumlah Tambahan Percobaan (1–10)
            </label>
            <div class="flex flex-wrap items-center gap-2">
                @foreach ([1, 2, 3, 5] as $preset)
                    <button
                        type="button"
                        @click="additionalAttempts = {{ $preset }}"
                        :class="Number(additionalAttempts) === {{ $preset }} ? 'bg-[#0B6B2E] text-white border-[#0B6B2E]' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'"
                        class="px-3 py-1.5 text-xs font-bold border rounded-lg transition tabular-nums min-h-[36px]"
                    >
                        +{{ $preset }}
                    </button>
                @endforeach
                <input
                    id="el-confirm-attempts-input"
                    type="number"
                    min="1"
                    max="10"
                    x-model.number="additionalAttempts"
                    class="w-20 ml-auto el-input !min-h-[36px] text-center font-bold tabular-nums"
                >
            </div>
        </div>

        <div class="flex flex-col-reverse gap-2.5 mt-6 sm:flex-row sm:justify-end">
            <button type="button" @click="close()" class="w-full el-btn el-btn-secondary sm:w-auto" x-text="cancelLabel"></button>
            <button
                type="button"
                @click="proceed()"
                class="w-full el-btn sm:w-auto"
                :class="variant === 'danger' ? 'el-btn-danger' : 'el-btn-primary'"
                x-text="hasAttemptsInput ? ('+' + Math.max(1, Math.min(10, Math.round(Number(additionalAttempts) || 1))) + ' Tambah Percobaan') : confirmLabel"
            ></button>
        </div>
    </div>
</div>
@endonce
