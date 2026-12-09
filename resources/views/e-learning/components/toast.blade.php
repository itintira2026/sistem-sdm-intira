@once
@php
    $initialToasts = [];
    if (session('success')) {
        $initialToasts[] = ['type' => 'success', 'message' => (string) session('success')];
    }
    if (session('error')) {
        $initialToasts[] = ['type' => 'error', 'message' => (string) session('error')];
    }
    if (session('warning')) {
        $initialToasts[] = ['type' => 'warning', 'message' => (string) session('warning')];
    }
    if (session('info')) {
        $initialToasts[] = ['type' => 'info', 'message' => (string) session('info')];
    }
@endphp
<div
    x-data="{
        toasts: [],
        nextId: 1,
        init() {
            const initial = @js($initialToasts);
            initial.forEach((item) => this.push(item));
            window.addEventListener('el-toast', (event) => {
                if (event.detail && event.detail.message) {
                    this.push(event.detail);
                }
            });
            window.elToast = (message, type = 'success', duration = 4200) => {
                this.push({ message, type, duration });
            };
        },
        push({ message, type = 'success', duration = 4200 }) {
            const id = this.nextId++;
            this.toasts.push({ id, message, type });
            if (duration > 0) {
                setTimeout(() => this.dismiss(id), duration);
            }
        },
        dismiss(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        }
    }"
    class="fixed inset-x-4 bottom-4 z-50 flex flex-col gap-2 pointer-events-none sm:inset-x-auto sm:right-5 sm:bottom-5 sm:w-96"
    aria-live="polite"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-2"
            class="flex items-start gap-3 p-3.5 bg-white border shadow-lg pointer-events-auto rounded-xl"
            :class="{
                'border-emerald-200': toast.type === 'success',
                'border-rose-200': toast.type === 'error',
                'border-amber-200': toast.type === 'warning',
                'border-slate-200': toast.type === 'info',
            }"
            role="status"
        >
            <span
                class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full"
                :class="{
                    'bg-emerald-50 text-[#0B6B2E]': toast.type === 'success',
                    'bg-rose-50 text-rose-700': toast.type === 'error',
                    'bg-amber-50 text-amber-700': toast.type === 'warning',
                    'bg-teal-50 text-[#0D9488]': toast.type === 'info',
                }"
            >
                <svg x-show="toast.type === 'success'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                </svg>
                <svg x-show="toast.type === 'error'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                </svg>
                <svg x-show="toast.type === 'warning' || toast.type === 'info'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008z"/>
                </svg>
            </span>
            <p class="flex-1 text-sm font-medium leading-5 text-slate-800" x-text="toast.message"></p>
            <button type="button" @click="dismiss(toast.id)" class="p-1 text-slate-400 rounded-lg hover:text-slate-600 hover:bg-slate-100" aria-label="Tutup notifikasi">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
    </template>
</div>
@endonce
