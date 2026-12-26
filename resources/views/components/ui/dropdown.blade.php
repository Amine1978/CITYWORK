@props(['align' => 'right', 'width' => 'w-56'])

<div x-data="{ open: false, recaler() {
        const m = this.$refs.menu; m.style.marginLeft = m.style.marginRight = '';
        const gauche = m.offsetParent.getBoundingClientRect().left + m.offsetLeft, droite = gauche + m.offsetWidth, bord = document.documentElement.clientWidth - 16;
        const d = gauche < 16 ? 16 - gauche : (droite > bord ? bord - droite : 0);
        if (d) m.style[@js($align === 'right' ? 'marginRight' : 'marginLeft')] = (@js($align === 'right' ? -1 : 1) * d) + 'px';
    } }" x-effect="open && $nextTick(() => recaler())" class="relative" x-on:keydown.escape="open = false" x-on:click.outside="open = false">
    <div x-on:click="open = ! open">{{ $trigger }}</div>
    <div x-ref="menu" x-show="open" x-cloak
        x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="opacity-0 -translate-y-1 scale-95" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition duration-100 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        class="absolute z-40 mt-2 {{ $width }} {{ $align === 'right' ? 'right-0 origin-top-right' : 'left-0 origin-top-left' }} rounded-xl border border-slate-200/80 bg-white p-1.5 shadow-[var(--shadow-lift)] dark:border-white/10 dark:bg-[#18303a]"
        x-on:click="open = false">
        {{ $slot }}
    </div>
</div>
