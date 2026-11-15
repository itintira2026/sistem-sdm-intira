<nav aria-label="Tahap pengaturan KPI" class="grid gap-2 sm:grid-cols-3">
    @foreach([1=>'Komposisi',2=>'Indikator Hasil',3=>'Target & Nilai'] as $index=>$label)
        @if(!empty($stepLinks[$index]))
        <a href="{{ $stepLinks[$index] }}" @if($step===$index) aria-current="step" @endif
            class="flex items-center gap-3 px-4 py-3 rounded-xl border {{ $step===$index ? 'border-teal-200 bg-teal-50 text-teal-900' : 'border-gray-200 bg-white text-gray-500 hover:border-teal-200' }}">
            <span class="flex items-center justify-center w-7 h-7 rounded-full text-xs font-semibold {{ $step===$index ? 'bg-teal-600 text-white' : 'bg-gray-100 text-gray-600' }}">{{ $index }}</span>
            <span class="text-sm font-medium">{{ $label }}</span>
        </a>
        @else
            <span aria-disabled="true" class="flex items-center gap-3 px-4 py-3 border border-gray-200 rounded-xl bg-gray-50 text-gray-400"><span class="flex items-center justify-center w-7 h-7 text-xs font-semibold bg-gray-100 rounded-full">{{ $index }}</span><span class="text-sm font-medium">{{ $label }}</span></span>
        @endif
    @endforeach
</nav>
