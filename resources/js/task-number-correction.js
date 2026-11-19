export function taskNumberCorrection({ original, target, unitType, unit }) {
    return {
        correcting: false,
        original,
        correctionValue: original ?? '',
        target,
        unitType,
        unit,
        validCorrection: true,
        format(value) {
            if (value === null || value === undefined || String(value).trim() === '') return '—';
            const number = Number(value);
            if (!Number.isFinite(number) || number < 0) return '—';
            const formatted = number.toLocaleString('id-ID', { maximumFractionDigits: 2 });
            if (this.unitType === 'currency') return `Rp ${formatted}`;
            if (this.unitType === 'percent') return `${formatted}%`;
            return formatted + (this.unit ? ` ${this.unit}` : '');
        },
        correctionPreview() {
            return this.validCorrection ? this.format(this.correctionValue) : '—';
        },
    };
}
