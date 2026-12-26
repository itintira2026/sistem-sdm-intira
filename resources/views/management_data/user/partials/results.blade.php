                    {{-- <div class="overflow-x-auto">
                        <table class="w-full"> --}}
                    <div class="relative w-full overflow-x-auto md:overflow-x-visible custom-scrollbar">
                        <table class="w-full text-sm min-w-max whitespace-nowrap">
                            <thead>
                                <tr class="border-b border-gray-200">
                                    <th class="px-4 py-4 text-sm font-semibold text-left text-gray-600 uppercase">Nama
                                    </th>
                                    <th class="px-4 py-4 text-sm font-semibold text-left text-gray-600 uppercase">Cabang
                                    </th>
                                    <th class="px-4 py-4 text-sm font-semibold text-left text-gray-600 uppercase">Role
                                    </th>
                                    <th class="px-4 py-4 text-sm font-semibold text-left text-gray-600 uppercase">Status
                                    </th>
                                    <th class="px-4 py-4 text-sm font-semibold text-left text-gray-600 uppercase">Dibuat
                                    </th>
                                    <th class="px-4 py-4 text-sm font-semibold text-left text-gray-600 uppercase">Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $userList = isset($users) ? $users : [];
                                @endphp

                                @forelse($userList as $user)
                                    @php
                                        $userName = $user->name ?? 'Unknown';
                                        $userEmail = $user->email ?? '-';
                                        $userInitials = strtoupper(substr($userName, 0, 2));
                                        $userActive = isset($user->is_active) ? $user->is_active : false;
                                        $userRoles = $user->roles ?? collect();
                                        $userCreated = isset($user->created_at)
                                            ? $user->created_at->format('d M Y')
                                            : '-';
                                    @endphp

                                    <tr class="border-b border-gray-100 hover:bg-gray-50">
                                        <td class="px-4 py-4">
                                            <div class="flex items-center gap-3">
                                                <div
                                                    class="flex items-center justify-center w-10 h-10 font-semibold text-teal-600 bg-teal-100 rounded-full">
                                                    {{ $userInitials }}
                                                </div>
                                                <div>
                                                    <div class="font-medium text-gray-700">{{ $userName }}</div>
                                                    <div class="text-sm text-gray-500">{{ $userEmail }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        {{-- <td class="px-4 py-4">
                                            <span class="px-3 py-1 text-sm text-gray-600 bg-gray-100 rounded">
                                                {{ $user->branch->name ?? 'Tidak ada cabang' }}
                                            </span>
                                        </td> --}}
                                        <td class="px-4 py-4">
                                            <span class="px-3 py-1 text-sm text-gray-600 bg-gray-100 rounded">
                                                {{ $user->displayBranchName() }}
                                            </span>
                                        </td>

                                        <td class="px-4 py-4">
                                            @if ($userRoles->isNotEmpty())
                                                <span class="px-3 py-1 text-sm text-blue-700 bg-blue-100 rounded">
                                                    {{ $userRoles->first()->name }}
                                                </span>
                                            @else
                                                <span class="px-3 py-1 text-sm text-gray-600 bg-gray-100 rounded">
                                                    Tidak ada role
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-4">
                                            @if ($userActive)
                                                <span
                                                    class="inline-flex items-center gap-1 px-3 py-1 text-sm font-medium text-green-700 bg-green-100 rounded">
                                                    <span class="w-2 h-2 bg-green-500 rounded-full"></span>
                                                    Aktif
                                                </span>
                                            @else
                                                <span
                                                    class="px-3 py-1 text-sm font-medium text-red-700 bg-red-100 rounded">
                                                    Tidak Aktif
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-4 text-gray-700">
                                            {{ $userCreated }}
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="relative inline-block text-left dropdown-container">
                                                <button type="button" onclick="toggleDropdown({{ $user->id }})"
                                                    class="text-gray-400 hover:text-gray-600 focus:outline-none">
                                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                                        <path
                                                            d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                    </svg>
                                                </button>

                                                <div id="dropdown-{{ $user->id }}"
                                                    class="fixed z-50 hidden w-48 bg-white rounded-lg shadow-lg ring-1 ring-black ring-opacity-5">
                                                    <div class="py-1">
                                                        <a href="{{ route('users.show', $user->id) }}"
                                                            class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                            </svg>
                                                            Detail
                                                        </a>

                                                        @if ($userActive)
                                                            <form action="{{ route('users.deactivate', $user->id) }}"
                                                                method="POST">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button type="submit"
                                                                    class="flex items-center w-full gap-2 px-4 py-2 text-sm text-left text-gray-700 hover:bg-gray-100">
                                                                    <svg class="w-4 h-4" fill="none"
                                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round" stroke-width="2"
                                                                            d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                                                    </svg>
                                                                    Nonaktifkan
                                                                </button>
                                                            </form>
                                                        @else
                                                            <form action="{{ route('users.activate', $user->id) }}"
                                                                method="POST">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button type="submit"
                                                                    class="flex items-center w-full gap-2 px-4 py-2 text-sm text-left text-gray-700 hover:bg-gray-100">
                                                                    <svg class="w-4 h-4" fill="none"
                                                                        stroke="currentColor" viewBox="0 0 24 24">
                                                                        <path stroke-linecap="round"
                                                                            stroke-linejoin="round" stroke-width="2"
                                                                            d="M5 13l4 4L19 7" />
                                                                    </svg>
                                                                    Aktifkan
                                                                </button>
                                                            </form>
                                                        @endif

                                                        <a href="{{ route('users.edit', $user->id) }}"
                                                            class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                            </svg>
                                                            Edit
                                                        </a>

                                                        <form action="{{ route('users.destroy', $user->id) }}"
                                                            method="POST"
                                                            onsubmit="return confirm('Apakah Anda yakin ingin menghapus pengguna ini?');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit"
                                                                class="flex items-center w-full gap-2 px-4 py-2 text-sm text-left text-red-600 hover:bg-gray-100">
                                                                <svg class="w-4 h-4" fill="none"
                                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round"
                                                                        stroke-linejoin="round" stroke-width="2"
                                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                </svg>
                                                                Hapus
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-8 text-center text-gray-500">
                                            Tidak ada data pengguna
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if (isset($users) && method_exists($users, 'links'))
                        <div class="mt-6" data-live-pagination>
                            {{ $users->links() }}
                        </div>
                    @endif
