<x-app-layout>
    <x-slot name="visualTheme">elearning</x-slot>
    <x-slot name="pageClass">elearning-ui</x-slot>
    <x-slot name="header">
        <div class="flex items-start justify-between w-full max-w-4xl gap-4 px-4 mx-auto sm:px-6">
            <div>
                <p class="text-xs font-bold tracking-wider uppercase text-[#0D9488]">{{ $assessment->type === 'pre_test' ? 'Pre-Test' : 'Post-Test' }}</p>
                <h1 class="mt-0.5 text-xl font-bold text-slate-900 sm:text-2xl">{{ $assessment->module->title }}</h1>
            </div>
            <div class="text-right shrink-0">
                <div id="autosave-status" class="text-xs font-semibold text-slate-600" role="status">Belum ada perubahan</div>
                @if ($assessment->time_limit_minutes !== null)
                    <div class="mt-1 px-2.5 py-1 inline-block rounded-lg border border-slate-200 bg-slate-50 font-mono text-lg font-bold tabular-nums text-slate-900" id="countdown" data-expires-at="{{ $expiresAtTimestamp }}">--:--</div>
                @endif
            </div>
        </div>
    </x-slot>

    <main class="max-w-4xl px-4 py-5 pb-28 mx-auto sm:px-6">
        @include('e-learning.components.ui-shell')

        <div class="sticky top-2 z-20 p-4 mb-5 border shadow-sm rounded-2xl border-slate-200/90 bg-white/95 backdrop-blur">
            <div class="flex items-center justify-between text-sm">
                <strong class="text-slate-900">Progress pengerjaan</strong>
                <span id="question-progress" class="font-semibold text-[#0B6B2E] tabular-nums">0 / {{ $questions->count() }} tersimpan</span>
            </div>
            <div class="h-2 mt-2 overflow-hidden rounded-full bg-slate-100">
                <div id="progress-bar" class="h-full transition-all duration-200 rounded-full bg-[#0B6B2E]" style="width:0%"></div>
            </div>
            <nav class="flex flex-wrap gap-2 mt-3" aria-label="Navigasi nomor soal">
                @foreach ($questions as $index => $question)
                    @php($hasInitialAnswer = $answers->has($question['id']))
                    <button type="button" class="question-nav-button min-h-[40px] min-w-[40px] rounded-xl border px-3 text-sm font-semibold tabular-nums transition {{ $hasInitialAnswer ? 'border-[#0B6B2E] bg-emerald-50 text-[#0B6B2E]' : 'border-slate-200 bg-white text-slate-700 hover:border-[#0B6B2E] hover:text-[#0B6B2E]' }}" data-question-target="question-{{ $question['id'] }}" aria-label="Ke soal {{ $index + 1 }}">{{ $index + 1 }}</button>
                @endforeach
            </nav>
        </div>

        <form id="assessment-form" class="space-y-4" action="{{ route('e-learning-karyawan.assessments.submit', $attempt) }}" method="POST" data-attempt-id="{{ $attempt->id }}">
            @csrf
            @if ($errors->any())
                <div class="p-4 text-sm border rounded-xl border-rose-200 bg-rose-50 text-rose-800" role="alert">{{ $errors->first() }}</div>
            @endif

            @foreach ($questions as $index => $question)
                @php($answer = $answers->get($question['id']))
                <section id="question-{{ $question['id'] }}" class="p-5 space-y-4 question-card el-card sm:p-6 scroll-mt-40" data-question-id="{{ $question['id'] }}" data-type="{{ $question['question_type'] }}" data-save-url="{{ route('e-learning-karyawan.assessments.save', ['attempt' => $attempt, 'question' => $question['id']]) }}">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-base font-bold leading-6 text-slate-900">{{ $index + 1 }}. {{ $question['question_text'] }}</h2>
                        <span class="px-2.5 py-1 text-xs font-semibold border rounded-lg shrink-0 border-slate-200 bg-slate-50 text-slate-600 tabular-nums">{{ $question['points'] }} poin</span>
                    </div>

                    @if ($question['question_type'] === 'multiple_choice')
                        <div class="space-y-2.5">
                            @foreach ($question['options'] as $option)
                                <label class="flex min-h-[48px] cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3.5 transition hover:border-[#0D9488] has-[:checked]:border-[#0B6B2E] has-[:checked]:bg-emerald-50/70">
                                    <input class="w-5 h-5 answer-input accent-[#0B6B2E]" type="radio" name="answer-{{ $question['id'] }}" value="{{ $option['id'] }}" @checked((int) $answer?->selected_option_id === (int) $option['id'])>
                                    <span class="text-sm font-medium text-slate-800">{{ $option['option_text'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    @elseif ($question['question_type'] === 'essay')
                        <textarea class="w-full answer-input min-h-36 el-textarea" maxlength="20000" placeholder="Tulis jawaban Anda dengan lengkap...">{{ $answer?->essay_answer }}</textarea>
                    @else
                        <div class="p-4 border-2 border-dashed rounded-xl border-slate-300 bg-slate-50">
                            <label class="block text-sm font-semibold text-slate-800">Pilih lampiran jawaban (maks. 5 MB)</label>
                            <input class="block w-full mt-3 text-sm answer-input min-h-[44px] file:mr-3 file:min-h-[44px] file:rounded-xl file:border-0 file:bg-emerald-50 file:px-4 file:font-semibold file:text-[#0B6B2E]" type="file" accept=".pdf,.xlsx,.xls,.docx,.jpg,.jpeg,.png">
                            <p class="mt-2 text-xs text-slate-500">Format yang didukung: PDF, Excel, Word, JPG, atau PNG.</p>
                            @if ($answer?->file_path)
                                <p class="mt-2 text-xs font-semibold text-[#0B6B2E]">Lampiran tersimpan.</p>
                            @endif
                        </div>
                    @endif

                    <p class="text-xs font-medium save-message text-slate-500" aria-live="polite">{{ $answer ? 'Tersimpan otomatis' : 'Belum dijawab' }}</p>
                </section>
            @endforeach

            <div class="fixed inset-x-0 bottom-0 z-30 p-3 border-t border-slate-200 bg-white/95 backdrop-blur sm:sticky sm:bottom-3 sm:rounded-2xl sm:border sm:shadow-sm">
                <button type="submit" class="w-full el-btn el-btn-primary">Kumpulkan Tes</button>
            </div>
        </form>
    </main>

    <script>
        (() => {
            const form = document.getElementById('assessment-form');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const cards = [...form.querySelectorAll('.question-card')];
            const dirty = new Set();
            const timers = new Map();
            const inFlight = new Map();
            const versions = new Map();
            const status = document.getElementById('autosave-status');
            const submitButton = form.querySelector('button[type="submit"]');
            const expiredSessionKey = `assessment-expired-${form.dataset.attemptId}`;
            let isSubmitting = false;
            let isTimerExpired = false;

            const markNavSaved = (questionId) => {
                const nav = document.querySelector(`.question-nav-button[data-question-target="question-${questionId}"]`);
                if (nav) {
                    nav.classList.remove('border-slate-200', 'bg-white', 'text-slate-700');
                    nav.classList.add('border-[#0B6B2E]', 'bg-emerald-50', 'text-[#0B6B2E]');
                }
            };

            const refreshProgress = () => {
                const savedCount = cards.length - dirty.size;
                document.getElementById('question-progress').textContent = `${savedCount} / ${cards.length} tersimpan`;
                document.getElementById('progress-bar').style.width = `${cards.length ? savedCount / cards.length * 100 : 100}%`;
            };
            const setStatus = (label, color) => {
                status.textContent = label;
                status.className = `text-xs font-semibold ${color}`;
            };
            const answerPayload = card => {
                const data = new FormData();
                const questionId = card.dataset.questionId;
                data.append('question_id', questionId);
                if (card.dataset.type === 'multiple_choice') {
                    const selected = card.querySelector('input[type="radio"]:checked');
                    if (!selected) return null;
                    data.append('selected_option_id', selected.value);
                } else if (card.dataset.type === 'essay') {
                    const answer = card.querySelector('textarea.answer-input').value;
                    if (!answer.trim()) return null;
                    data.append('essay_answer', answer);
                } else {
                    const file = card.querySelector('input[type="file"].answer-input').files[0];
                    if (!file) return null;
                    data.append('file', file);
                }
                return data;
            };
            const saveCard = async card => {
                const id = card.dataset.questionId;
                if (inFlight.has(id)) {
                    const previousSucceeded = await inFlight.get(id);
                    if (!previousSucceeded) return false;
                    if (!dirty.has(id)) return true;
                }
                const payload = answerPayload(card);
                if (!payload) return !dirty.has(id);
                const version = versions.get(id) || 0;
                const message = card.querySelector('.save-message');
                message.textContent = 'Menyimpan...';
                setStatus('Menyimpan...', 'text-amber-700');
                refreshProgress();

                const request = (async () => {
                    let networkFailure = false;
                    try {
                        let response;
                        try {
                            response = await fetch(card.dataset.saveUrl, {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                                body: payload,
                            });
                        } catch (error) {
                            networkFailure = true;
                            throw error;
                        }
                        if (!response.ok) {
                            const raw = await response.text();
                            let detail = '';
                            const contentType = response.headers.get('content-type') || '';
                            try {
                                if (contentType.includes('application/json')) {
                                    const body = JSON.parse(raw);
                                    detail = Object.values(body.errors || {}).flat()[0] || body.message || '';
                                }
                            } catch (_) { /* fall back to text below */ }
                            if (!detail && raw.trim()) {
                                const parsed = new DOMParser().parseFromString(raw, 'text/html');
                                detail = (parsed.body?.innerText || parsed.body?.textContent || raw).replace(/\s+/g, ' ').trim().slice(0, 240);
                            }
                            throw new Error(detail || `HTTP ${response.status} ${response.statusText}`);
                        }
                        const saved = await response.json();
                        if (saved.saved !== true) throw new Error('Server tidak mengonfirmasi penyimpanan jawaban.');
                        if ((versions.get(id) || 0) === version) {
                            dirty.delete(id);
                            message.textContent = 'Tersimpan';
                            markNavSaved(id);
                        }
                        return true;
                    } catch (error) {
                        if (!navigator.onLine || networkFailure) {
                            message.textContent = 'Menunggu koneksi. Jawaban akan dicoba simpan kembali saat tersambung.';
                            setStatus('Menunggu koneksi...', 'text-amber-700');
                        } else {
                            message.textContent = `Gagal menyimpan: ${error.message}`;
                            setStatus(`Gagal menyimpan: ${error.message}`, 'text-rose-700');
                            if (window.elToast) {
                                window.elToast(`Gagal menyimpan soal: ${error.message}`, 'error');
                            }
                        }
                        return false;
                    } finally {
                        inFlight.delete(id);
                        refreshProgress();
                    }
                })();
                inFlight.set(id, request);
                const succeeded = await request;
                if (succeeded && dirty.has(id)) return saveCard(card);
                if (succeeded && dirty.size === 0) setStatus('Tersimpan', 'text-[#0B6B2E]');
                return succeeded;
            };
            const scheduleSave = (card, delay = 600) => {
                const id = card.dataset.questionId;
                dirty.add(id);
                versions.set(id, (versions.get(id) || 0) + 1);
                clearTimeout(timers.get(id));
                timers.set(id, setTimeout(() => {
                    timers.delete(id);
                    saveCard(card);
                }, delay));
                setStatus('Menyimpan...', 'text-amber-700');
                refreshProgress();
            };

            cards.forEach(card => card.querySelectorAll('.answer-input').forEach(input => {
                if (input.type === 'radio' || input.type === 'file') {
                    input.addEventListener('change', () => scheduleSave(card, 0));
                } else {
                    input.addEventListener('input', () => scheduleSave(card, 600));
                    input.addEventListener('blur', () => scheduleSave(card, 0));
                }
            }));
            document.querySelectorAll('.question-nav-button').forEach(button => {
                button.addEventListener('click', () => document.getElementById(button.dataset.questionTarget)?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            });
            window.addEventListener('online', () => cards.filter(card => dirty.has(card.dataset.questionId)).forEach(saveCard));
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (isSubmitting) return;
                isSubmitting = true;
                submitButton.disabled = true;
                submitButton.textContent = 'Menyimpan jawaban...';
                if (isTimerExpired) {
                    for (const timer of timers.values()) clearTimeout(timer);
                    timers.clear();
                    await Promise.all([...inFlight.values()]);
                    setStatus('Waktu habis. Mengumpulkan jawaban yang sudah tersimpan...', 'text-rose-700');
                    HTMLFormElement.prototype.submit.call(form);
                    return;
                }
                for (const [id, timer] of timers) clearTimeout(timer);
                timers.clear();

                const results = await Promise.all(cards.filter(card => dirty.has(card.dataset.questionId)).map(saveCard));
                if (results.some(result => !result) || dirty.size > 0) {
                    isSubmitting = false;
                    submitButton.disabled = false;
                    submitButton.textContent = 'Kumpulkan Tes';
                    setStatus('Gagal menyimpan. Periksa koneksi lalu coba lagi.', 'text-rose-700');
                    return;
                }

                setStatus('Mengumpulkan tes...', 'text-[#0B6B2E]');
                HTMLFormElement.prototype.submit.call(form);
            });

            const timer = document.getElementById('countdown');
            if (timer && timer.dataset.expiresAt) {
                const expiresAt = Number(timer.dataset.expiresAt);
                const tick = () => {
                    const remaining = Math.max(0, expiresAt - Math.floor(Date.now() / 1000));
                    const minutes = Math.floor(remaining / 60), seconds = remaining % 60;
                    timer.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                    if (remaining <= 60 && remaining > 0) {
                        timer.classList.remove('text-slate-900', 'border-slate-200', 'bg-slate-50');
                        timer.classList.add('text-rose-700', 'border-rose-200', 'bg-rose-50');
                    }
                    if (remaining === 0) {
                        if (sessionStorage.getItem(expiredSessionKey) === '1') {
                            setStatus('Waktu tes habis. Kirim jawaban tersimpan secara manual.', 'text-rose-700');
                            return;
                        }
                        sessionStorage.setItem(expiredSessionKey, '1');
                        isTimerExpired = true;
                        if (!isSubmitting) form.requestSubmit(submitButton);
                        return;
                    }
                    setTimeout(tick, 1000);
                };
                tick();
            }
            refreshProgress();
        })();
    </script>
</x-app-layout>
