<?php

namespace App\Support;

/** A presentation catalog, never a source of business permissions or live KPI values. */
final class SystemGuide
{
    private const ROLES = [
        'superadmin' => ['superadmin', 'Superadmin'], 'owner' => ['owner', 'Owner'],
        'ketua' => ['direktur', 'Ketua'], 'direktur_utama' => ['direktur', 'Direktur Utama'],
        'direktur_bisnis' => ['direktur', 'Direktur Bisnis'], 'direktur_operasional' => ['direktur', 'Direktur Operasional'],
        'kadiv' => ['kadiv', 'Kadiv'], 'korwil' => ['korwil', 'Korwil'], 'staff' => ['staff', 'Staff'],
        'manager' => ['am', 'AM'], 'fo' => ['fo', 'FO'],
    ];

    private const DUTIES = [
        'fo' => ['isi-entry', 'kpi-saya', 'laporan-fo', 'tugas-tambahan'],
        'am' => ['isi-entry', 'kpi-saya', 'laporan-harian', 'tugas-tambahan', 'isi-atasan', 'penilaian-tugas', 'validasi-fo', 'kpi-tim', 'rekonsiliasi'],
        'staff' => ['isi-entry', 'kpi-saya', 'laporan-harian', 'tugas-tambahan', 'kpi-tim', 'rekonsiliasi', 'data-resmi'],
        'korwil' => ['isi-entry', 'kpi-saya', 'laporan-harian', 'tugas-tambahan', 'isi-atasan', 'penilaian-tugas', 'validasi-fo', 'kpi-tim', 'rekonsiliasi'],
        'kadiv' => ['komposisi', 'indikator-hasil', 'membuat-tugas', 'tugas-sekali', 'tugas-harian', 'tugas-kumulatif', 'tugas-diisi-atasan', 'atur-bobot', 'edit-tugas', 'hasil-rasio', 'hasil-realisasi', 'batas-tetap', 'batas-upload', 'batas-pembanding', 'hasil-lulus-gagal', 'hasil-laporan', 'hasil-otomatis', 'hasil-gabungan', 'target-upload', 'penilaian-tugas', 'isi-atasan', 'kpi-tim', 'rekonsiliasi', 'data-resmi', 'isi-entry', 'kpi-saya', 'laporan-harian', 'tugas-tambahan'],
        'direktur' => ['komposisi', 'indikator-hasil', 'membuat-tugas', 'tugas-sekali', 'tugas-harian', 'tugas-kumulatif', 'tugas-diisi-atasan', 'edit-tugas', 'hasil-rasio', 'hasil-realisasi', 'batas-tetap', 'batas-upload', 'batas-pembanding', 'hasil-lulus-gagal', 'hasil-laporan', 'hasil-otomatis', 'hasil-gabungan', 'target-upload', 'penilaian-tugas', 'isi-atasan', 'kpi-tim', 'rekonsiliasi', 'set-hari-kerja'],
        'owner' => ['kpi-tim', 'rekonsiliasi', 'data-resmi'],
    ];

    private const CONTEXT = [
        'fo' => ['pengantar', 'faq'],
        'am' => ['pengantar', 'faq', 'komposisi', 'membuat-tugas'],
        'staff' => ['pengantar', 'faq', 'komposisi'],
        'korwil' => ['pengantar', 'faq', 'komposisi', 'membuat-tugas'],
        'kadiv' => ['pengantar', 'faq', 'laporan-fo', 'validasi-fo', 'set-hari-kerja'],
        'direktur' => ['pengantar', 'faq', 'isi-entry', 'kpi-saya', 'atur-bobot', 'laporan-fo', 'validasi-fo', 'laporan-harian', 'data-resmi', 'tugas-tambahan'],
        'owner' => ['pengantar', 'faq', 'komposisi', 'membuat-tugas', 'indikator-hasil', 'isi-entry', 'penilaian-tugas', 'isi-atasan', 'validasi-fo'],
        'superadmin' => ['pengantar', 'faq'],
    ];

