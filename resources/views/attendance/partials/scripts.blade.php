<script>
        const video = document.getElementById('video');
        const canvas = document.getElementById('canvas');
        const photoInput = document.getElementById('photo');
        const locationStatus = document.getElementById('locationStatus');
        const faceVerifyStatus = document.getElementById('faceVerifyStatus');
        const nearestBranchInfo = document.getElementById('nearestBranchInfo');
        const loadingOverlay = document.getElementById('loadingOverlay');
        const cameraPlaceholder = document.getElementById('cameraPlaceholder');
        const cameraError = document.getElementById('cameraError');
        const cameraActive = document.getElementById('cameraActive');
        const cameraErrorTitle = document.getElementById('cameraErrorTitle');
        const cameraErrorMsg = document.getElementById('cameraErrorMsg');

        const activeBranch = @json($activeBranch);
        const allBranches = @json($userBranches);

        let cameraReady = false;
        let smileDetected = false;
        let modelsLoaded = false;
        let detectingSmile = false;
        let naturalConfirmed = false;
        let naturalFrameCount = 0;
        const NATURAL_FRAMES_NEEDED = 5;


        function previewOutfit(event) {
            const file = event.target.files[0];
            if (!file) return;

            const preview = document.getElementById('outfitPreview');
            const container = document.getElementById('outfitPreviewContainer');
            const placeholder = document.getElementById('uploadPlaceholder');

            preview.src = URL.createObjectURL(file);

            placeholder.classList.add('hidden');
            container.classList.remove('hidden');
        }

        // =====================
        // LOAD MODEL FACE-API
        // =====================
        async function loadFaceModels() {
            let attempts = 0;
            while (typeof faceapi === 'undefined') {
                await new Promise(r => setTimeout(r, 300));
                attempts++;
                if (attempts > 30) throw new Error('face-api.js gagal dimuat.');
            }
            await faceapi.nets.tinyFaceDetector.loadFromUri('/models');
            await faceapi.nets.faceExpressionNet.loadFromUri('/models');
            modelsLoaded = true;
        }

        // =====================
        // HELPER UPDATE STATUS WAJAH
        // =====================
        function setFaceStatus(type, html) {
            faceVerifyStatus.classList.remove('hidden');
            const colors = {
                blue: 'bg-blue-50 border-blue-200',
                green: 'bg-green-50 border-green-200',
                yellow: 'bg-yellow-50 border-yellow-200',
                red: 'bg-red-50 border-red-200',
            };
            faceVerifyStatus.innerHTML = `
            <div class="p-3 rounded-lg border ${colors[type] || colors.blue}">
                ${html}
            </div>`;
        }

        // =====================
        // DETEKSI SENYUM
        // =====================
        async function detectSmile() {
            if (!modelsLoaded || !cameraReady || smileDetected || !detectingSmile) return;

            try {
                const result = await faceapi
                    .detectSingleFace(video, new faceapi.TinyFaceDetectorOptions())
                    .withFaceExpressions();

                if (result) {
                    const happy = result.expressions.happy;
                    const pct = Math.round(happy * 100);

                    // ── FASE 1: Tunggu ekspresi natural ──
                    if (!naturalConfirmed) {
                        if (happy < 0.3) {
                            naturalFrameCount++;
                            // Tidak tampilkan apa-apa, cukup loading dots kecil
                            setFaceStatus('blue', `
                            <div class="flex items-center gap-2">
                                <div class="flex gap-1">
                                    <span class="w-1.5 h-1.5 bg-blue-400 rounded-full animate-bounce" style="animation-delay:0ms"></span>
                                    <span class="w-1.5 h-1.5 bg-blue-400 rounded-full animate-bounce" style="animation-delay:150ms"></span>
                                    <span class="w-1.5 h-1.5 bg-blue-400 rounded-full animate-bounce" style="animation-delay:300ms"></span>
                                </div>
                                <p class="text-xs text-blue-500">Memverifikasi...</p>
                            </div>`);

                            if (naturalFrameCount >= NATURAL_FRAMES_NEEDED) {
                                naturalConfirmed = true;
                                // Baru tampilkan instruksi senyum
                                setFaceStatus('blue', `
                                <div class="flex items-center gap-2 mb-2">
                                    <svg class="flex-shrink-0 w-5 h-5 text-blue-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <p class="text-sm font-medium text-blue-700">😊 <strong>Sekarang senyum</strong> ke kamera...</p>
                                </div>
                                <div class="w-full bg-blue-100 rounded-full h-2.5">
                                    <div class="bg-blue-200 h-2.5 rounded-full" style="width:0%"></div>
                                </div>
                                <p class="mt-1 text-xs text-right text-blue-500">0% senyum terdeteksi</p>`);
                            }
                        } else {
                            // Senyum duluan → reset
                            // <p class="text-xs text-yellow-700">Ekspresi normal dulu ya, jangan senyum dulu...</p>
                            naturalFrameCount = 0;
                            setFaceStatus('yellow', `
                            <div class="flex items-center gap-2">
                                <svg class="flex-shrink-0 w-4 h-4 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                <p class="text-xs text-yellow-700">Kedip dulu dan jangan senyum dulu ya, hehe...</p>

                            </div>`);
                        }

                        // ── FASE 2: Deteksi senyum ──
                    } else {
                        setFaceStatus('blue', `
                        <div class="flex items-center gap-2 mb-2">
                            <svg class="flex-shrink-0 w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <p class="text-sm font-medium text-blue-700">😊 <strong>Sekarang senyum</strong> ke kamera...</p>
                        </div>
                        <div class="w-full bg-blue-100 rounded-full h-2.5">
                            <div class="bg-blue-500 h-2.5 rounded-full transition-all duration-200" style="width:${pct}%"></div>
                        </div>
                        <p class="mt-1 text-xs text-right text-blue-500">${pct}% senyum terdeteksi</p>`);

                        if (happy > 0.7) {
                            smileDetected = true;
                            detectingSmile = false;
                            setFaceStatus('green', `
                            <div class="flex items-center gap-2">
                                <svg class="flex-shrink-0 w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                                <p class="text-sm font-medium text-green-700">😊 Verifikasi berhasil! Silakan lakukan absensi.</p>
                            </div>`);
                            return;
                        }
                    }

                } else {
                    // Wajah tidak terdeteksi
                    naturalFrameCount = 0;
                    setFaceStatus('yellow', `
                    <div class="flex items-center gap-2">
                        <svg class="flex-shrink-0 w-4 h-4 text-yellow-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <p class="text-sm text-yellow-700">😐 Posisikan wajah di depan kamera...</p>
                    </div>`);
                }

            } catch (e) {
                // abaikan error individual
            }

            setTimeout(() => {
                if (detectingSmile && !smileDetected) {
                    requestAnimationFrame(detectSmile);
                }
            }, 150);
        }

        // =====================
        // INISIALISASI KAMERA
        // =====================
        async function initCamera() {
            cameraReady = false;
            smileDetected = false;
            modelsLoaded = false;
            detectingSmile = false;
            naturalConfirmed = false;
            naturalFrameCount = 0;

            faceVerifyStatus.classList.add('hidden');
            cameraError.classList.add('hidden');
            cameraActive.classList.add('hidden');
            cameraPlaceholder.classList.remove('hidden');
            cameraPlaceholder.innerHTML = `
            <div class="flex flex-col items-center gap-3 py-10">
                <div class="w-10 h-10 border-b-2 border-blue-600 rounded-full animate-spin"></div>
                <p class="text-sm font-medium text-blue-700">Menghubungkan kamera...</p>
                <p class="text-xs text-gray-400">Izinkan akses kamera jika browser meminta</p>
            </div>`;

            try {
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    throw {
                        name: 'NOT_SUPPORTED'
                    };
                }

                const stream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        width: {
                            ideal: 640
                        },
                        height: {
                            ideal: 480
                        },
                        facingMode: 'user'
                    }
                });

                video.srcObject = stream;
                await new Promise(resolve => {
                    video.onloadedmetadata = () => resolve();
                });

                cameraPlaceholder.classList.add('hidden');
                cameraActive.classList.remove('hidden');
                cameraReady = true;

                // Tampilkan loading model di locationStatus (tidak ditimpa detectSmile)
                locationStatus.innerHTML = `
                <div class="flex items-center gap-3 p-3 border border-yellow-200 rounded-lg bg-yellow-50">
                    <div class="flex-shrink-0 w-4 h-4 border-b-2 border-yellow-600 rounded-full animate-spin"></div>
                    <p class="text-sm font-medium text-yellow-700">⏳ Memuat model deteksi wajah...</p>
                </div>`;

                try {
                    await loadFaceModels();

                    // Setelah model load, locationStatus kembali ke status GPS biasa
                    locationStatus.innerHTML = `
                    <div class="flex items-center gap-3 p-3 border border-gray-200 rounded-lg bg-gray-50">
                        <div class="animate-pulse">
                            <div class="w-2 h-2 bg-gray-400 rounded-full"></div>
                        </div>
                        <p class="text-sm text-gray-500">Mengambil lokasi...</p>
                    </div>`;

                    // Mulai ambil GPS bersamaan dengan deteksi wajah
                    getLocationSilent();

                    // Tampilkan area verifikasi wajah
                    setFaceStatus('blue', `
                    <div class="flex items-center gap-2">
                        <div class="flex gap-1">
                            <span class="w-1.5 h-1.5 bg-blue-400 rounded-full animate-bounce" style="animation-delay:0ms"></span>
                            <span class="w-1.5 h-1.5 bg-blue-400 rounded-full animate-bounce" style="animation-delay:150ms"></span>
                            <span class="w-1.5 h-1.5 bg-blue-400 rounded-full animate-bounce" style="animation-delay:300ms"></span>
                        </div>
                        <p class="text-xs text-blue-500">Memverifikasi...</p>
                    </div>`);

                    detectingSmile = true;
                    detectSmile();

                } catch (modelErr) {
                    console.warn('Model gagal load:', modelErr);
                    smileDetected = true;
                    setFaceStatus('yellow', `
                    <div class="flex items-center gap-2">
                        <svg class="flex-shrink-0 w-4 h-4 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <p class="text-sm text-yellow-700">⚠️ Deteksi wajah tidak tersedia. Silakan absen.</p>
                    </div>`);
                    getLocationSilent();
                }

            } catch (err) {
                cameraPlaceholder.classList.add('hidden');
                cameraError.classList.remove('hidden');
                cameraReady = false;

                const errMap = {
                    'NotAllowedError': ['Izin Kamera Ditolak',
                        'Anda menolak akses kamera. Ubah izin di browser lalu klik "Coba Lagi".'
                    ],
                    'PermissionDeniedError': ['Izin Kamera Ditolak',
                        'Anda menolak akses kamera. Ubah izin di browser lalu klik "Coba Lagi".'
                    ],
                    'NotFoundError': ['Kamera Tidak Ditemukan', 'Tidak ada perangkat kamera yang terdeteksi.'],
                    'DevicesNotFoundError': ['Kamera Tidak Ditemukan',
                        'Tidak ada perangkat kamera yang terdeteksi.'
                    ],
                    'NotReadableError': ['Kamera Sedang Digunakan',
                        'Tutup aplikasi lain yang menggunakan kamera lalu coba lagi.'
                    ],
                    'TrackStartError': ['Kamera Sedang Digunakan',
                        'Tutup aplikasi lain yang menggunakan kamera lalu coba lagi.'
                    ],
                    'OverconstrainedError': ['Kamera Tidak Kompatibel',
                        'Kamera tidak mendukung resolusi yang diminta.'
                    ],
                    'NOT_SUPPORTED': ['Browser Tidak Didukung', 'Gunakan Chrome, Firefox, atau Safari terbaru.'],
                };
                const [title, msg] = errMap[err.name] || ['Gagal Mengakses Kamera',
                    `Error: ${err.message || err.name}`
                ];
                cameraErrorTitle.textContent = title;
                cameraErrorMsg.textContent = msg;
            }
        }

        // =====================
        // AMBIL LOKASI (silent, tidak timpa face status)
        // =====================
        function getLocationSilent() {
            if (!navigator.geolocation) {
                locationStatus.innerHTML = `
                <div class="flex items-center gap-3 p-3 border border-red-200 rounded-lg bg-red-50">
                    <p class="text-sm text-red-700">Browser tidak mendukung GPS.</p>
                </div>`;
                return;
            }
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    document.getElementById('latitude').value = lat;
                    document.getElementById('longitude').value = lng;
                    locationStatus.innerHTML = `
                    <div class="flex items-center gap-3 p-3 border border-green-200 rounded-lg bg-green-50">
                        <svg class="flex-shrink-0 w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        <div>
                            <p class="text-sm font-medium text-green-700">Lokasi aktif</p>
                            <p class="mt-1 text-xs text-green-600">Lat: ${lat.toFixed(6)} | Long: ${lng.toFixed(6)}</p>
                        </div>
                    </div>`;
                    checkNearestBranch(lat, lng);
                },
                (error) => {
                    const messages = {
                        1: 'Akses lokasi ditolak. Izinkan akses lokasi di pengaturan browser.',
                        2: 'Informasi lokasi tidak tersedia. Pastikan GPS aktif.',
                        3: 'Waktu pengambilan lokasi habis. Coba lagi.',
                    };
                    locationStatus.innerHTML = `
                    <div class="flex items-center gap-3 p-3 border border-red-200 rounded-lg bg-red-50">
                        <svg class="flex-shrink-0 w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <p class="text-sm text-red-700">${messages[error.code] || 'Gagal mengambil lokasi.'}</p>
                    </div>`;
                }, {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0
                }
            );
        }

        // =====================
        // AMBIL LOKASI (dipanggil saat submit)
        // =====================
        function getLocation() {
            return new Promise((resolve, reject) => {
                const lat = document.getElementById('latitude').value;
                const lng = document.getElementById('longitude').value;
                if (lat && lng) {
                    resolve({
                        lat,
                        lng
                    });
                    return;
                }
                if (!navigator.geolocation) {
                    reject(new Error('Browser tidak mendukung GPS.'));
                    return;
                }
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        document.getElementById('latitude').value = position.coords.latitude;
                        document.getElementById('longitude').value = position.coords.longitude;
                        resolve({
                            lat: position.coords.latitude,
                            lng: position.coords.longitude
                        });
                    },
                    (error) => reject(new Error('Gagal mengambil lokasi.')), {
                        enableHighAccuracy: true,
                        timeout: 15000,
                        maximumAge: 0
                    }
                );
            });
        }

        // =====================
        // CEK BRANCH TERDEKAT
        // =====================
        function checkNearestBranch(lat, lng) {
            if (!allBranches || allBranches.length === 0) return;
            let nearest = null,
                minDist = Infinity;
            allBranches.forEach(branch => {
                if (!branch.latitude || !branch.longitude) return;
                const d = calculateDistance(lat, lng, parseFloat(branch.latitude), parseFloat(branch.longitude));
                if (d < minDist) {
                    minDist = d;
                    nearest = branch;
                }
            });
            if (!nearest) return;
            const dist = Math.round(minDist);
            const ok = minDist <= 150;

// ── Update card info ──
const nameEl = document.getElementById('activeBranchName');
const labelEl = document.getElementById('nearestBranchNameLabel');
const coordsEl = document.getElementById('nearestBranchCoords');
if (nameEl) nameEl.textContent = nearest.name;
if (labelEl) labelEl.textContent = nearest.name;
if (coordsEl) coordsEl.textContent =
    `Lat: ${String(nearest.latitude).substring(0, 8)}... | Long: ${String(nearest.longitude).substring(0, 8)}...`;


       // ── Update badge cabang ──  // [ttambahkan di sini]
    allBranches.forEach(branch => {
        const badge = document.getElementById(`branchBadge-${branch.id}`);
        if (!badge) return;
        if (branch.id === nearest.id) {
            badge.classList.remove('bg-blue-100', 'text-blue-800');
            badge.classList.add('bg-blue-600', 'text-white');
        } else {
            badge.classList.remove('bg-blue-600', 'text-white');
            badge.classList.add('bg-blue-100', 'text-blue-800');
        }
    });
// ── Status radius (sudah ada sebelumnya) ──
            nearestBranchInfo.classList.remove('hidden');
            nearestBranchInfo.innerHTML = ok ?
                `<div class="flex items-center gap-2 p-2 border border-green-200 rounded-lg bg-green-50">
                <svg class="flex-shrink-0 w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <p class="text-xs text-green-700">Dalam radius <strong>${dist} meter</strong> dari ${nearest.name} ✅</p>
               </div>` :
                `<div class="flex items-center gap-2 p-2 border border-red-200 rounded-lg bg-red-50">
                <svg class="flex-shrink-0 w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="text-xs text-red-700"><strong>${dist} meter</strong> dari ${nearest.name}. Melebihi batas 150m ❌</p>
               </div>`;
        }

        function calculateDistance(lat1, lon1, lat2, lon2) {
            const R = 6371e3;
            const φ1 = lat1 * Math.PI / 180,
                φ2 = lat2 * Math.PI / 180;
            const Δφ = (lat2 - lat1) * Math.PI / 180,
                Δλ = (lon2 - lon1) * Math.PI / 180;
            const a = Math.sin(Δφ / 2) ** 2 + Math.cos(φ1) * Math.cos(φ2) * Math.sin(Δλ / 2) ** 2;
            return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        }

        // =====================
        // SUBMIT ABSENSI
        // =====================
        async function prepareSubmit(button, statusValue) {
            if (button.disabled) return;
            if (!cameraReady) {
                alert('❌ Kamera belum aktif. Klik tombol "Aktifkan Kamera" terlebih dahulu.');
                return;
            }
            if (!smileDetected) {
                alert('❌ Silakan senyum ke kamera terlebih dahulu sebelum absen.');
                return;
            }

            // ── Validasi kategori foto closing ──
            // if (isClosingUploadOn) {
            //     const rows = document.querySelectorAll('.closing-row');
            //     for (const row of rows) {
            //         const select = row.querySelector('select[name="kategori[]"]');
            //         const fileInput = row.querySelector('input[type="file"]');
            //         const hasFile = fileInput && fileInput.files.length > 0;

            //         if (hasFile && (!select || !select.value)) {
            //             alert('❌ Pilih kategori untuk setiap foto closing yang diupload.');
            //             select?.focus();
            //             return;
            //         }
            //     }
            // }
            if (isClosingUploadOn) {
                const rows = document.querySelectorAll('.closing-row');
                for (const row of rows) {
                    const select = row.querySelector('select[name="kategori[]"]');
                    const fileInput = row.querySelector('input[type="file"]');
                    const hasFile = fileInput && fileInput.files.length > 0;

                    if (hasFile && (!select || !select.value)) {
                        alert('❌ Pilih kategori untuk setiap foto closing yang diupload.');
                        if (select) {
                            select.classList.add('border-red-500', 'ring-2', 'ring-red-300');
                            window.attendanceUi?.open('closing');
                            requestAnimationFrame(() => select.focus());
                            select.addEventListener('change', () => {
                                select.classList.remove('border-red-500', 'ring-2', 'ring-red-300');
                            }, {
                                once: true
                            });
                        }
                        return;
                    }
                }
            }

            if (statusValue === 'CHECK_OUT') {
                const confirmed = await window.attendanceUi.confirmCheckout(button);
                if (!confirmed || button.disabled) return;
            }

            const buttonStates = [...document.querySelectorAll('.absen-btn')].map(button => [button, button.disabled]);
            buttonStates.forEach(([button]) => button.disabled = true);
            loadingOverlay.classList.remove('hidden');
            loadingOverlay.classList.add('flex');

            try {
                await getLocation();
                await capturePhoto();
                window.attendanceUi?.showCaptured(photoInput.value);

                if (!document.getElementById('latitude').value) {
                    throw new Error('Lokasi belum berhasil diambil. Pastikan GPS aktif.');
                }
                if (!photoInput.value) {
                    throw new Error('Foto belum berhasil diambil.');
                }

                document.getElementById('statusInput').value = statusValue;
                document.getElementById('attendanceForm').submit();

            } catch (error) {
                loadingOverlay.classList.add('hidden');
                loadingOverlay.classList.remove('flex');
                buttonStates.forEach(([button, disabled]) => button.disabled = disabled);
                window.attendanceUi?.clearCaptured();
                alert('❌ ' + (error.message || 'Terjadi kesalahan. Silakan coba lagi.'));
            }
        }

        // =====================
        // AMBIL FOTO
        // =====================
        // function capturePhoto() {
        //     return new Promise((resolve, reject) => {
        //         if (!cameraReady || !video.srcObject) {
        //             reject(new Error('Kamera belum aktif.'));
        //             return;
        //         }
        //         if (video.videoWidth === 0) {
        //             reject(new Error('Kamera belum siap, tunggu sebentar lalu coba lagi.'));
        //             return;
        //         }
        //         canvas.width  = video.videoWidth;
        //         canvas.height = video.videoHeight;
        //         const ctx = canvas.getContext('2d');
        //         ctx.translate(canvas.width, 0);
        //         ctx.scale(-1, 1);
        //         ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        //         photoInput.value = canvas.toDataURL('image/jpeg', 0.8);
        //         resolve();
        //     });
        // }
        async function capturePhoto() {
                photoInput.value = '';
                if (!cameraReady || !video.srcObject) {
                    throw new Error('Kamera belum aktif.');
                }
                if (video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA || video.videoWidth <= 0 || video.videoHeight <= 0) {
                    throw new Error('Kamera belum siap, tunggu sebentar lalu coba lagi.');
                }
                const maxWidth = 480;

                const scale = maxWidth / video.videoWidth;

                canvas.width = maxWidth;
                canvas.height = video.videoHeight * scale;
                // canvas.width = video.videoWidth;
                // canvas.height = video.videoHeight;
                const ctx = canvas.getContext('2d');

                // Mirror (flip horizontal)
                ctx.translate(canvas.width, 0);
                ctx.scale(-1, 1);
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                // Reset transform sebelum gambar watermark
                ctx.setTransform(1, 0, 0, 1, 0, 0);

                // ── Ambil data watermark ──
                const lat = document.getElementById('latitude').value || '-';
                const lng = document.getElementById('longitude').value || '-';
                const now = new Date();
                const jam = now.toLocaleTimeString('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit'
                });
                const tgl = now.toLocaleDateString('id-ID', {
                    day: '2-digit',
                    month: 'long',
                    year: 'numeric'
                });

                const lines = [
                    `📍 ${parseFloat(lat).toFixed(6)}, ${parseFloat(lng).toFixed(6)}`,
                    `🕐 ${jam}  |  ${tgl}`,
                ];

                // ── Konfigurasi watermark ──
                const padding = 10;
                const fontSize = Math.max(14, canvas.width * 0.022); // responsif
                ctx.font = `bold ${fontSize}px sans-serif`;

                const lineH = fontSize * 1.5;
                const boxH = lines.length * lineH + padding * 2;
                const boxY = canvas.height - boxH;

                // Background semi-transparan hitam
                ctx.fillStyle = 'rgba(0, 0, 0, 0.55)';
                ctx.fillRect(0, boxY, canvas.width, boxH);

                // Teks putih
                ctx.fillStyle = '#FFFFFF';
                ctx.textBaseline = 'top';

                lines.forEach((line, i) => {
                    ctx.fillText(line, padding, boxY + padding + i * lineH);
                });

                const photo = canvas.toDataURL('image/jpeg', 0.8);
                if (!photo.startsWith('data:image/jpeg;base64,')) {
                    throw new Error('Foto kamera belum berhasil diambil. Silakan coba lagi.');
                }
                const capturedImage = new Image();
                capturedImage.src = photo;
                try {
                    await capturedImage.decode();
                } catch (error) {
                    throw new Error('Foto kamera tidak dapat dibaca. Silakan ambil foto ulang lalu coba lagi.');
                }
                photoInput.value = photo;
        }

        // Auto refresh lokasi setiap 30 detik
        setInterval(() => {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    pos => checkNearestBranch(pos.coords.latitude, pos.coords.longitude),
                    () => {}
                );
            }
        }, 30000);

        // if (hasFile && (!select || !select.value)) {
        //     alert('❌ Pilih kategori untuk setiap foto closing yang diupload.');
        //     if (select) {
        //         select.classList.add('border-red-500', 'ring-2', 'ring-red-300');
        //         select.focus();
        //         // Hapus highlight saat user pilih
        //         select.addEventListener('change', () => {
        //             select.classList.remove('border-red-500', 'ring-2', 'ring-red-300');
        //         }, {
        //             once: true
        //         });
        //     }
        //     return;
        // }

        document.addEventListener('DOMContentLoaded', () => {
    getLocationSilent();
});
    </script>
