export function normalizeGuideText(value) {
    return String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('id').replace(/\s+/g, ' ').trim();
}

export function filterGuideTopics(topics, query) {
    const words = normalizeGuideText(query).split(' ').filter(Boolean);
    return topics.filter(topic => words.every(word => normalizeGuideText(topic.search).includes(word)));
}

export function resolveGuideAnchor(hash, ids, aliases = {}) {
    let id;
    try { id = decodeURIComponent(String(hash).replace(/^#/, '')); } catch { return null; }
    id = Object.hasOwn(aliases, id) ? aliases[id] : id;
    return ids.includes(id) ? id : null;
}

export function systemGuide(options = {}) {
    return {
        query: '', topics: [], active: '', activeGroup: '', activeStep: 0, notice: '',
        groups: options.groups || [], scroller: null, scrollListener: null, frame: null,
        navigationFrame: null, navigationVersion: 0,
        init() {
            this.topics = [...this.$root.querySelectorAll('[data-guide-card]')].map(el => ({
                id: el.dataset.slug, title: el.dataset.title, mode: el.dataset.mode,
                group: el.dataset.group, search: el.dataset.search,
            }));
            this.activeGroup = this.groups.length === 1 ? this.groups[0].id : '';
            this.scroller = this.$root.closest('main') || window;
            this.scrollListener = () => {
                if (this.frame !== null || !this.active) return;
                this.frame = requestAnimationFrame(() => { this.frame = null; this.spy(); });
            };
            this.scroller.addEventListener('scroll', this.scrollListener, {passive:true});
            this.$nextTick(() => this.onHash(false));
        },
        destroy() {
            this.scroller?.removeEventListener('scroll', this.scrollListener);
            if (this.frame !== null) cancelAnimationFrame(this.frame);
            if (this.navigationFrame !== null) cancelAnimationFrame(this.navigationFrame);
            this.navigationVersion++;
        },
        get visibleTopics() {
            if (this.query.trim()) return filterGuideTopics(this.topics, this.query);
            if (this.activeGroup === 'context') return this.topics.filter(topic => topic.mode === 'context');
            return this.topics.filter(topic => topic.mode === 'duty' && topic.group === this.activeGroup);
        },
        get groupTitle() { return this.activeGroup === 'context' ? 'Memahami Alur Tim' : this.groups.find(group => group.id === this.activeGroup)?.title || 'Pilih kebutuhan'; },
        get contextCount() { return this.topics.filter(topic => topic.mode === 'context').length; },
        get activeTitle() { return this.topics.find(topic => topic.id === this.active)?.title || ''; },
        cardVisible(id) { return this.visibleTopics.some(topic => topic.id === id); },
        selectGroup(id) {
            if (id !== 'context' && !this.groups.some(group => group.id === id)) return;
            this.activeGroup = id;
            this.query = '';
            this.notice = '';
        },
        allGroups() { this.activeGroup = this.groups.length === 1 ? this.groups[0].id : ''; this.query = ''; this.notice = ''; },
        go(id, smooth = true, updateHistory = true) {
            if (!this.topics.some(topic => topic.id === id)) return;
            this.active = id;
            this.activeStep = 0;
            this.notice = '';
            if (updateHistory && location.hash !== `#${id}`) history.pushState(null, '', `#${id}`);
            this.scrollTo(`flow-${id}`, smooth);
        },
        backToList() {
            this.active = '';
            this.notice = '';
            this.activeStep = 0;
            history.pushState(null, '', location.pathname + location.search);
            this.scrollTo('guide-picker', false);
        },
        onHash(smooth = true) {
            if (!location.hash) {
                if (this.active) { this.active = ''; this.scrollTo('guide-picker', smooth); }
                return;
            }
            const id = resolveGuideAnchor(location.hash, this.topics.map(topic => topic.id), options.aliases || {});
            if (!id) {
                this.active = '';
                this.notice = 'Alur ini tidak tersedia untuk peran Anda. Pilih kebutuhan yang tersedia di bawah.';
                this.scrollTo('guide-picker', false);
                return;
            }
            if (location.hash !== `#${id}`) history.replaceState(null, '', `#${id}`);
            if (this.active !== id) this.go(id, smooth, false);
        },
        goStep(index) {
            this.activeStep = index;
            this.scrollTo(`flow-${this.active}-step-${index}`, true);
        },
        scrollTo(id, smooth) {
            const version = ++this.navigationVersion;
            if (this.navigationFrame !== null) cancelAnimationFrame(this.navigationFrame);
            this.$nextTick(() => {
                if (version !== this.navigationVersion) return;
                // Wait until Alpine has revealed the selected template and its groups.
                this.navigationFrame = requestAnimationFrame(() => {
                    this.navigationFrame = requestAnimationFrame(() => {
                        this.navigationFrame = null;
                        if (version !== this.navigationVersion) return;
                        const el = document.getElementById(id);
                        if (!el) return;
                        (el.querySelector('[data-guide-heading]') || el).focus({preventScroll:true});
                        const behavior = smooth && !window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'auto';
                        if (this.scroller && this.scroller !== window) {
                            const top = this.scroller.scrollTop + el.getBoundingClientRect().top - this.scroller.getBoundingClientRect().top - 16;
                            this.scroller.scrollTo({top:Math.max(0,top), behavior});
                        } else el.scrollIntoView({behavior, block:'start'});
                    });
                });
            });
        },
        spy() {
            if (!this.active) return;
            const line = (this.scroller === window ? 0 : this.scroller.getBoundingClientRect().top) + 100;
            let index = 0;
            this.$root.querySelectorAll('[data-guide-step]').forEach(el => {
                if (el.getBoundingClientRect().top <= line) index = Number(el.dataset.guideStep);
            });
            this.activeStep = index;
        },
    };
}
