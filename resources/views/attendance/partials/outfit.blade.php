{{-- Upload Foto Outfit --}}
                        {{-- Upload Foto Outfit --}}
                        <div class="mb-6">
                            <label class="block mb-2 text-sm font-medium text-gray-700">
                                <span class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 16V4m0 0L3 8m4-4l4 4m6 4v8m0 0l-4-4m4 4l4-4" />
                                    </svg>
                                    Upload Foto Outfit
                                </span>
                            </label>

                            @if ($disableCheckIn)
                            {{-- Sudah Check In: tampilkan pesan disabled --}}
                            <div class="p-6 text-center border-2 border-gray-200 border-dashed rounded-lg bg-gray-50">
                                <svg class="w-10 h-10 mx-auto mb-2 text-gray-300" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                </svg>
                                <p class="text-sm font-medium text-gray-400">Upload foto outfit tidak tersedia</p>
                                <p class="mt-1 text-xs text-gray-300">Foto outfit hanya dapat diupload saat Check
                                    In</p>

                                {{-- Tampilkan foto outfit yang sudah diupload jika ada --}}
                                @php
                                $outfitPhoto = $todayPresensis->where('status', 'CHECK_IN')->first()
                                ?->photo_outfit;
                                @endphp
                                @if ($outfitPhoto)
                                <div class="mt-3">
                                    <img src="{{ Storage::url($outfitPhoto) }}"
                                        class="object-cover mx-auto rounded-lg shadow-md max-h-32 opacity-60">
                                    <p class="mt-1 text-xs text-gray-400">Foto outfit hari ini</p>
                                </div>
                                @endif
                            </div>
                            <input type="hidden" name="photo_outfit" value="">
                            @else
                            {{-- Belum Check In: tampilkan upload --}}
                            <p class="mb-3 text-xs text-gray-500">
                                Upload foto outfit sebelum Check In. Hanya bisa diupload 1x per hari.
                            </p>

                            <div
                                class="relative p-6 text-center transition border-2 border-gray-300 border-dashed rounded-lg bg-gray-50 hover:bg-gray-100">
                                <input type="file" name="photo_outfit" id="photo_outfit" accept="image/*"
                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                                    onchange="previewOutfit(event)">

                                <div id="uploadPlaceholder" class="flex flex-col items-center gap-2">
                                    <svg class="w-12 h-12 text-gray-300" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M3 16l4-4a3 3 0 014 0l4 4m0 0l4-4a3 3 0 014 0l1 1M3 16v4a1 1 0 001 1h16a1 1 0 001-1v-4" />
                                    </svg>
                                    <p class="text-sm font-medium text-gray-600">Klik untuk upload foto</p>
                                    <p class="text-xs text-gray-400">JPG / PNG • Maks 5MB</p>
                                </div>

                                <div id="outfitPreviewContainer" class="hidden">
                                    <img id="outfitPreview" class="object-cover mx-auto rounded-lg shadow-md max-h-48">
                                    <p class="mt-2 text-xs font-medium text-green-600">Foto berhasil dipilih</p>
                                </div>
                            </div>
                            @endif
                        </div>
