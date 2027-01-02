                {{-- TUGAS TAMBAHAN --}}
                <div class="p-4 bg-white border border-gray-200 shadow-sm rounded-2xl sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                        <x-kpi.section-heading title="Tugas Tambahan" icon="task" tone="neutral" />

                        <x-modal-sheet title="Catat Tugas Tambahan">
                            <x-slot:trigger>
                                <button type="button" @click="open = true"
                                    class="px-4 py-2 text-xs font-semibold text-white transition-colors bg-gray-800 rounded-lg hover:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2">
                                    + Tambah
                                </button>
                            </x-slot:trigger>
                            <x-self-record-form />
                        </x-modal-sheet>
                    </div>

                    <div class="divide-y divide-gray-100">
                        @forelse ($selfRecordAssignees as $assignee)
                            @php $entry = $assignee->entries->first(); @endphp
                            <div class="py-4 first:pt-0 last:pb-0">
                                <p class="text-sm font-semibold leading-6 text-gray-800 break-words">{{ $assignee->task->title }}</p>
                                <p class="mt-1 text-xs leading-5 text-gray-500">
                                    {{ $assignee->task->created_at->format('d M Y') }} ·
                                    @if ($entry)
                                        @if ($assignee->task->tracking_mode === 'checklist')
                                            {{ $entry->value_checklist ? '✅ Selesai' : '⚪ Belum' }}
                                        @elseif ($assignee->task->tracking_mode === 'text')
                                            {{ \Illuminate\Support\Str::limit((string) $entry->value_text, 80) }}
                                        @else
                                            {{ $assignee->task->formatValue($entry->value_number) }}
                                        @endif
                                    @endif
                                </p>

                                @if ($assignee->canEditSelfRecord() || $assignee->canDeleteSelfRecord())
                                    <div class="flex flex-wrap items-center gap-2 mt-3">
                                        @if ($assignee->canEditSelfRecord())
                                            <x-modal-sheet title="Ubah Tugas Tambahan">
                                                <x-slot:trigger>
                                                    <button type="button" @click="open = true"
                                                        class="px-3 py-2 text-xs font-semibold text-white transition-colors bg-teal-600 rounded-lg hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2">
                                                        Edit
                                                    </button>
                                                </x-slot:trigger>
                                                <x-self-record-form :assignee="$assignee" />
                                            </x-modal-sheet>
                                        @endif

                                        @if ($assignee->canDeleteSelfRecord())
                                            <form method="POST"
                                                action="{{ route('tasks.self-record.destroy', $assignee) }}"
                                                onsubmit="return confirm('Hapus tugas tambahan ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="px-3 py-2 text-xs font-semibold text-red-700 transition-colors border border-red-100 rounded-lg bg-red-50 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="px-4 py-12 text-sm text-center text-gray-500 border border-dashed border-gray-200 bg-gray-50 rounded-xl">Belum ada catatan.</p>
                        @endforelse
                    </div>

                    @if ($selfRecordAssignees->hasPages())
                        <div class="pt-4 mt-4 overflow-x-auto text-xs border-t border-gray-100">
                            {{ $selfRecordAssignees->links() }}
                        </div>
                    @endif
                </div>
