<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($basePath !== '' && strpos($currentPath, $basePath) === 0) {
    $currentPath = substr($currentPath, strlen($basePath)) ?: '/';
}
$currentPath = rawurldecode($currentPath);
$activePage = 'dashboard';
if (strpos($currentPath, '/customer/booking') === 0) {
    $activePage = 'booking';
} elseif (strpos($currentPath, '/admin/approvals') === 0) {
    $activePage = 'approvals';
} elseif (strpos($currentPath, '/admin/fleet') === 0 || strpos($currentPath, '/station/handover') === 0) {
    $activePage = 'fleet';
} elseif (strpos($currentPath, '/admin/reports') === 0) {
    $activePage = 'reports';
}
$routeUrl = static function (string $path) use ($basePath): string {
    return $basePath . $path;
};
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};
$items = [
    ['dashboard', '/admin/dashboard/', 'calendar_month', 'Dashboard & Kalender'],
    ['booking', '/customer/booking/new/', 'edit_calendar', 'Pengajuan Reservasi'],
    ['approvals', '/admin/approvals/', 'approval_delegation', 'Antrean Persetujuan'],
    ['fleet', '/admin/fleet/units/', 'commute', 'Manajemen Armada & Servis'],
    ['reports', '/admin/reports/', 'summarize', 'Laporan & Riwayat'],
];
?>
<div class="app-shell">
  <div class="app-mobile-backdrop" id="app-mobile-backdrop" hidden></div>
  <aside class="app-sidebar" id="app-sidebar" aria-label="Navigasi utama">
    <div class="app-sidebar-brand">
      <span class="app-brand-mark"><span class="material-symbols-outlined">directions_car</span></span>
      <span class="app-brand-copy">
        <span class="app-brand-title">FleetPass <span>ENTERPRISE</span></span>
        <span class="app-brand-subtitle">Sistem Reservasi Kendaraan Publik</span>
      </span>
    </div>
    <div class="app-sidebar-scroll">
      <section class="app-profile">
        <span class="app-section-label">Profil Pemesan</span>
        <strong data-app-user-name>Belum masuk</strong>
        <span data-app-user-role>Silakan masuk</span>
      </section>
      <nav class="app-navigation" aria-label="Navigasi utama">
        <span class="app-section-label">Navigasi Utama</span>
        <?php foreach ($items as [$key, $path, $icon, $label]): ?>
          <a class="app-nav-link<?= $activePage === $key ? ' is-active' : '' ?>" href="<?= $escape($routeUrl($path)) ?>"<?= $activePage === $key ? ' aria-current="page"' : '' ?>>
            <span class="material-symbols-outlined" aria-hidden="true"><?= $escape($icon) ?></span>
            <span><?= $escape($label) ?></span>
            <?php if ($key === 'approvals'): ?><span class="app-nav-badge" data-pending-approval-count hidden>0</span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
    </div>
    <div class="app-sidebar-footer">
      <section class="app-readiness-card" aria-label="Status kesiapan armada">
        <div class="app-readiness-heading"><span>Status Kesiapan</span><span class="app-readiness-dot"></span></div>
        <div class="app-readiness-stats"><strong data-readiness-count>0/0 Unit</strong><strong data-readiness-percent>0% Siap</strong></div>
        <div class="app-readiness-track"><span data-readiness-progress></span></div>
        <span class="app-readiness-location">Pool Utama Operasional</span>
      </section>
      <div class="app-sidebar-actions">
        <a href="<?= $escape($routeUrl('/global-overlays/help-center/')) ?>"><span class="material-symbols-outlined" aria-hidden="true">help_outline</span>Pusat Bantuan</a>
        <a href="<?= $escape($routeUrl('/auth/login/')) ?>" data-path="login"><span class="material-symbols-outlined" aria-hidden="true">logout</span>Keluar</a>
      </div>
    </div>
  </aside>
  <div class="app-main">
    <header class="app-topbar">
      <button class="app-menu-toggle" id="app-menu-toggle" type="button" aria-label="Buka navigasi" aria-controls="app-sidebar" aria-expanded="false">
        <span class="material-symbols-outlined" aria-hidden="true">menu</span>
      </button>
      <div class="app-search-wrap">
        <span class="material-symbols-outlined" aria-hidden="true">search</span>
        <input type="search" aria-label="Pencarian global" placeholder="Cari reservasi, nomor polisi, atau pengemudi">
      </div>
      <div class="app-topbar-right">
        <span class="app-service-badge"><span class="material-symbols-outlined" aria-hidden="true">directions_car</span>Layanan Sewa &amp; Reservasi Armada</span>
        <button class="app-notification-button" type="button" aria-label="Notifikasi operasional">
          <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
          <span class="app-notification-count" data-notification-count hidden>0</span>
        </button>
        <span class="app-topbar-divider"></span>
        <div class="app-user-profile">
          <span class="app-user-copy"><strong data-app-user-name>Belum masuk</strong><span data-app-user-role>Silakan masuk</span></span>
          <span class="app-user-avatar" data-app-user-initials aria-hidden="true">FP</span>
        </div>
      </div>
    </header>
    <div class="app-page-content"><?= $pageContent ?></div>
  </div>
</div>
