import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';

/* ---------- Thème clair / sombre / système ---------- */
const THEME_KEY = 'citywork.theme';
const media = window.matchMedia('(prefers-color-scheme: dark)');

Alpine.store('theme', {
    mode: localStorage.getItem(THEME_KEY) || 'system',
    get isDark() {
        return this.mode === 'dark' || (this.mode === 'system' && media.matches);
    },
    set(mode) {
        this.mode = mode;
        localStorage.setItem(THEME_KEY, mode);
        this.apply();
    },
    cycle() {
        this.set({ system: 'light', light: 'dark', dark: 'system' }[this.mode] || 'system');
    },
    apply() {
        document.documentElement.classList.toggle('dark', this.isDark);
    },
});
media.addEventListener('change', () => Alpine.store('theme').apply());

/* ---------- Barre latérale repliable ---------- */
const SIDEBAR_KEY = 'citywork.sidebar-collapsed';
Alpine.store('sidebar', {
    collapsed: localStorage.getItem(SIDEBAR_KEY) === '1',
    mobileOpen: false,
    toggle() {
        this.collapsed = !this.collapsed;
        localStorage.setItem(SIDEBAR_KEY, this.collapsed ? '1' : '0');
    },
});

/* ---------- Notifications (toasts) ---------- */
let toastId = 0;
Alpine.store('toasts', {
    items: [],
    push({ type = 'success', title = '', message = '', timeout = 4500 } = {}) {
        const id = ++toastId;
        this.items.push({ id, type, title, message });
        if (timeout > 0) setTimeout(() => this.dismiss(id), timeout);
    },
    dismiss(id) {
        this.items = this.items.filter((t) => t.id !== id);
    },
});

// Livewire : $this->dispatch('toast', type: 'success', title: '…', message: '…')
window.addEventListener('toast', (e) => {
    const detail = Array.isArray(e.detail) ? e.detail[0] : e.detail;
    Alpine.store('toasts').push(detail || {});
});

/* ---------- Palette de commandes (Ctrl+K) ---------- */
Alpine.data('commandPalette', () => ({
    open: false,
    active: 0,
    init() {
        window.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                this.toggle();
            }
        });
        window.addEventListener('open-command-palette', () => this.show());
    },
    show() {
        this.open = true;
        this.active = 0;
        this.$nextTick(() => this.$refs.search?.focus());
    },
    toggle() {
        this.open ? this.close() : this.show();
    },
    close() {
        this.open = false;
    },
    items() {
        return [...this.$root.querySelectorAll('[data-palette-item]')];
    },
    move(step) {
        const list = this.items();
        if (!list.length) return;
        this.active = (this.active + step + list.length) % list.length;
        list[this.active].scrollIntoView({ block: 'nearest' });
    },
    go() {
        const item = this.items()[this.active];
        if (item) item.click();
    },
}));

/* ---------- Graphiques (ApexCharts chargé à la demande) ---------- */
// Couleurs lues dans les variables CSS : elles suivent la charte du centre.
const cssVar = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
const palette = () => ({
    primary: cssVar('--color-primary-600', '#0E7C7B'), night: cssVar('--color-night-700', '#1F3A5F'),
    amber: cssVar('--color-accent-400', '#F5A524'), green: '#059669', red: '#DC2626', slate: '#94A3B8',
    // Séries distinctes (contrôlées pour le daltonisme), une teinte par thème.
    ...(Alpine.store('theme').isDark
        ? { serie1: '#338ced', serie2: '#e76624', serie3: '#00a888', perte: '#eb6263', repere: '#64748B', objectif: '#E2E8F0' }
        : { serie1: '#257de0', serie2: '#f47230', serie3: '#00b894', perte: '#ec4647', repere: '#CBD5E1', objectif: '#334155' }),
});
const montant = (v) => new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(v) + ' TND';
const compact = (v) => new Intl.NumberFormat('fr-FR', { notation: 'compact', maximumFractionDigits: 1 }).format(v);

