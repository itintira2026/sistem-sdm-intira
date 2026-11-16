<x-app-layout>
<x-slot name="visualTheme">kpi</x-slot>
<x-slot name="pageClass">attendance-ui</x-slot>
<x-slot name="header">
    <div class="attendance-page-heading">
        <div><h2>Absensi Hari Ini</h2><p>{{ now()->translatedFormat('l, d F Y') }}</p></div>
        <a href="{{ route('absensi.riwayat') }}" class="attendance-history-link"><x-kpi.icon name="history" /><span>Riwayat</span></a>
    </div>
</x-slot>
@php

$hasCheckIn = $todayPresensis->where('status', 'CHECK_IN')->isNotEmpty();
$hasCheckOut = $todayPresensis->where('status', 'CHECK_OUT')->isNotEmpty();
$istirahatOut = $todayPresensis->where('status', 'ISTIRAHAT_OUT')->count();
$istirahatIn = $todayPresensis->where('status', 'ISTIRAHAT_IN')->count();
$sedangIstirahat = $istirahatOut > $istirahatIn; // Sedang di luar (istirahat)

$disableCheckIn = $hasCheckIn;
$disableCheckOut = !$hasCheckIn || $hasCheckOut || $sedangIstirahat;
$disableIstirahatOut = !$hasCheckIn || $hasCheckOut || $sedangIstirahat;
$disableIstirahatIn = !$hasCheckIn || $hasCheckOut || !$sedangIstirahat;
@endphp
<div class="attendance-page" data-attendance-page data-initial-panel="{{ $errors->has('photo_outfit') ? 'outfit' : ($errors->has('kategori.*') || $errors->has('foto.*') ? 'closing' : '') }}">
    <form method="POST" action="{{ route('absensi.store') }}" id="attendanceForm" enctype="multipart/form-data" class="attendance-workspace">
        @csrf
        <input type="hidden" name="latitude" id="latitude">
        <input type="hidden" name="longitude" id="longitude">
        <input type="hidden" name="photo" id="photo">
        <input type="hidden" name="status" id="statusInput">

        <section class="attendance-camera">@include('attendance.partials.camera')</section>

        <section class="attendance-information">
            <div class="attendance-panel-nav" aria-label="Rincian absensi">
                <button type="button" data-open-attendance="history" aria-controls="attendance-panel-history" aria-expanded="false"><x-kpi.icon name="history" /><span>Hari ini <small>{{ $todayPresensis->count() }}</small></span></button>
                <button type="button" data-open-attendance="outfit" aria-controls="attendance-panel-outfit" aria-expanded="false"><x-kpi.icon name="task" /><span>Foto outfit</span></button>
                @if(!$disableCheckOut)<button type="button" data-open-attendance="closing" aria-controls="attendance-panel-closing" aria-expanded="false"><x-kpi.icon name="check" /><span>Foto closing</span></button>@endif
            </div>
            @if(session('success') || session('error') || $errors->any())
            <div class="attendance-notices">
                @if(session('success'))<div class="attendance-notice attendance-notice--success" role="status">{{ session('success') }}</div>@endif
                @if(session('error'))<div class="attendance-notice attendance-notice--error" role="alert">{!! session('error') !!}</div>@endif
                @if($errors->any())<div class="attendance-notice attendance-notice--error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            </div>
            @endif
            <div class="attendance-overview attendance-panel-body" data-attendance-panel="overview">
                <div class="attendance-identity">
                    <div><span class="attendance-caption">Nama</span><p>{{ $user->name }}</p></div>
                    <div><span class="attendance-caption">Cabang terdekat</span><p id="activeBranchName">{{ $activeBranch->name ?? '-' }}</p></div>
                </div>
                <div class="attendance-day-state"><x-kpi.badge :tone="$hasCheckOut ? 'neutral' : ($sedangIstirahat ? 'warning' : ($hasCheckIn ? 'success' : 'info'))" icon="clock">{{ $hasCheckOut ? 'Sudah Check Out' : ($sedangIstirahat ? 'Sedang istirahat' : ($hasCheckIn ? 'Sudah Check In' : 'Belum Check In')) }}</x-kpi.badge><span class="attendance-caption">{{ now()->format('d M Y') }}</span></div>
                <div class="attendance-location">
                    <div class="attendance-location-heading"><x-kpi.icon name="calendar" /><h3>Lokasi Anda</h3></div>
                    <div id="locationStatus"><p class="text-sm text-gray-500">Mengambil lokasi...</p></div>
                    <div id="nearestBranchInfo" class="hidden"></div>
                </div>
                @if($userBranches->isEmpty())<p class="attendance-notice attendance-notice--error">Anda belum terdaftar di cabang. Hubungi administrator.</p>@endif
                <details class="attendance-branch-details">
                    <summary>Rincian lokasi kantor @if($userBranches->count()>1) · {{ $userBranches->count() }} cabang @endif</summary>
                    <p id="nearestBranchNameLabel">{{ $activeBranch->name ?? '-' }}</p>
                    <p id="nearestBranchCoords">@if($activeBranch)Lat: {{ substr($activeBranch->latitude,0,8) }} | Long: {{ substr($activeBranch->longitude,0,8) }}@else Koordinat kantor belum tersedia. @endif</p>
                    @if($userBranches->count()>1)<p>Sistem memilih cabang terdekat dari lokasi Anda.</p><div class="attendance-branches">@foreach($userBranches as $branch)<span id="branchBadge-{{ $branch->id }}" class="{{ $branch->id === ($activeBranch->id ?? null) ? 'bg-blue-600 text-white' : 'bg-blue-100 text-blue-800' }}">{{ $branch->name }}@if($branch->pivot->is_manager ?? false) (Mgr)@endif</span>@endforeach</div>@endif
                </details>
            </div>
            <section id="attendance-panel-history" class="attendance-detail" data-attendance-panel="history" hidden>
                <div class="attendance-detail-heading"><h3 tabindex="-1" data-panel-heading>Riwayat Absensi Hari Ini</h3><button type="button" data-close-attendance aria-label="Kembali ke informasi absensi"><x-kpi.icon name="close" /></button></div>
                <div class="attendance-panel-body attendance-history">@include('attendance.partials.history')</div>
            </section>
            <section id="attendance-panel-outfit" class="attendance-detail" data-attendance-panel="outfit" hidden>
                <div class="attendance-detail-heading"><h3 tabindex="-1" data-panel-heading>Foto Outfit</h3><button type="button" data-close-attendance aria-label="Kembali ke informasi absensi"><x-kpi.icon name="close" /></button></div>
                <div class="attendance-panel-body attendance-uploads">@include('attendance.partials.outfit')</div>
            </section>
            <section id="attendance-panel-closing" class="attendance-detail" data-attendance-panel="closing" hidden>
                <div class="attendance-detail-heading"><h3 tabindex="-1" data-panel-heading>Closing Cabang</h3><button type="button" data-close-attendance aria-label="Kembali ke informasi absensi"><x-kpi.icon name="close" /></button></div>
                <div class="attendance-panel-body attendance-uploads">@include('attendance.partials.closing')</div>
            </section>
        </section>

        <section class="attendance-actions" aria-label="Tindakan absensi">
            @if($hasCheckOut)
            <div class="attendance-complete" role="status"><x-kpi.icon name="check" /><span>Absensi hari ini selesai</span></div>
            @else
            <div class="attendance-action-grid">
                @if(!$disableCheckIn)<button type="button" onclick="prepareSubmit(this, 'CHECK_IN')" data-attendance-action="CHECK_IN" class="absen-btn attendance-action--in"><x-kpi.icon name="check" />Check In</button>@endif
                @if(!$disableCheckOut)<button type="button" onclick="prepareSubmit(this, 'CHECK_OUT')" data-attendance-action="CHECK_OUT" class="absen-btn attendance-action--out"><x-kpi.icon name="close" />Check Out</button>@endif
                @if(!$disableIstirahatOut)<button type="button" onclick="prepareSubmit(this, 'ISTIRAHAT_OUT')" data-attendance-action="ISTIRAHAT_OUT" class="absen-btn attendance-action--break"><x-kpi.icon name="clock" />Istirahat Out</button>@endif
                @if(!$disableIstirahatIn)<button type="button" onclick="prepareSubmit(this, 'ISTIRAHAT_IN')" data-attendance-action="ISTIRAHAT_IN" class="absen-btn attendance-action--return"><x-kpi.icon name="history" />Istirahat In</button>@endif
            </div>
            <p>Foto dan lokasi direkam saat Anda melakukan absensi.</p>
            @endif
        </section>
    </form>
    <dialog class="attendance-checkout-dialog" data-checkout-dialog aria-labelledby="checkout-title" aria-describedby="checkout-description checkout-hint">
        <h3 id="checkout-title">Selesai bekerja hari ini?</h3>
        <p id="checkout-description">Setelah Check Out, Anda tidak dapat melakukan absensi lagi hari ini.</p>
        <label for="checkout-confirmation" id="checkout-hint">Ketik <strong>PULANG</strong> untuk melanjutkan.</label>
        <input id="checkout-confirmation" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="done" autofocus>
        <div class="attendance-checkout-actions">
            <button type="button" data-checkout-cancel>Kembali</button>
            <button type="button" data-checkout-confirm disabled>Konfirmasi Check Out</button>
        </div>
    </dialog>
</div>
@include('attendance.partials.scripts')
</x-app-layout>
