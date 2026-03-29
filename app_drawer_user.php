<?php
$currentUserPage = basename($_SERVER['PHP_SELF'] ?? '');
$userDrawerTheme = $theme ?? 'dark';
$userDrawerItems = [
    ['file' => 'dashboard.php', 'icon' => 'bi-speedometer2', 'label' => 'Dashboard'],
    ['file' => 'user_profile.php', 'icon' => 'bi-person-circle', 'label' => 'Profile'],
    ['file' => 'submit_payment.php', 'icon' => 'bi-credit-card', 'label' => 'Submit Payment'],
    ['file' => 'payment_request.php', 'icon' => 'bi-clock-history', 'label' => 'Payment Status'],
    ['file' => 'live_tv.php', 'icon' => 'bi-tv', 'label' => 'Live TV'],
    ['file' => 'setting.php', 'icon' => 'bi-gear', 'label' => 'Settings'],
    ['file' => 'logout.php', 'icon' => 'bi-box-arrow-right', 'label' => 'Logout'],
];
?>
<div class="offcanvas offcanvas-start" tabindex="-1" id="userAppDrawer" aria-labelledby="userAppDrawerLabel">
  <div class="offcanvas-header border-bottom">
    <div>
      <h5 class="offcanvas-title mb-1" id="userAppDrawerLabel">User Menu</h5>
      <div class="small text-body-secondary">Quick access for subscriber actions</div>
    </div>
    <button type="button" class="btn-close<?= $userDrawerTheme === 'dark' ? ' btn-close-white' : '' ?>" data-bs-dismiss="offcanvas" aria-label="Close"></button>
  </div>
  <div class="offcanvas-body">
    <div class="d-grid gap-2">
      <?php foreach ($userDrawerItems as $item): ?>
        <a
          href="<?= htmlspecialchars($item['file'], ENT_QUOTES, 'UTF-8') ?>"
          class="d-flex align-items-center gap-3 text-decoration-none px-3 py-3 rounded-4 border <?= $currentUserPage === $item['file'] ? 'active shadow-sm' : '' ?>"
          style="
            background: <?= $currentUserPage === $item['file'] ? ($userDrawerTheme === 'dark' ? 'rgba(106,168,255,0.14)' : 'rgba(21,59,104,0.08)') : ($userDrawerTheme === 'dark' ? 'rgba(255,255,255,0.03)' : '#f8fbff') ?>;
            border-color: <?= $userDrawerTheme === 'dark' ? 'rgba(152,166,188,0.12)' : 'rgba(19,57,99,0.10)' ?> !important;
            color: <?= $userDrawerTheme === 'dark' ? '#e8edf7' : '#162033' ?>;
          "
        >
          <span class="d-inline-flex align-items-center justify-content-center rounded-3" style="width:42px;height:42px;background:<?= $userDrawerTheme === 'dark' ? 'rgba(255,255,255,0.07)' : 'rgba(21,59,104,0.08)' ?>;">
            <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
          </span>
          <span class="fw-semibold"><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
