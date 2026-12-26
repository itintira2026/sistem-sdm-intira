@php
    // Kelompok role yang dipakai berulang (sesuai middleware di routes/web.php)
    $dir = 'direktur_utama|direktur_bisnis|direktur_operasional';
@endphp

<div x-data="{
    sidebarOpen: false,
    desktopOpen: true,
    isMobile: window.innerWidth < 1024
}" @resize.window="isMobile = window.innerWidth < 1024"
    class="app-shell flex h-screen overflow-hidden bg-gray-100">

    <!-- Mobile Overlay -->
    <div x-show="sidebarOpen && isMobile" @click="sidebarOpen = false"
        x-transition:enter="transition-opacity ease-linear duration-300" x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity ease-linear duration-300"
        x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-40 bg-gray-600 bg-opacity-75 lg:hidden">
    </div>

    <!-- Sidebar -->
    <aside
        :class="{
            'translate-x-0': sidebarOpen || !isMobile,
            '-translate-x-full': !sidebarOpen && isMobile,
            'w-64': desktopOpen && !isMobile,
            'w-20': !desktopOpen && !isMobile
        }"
        class="app-sidebar fixed inset-y-0 left-0 z-50 flex flex-col w-64 transition-all duration-300 bg-white border-r border-gray-200 lg:static lg:translate-x-0">

        <!-- Logo & Toggle -->
        <div class="flex items-center justify-between h-16 px-4 border-b border-gray-200 shrink-0">
            <a href="{{ route('dashboard') }}" class="flex items-center space-x-2" x-show="desktopOpen || isMobile">
                <img src="{{ asset('assets/logo-kspps.png') }}" alt="KSPP Syariah Intira — Inovasi Pasti Nusantara" class="block w-auto h-9">
            </a>

            <!-- Desktop Toggle -->
            <button @click="desktopOpen = !desktopOpen"
                class="hidden p-2 text-gray-500 rounded-lg lg:block hover:bg-gray-100">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        :d="desktopOpen ? 'M11 19l-7-7 7-7m8 14l-7-7 7-7' : 'M13 5l7 7-7 7M5 5l7 7-7 7'" />
                </svg>
            </button>

            <!-- Mobile Close -->
            <button @click="sidebarOpen = false" class="p-2 text-gray-500 rounded-lg lg:hidden hover:bg-gray-100">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Menu Items -->
        <nav class="flex-1 px-2 py-4 space-y-1 overflow-y-auto">

            {{-- ======================= DASHBOARD ======================= --}}
            <x-sidebar.link :href="route('dashboard')" icon="home" :active="request()->routeIs('dashboard')">
                Dashboard
            </x-sidebar.link>

            {{-- ======================= SAYA (semua role) ======================= --}}
            <x-sidebar.section title="Saya" />

            <x-sidebar.link :href="route('gaji-saya.show')" icon="cash" :active="request()->routeIs('gaji-saya.*')">
                Gaji Saya
            </x-sidebar.link>
            <x-sidebar.link :href="route('absensi.index')" icon="location-marker" :active="request()->routeIs('absensi.*', 'presensi-karyawan.*')">
                Presensi Online
            </x-sidebar.link>
            @php
                $elPerms = app(\App\Services\ELearning\ELearningPermissionService::class);
                $elUser = Auth::user();
            @endphp
            <x-sidebar.group icon="academic-cap" label="E-Learning Karyawan" :active="request()->routeIs('e-learning-karyawan.*')">
                <x-sidebar.link sub :href="route('e-learning-karyawan.learn.index')" icon="book-open" :active="request()->routeIs('e-learning-karyawan.learn.*')">
                    Belajar Saya
                </x-sidebar.link>
                <x-sidebar.link sub :href="route('e-learning-karyawan.certificates.index')" icon="badge-check" :active="request()->routeIs('e-learning-karyawan.certificates.*')">
                    Riwayat &amp; Sertifikat Saya
                </x-sidebar.link>
                @if ($elPerms->canViewMonitoring($elUser))
                    <x-sidebar.link sub :href="route('e-learning-karyawan.monitoring.index')" icon="chart-bar" :active="request()->routeIs('e-learning-karyawan.monitoring.*')">
                        Monitoring Tim &amp; Lapangan
                    </x-sidebar.link>
                @endif
                @if ($elPerms->canAccessAssignmentWorkspace($elUser))
                    <x-sidebar.link sub :href="route('e-learning-karyawan.assignments.index')" icon="clipboard-check" :active="request()->routeIs('e-learning-karyawan.assignments.*')">
                        Penugasan &amp; Koreksi Esai
                    </x-sidebar.link>
                @endif
                @if ($elPerms->canAccessModuleBank($elUser))
                    <x-sidebar.link sub :href="route('e-learning-karyawan.modules.index')" icon="collection" :active="request()->routeIs('e-learning-karyawan.modules.*')">
                        Bank Materi &amp; Soal
                    </x-sidebar.link>
                    <x-sidebar.link sub :href="route('e-learning-karyawan.courses.index')" icon="flag" :active="request()->routeIs('e-learning-karyawan.courses.*')">
                        Event / Course Besar
                    </x-sidebar.link>
                @endif
                @if ($elPerms->isSuperadminOrHr($elUser) || $elUser->hasAnyRole(array_merge(\App\Services\ELearning\ELearningPermissionService::TOP_LEADERSHIP_ROLES, ['kadiv', 'korwil'])))
                    <x-sidebar.link sub :href="route('e-learning-karyawan.certificates.verify')" icon="shield-check" :active="request()->routeIs('e-learning-karyawan.certificates.verify')">
                        Verifikasi Sertifikat
                    </x-sidebar.link>
                @endif
                @if ($elUser->hasRole('superadmin'))
                    <x-sidebar.link sub :href="route('superadmin.e-learning-lampiran.index')" icon="trash" :active="request()->routeIs('superadmin.e-learning-lampiran.*')">
                        Pembersihan Lampiran
                    </x-sidebar.link>
                @endif
            </x-sidebar.group>
            <x-sidebar.link :href="route('tasks.my-tasks')" icon="clipboard-check" :active="request()->routeIs('tasks.my-tasks')">
                Tugas Saya
            </x-sidebar.link>
            <x-sidebar.link :href="route('tasks.my-kpi')" icon="chart-bar" :active="request()->routeIs('tasks.my-kpi')">
                KPI Saya
            </x-sidebar.link>
            {{-- Route panduan-sistem hanya butuh login, jadi tampil untuk semua --}}
            <x-sidebar.link :href="route('panduan-sistem.index')" icon="book-open" :active="request()->routeIs('panduan-sistem.*')">
                Panduan Sistem
            </x-sidebar.link>

            {{-- ======================= TUGAS & KPI ======================= --}}
            @role('manager|korwil|kadiv|ketua|' . $dir . '|superadmin|staff|owner')
                <x-sidebar.section title="Tugas & KPI" />

                @role('manager|korwil|kadiv|ketua|' . $dir . '|superadmin')
                    <x-sidebar.group icon="clipboard-list" label="KPI Tugas" :active="request()->routeIs(
                        'tasks.create',
                        'tasks.assigned',
                        'tasks.supervisor',
                        'task-approve-queue.*',
                    )">
                        @role('ketua|' . $dir . '|kadiv|superadmin|korwil')
                            <x-sidebar.link sub :href="route('tasks.create')" icon="plus-circle" :active="request()->routeIs('tasks.create')">Bikin Tugas
                                KPI</x-sidebar.link>
                            <x-sidebar.link sub :href="route('tasks.assigned')" icon="scale" :active="request()->routeIs('tasks.assigned')">Tugas &amp; Bobot
                                Personal</x-sidebar.link>
                        @endrole
                        <x-sidebar.link sub :href="route('tasks.supervisor')" icon="star" :active="request()->routeIs('tasks.supervisor')">Isi Penilaian
                            Tim</x-sidebar.link>
                        <x-sidebar.link sub :href="route('task-approve-queue.index')" icon="badge-check" :active="request()->routeIs('task-approve-queue.*')">Penilaian
                            Tugas</x-sidebar.link>
                    </x-sidebar.group>
                @endrole
            <!-- Dashboard -->
            <a href="{{ route('dashboard') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('dashboard') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                </svg>
                <span x-show="desktopOpen || isMobile" class="transition-all duration-200">Dashboard</span>
            </a>

            {{-- ============================================================ --}}
            {{-- KARYAWAN (flat — dipakai semua orang)                          --}}
            {{-- ============================================================ --}}
            <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Karyawan</p>
            </div>

            <a href="{{ route('gaji-saya.show') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('gaji-saya.show') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span x-show="desktopOpen || isMobile">Gaji Saya</span>
            </a>

            <a href="{{ route('simpanan-saya.index') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('simpanan-saya.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <span x-show="desktopOpen || isMobile">Simpanan Saya</span>
            </a>

            {{-- <a href="{{ route('presensi-karyawan.index') }}" --}}
            <a href="{{ route('absensi.index') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('presensi-karyawan.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <span x-show="desktopOpen || isMobile">Presensi Online</span>
            </a>

            <a href="{{ route('e-learning-karyawan.index') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('e-learning-karyawan.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                </svg>
                <span x-show="desktopOpen || isMobile">E-Learning Karyawan</span>
            </a>

            {{-- ============================================================ --}}
            {{-- SISTEM TUGAS & KPI                                             --}}
            {{-- ============================================================ --}}
            <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Sistem Tugas & KPI
                </p>
            </div>

            {{-- Tugas Saya & KPI Saya — SEMUA orang punya ini, tetap flat --}}
            <a href="{{ route('tasks.my-tasks') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('tasks.my-tasks') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                </svg>
                <span x-show="desktopOpen || isMobile">Tugas Saya</span>
            </a>

            <a href="{{ route('tasks.my-kpi') }}"
                class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('tasks.my-kpi') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                    stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
                <span x-show="desktopOpen || isMobile">KPI Saya</span>
            </a>

                @role('ketua|' . $dir . '|kadiv|korwil|manager|superadmin|staff|owner')
                    <x-sidebar.link :href="route('tasks.team-drilldown')" icon="users" :active="request()->routeIs('tasks.team-drilldown', 'tasks.team-member-detail')">
                        KPI Tugas Tim
                    </x-sidebar.link>
                @endrole
            @endrole

            {{-- ======================= KPI HASIL & REKONSILIASI ======================= --}}
            @role('superadmin|kadiv|ketua|' . $dir . '|owner|staff|marketing|korwil|manager|fo')
                <x-sidebar.section title="KPI Hasil & Rekonsiliasi" />

                @role('superadmin|kadiv|ketua|' . $dir)
                    <x-sidebar.group icon="adjustments" label="KPI Hasil" :active="request()->routeIs(
                        'kpi-compositions.*',
                        'report-templates.*',
                        'user-templates.*',
                        'report-targets.*',
                        'person-targets.*',
                    )">
                        @role('kadiv|superadmin')
                            <x-sidebar.link sub :href="route('kpi-compositions.index')" icon="puzzle" :active="request()->routeIs('kpi-compositions.*') && request('role') !== 'kadiv'">Komposisi Tugas &amp;
                                Hasil</x-sidebar.link>
                        @endrole
                        @role('ketua|' . $dir)
                            <x-sidebar.link sub :href="route('kpi-compositions.index', ['role' => 'kadiv'])" icon="puzzle" :active="request()->routeIs('kpi-compositions.*') && request('role') === 'kadiv'">Komposisi KPI
                                Kadiv</x-sidebar.link>
                        @endrole
                        @role('kadiv|superadmin')
                            <x-sidebar.link sub :href="route('report-templates.index')" icon="template" :active="request()->routeIs('report-templates.*')">Template KPI Hasil -
                                Role</x-sidebar.link>
                        @endrole
                        @role('kadiv|superadmin|' . $dir)
                            <x-sidebar.link sub :href="route('user-templates.index')" icon="template" :active="request()->routeIs('user-templates.*')">Template KPI Hasil -
                                Orang</x-sidebar.link>
                        @endrole
                        @role('kadiv|superadmin')
                            <x-sidebar.link sub :href="route('report-targets.index')" icon="flag" :active="request()->routeIs('report-targets.*')">Target &amp; Nilai KPI
                                Hasil</x-sidebar.link>
                        @endrole
                        @role('kadiv|superadmin|' . $dir)
                            <x-sidebar.link sub :href="route('person-targets.index')" icon="flag" :active="request()->routeIs('person-targets.*')">Target &amp; Nilai per
                                Orang</x-sidebar.link>
                        @endrole
                    </x-sidebar.group>
                    </div>
                </div>
            @endrole

            {{-- ============================================================ --}}
            {{-- DROPDOWN: HR Management                                        --}}
            {{-- (User, Branch, Gaji, Manajemen Presensi, Foto Presensi, Foto Closing) --}}
            {{-- ============================================================ --}}
            @role('hr|superadmin')
                @php
                    $hrActive =
                        request()->routeIs('users.*') ||
                        request()->routeIs('branches.*') ||
                        request()->routeIs('gaji-pokok.*') ||
                        request()->routeIs('presensi.*') ||
                        request()->routeIs('foto-presensi.*') ||
                        request()->routeIs('foto-closing.*');
                @endphp

                <div x-data="{ hrOpen: {{ $hrActive ? 'true' : 'false' }} }">
                    <button type="button" @click="hrOpen = !hrOpen"
                        class="flex items-center w-full px-3 py-2 text-sm font-medium rounded-lg transition
            {{ $hrActive ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">

                        <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>

                        <span x-show="desktopOpen || isMobile" class="flex-1 text-left">HR Management</span>
                        <svg x-show="desktopOpen || isMobile"
                            class="flex-shrink-0 w-4 h-4 transition-transform duration-200"
                            :class="hrOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div x-show="hrOpen && (desktopOpen || isMobile)"
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 -translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 translate-y-0"
                        x-transition:leave-end="opacity-0 -translate-y-1"
                        class="mt-1 ml-4 pl-3 border-l-2 border-gray-100 space-y-0.5">

                        {{-- User --}}
                        <a href="{{ route('users.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition
                {{ request()->routeIs('users.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            User
                        </a>

                        {{-- Branch --}}
                        <a href="{{ route('branches.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition
                {{ request()->routeIs('branches.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            Branch
                        </a>

                        {{-- Gaji --}}
                        <a href="{{ route('gaji-pokok.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition
                {{ request()->routeIs('gaji-pokok.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            Gaji
                        </a>

                        {{-- Manajemen Presensi --}}
                        <a href="{{ route('presensi.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition
                {{ request()->routeIs('presensi.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                            Manajemen Presensi
                        </a>

                        {{-- Foto Presensi --}}
                        <a href="{{ route('foto-presensi.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition
                {{ request()->routeIs('foto-presensi.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Foto Presensi
                        </a>

                        {{-- Foto Closing --}}
                        <a href="{{ route('foto-closing.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition
                {{ request()->routeIs('foto-closing.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <svg class="flex-shrink-0 w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                            </svg>
                            Foto Closing
                        </a>
                    </div>
                </div>
            @endrole

            {{-- ============================================================ --}}
            {{-- Data Karyawan & Simpanan (Superadmin, HR, Finance)           --}}
            {{-- ============================================================ --}}
            @role('superadmin|hr|finance')
                <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                    <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Karyawan &amp; Simpanan</p>
                </div>

                <a href="{{ route('karyawan.index') }}"
                    class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('karyawan.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span x-show="desktopOpen || isMobile">Data Karyawan</span>
                </a>

                @php
                    $simpananActive = request()->routeIs('simpanan.*');
                @endphp

                <div x-data="{ simpananOpen: {{ $simpananActive ? 'true' : 'false' }} }">
                    <button type="button" @click="simpananOpen = !simpananOpen"
                        class="flex items-center w-full px-3 py-2 text-sm font-medium rounded-lg transition {{ $simpananActive ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                        <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span x-show="desktopOpen || isMobile" class="flex-1 text-left">Simpanan</span>
                        <svg x-show="desktopOpen || isMobile"
                            class="flex-shrink-0 w-4 h-4 transition-transform duration-200"
                            :class="simpananOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div x-show="simpananOpen && (desktopOpen || isMobile)"
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 -translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        class="mt-1 ml-4 pl-3 border-l-2 border-gray-100 space-y-0.5">
                        <a href="{{ route('simpanan.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition {{ request()->routeIs('simpanan.index') || request()->routeIs('simpanan.show') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            Saldo Karyawan
                        </a>
                        <a href="{{ route('simpanan.cashflow') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition {{ request()->routeIs('simpanan.cashflow') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            Arus Kas
                        </a>
                        {{-- Ditutup sementara, aktifkan kembali jika Sync Payroll dibutuhkan
                        <a href="{{ route('simpanan.sync.index') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition {{ request()->routeIs('simpanan.sync.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            Sync dari Payroll
                        </a>
                        --}}
                        @php
                            $pendingSimpananWd = \App\Models\SimpananWithdrawal::where('status', 'pending')->count();
                        @endphp
                        <a href="{{ route('simpanan.withdrawals.index') }}"
                            class="flex items-center justify-between gap-2 px-3 py-2 text-sm rounded-lg transition {{ request()->routeIs('simpanan.withdrawals.*') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            <span>Approval Penarikan</span>
                            @if ($pendingSimpananWd > 0)
                                <span class="px-1.5 py-0.5 text-[11px] font-bold text-white bg-red-600 rounded-full">
                                    {{ $pendingSimpananWd }}
                                </span>
                            @endif
                        </a>
                        <a href="{{ route('simpanan.settings') }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-sm rounded-lg transition {{ request()->routeIs('simpanan.settings') ? 'bg-teal-50 text-teal-700 font-medium' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-800' }}">
                            Pengaturan Akta
                        </a>
                    </div>
                </div>
            @endrole

            {{-- ============================================================ --}}
            {{-- Marketing                                                       --}}
            {{-- ============================================================ --}}
            @role('fo|marketing|superadmin')
                <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                    <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Marketing</p>
                </div>

                <a href="{{ route('daily-contents.index') }}"
                    class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('daily-contents.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" />
                    </svg>
                    <span x-show="desktopOpen || isMobile">Daily Content</span>
                </a>
            @endrole

            {{-- ============================================================ --}}
            {{-- Contact 90                                                      --}}
            {{-- ============================================================ --}}
            @role('marketing|superadmin')
                <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                    <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Contact 90</p>
                </div>

                <a href="{{ route('contact90.index') }}"
                    class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('contact90.index|contact90.create|contact90.edit') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span x-show="desktopOpen || isMobile">My Contacts</span>
                </a>

                @role('superadmin')
                    <a href="{{ route('contact90.manager.dashboard') }}"
                        class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('contact90.manager.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                        <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                        <span x-show="desktopOpen || isMobile">Manager - Contact 90</span>
                    </a>
                @endrole
            @endrole

            {{-- ============================================================ --}}
            {{-- Daily Reports                                                   --}}
            {{-- ============================================================ --}}
            @role('fo|manager|superadmin')
                <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                    <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Daily Reports</p>
                </div>

                <a href="{{ route('daily-reports.index') }}"
                    class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('daily-reports.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                    <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span x-show="desktopOpen || isMobile">Daily Reports</span>
                </a>

                @role('manager|superadmin')
                    <a href="{{ route('daily-reports.manager.dashboard') }}"
                        class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('daily-reports.manager.*') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                        <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                        <span x-show="desktopOpen || isMobile">Manager - Daily Reports</span>
                    </a>
                @endrole
            @endrole

            {{-- ============================================================ --}}
            {{-- Daily Reports FO                                                --}}
            {{-- LAPORAN FO & BISNIS (flat)                                     --}}
            {{-- (FO Dashboard, Validasi FO, Data Resmi & Rekonsiliasi)         --}}
            {{-- ============================================================ --}}
            @role('fo|manager|korwil|superadmin|marketing|owner|ketua|direktur_utama|direktur_bisnis|direktur_operasional|kadiv|staff')
                <div class="pt-2 pb-2 border-t border-gray-200" x-show="desktopOpen || isMobile">
                    <p class="px-3 mb-2 text-xs font-semibold tracking-wider text-gray-500 uppercase">Laporan FO & Bisnis
                    </p>
                </div>

                {{-- FO: dashboard upload --}}
                @role('fo')
                    <a href="{{ route('daily-reports-fo.index') }}"
                        class="flex items-center px-3 py-2 text-sm font-medium rounded-lg group {{ request()->routeIs('daily-reports-fo.index', 'daily-reports-fo.slot.*', 'daily-reports-fo.history') ? 'bg-teal-50 text-teal-700' : 'text-gray-700 hover:bg-gray-50' }}">
                        <svg class="flex-shrink-0 w-5 h-5" :class="{ 'mr-3': desktopOpen || isMobile }" fill="none"
                            stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span x-show="desktopOpen || isMobile">FO Dashboard</span>
                    </a>
                @endrole

                @role('superadmin|kadiv|owner|ketua|' . $dir . '|staff|marketing')
                    <x-sidebar.group icon="cloud-upload" label="Data Resmi" :active="request()->routeIs('data-resmi.*', 'rekonsiliasi.*')">
                        @role('kadiv|superadmin')
                            <x-sidebar.link sub :href="route('data-resmi.index')" icon="cloud-upload" :active="request()->routeIs('data-resmi.*')">Upload Data
                                Resmi</x-sidebar.link>
                        @endrole
                        <x-sidebar.link sub :href="route('rekonsiliasi.index')" icon="switch-horizontal"
                            :active="request()->routeIs('rekonsiliasi.*')">Rekonsiliasi</x-sidebar.link>
                    </x-sidebar.group>
                @endrole

                <x-sidebar.link :href="route('kpi-reconciliation.index')" icon="calculator" :active="request()->routeIs('kpi-reconciliation.*')">
                    Rekonsiliasi KPI Tugas &amp; Hasil
                </x-sidebar.link>
            @endrole

            {{-- ======================= OPERASIONAL FO ======================= --}}
            @role('fo|superadmin|manager|marketing|owner|ketua|' . $dir . '|kadiv|staff')
                <x-sidebar.section title="Operasional FO" />

                @role('fo|superadmin')
                    <x-sidebar.link :href="route('daily-reports-fo.index')" icon="clock" :active="request()->routeIs(
                        'daily-reports-fo.index',
                        'daily-reports-fo.slot.*',
                        'daily-reports-fo.history',
                    )">
                        FO Dashboard
                    </x-sidebar.link>
                @endrole

                @role('manager|superadmin|marketing|owner|ketua|' . $dir . '|kadiv|staff')
                    <x-sidebar.link :href="route('validation.index')" icon="shield-check" :active="request()->routeIs('validation.*')">
                        Validasi FO
                    </x-sidebar.link>
                @endrole
            @endrole

            {{-- ======================= HR ======================= --}}
            @role('hr|superadmin')
                <x-sidebar.section title="HR" />

                <x-sidebar.group icon="user-group" label="HR Management" :active="request()->routeIs(
                    'users.*',
                    'branches.*',
                    'branchesusers.*',
                    'gaji-pokok.*',
                    'potongan.*',
                    'presensi.*',
                    'foto-presensi.*',
                    'foto-closing.*',
                )">
                    <x-sidebar.link sub :href="route('users.index')" icon="user" :active="request()->routeIs('users.*')">User</x-sidebar.link>
                    <x-sidebar.link sub :href="route('branches.index')" icon="office-building" :active="request()->routeIs('branches.*', 'branchesusers.*')">Branch</x-sidebar.link>
                    <x-sidebar.link sub :href="route('gaji-pokok.index')" icon="currency-dollar" :active="request()->routeIs('gaji-pokok.*', 'potongan.*')">Gaji</x-sidebar.link>
                    <x-sidebar.link sub :href="route('presensi.index')" icon="table" :active="request()->routeIs('presensi.*')">Manajemen
                        Presensi</x-sidebar.link>
                    <x-sidebar.link sub :href="route('foto-presensi.index')" icon="camera" :active="request()->routeIs('foto-presensi.*')">Foto Presensi</x-sidebar.link>
                    <x-sidebar.link sub :href="route('foto-closing.index')" icon="photograph" :active="request()->routeIs('foto-closing.*')">Foto
                        Closing</x-sidebar.link>
                </x-sidebar.group>
            @endrole

            {{-- ======================= ADMIN SISTEM ======================= --}}
            @role('superadmin|kadiv|marketing|ketua|' . $dir)
                <x-sidebar.section title="Admin Sistem" />
                @role('superadmin')
                    <x-sidebar.link :href="route('guide-modules.admin.index')" icon="book-open" :active="request()->routeIs('guide-modules.admin.*')">Modul Panduan</x-sidebar.link>
                @endrole

                {{-- Pengaturan KPI: Set Hari Kerja (superadmin, ketua, direktur); sisanya superadmin --}}
                @role('superadmin|ketua|' . $dir)
                    <x-sidebar.group icon="cog" label="Pengaturan KPI" :active="request()->routeIs(
                        'period-working-days.*',
                        'kpi-roles.*',
                        'divisions.*',
                        'superadmin.koreksi-data.*',
                    )">
                        <x-sidebar.link sub :href="route('period-working-days.index')" icon="calendar" :active="request()->routeIs('period-working-days.*')">Set Hari
                            Kerja</x-sidebar.link>
                        @role('superadmin')
                            <x-sidebar.link sub :href="route('kpi-roles.index')" icon="identification" :active="request()->routeIs('kpi-roles.*')">Set Role
                                KPI</x-sidebar.link>
                            <x-sidebar.link sub :href="route('divisions.index')" icon="collection" :active="request()->routeIs('divisions.*')">Kelola
                                Divisi</x-sidebar.link>
                            <x-sidebar.link sub :href="route('superadmin.koreksi-data.index')" icon="pencil" :active="request()->routeIs('superadmin.koreksi-data.*')">Panel Koreksi
                                Data</x-sidebar.link>
                        @endrole
                    </x-sidebar.group>
                @endrole

                {{-- Master Laporan: Field = superadmin|kadiv; Kategori & Tindakan = superadmin --}}
                @role('superadmin|kadiv')
                    <x-sidebar.group icon="database" label="Master Laporan" :active="request()->routeIs(
                        'master.categories.*',
                        'master.fields.*',
                        'master.validation-actions.*',
                    )">
                        @role('superadmin')
                            <x-sidebar.link sub :href="route('master.categories.index')" icon="tag" :active="request()->routeIs('master.categories.*')">Kategori
                                Laporan</x-sidebar.link>
                        @endrole
                        <x-sidebar.link sub :href="route('master.fields.index')" icon="clipboard" :active="request()->routeIs('master.fields.*')">Field
                            Laporan</x-sidebar.link>
                        @role('superadmin')
                            <x-sidebar.link sub :href="route('master.validation-actions.index')" icon="check-circle" :active="request()->routeIs('master.validation-actions.*')">Tindakan
                                Validasi</x-sidebar.link>
                        @endrole
                    </x-sidebar.group>
                @endrole

                {{-- Pembersihan Data (superadmin) --}}
                @role('superadmin')
                    <x-sidebar.group icon="trash" label="Pembersihan Data" :active="request()->routeIs(
                        'superadmin.absensi.photo-cleanup.*',
                        'superadmin.daily-report-fo.photo-cleanup.*',
                        'superadmin.lampiran.*',
                        'superadmin.e-learning-lampiran.*',
                    )">
                        <x-sidebar.link sub :href="route('superadmin.absensi.photo-cleanup.index')" icon="photograph" :active="request()->routeIs('superadmin.absensi.photo-cleanup.*')">Foto
                            Presensi</x-sidebar.link>
                        <x-sidebar.link sub :href="route('superadmin.daily-report-fo.photo-cleanup.index')" icon="camera" :active="request()->routeIs('superadmin.daily-report-fo.photo-cleanup.*')">Foto Daily Report
                            FO</x-sidebar.link>
                        <x-sidebar.link sub :href="route('superadmin.lampiran.index')" icon="paper-clip" :active="request()->routeIs('superadmin.lampiran.*')">Lampiran</x-sidebar.link>
                        <x-sidebar.link sub :href="route('superadmin.e-learning-lampiran.index')" icon="academic-cap" :active="request()->routeIs('superadmin.e-learning-lampiran.*')">Lampiran E-Learning</x-sidebar.link>
                    </x-sidebar.group>
                @endrole

                {{-- Arsip (Fitur Lama) — paling bawah --}}
                @role('marketing|superadmin')
                    <x-sidebar.group icon="archive" label="Arsip (Fitur Lama)" muted :active="request()->routeIs('daily-reports.*', 'contact90.*', 'daily-contents.*')">
                        {{-- Route daily-reports & contact90: fo|manager|superadmin (marketing kena 403) --}}
                        @role('superadmin')
                            <x-sidebar.link sub muted :href="route('daily-reports.index')" icon="document-text" :active="request()->routeIs('daily-reports.*') &&
                                !request()->routeIs('daily-reports.manager.*')">Daily
                                Reports</x-sidebar.link>
                            <x-sidebar.link sub muted :href="route('daily-reports.manager.dashboard')" icon="document-report" :active="request()->routeIs('daily-reports.manager.*')">Manager - Daily
                                Reports</x-sidebar.link>
                        @endrole
                        {{-- Route daily-contents: fo|superadmin|marketing --}}
                        <x-sidebar.link sub muted :href="route('daily-contents.index')" icon="chat" :active="request()->routeIs('daily-contents.*')">Daily
                            Content</x-sidebar.link>
                        @role('superadmin')
                            <x-sidebar.link sub muted :href="route('contact90.index')" icon="user-circle" :active="request()->routeIs('contact90.index', 'contact90.create', 'contact90.edit')">My
                                Contacts</x-sidebar.link>
                            <x-sidebar.link sub muted :href="route('contact90.manager.dashboard')" icon="chart-bar" :active="request()->routeIs('contact90.manager.*')">Manager - Contact
                                90</x-sidebar.link>
                        @endrole
                    </x-sidebar.group>
                @endrole
            @endrole

        </nav>

        <!-- User Profile (Bottom) -->
        <div class="p-3 border-t border-gray-200 shrink-0">
            <div class="relative flex items-center" x-data="{ showDropdown: false }">
                <img src="{{ Auth::user()->profile_photo ?? 'https://ui-avatars.com/api/?name=' . urlencode(Auth::user()->name) }}"
                    alt="{{ Auth::user()->name }}" class="flex-shrink-0 w-8 h-8 rounded-full">

                <div x-show="desktopOpen || isMobile" class="flex-1 min-w-0 ml-3">
                    <p class="text-sm font-medium text-gray-700 truncate">{{ Auth::user()->name }}</p>
                    @php
                        $roles = Auth::user()->getRoleNames();
                    @endphp
                    <p class="text-xs text-gray-500 truncate">{{ $roles->get(1, $roles->first()) }}</p>
                </div>

                <button @click="showDropdown = !showDropdown" x-show="desktopOpen || isMobile"
                    class="flex-shrink-0 p-1 text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path
                            d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                    </svg>
                </button>

                <!-- Dropdown Menu -->
                <div x-show="showDropdown" @click.away="showDropdown = false"
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="transform opacity-0 scale-95"
                    x-transition:enter-end="transform opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="transform opacity-100 scale-100"
                    x-transition:leave-end="transform opacity-0 scale-95"
                    class="absolute z-50 w-48 mb-2 bg-white rounded-lg shadow-lg bottom-full left-4 ring-1 ring-black ring-opacity-5">
                    <a href="{{ route('profile.edit') }}"
                        class="block px-4 py-2 text-sm text-gray-700 rounded-t-lg hover:bg-gray-100">
                        Profile
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                            class="block w-full px-4 py-2 text-sm text-left text-red-700 rounded-b-lg hover:bg-gray-100">
                            Logout
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="app-content flex flex-col flex-1 overflow-hidden">
        <!-- Mobile Top Bar -->
        <div
            class="app-mobile-bar flex items-center justify-between h-16 px-4 bg-white border-b border-gray-200 lg:hidden shrink-0">
            <button @click="sidebarOpen = true" class="p-2 text-gray-500 rounded-lg hover:bg-gray-100">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <img src="{{ asset('assets/logo-kspps.png') }}" alt="KSPP Syariah Intira — Inovasi Pasti Nusantara" class="block w-auto h-8">
            <div class="w-10"></div>
        </div>

        <!-- Header (Mobile & Desktop) -->
        <header class="bg-white border-b border-gray-200 shrink-0">
            <div class="px-4 py-3 sm:px-6">
                @isset($header)
                    {{ $header }}
                @endisset
            </div>
        </header>

        <!-- Page Content -->
        <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-100">
            {{ $slot }}
        </main>
    </div>
</div>
