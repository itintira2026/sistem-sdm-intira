                    <div class="relative w-full overflow-x-auto custom-scrollbar">
                        <table class="w-full text-sm min-w-max whitespace-nowrap">
                            <thead>
                                <tr class="border-b border-gray-200">
                                    <th class="px-4 py-4 min-w-[180px] text-left text-gray-600 uppercase">Nama</th>
                                    <th class="px-4 py-4 min-w-[140px] text-left text-gray-600 uppercase">Status</th>
                                    <th class="px-4 py-4 min-w-[320px] text-left text-gray-600 uppercase">Jam Presensi
                                    </th>
                                    <th class="px-4 py-4 min-w-[160px] text-left text-gray-600 uppercase">Telat</th>
                                    <th class="px-4 py-4 min-w-[80px] text-left text-gray-600 uppercase">Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                @foreach ($users as $row)
                                    <tr class="border-t">
                                        <td class="px-4 py-3">{{ $row->name ?? '-' }}</td>
                                        <td class="px-4 py-3">
                                            @if ($row->presensi_status === 'LENGKAP')
                                                <span
                                                    class="px-2 py-1 text-green-700 bg-green-100 rounded">Lengkap</span>
                                            @elseif ($row->presensi_status === 'SAKIT')
                                                <span class="px-2 py-1 text-red-700 bg-red-100 rounded">Sakit</span>
                                            @elseif ($row->presensi_status === 'IZIN_CUTI')
                                                <span
                                                    class="px-2 py-1 text-blue-700 bg-blue-100 rounded">Izin/Cuti</span>
                                            @elseif ($row->presensi_status === 'BELUM_ABSEN')
                                                <span class="px-2 py-1 text-gray-700 bg-gray-200 rounded">Belum
                                                    Absen</span>
                                            @else
                                                <span class="px-2 py-1 text-yellow-700 bg-yellow-100 rounded">Tidak
                                                    Lengkap</span>
                                            @endif
                                        </td>

                                        <td class="px-4 py-3 text-xs whitespace-nowrap">
                                            CI: {{ $row->presensi_jam['CHECK_IN'] ?? '-' }} |
                                            IO: {{ $row->presensi_jam['ISTIRAHAT_OUT'] ?? '-' }} |
                                            II: {{ $row->presensi_jam['ISTIRAHAT_IN'] ?? '-' }} |
                                            CO: {{ $row->presensi_jam['CHECK_OUT'] ?? '-' }}
                                        </td>

                                        <td class="px-4 py-3">
                                            @if (count($row->presensi_telat))
                                                <span class="text-red-600">
                                                    {{ implode(', ', $row->presensi_telat) }}
                                                </span>
                                            @else
                                                -
                                            @endif
                                        </td>

                                        <td class="px-4 py-3">
                                            <div class="relative inline-block text-left">
                                                <button type="button" onclick="toggleDropdown({{ $row->id }})"
                                                    class="text-gray-400 hover:text-gray-600">
                                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                        <path
                                                            d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                    </svg>
                                                </button>

                                                <div id="dropdown-{{ $row->id }}"
                                                    class="fixed z-50 hidden w-48 bg-white rounded-lg shadow-lg ring-1 ring-black ring-opacity-5">
                                                    <div class="py-1">
                                                        <a href="{{ route('presensi.show', $row->id) }}"
                                                            class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                            </svg>
                                                            Detail
                                                        </a>

                                                        <form action="{{ route('presensi.izin', $row->id) }}"
                                                            method="POST" class="inline">
                                                            @csrf
                                                            <input type="hidden" name="tanggal"
                                                                value="{{ request('tanggal', now()->toDateString()) }}">
                                                            <button type="submit"
                                                                onclick="return confirm('Yakin input izin/cuti untuk {{ $row->name }}?')"
                                                                class="flex items-center w-full gap-2 px-4 py-2 text-sm text-left text-gray-700 hover:bg-gray-100">
                                                                <svg class="w-4 h-4" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round"
                                                                        stroke-linejoin="round" stroke-width="2"
                                                                        d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                                </svg>
                                                                Cuti/Izin
                                                            </button>
                                                        </form>

                                                        <form action="{{ route('presensi.sakit', $row->id) }}"
                                                            method="POST" class="inline">
                                                            @csrf
                                                            <input type="hidden" name="tanggal"
                                                                value="{{ request('tanggal', now()->toDateString()) }}">
                                                            <button type="submit"
                                                                onclick="return confirm('Yakin input sakit untuk {{ $row->name }}?')"
                                                                class="flex items-center w-full gap-2 px-4 py-2 text-sm text-left text-gray-700 hover:bg-gray-100">
                                                                <svg class="w-4 h-4" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round"
                                                                        stroke-linejoin="round" stroke-width="2"
                                                                        d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
                                                                </svg>
                                                                Sakit
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        <div class="mt-6" data-live-pagination>
                            {{ $users->withQueryString()->links() }}
                        </div>
                    </div>
