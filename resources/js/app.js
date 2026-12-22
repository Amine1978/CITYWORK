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
        const base = {
            chart: {
                type: cfg.type, height: cfg.height || 280, fontFamily: 'Inter Variable, ui-sans-serif, system-ui',
                toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent', foreColor: text,
                animations: { enabled: !window.matchMedia('(prefers-reduced-motion: reduce)').matches, speed: 200 },
            },
            theme: { mode: dark ? 'dark' : 'light' },
            colors: (cfg.colors || ['primary', 'amber']).map((c) => palette()[c] || c),
            series: cfg.series,
            dataLabels: { enabled: false },
            legend: { position: 'bottom', fontSize: '13px', markers: { size: 6, shape: 'circle', strokeWidth: 0 } },
            tooltip: { theme: dark ? 'dark' : 'light', y: { formatter: fmt } },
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
            stroke: cfg.type === 'bar' ? { show: true, width: 2, colors: ['transparent'] } : { curve: 'smooth', width: 3 },
            fill: cfg.type === 'area' ? { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.02 } } : { opacity: 1 },
            markers: { size: cfg.type === 'bar' ? 0 : 3, strokeWidth: 0 },
        };
    },
}));

Livewire.start();
