<?php
// Synthetic, internally consistent example: 80% * 40% + 90% * 60% = 86%.
return [
    'composition' => ['total'=>.86, 'task'=>.8, 'result'=>.9, 'task_weight'=>.4, 'result_weight'=>.6,
        'divisions'=>array_fill_keys(array_keys(config('daily_report_fo.score_divisions')), .86)],
    'taskDetails' => ['mode'=>'composed', 'divisions'=>[[
        'label'=>'Finance', 'expected_weight'=>40, 'actual_weight'=>40, 'score'=>80, 'issues'=>[],
        'tasks'=>array_map(fn ($weight, $title) => ['title'=>$title, 'period_start'=>'01/11/2026', 'period_end'=>'30/11/2026',
            'tracking'=>'Numerik', 'mode'=>'Kumulatif', 'target'=>'10 dokumen', 'weight'=>$weight, 'progress'=>80, 'points'=>.8*$weight,
            'pending'=>false, 'status'=>'Tercapai sebagian', 'note'=>null], [24,16], ['Rekap dokumen bulanan','Verifikasi dokumen']),
    ]]],
];
