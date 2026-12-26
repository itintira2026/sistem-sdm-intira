export function monthBounds(month) {
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(month || '')) return null;
    const [year, number] = month.split('-').map(Number);
    if (year < 1) return null;
    const leap = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
    const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][number - 1];
    return { start: `${month}-01`, end: `${month}-${days}` };
}

export function dateInMonth(date, month) {
    const bounds = monthBounds(month);
    return !!bounds && /^\d{4}-\d{2}-\d{2}$/.test(date || '') && date >= bounds.start && date <= bounds.end;
}

export function taskPeriod(options = {}) {
    return {
        kpiMonth: options.month || '', repeatMode: options.mode || 'once',
        taskDate: options.taskDate || '', periodStart: options.periodStart || '', rangeEnd: options.periodEnd || '',
        monthStart() { return monthBounds(this.kpiMonth)?.start || ''; },
        monthEnd() { return monthBounds(this.kpiMonth)?.end || ''; },
        effectiveEnd() { return this.repeatMode === 'once' ? this.taskDate : this.rangeEnd; },
        validPeriod() {
            if (this.repeatMode === 'once') return dateInMonth(this.taskDate, this.kpiMonth);
            return ['daily_split', 'cumulative'].includes(this.repeatMode)
                && dateInMonth(this.periodStart, this.kpiMonth) && dateInMonth(this.rangeEnd, this.kpiMonth)
                && this.periodStart <= this.rangeEnd;
        },
        clearOutsideMonth() {
            for (const key of ['taskDate', 'periodStart', 'rangeEnd']) {
                if (this[key] && !dateInMonth(this[key], this.kpiMonth)) this[key] = '';
            }
        },
    };
}