    private const GROUPS = [
        'persiapan' => ['Persiapan KPI', 'Siapkan bulan, komposisi, dan indikator sebelum membagikan pekerjaan.'],
        'tugas' => ['Pengaturan Tugas', 'Pilih pola pekerjaan, pengisi, target, bobot, dan penerimanya.'],
        'hasil' => ['Pengaturan Hasil', 'Pilih kebutuhan penilaian dan ikuti contoh sampai hasilnya.'],
        'penilaian' => ['Penilaian & Pemantauan', 'Periksa laporan, berikan keputusan, dan telusuri nilai.'],
        'pribadi' => ['Pekerjaan Saya', 'Isi tugas/laporan pribadi dan periksa nilai Anda.'],
        'admin' => ['Administrasi', 'Kelola role, koreksi, lampiran, serta hasil final.'],
    ];

    private const SUMMARIES = [
        'fo' => 'Isi tugas dan laporan Anda, lalu pantau keputusan serta nilainya.',
        'am' => 'Kelola pekerjaan pribadi dan penilaian FO sesuai cabang Anda.',
        'staff' => 'Isi pekerjaan pribadi dan pantau keputusan Kadiv.',
        'korwil' => 'Kelola pekerjaan pribadi, penilaian AM, dan pemantauan wilayah.',
        'kadiv' => 'Siapkan KPI divisi, bagikan tugas, lalu periksa penilaian dan hasilnya.',
        'direktur' => 'Atur penugasan dan KPI sesuai kewenangan, lalu pantau hasilnya.',
        'owner' => 'Periksa hasil dan kelengkapan penilaian sesuai cakupan akses.',
        'superadmin' => 'Dampingi pengaturan dan kelola administrasi serta finalisasi KPI.',
    ];

    public function topics(): array
    {
        return require __DIR__.'/../../resources/guides/kpi.php';
    }

    public function journeys(): array
    {
        return require __DIR__.'/../../resources/guides/flows.php';
    }

    public function aliases(): array
    {
        return ['cek-entry' => 'penilaian-tugas', 'approve-entry' => 'penilaian-tugas',
            'upload-data-resmi' => 'data-resmi', 'setting-tugas' => 'membuat-tugas',
            'metode-hasil' => 'indikator-hasil', 'sumber-data' => 'hasil-laporan'];
    }