Alpine.data('chart', (cfg) => ({
    instance: null,
    async init() {
        const { default: ApexCharts } = await import('apexcharts');
        this.$refs.canvas.replaceChildren(); // retire le squelette de chargement
        this.instance = new ApexCharts(this.$refs.canvas, this.options());
        await this.instance.render();
        this.$watch('$store.theme.isDark', () => this.instance?.updateOptions(this.options(), false, false));
    },
    destroy() {
        this.instance?.destroy();
    },
    options() {
        const dark = Alpine.store('theme').isDark;
        const text = dark ? '#cbd5e1' : '#475569';
        const grid = dark ? 'rgba(255,255,255,0.08)' : '#e2e8f0';
        const fmt = cfg.unit === 'money' ? montant : cfg.unit === 'percent' ? (v) => Math.round(v) + ' %' : (v) => v;
        const mixte = cfg.type === 'mixte'; // colonnes et ligne (objectif) sur le même axe
        const base = {
            chart: {
                type: mixte ? 'line' : cfg.type, stacked: !!cfg.stacked, height: cfg.height || 280, fontFamily: 'Inter Variable, ui-sans-serif, system-ui',
                toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent', foreColor: text,
                animations: { enabled: !window.matchMedia('(prefers-reduced-motion: reduce)').matches, speed: 200 },
            },
            theme: { mode: dark ? 'dark' : 'light' },
            colors: (cfg.colors || ['primary', 'amber']).map((c) => palette()[c] || c),
            // Barres empilées : un segment nul ne doit pas laisser de trait.
            series: cfg.stacked ? cfg.series.map((s) => ({ ...s, data: s.data.map((v) => v || null) })) : cfg.series,
            dataLabels: { enabled: false },
            legend: { position: 'bottom', fontSize: '13px', markers: { size: 6, shape: 'circle', strokeWidth: 0 } },
            tooltip: { theme: dark ? 'dark' : 'light', y: { formatter: (v) => (v === null || v === undefined ? '—' : fmt(v)) } },
            grid: { borderColor: grid, strokeDashArray: 4 },
            noData: { text: cfg.empty || '' },
        };
        if (cfg.type === 'donut') {
            return {
                ...base, labels: cfg.labels,
                stroke: { width: 2, colors: [dark ? '#132326' : '#ffffff'] },
                plotOptions: { pie: { donut: { size: '68%', labels: { show: true,
                    value: { formatter: (v) => montant(Number(v)), fontSize: '15px', fontWeight: 700, color: dark ? '#fff' : '#16252B' },
                    total: { show: true, label: cfg.totalLabel || 'Total', color: text,
                        formatter: (w) => montant(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
            };
        }
        return {
            ...base,
            xaxis: { categories: cfg.categories, axisBorder: { show: false }, axisTicks: { show: false }, labels: { rotate: 0, hideOverlappingLabels: true, trim: false, style: { fontSize: '12px' } } },
            yaxis: { min: cfg.unit === 'percent' ? 0 : undefined, max: cfg.unit === 'percent' ? 100 : undefined, tickAmount: 4,
                labels: { formatter: cfg.unit === 'percent' ? (v) => Math.round(v) + ' %' : compact } },
            plotOptions: { bar: { borderRadius: 4, columnWidth: '55%' } },
            stroke: mixte
                ? { width: cfg.series.map((s) => (s.type === 'line' ? 2 : 0)), dashArray: cfg.series.map((s) => (s.type === 'line' ? 5 : 0)), curve: 'straight' }
                : cfg.type === 'bar' ? { show: true, width: 2, colors: ['transparent'] } : { curve: 'smooth', width: cfg.fin ? 2 : 3 },
            fill: cfg.type === 'area' ? { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.02 } } : { opacity: 1 },
            markers: { size: mixte ? cfg.series.map((s) => (s.type === 'line' ? 4 : 0)) : cfg.type === 'bar' ? 0 : 3, strokeWidth: 0 },
        };
    },
}));

/*
 * Signature tracée (souris, doigt, stylet) ou nom saisi, exportée en PNG transparent
 * vers la propriété Livewire « image ». Utilisée pour le client et pour le représentant.
 */
Alpine.data('signaturePad', (cfg = {}) => ({
    nom: cfg.nom ?? '',
    mode: cfg.mode ?? 'trace',
    propriete: cfg.propriete ?? 'image',
    traits: 0,
    ctx: null,
    init() {
        const canvas = this.$refs.canvas;
        const ajuster = () => {
            const r = canvas.getBoundingClientRect();
            if (!r.width) return;
            const ratio = window.devicePixelRatio || 1;
            canvas.width = r.width * ratio;
            canvas.height = r.height * ratio;
            this.ctx = canvas.getContext('2d');
            this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.4;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#1b2a4a';
            this.traits = 0;
        };
        ajuster();
        new ResizeObserver(() => { if (!this.traits) ajuster(); }).observe(canvas);
        let dessin = false;
        const point = (e) => { const r = canvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
        canvas.addEventListener('pointerdown', (e) => {
            if (!this.ctx) ajuster();
            dessin = true; canvas.setPointerCapture(e.pointerId);
            const [x, y] = point(e); this.ctx.beginPath(); this.ctx.moveTo(x, y);
        });
        canvas.addEventListener('pointermove', (e) => {
            if (!dessin) return;
            const [x, y] = point(e); this.ctx.lineTo(x, y); this.ctx.stroke(); this.traits++;
        });
        const fin = () => { dessin = false; };
        canvas.addEventListener('pointerup', fin);
        canvas.addEventListener('pointercancel', fin);
    },
    effacer() {
        const c = this.$refs.canvas;
        this.ctx?.clearRect(0, 0, c.width, c.height);
        this.traits = 0;
    },
    async exporter() {
        let data = '';
        if (this.mode === 'saisie') {
            const c = document.createElement('canvas');
            c.width = 900; c.height = 260;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#1b2a4a';
            ctx.textBaseline = 'middle';
            let taille = 96;
            const texte = (this.nom || '').trim();
            do { ctx.font = `italic ${taille}px Georgia, 'Times New Roman', serif`; taille -= 4; } while (ctx.measureText(texte).width > 860 && taille > 30);
            ctx.fillText(texte, 20, 130);
            data = texte ? c.toDataURL('image/png') : '';
        } else if (this.traits > 2) {
            data = this.$refs.canvas.toDataURL('image/png');
        }
        this.$wire.set(this.propriete, data, false);
    },
}));

/*
 * Barre d'outils des modèles de documents : insère le balisage léger (**gras**, *italique*,
 * « - » liste, {champ}, [si champ]…[/si]) à la position du curseur, puis prévient Livewire.
 */
Alpine.data('editeurModele', () => ({
    zone() { return this.$refs.zone; },
    remplacer(debut, fin, texte, selDebut, selFin) {
        const z = this.zone();
        z.focus();
        z.setRangeText(texte, debut, fin, 'end');
        if (selDebut !== undefined) z.setSelectionRange(selDebut, selFin);
        z.dispatchEvent(new Event('input', { bubbles: true }));
    },
    envelopper(avant, apres) {
        const z = this.zone();
        const [d, f] = [z.selectionStart, z.selectionEnd];
        const sel = z.value.slice(d, f);
        this.remplacer(d, f, avant + sel + apres, d + avant.length, d + avant.length + sel.length);
    },
    inserer(texte) {
        if (texte === '{}') return;
        const z = this.zone();
        this.remplacer(z.selectionStart, z.selectionEnd, texte);
    },
    condition(champ) {
        if (!champ) return;
        this.envelopper('[si ' + champ + ']', '[/si]');
    },
    liste() {
        const z = this.zone();
        const debut = z.value.lastIndexOf('\n', z.selectionStart - 1) + 1;
        let fin = z.value.indexOf('\n', z.selectionEnd);
        if (fin === -1) fin = z.value.length;
        const lignes = z.value.slice(debut, fin).split('\n')
            .map((l) => (l.trim() === '' || l.startsWith('- ') ? l : '- ' + l)).join('\n');
        this.remplacer(debut, fin, lignes);
    },
}));

Livewire.start();
