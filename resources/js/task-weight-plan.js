export function taskWeightPlan({ enabled, previewUrl, guidanceUrl, csrf }) {
    return {
        bulkEnabled: enabled, bulkMode: false, weightPlan: null, weightSubmitError: '',
        weightGuidance: null, weightGuidanceLoading: false, weightGuidanceError: '',
        guidanceRequest: 0, guidanceTimer: null,
        queueWeightGuidance() {
            clearTimeout(this.guidanceTimer);
            const requestId = ++this.guidanceRequest;
            this.weightPlan = null;
            this.weightGuidance = null;
            this.bulkMode = false;
            this.weightSubmitError = '';
            this.weightGuidanceError = '';
            this.weightGuidanceLoading = false;
            if (!this.validPeriod() || !this.divisionScope || !this.selected.length) return;
            this.weightGuidanceLoading = true;
            this.guidanceTimer = setTimeout(() => this.loadWeightGuidance(requestId), 250);
        },
        async loadWeightGuidance(requestId) {
            const context = { period_end: this.periodEnd, division_scope: this.divisionScope, assignee_ids: [...this.selected] };
            try {
                let response;
                if (enabled) {
                    response = await fetch(previewUrl, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(context) });
                } else {
                    const params = new URLSearchParams({ period_end: context.period_end, division_scope: context.division_scope });
                    context.assignee_ids.forEach(id => params.append('assignee_ids[]', id));
                    response = await fetch(`${guidanceUrl}?${params}`, { headers: { Accept: 'application/json' } });
                }
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || 'Pembagian bobot belum dapat dimuat.');
                if (requestId !== this.guidanceRequest) return;
                if (enabled) {
                    result.groups.forEach(group => group.tasks.forEach(task => { task.newWeight = task.weight ?? ''; }));
                    this.weightPlan = result;
                } else this.weightGuidance = result;
            } catch (error) {
                if (requestId === this.guidanceRequest) this.weightGuidanceError = error.message || 'Muat ulang pembagian bobot lalu coba lagi.';
            } finally {
                if (requestId === this.guidanceRequest) this.weightGuidanceLoading = false;
            }
        },
        groupTotal(group) {
            const old = this.bulkMode ? group.tasks.reduce((sum, task) => sum + Math.round(Number(task.newWeight || 0) * 100), 0) : Math.round(group.existing_weight * 100);
            return (old + Math.round(Number(this.newWeight || 0) * 100)) / 100;
        },
        groupRemaining(group) { return group.budget === null ? null : (Math.round(group.budget * 100) - Math.round(this.groupTotal(group) * 100)) / 100; },
        weightOverflow() {
            return !!this.weightPlan?.groups.some(group => group.budget !== null && Math.round((group.existing_weight + Number(this.newWeight || 0)) * 100) > Math.round(group.budget * 100));
        },
        weightBlocked() {
            if (!enabled) return false;
            if (!this.weightPlan || this.weightGuidanceLoading || this.weightGuidanceError) return true;
            if (!this.bulkMode) return this.weightOverflow();
            return !this.weightPlan.can_adjust || this.weightPlan.groups.some(group => group.budget === null || this.groupRemaining(group) !== 0 || group.tasks.some(task => !/^\d+(?:\.\d{1,2})?$/.test(String(task.newWeight)) || Number(task.newWeight) > 100));
        },
        weightPlanPayload() {
            if (!enabled || !this.bulkMode || !this.weightPlan) return '';
            return JSON.stringify({ fingerprint: this.weightPlan.fingerprint, groups: Object.fromEntries(this.weightPlan.groups.map(group => [group.key, Object.fromEntries(group.tasks.map(task => [task.task_id, task.newWeight]))])) });
        },
        guardWeightSubmit(event) {
            if (this.weightBlocked()) {
                event.preventDefault();
                this.weightSubmitError = this.weightGuidanceError || (this.bulkMode ? 'Lengkapi pembagian semua kelompok sampai sisa bobot tepat 0%.' : 'Muat pembagian bobot dan sesuaikan bobot lama jika melebihi jatah sebelum menyimpan.');
                this.$nextTick(() => this.$el.querySelector('[data-weight-plan]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
            }
        },
    };
}
