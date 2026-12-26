@include('kpi-reconciliation.partials.task-details', ['row' => $row, 'mode' => $mode, 'num' => $num, 'showTaskWeights' => $showTaskWeights])
<h4 class="mb-3 text-sm font-semibold text-gray-800">KPI Hasil</h4>
<div class="overflow-x-auto">
    <table class="w-full text-xs min-w-[640px]">
        <thead class="text-gray-400 uppercase"><tr>
            <th class="py-1 text-left">Divisi</th><th class="py-1 text-left">Item</th><th class="py-1 text-right">Bobot</th>
            <th class="py-1 text-right">Nilai</th><th class="py-1 text-right">Batas / target</th><th class="py-1 text-center">Status</th><th class="py-1 text-right">Poin</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-100">
            @foreach ($row['items'] as $item)
                <tr>
                    <td class="py-1 text-gray-500">{{ $divisionLabels[$item['division']] ?? $item['division'] }}</td>
                    <td class="py-1 font-medium text-gray-700">{{ $item['name'] }}</td>
                    <td class="py-1 text-right text-gray-500">{{ $item['weight'] !== null ? $num($item['weight']) . '%' : '-' }}</td>
                    <td class="py-1 text-right text-gray-700">{{ $num($item['value']) }}</td>
                    <td class="py-1 text-right text-gray-700">{{ $num($item['limit']) }}</td>
                    <td class="py-1 text-center"><span class="px-2 py-0.5 rounded-full {{ $tones[$item['tone']] }}">{{ $item['label'] }}</span></td>
                    <td class="py-1 text-right text-gray-700">{{ $item['points'] !== null ? $num($item['points']) : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="mt-2 text-[11px] text-gray-400">Poin = skor × bobot. Kalau ada item yang tidak dihitung, bobot sisanya dinormalisasi, jadi jumlah poin bisa berbeda dari total.</p>
