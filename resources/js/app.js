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

Livewire.start();
