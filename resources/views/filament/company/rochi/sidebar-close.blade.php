{{-- Di layar sempit, tombol silang bawaan di bilah atas tertutup oleh menunya sendiri. --}}
<button
    type="button"
    class="sidebar-close"
    x-data="{
        close() {
            this.$store.sidebar.close()
            this.$nextTick(() => document.querySelector('.fi-topbar-open-sidebar-btn')?.focus())
        },
    }"
    x-on:click="close()"
    x-on:keydown.escape.window="if ($store.sidebar.isOpen && window.innerWidth < 1024) close()"
>
    <x-filament::icon icon="heroicon-o-x-mark" class="h-6 w-6" aria-hidden="true" />
    Tutup<span class="sr-only"> menu</span>
</button>
