<span hidden data-live-meta="photo-count">{{ $fotos->count() }}</span>
<span hidden data-live-meta="photo-date">{{ \Carbon\Carbon::parse($tanggal)->translatedFormat('d F Y') }}</span>
                <div id="fotoContent">
                    @if ($fotos->count() > 0)
                        <div class="grid grid-cols-3 gap-3 px-4 md:px-0 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6">
                            @foreach ($fotos as $foto)
                                <div class="bg-white rounded-xl overflow-hidden shadow-sm border border-gray-100 hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer group"
                                    onclick="openFotoModal({{ json_encode($foto) }})">

                                    {{-- Foto --}}
                                    <div class="relative overflow-hidden bg-gray-100 aspect-square">
                                        <img src="{{ $foto['foto_url'] }}" alt="{{ $foto['nama'] }}"
                                            class="object-cover w-full h-full transition-transform duration-300 group-hover:scale-105"
                                            loading="lazy"
                                            onerror="this.closest('.aspect-square').innerHTML='<div class=\'flex items-center justify-center h-full text-gray-300\'><svg class=\'w-8 h-8\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'1.5\' d=\'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z\'/></svg></div>'">
                                    </div>

                                    {{-- Info --}}
                                    <div class="p-2">
                                        <p class="text-xs font-semibold leading-tight text-gray-800 truncate">
                                            {{ $foto['nama'] }}
                                        </p>
                                        <p class="text-xs text-gray-400 truncate mt-0.5">
                                            {{ $foto['cabang'] }}
                                        </p>
                                        <p class="text-xs font-medium text-teal-600 mt-0.5">
                                            {{ $foto['jam'] }}
                                        </p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        {{-- Empty State --}}
                        <div
                            class="flex flex-col items-center justify-center py-20 bg-white border border-gray-100 rounded-xl">
                            <div class="flex items-center justify-center w-16 h-16 mb-4 bg-gray-100 rounded-full">
                                <svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <p class="text-sm font-medium text-gray-400">Tidak ada foto</p>
                            <p class="mt-1 text-xs text-gray-300">
                                Belum ada foto
                                {{ ['CHECK_IN'=>'Check In', 'ISTIRAHAT_OUT'=>'Istirahat Out', 'ISTIRAHAT_IN'=>'Istirahat In', 'CHECK_OUT'=>'Check Out', 'OUTFIT'=>'Outfit'][$tipeFilter] ?? $tipeFilter }}
                                pada tanggal ini
                            </p>
                        </div>
                    @endif
                </div>
