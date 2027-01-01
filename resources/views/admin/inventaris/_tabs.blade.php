<nav class="inventory-tabs" aria-label="Navigasi Pemantauan Inventaris">
    <a href="{{ route('admin.inventaris.index') }}" class="{{ request()->routeIs('admin.inventaris.index', 'admin.inventaris.daftar') ? 'active' : '' }}">
        Daftar Inventaris
    </a>
    <a href="{{ route('admin.verifikasi-mutasi.index') }}" class="{{ request()->routeIs('admin.verifikasi-mutasi.index') ? 'active' : '' }}">
        Verifikasi Mutasi
    </a>
    <a href="{{ route('admin.verifikasi-mutasi.riwayat') }}" class="{{ request()->routeIs('admin.verifikasi-mutasi.riwayat') ? 'active' : '' }}">
        Riwayat Mutasi
    </a>
</nav>

<style>
    .inventory-tabs{display:flex;gap:6px;overflow-x:auto;border-bottom:1px solid #e2e8f0;margin-bottom:4px}
    .inventory-tabs a{white-space:nowrap;padding:11px 14px;border-bottom:3px solid transparent;color:#64748b;font-size:14px;font-weight:800;text-decoration:none}
    .inventory-tabs a.active{color:#0f766e;border-bottom-color:#0f766e}
    .inventory-tabs a:hover{color:#0f766e}
</style>
