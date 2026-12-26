@forelse($todayPresensis as $item)
                        @php
                        $colorMap = [
                        'CHECK_IN' => [
                        'bg' => 'bg-green-100',
                        'text' => 'text-green-600',
                        'badge' => 'bg-green-100
                        text-green-800',
                        ],
                        'CHECK_OUT' => [
                        'bg' => 'bg-red-100',
                        'text' => 'text-red-600',
                        'badge' => 'bg-red-100
                        text-red-800',
                        ],
                        'ISTIRAHAT_IN' => [
                        'bg' => 'bg-yellow-100',
                        'text' => 'text-yellow-600',
                        'badge' => 'bg-yellow-100 text-yellow-800',
                        ],
                        'ISTIRAHAT_OUT' => [
                        'bg' => 'bg-blue-100',
                        'text' => 'text-blue-600',
                        'badge' => 'bg-blue-100
                        text-blue-800',
                        ],
                        ];
                        $color = $colorMap[$item->status] ?? [
                        'bg' => 'bg-gray-100',
                        'text' => 'text-gray-600',
                        'badge' => 'bg-gray-100 text-gray-800',
                        ];
                        @endphp
                        <div class="flex items-center justify-between px-4 py-3
                            {{ !$loop->last ? 'border-b border-gray-100' : '' }}">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center {{ $color['bg'] }}">
                                    <svg class="w-4 h-4 {{ $color['text'] }}" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        @if ($item->status === 'CHECK_IN')
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                                        @elseif($item->status === 'CHECK_OUT')
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                        @elseif($item->status === 'ISTIRAHAT_IN')
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        @else
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        @endif
                                    </svg>
                                </div>

                                <div>
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $color['badge'] }}">
                                        {{ str_replace('_', ' ', $item->status) }}
                                    </span>
                                    @if ($item->branch)
                                    <p class="mt-1 text-xs text-gray-500">
                                        {{ $item->branch->name }}
                                        @if ($item->jarak)
                                        <span class="ml-2">({{ $item->jarak_formatted }} dari
                                            kantor)</span>
                                        @endif
                                    </p>
                                    @endif
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-medium text-gray-900">
                                    {{ \Carbon\Carbon::parse($item->jam)->format('H:i:s') }}
                                </p>
                                <p class="text-xs text-gray-500">
                                    {{ \Carbon\Carbon::parse($item->jam)->format('d M Y') }}
                                </p>
                            </div>
                        </div>
                        @empty
                        <div class="px-4 py-8 text-center">
                            <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <p class="text-sm text-gray-400">Belum ada absensi hari ini</p>
                            <p class="mt-1 text-xs text-gray-300">Silakan lakukan absensi menggunakan tombol di
                                bawah
                            </p>
                        </div>
                        @endforelse