    public function forRoles(array $roles): array
    {
        $resolved = null;
        foreach (self::ROLES as $role => $info) {
            if (in_array($role, $roles, true)) {
                $resolved = $info;
                break;
            }
        }
        if ($resolved === null) {
            return ['noAccess' => true, 'roleLabel' => null, 'profile' => null, 'roleSummary' => '', 'sections' => [], 'groups' => [], 'aliases' => []];
        }
        [$profile, $label] = $resolved;
        $journeys = $this->journeys();
        $topics = $this->topics();
        $duty = $profile === 'superadmin' ? array_diff(array_keys($journeys), ['pengantar', 'faq']) : self::DUTIES[$profile];
        foreach (self::ROLES as $role => [$extra]) {
            if (in_array($role, $roles, true) && ! ($role === 'manager' && in_array('korwil', $roles, true))) {
                $duty = array_merge($duty, self::DUTIES[$extra] ?? []);
            }
        }
        $context = self::CONTEXT[$profile];
        $tokens = [':role' => $label, ':penilai' => match ($profile) {
            'fo' => 'AM', 'am' => 'Korwil', 'staff' => 'Kadiv', 'korwil' => 'Kadiv divisi tugas/pimpinan', 'kadiv' => 'Ketua/Direktur', default => 'atasan yang berwenang',
        }, ':bawahan' => match ($profile) {
            'am' => 'FO', 'korwil' => 'AM', 'kadiv' => 'Staff/Korwil', 'direktur' => 'Kadiv/Korwil', default => 'bawahan',
        }, ':validasi_fo' => match ($profile) {
            'am' => 'AM memeriksa laporan; setelah dicek, laporan menunggu keputusan Korwil.',
            'korwil' => 'Korwil memberi keputusan final Disetujui/Ditolak, termasuk keputusan langsung sesuai akses.',
            'superadmin' => 'Gunakan tindakan pemeriksaan/keputusan yang tersedia sesuai kebutuhan administrasi.',
            default => 'Pemeriksaan dilakukan AM dan keputusan final oleh Korwil. Hak melihat tidak selalu memberi hak tindakan.',
        }];
        $sections = [];
        foreach ($journeys as $slug => $flow) {
            $mode = in_array($slug, $duty, true) ? 'duty' : (in_array($slug, $context, true) ? 'context' : null);
            if ($mode === null) continue;
            $canSetResults = array_intersect($roles, ['superadmin', 'kadiv', 'direktur_utama', 'direktur_bisnis', 'direktur_operasional']);
            if (($flow['group'] === 'hasil' || $slug === 'indikator-hasil') && ! $canSetResults) $mode = 'context';
            if (in_array($slug, ['hasil-realisasi', 'hasil-gabungan'], true) && ! array_intersect($roles, ['superadmin', 'kadiv'])) $mode = 'context';
            if ($slug === 'laporan-harian' && ! array_intersect($roles, ['manager', 'korwil', 'staff', 'kadiv'])) $mode = 'context';

            array_walk_recursive($flow, function (&$value) use ($tokens) {
                if (is_string($value)) $value = strtr($value, $tokens);
            });
            $flow['slug'] = $slug;
            $flow['mode'] = $mode;
            $flow['links'] = [];
            foreach ($flow['steps'] as &$step) {
                $step['links'] = $this->linksFor($step['menu'], $roles, $topics);
                foreach ($step['links'] as $link) $flow['links'][$link['route']] = $link;
            }
            unset($step);
            $flow['links'] = array_values($flow['links']);
            $references = [];
            foreach ($flow['references'] as $reference) {
                $topic = $topics[$reference['topic']];
                $blocks = $reference['blocks'] === null ? $topic['blocks'] : array_map(fn ($i) => $topic['blocks'][$i], $reference['blocks']);
                $references[] = ['title' => $topic['title'], 'blocks' => $blocks];
            }
            $flow['references'] = $references;
            $flow['search'] = implode(' ', $this->strings($flow));
            $sections[] = $flow;
        }
        $available = array_column($sections, 'slug');
        foreach ($sections as &$section) $section['next'] = array_values(array_intersect($section['next'], $available));
        unset($section);
        $groups = [];
        $order = in_array($profile, ['fo', 'am', 'staff', 'korwil'], true) ? ['pribadi', 'penilaian', 'persiapan', 'tugas', 'hasil', 'admin'] : array_keys(self::GROUPS);
        foreach ($order as $id) {
            $count = count(array_filter($sections, fn ($s) => $s['mode'] === 'duty' && $s['group'] === $id));
            if ($count) $groups[] = ['id' => $id, 'title' => self::GROUPS[$id][0], 'summary' => self::GROUPS[$id][1], 'count' => $count];
        }
        return ['noAccess' => false, 'profile' => $profile, 'roleLabel' => $label, 'roleSummary' => self::SUMMARIES[$profile],
            'sections' => $sections, 'groups' => $groups, 'aliases' => $this->aliases()];
    }

    private function linksFor(?string $menu, array $roles, array $topics): array
    {
        if ($menu === null) return [];
        $topic = match ($menu) { 'field-laporan' => 'indikator-hasil', 'validasi-fo' => 'laporan-fo', default => $menu };
        $routeFilter = match ($menu) {
            'field-laporan' => ['master.fields.index'], 'indikator-hasil' => ['report-templates.index', 'user-templates.index'],
            'validasi-fo' => ['validation.index'], 'laporan-fo' => ['daily-reports-fo.index'],
            'kpi-saya' => ['tasks.my-kpi'], 'kpi-tim' => ['tasks.team-drilldown', 'kpi-reconciliation.index'], default => null,
        };
        $links = array_values(array_filter($topics[$topic]['links'], fn ($link) => array_intersect($roles, $link['roles']) && ($routeFilter === null || in_array($link['route'], $routeFilter, true))));
        foreach ($links as &$link) {
            $link['params'] = [];
            if ($menu === 'komposisi' && ! array_intersect($roles, ['superadmin', 'kadiv'])) $link['params'] = ['role' => 'kadiv'];
        }
        return $links;
    }

