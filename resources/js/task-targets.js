export function taskTargets() {
    return {
        bulkTarget: '',
        bulkTargetMessage: '',
        bulkTargetError: '',
        isTargetEmpty(value) {
            return value === null || value === undefined || String(value).trim() === '';
        },
        missingTargetCount() {
            return this.selected.filter(id => this.isTargetEmpty(this.targets[id])).length;
        },
        applyBulkTarget() {
            this.bulkTargetMessage = '';
            this.bulkTargetError = '';
            if (this.trackingMode !== 'numeric') return;
            if (!this.selected.length) {
                this.bulkTargetError = 'Pilih penerima terlebih dahulu.';
                return;
            }
            const raw = String(this.bulkTarget).trim();
            const value = raw.replace(',', '.');
            if (!/^\d+(?:[.,]\d{1,2})?$/.test(raw) || !Number.isFinite(Number(value))) {
                this.bulkTargetError = 'Isi Target umum tanpa pemisah ribuan, maksimal dua angka desimal.';
                return;
            }
            if (this.repeatMode !== 'cumulative' && this.proportional && Number(value) <= 0) {
                this.bulkTargetError = 'Target penilaian proporsional wajib lebih dari nol.';
                return;
            }
            if (this.unitType === 'percent' && Number(value) > 100) {
                this.bulkTargetError = 'Target dengan satuan Persen maksimal 100.';
                return;
            }
            const emptyIds = this.selected.filter(id => this.isTargetEmpty(this.targets[id]));
            for (const id of emptyIds) this.targets[id] = value;
            this.bulkTargetMessage = `Target diterapkan ke ${emptyIds.length} orang; ${this.selected.length - emptyIds.length} target sebelumnya dipertahankan.`;
        },
    };
}
