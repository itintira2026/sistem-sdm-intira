<div class="attendance-camera-heading"><span><x-kpi.icon name="task" /> Kamera absensi</span><small>Ekspresi normal, lalu senyum</small></div>
<div class="attendance-frame">
    <div id="cameraPlaceholder" class="attendance-camera-placeholder">
        <x-kpi.icon name="info" />
        <p>Kamera belum aktif</p>
        <p class="attendance-camera-hint">Izinkan akses kamera untuk mengambil foto absensi.</p>
        <button type="button" id="btnAktifkanKamera" onclick="initCamera()" class="attendance-camera-button">Aktifkan Kamera</button>
    </div>
    <div id="cameraError" class="attendance-camera-error hidden">
        <p id="cameraErrorTitle" class="font-semibold">Kamera belum tersedia</p>
        <p id="cameraErrorMsg"></p>
        <button type="button" onclick="initCamera()" class="attendance-camera-button">Coba Lagi</button>
    </div>
    <div id="cameraActive" class="relative hidden">
        <video id="video" autoplay playsinline></video>
        <img id="attendanceCapturedPreview" class="hidden" alt="Foto absensi yang sedang dikirim">
        <span class="attendance-live-label" data-camera-label>Live</span>
    </div>
    <canvas id="canvas" style="display:none;"></canvas>
</div>
<div id="faceVerifyStatus" class="hidden attendance-face-status" aria-live="polite"></div>
<div id="loadingOverlay" class="hidden attendance-processing" role="status" aria-live="polite"><span class="attendance-spinner"></span><span>Memproses absensi… Foto Anda tetap terlihat.</span></div>
