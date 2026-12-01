<?php
$routeUrl = static function (string $path) use ($basePath): string {
    return $basePath . $path;
};
$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
};
?>
<div class="guest-shell">
  <header class="guest-navbar">
    <a class="guest-brand" href="<?= $escape($routeUrl('/')) ?>" aria-label="FleetPass Enterprise beranda">
      <span class="guest-brand-mark"><span class="material-symbols-outlined" aria-hidden="true">directions_car</span></span>
      <span class="guest-brand-name">FleetPass <strong>ENTERPRISE</strong></span>
    </a>
    <nav class="guest-actions" aria-label="Navigasi publik">
      <a class="guest-action" href="<?= $escape($routeUrl('/auth/login/')) ?>">Masuk</a>
      <a class="guest-action guest-action-primary" href="<?= $escape($routeUrl('/auth/register/')) ?>">Daftar</a>
    </nav>
  </header>
  <div class="guest-main<?= $isLandingPage ? ' guest-landing' : ' guest-auth' ?>">
    <div class="guest-container"><?= $pageContent ?></div>
  </div>
  <footer class="guest-footer">
    <span>FleetPass Enterprise</span>
    <span>Sistem Reservasi Kendaraan Publik</span>
  </footer>
</div>
