// Presentation helpers only. Scores and save validation remain on the server.
export function summarizeResultWeights(rows, budget, hasComposition) {
    const included = rows.filter(row => row.used !== false && row.kpi);
    const filled = included.filter(row => row.weight !== '' && row.weight !== null);
    const total = Math.round(filled.reduce((sum, row) => sum + (Number(row.weight) || 0), 0) * 100) / 100;
    const remaining = Math.round((Number(budget) - total) * 100) / 100;
    let message = 'Belum ada indikator yang ditandai masuk penilaian KPI.';
    if (included.length) {
        if (!filled.length) message = hasComposition ? 'Isi bobot asli setiap indikator sesuai porsi Hasil.' : 'Tanpa bobot, indikator dinilai sama rata sesuai aturan periode ini.';
        else if (filled.length !== included.length) message = 'Masih ada indikator KPI yang belum diisi bobotnya.';
        else if (Math.abs(remaining) < 0.01) message = 'Total bobot sudah sesuai porsi Hasil. Simpan draf, lalu aktifkan sesuai aturan yang berlaku.';
        else message = remaining > 0 ? 'Masih ada sisa bobot yang perlu dibagikan.' : 'Total bobot melebihi porsi Hasil.';
    }
    const valid = hasComposition
        ? filled.length === included.length && Math.abs(remaining) < 0.000001
        : !included.length || !filled.length || (filled.length === included.length && Math.abs(remaining) <= 0.01);
    if (hasComposition && Number(budget) === 0 && !included.length) message = 'Porsi Hasil 0%; tidak ada bobot Hasil yang perlu dialokasikan.';
    return { total, remaining, included: included.length, filled: filled.length, message, valid };
}

export function resultEditor(options) {
    return {
        ...options,
        dirty: false,
        selectionOrder: [],
        summary: summarizeResultWeights([], options.budget, options.hasComposition),
        init() { this.$nextTick(() => this.refresh()); },
        changed(event) {
            this.dirty = true;
            const target = event?.target;
            if (event?.type === 'change' && target?.checked && !target.disabled
                && target.matches('[data-indicator-use], .kpi-cb')) {
                const id = target.closest('[data-field-row]')?.dataset.fieldId;
                if (id) this.selectionOrder = [...this.selectionOrder.filter(value => value !== id), id];
            }
            this.refresh();
        },
        refresh() {
            const root = this.$el.closest('[data-result-editor]') || this.$el;
            const rows = [...root.querySelectorAll('[data-field-row]')].map(row => ({
                used: !!row.querySelector('[data-indicator-use]')?.checked,
                kpi: !!row.querySelector('.kpi-cb')?.checked,
                weight: row.querySelector('[data-indicator-weight]')?.value ?? '',
            }));
            this.summary = summarizeResultWeights(rows, this.budget, this.hasComposition);
        },
        number(value) { return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 }); },
    };
}

const methods = {
    ratio: ['Pencapaian target', 'Capaian dibagi target, maksimal 100%.', 'Target 6, capaian 4 menghasilkan 66,7%. Capaian 8 tetap 100%.'],
    cap_actual: ['Dibatasi realisasi', 'Nilai yang dinilai adalah yang lebih kecil antara capaian dan realisasi resmi, lalu dibagi target.', 'Target 3 juta, realisasi 2,4 juta dan input 3,1 juta menghasilkan 80%.'],
    threshold: ['Ambang bertahap', 'Nilai dinilai terhadap batas. Arah penilaian menentukan apakah nilai kecil atau besar lebih baik.', 'Untuk makin kecil lebih baik: batas 1 juta, capaian 1,2 juta menghasilkan 80%.'],
    pass_fail: ['Lulus atau gagal', 'Lulus mendapat 100%, gagal mendapat 0%. Tepat pada batas termasuk lulus.', 'Untuk makin kecil lebih baik: batas 5, capaian 5 lulus; capaian 5,01 gagal.'],
    green_count: ['Cabang hijau', 'Menghitung proporsi cabang yang memenuhi target hijau.', 'Metode ini belum didukung oleh perhitungan KPI saat ini.'],
};

export function resultIndicator(options) {
    return {
        ...options,
        get effectiveFormula() { return this.formula || this.master.formula || ''; },
        get effectiveDirection() { return this.direction || this.master.direction || 'higher_better'; },
        get effectiveCollect() { return this.collect || this.master.collect || 'sum'; },
        get effectiveLevel() { return this.level || this.master.level || 'user'; },
        get method() { return methods[this.effectiveFormula] || ['Belum ada metode', 'Pilih metode penilaian atau lengkapi pengaturan awal indikator.', '']; },
        get sourceLabel() {
            if (this.autoSource === 'attendance') return 'Kepatuhan laporan harian (otomatis)';
            return { form: 'Laporan FO', upload: 'Target & nilai dari unggahan', daily: 'Isian laporan harian' }[this.master.source] || 'Mengikuti indikator';
        },
        get unsupported() { return this.effectiveFormula === 'green_count' || (this.master.source === 'form' && this.effectiveCollect === 'latest'); },
        get example() {
            if (this.effectiveDirection !== 'lower_better' && this.effectiveFormula === 'threshold') return 'Untuk makin besar lebih baik: batas 100, capaian 80 menghasilkan 80%.';
            if (this.effectiveDirection !== 'lower_better' && this.effectiveFormula === 'pass_fail') return 'Untuk makin besar lebih baik: batas 5, capaian 5 lulus; capaian 4,99 gagal.';
            return this.method[2];
        },
    };
}