    private function strings(array $values): array
    {
        $strings = [];
        array_walk_recursive($values, function ($value) use (&$strings) { if (is_string($value) || is_numeric($value)) $strings[] = (string) $value; });
        return $strings;
    }

    /** Role chapters and case details share their source with the web page. */
    public function markdown(): string
    {
        $lines = ['# Panduan Pengguna Tugas dan KPI', '', 'Pilih kebutuhan sesuai peran, ikuti langkah, lalu periksa hasil dan tindak lanjutnya. Isi berasal dari sumber yang sama dengan /panduan-sistem.', ''];
        foreach (['fo', 'manager', 'staff', 'korwil', 'kadiv', 'ketua', 'direktur_utama', 'owner', 'superadmin'] as $role) {
            $data = $this->forRoles($role === 'korwil' ? ['manager', 'korwil'] : [$role]);
            array_push($lines, '## Panduan '.$data['roleLabel'], '', $data['roleSummary'], '');
            foreach ($data['sections'] as $flow) {
                if ($flow['mode'] !== 'duty') continue;
                array_push($lines, '### '.$flow['title'], '', $flow['summary'], '', '**Sebelum mulai**', '');
                foreach ($flow['before'] as $text) $lines[] = '- '.$text;
                $lines[] = '';
                foreach ($flow['steps'] as $i => $step) {
                    array_push($lines, '#### '.($i + 1).'. '.$step['title'], '', $step['action'], '');
                    foreach ($step['conditions'] as $text) $lines[] = '- '.$text;
                    if ($step['conditions']) $lines[] = '';
                    foreach ($step['branches'] as $text) $lines[] = '- '.$text;
                    if ($step['branches']) $lines[] = '';
                    if ($step['settings']) $this->markdownTable($lines, ['Pengaturan/data', 'Isi contoh'], $step['settings']);
                    if ($step['table']) $this->markdownTable($lines, $step['table']['headers'], $step['table']['rows']);
                }
                array_push($lines, '**Setelah selesai**', '');
                foreach ($flow['outcomes'] as $text) $lines[] = '- '.$text;
                $lines[] = '';
                if ($flow['problems']) {
                    array_push($lines, '**Jika ada masalah**', '');
                    $this->markdownTable($lines, ['Kondisi', 'Yang perlu dilakukan'], array_map(fn ($p) => [$p['condition'], $p['action']], $flow['problems']));
                }
            }
            array_push($lines, '**Memahami Alur Tim (bacaan tambahan)**', '');
            foreach ($data['sections'] as $flow) if ($flow['mode'] === 'context') $lines[] = '- '.$flow['title'];
            $lines[] = '';
        }
        array_push($lines, '## Referensi pengaturan dan contoh angka', '');
        foreach ($this->topics() as $topic) {
            array_push($lines, '### '.$topic['title'], '');
            foreach ($topic['blocks'] as $block) {
                array_push($lines, '#### '.$block['title'], '');
                foreach ($block['paragraphs'] as $p) array_push($lines, $p, '');
                foreach ($block['steps'] as $i => $step) $lines[] = ($i + 1).'. '.$step;
                if ($block['steps']) $lines[] = '';
                if (isset($block['table'])) $this->markdownTable($lines, $block['table']['headers'], $block['table']['rows']);
                if (isset($block['note'])) array_push($lines, '> '.$block['note'], '');
            }
        }
        return implode("\n", $lines);
    }

    private function markdownTable(array &$lines, array $headers, array $rows): void
    {
        $lines[] = '| '.implode(' | ', $headers).' |';
        $lines[] = '| '.implode(' | ', array_fill(0, count($headers), '---')).' |';
        foreach ($rows as $row) $lines[] = '| '.implode(' | ', $row).' |';
        $lines[] = '';
    }
}
