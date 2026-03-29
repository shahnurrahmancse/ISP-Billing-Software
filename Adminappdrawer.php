<?php
$currentAdminPage = basename($_SERVER['PHP_SELF'] ?? '');

$adminDrawerItems = [
    ['file' => 'admin_dashboard.php', 'icon' => '&#8962;', 'label' => 'Dashboard'],
    ['file' => 'admin_profile.php', 'icon' => '&#128100;', 'label' => 'Admin Profile'],
    ['file' => 'admin_settings.php', 'icon' => '&#9881;', 'label' => 'Settings'],
    ['file' => 'email_server_config.php', 'icon' => '&#9993;', 'label' => 'Email Server'],
    ['file' => 'add_new_user.php', 'icon' => '+', 'label' => 'Add New User'],
    ['file' => 'add_package.php', 'icon' => '&#128230;', 'label' => 'Add Package'],
    ['file' => 'package_list.php', 'icon' => '&#9776;', 'label' => 'View Packages'],
    ['file' => 'all_payments.php', 'icon' => '&#2547;', 'label' => 'All Payments'],
    ['file' => 'view_user.php', 'icon' => '&#128101;', 'label' => 'View Users'],
    ['file' => 'manage_admin.php', 'icon' => '&#9881;', 'label' => 'Manage Admin'],
    ['file' => 'employee_management.php', 'icon' => '&#128188;', 'label' => 'Employee Management'],
    ['file' => 'financial_management.php', 'icon' => '&#128200;', 'label' => 'Financial Management'],
    ['file' => 'mikrotik_manage.php', 'icon' => '&#128246;', 'label' => 'Mikrotik Manage'],
    ['file' => 'router_manage.php', 'icon' => '&#9881;', 'label' => 'Router Manage'],
    ['file' => 'database.php', 'icon' => '&#128451;', 'label' => 'Database'],
];
?>
<style>
  @keyframes drawerFadeSlide {
    from {
      opacity: 0;
      transform: translateX(-14px);
    }
    to {
      opacity: 1;
      transform: translateX(0);
    }
  }

  @keyframes activePulse {
    0% {
      box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.18);
    }
    100% {
      box-shadow: 0 0 0 12px rgba(255, 255, 255, 0);
    }
  }

  .app-drawer::before {
    content: "";
    position: absolute;
    inset: 0;
    background:
      radial-gradient(circle at top right, rgba(255, 255, 255, 0.12), transparent 26%),
      linear-gradient(180deg, rgba(255, 255, 255, 0.04), transparent 22%);
    pointer-events: none;
  }

  .drawer-shell {
    position: relative;
  }

  .drawer-top {
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    margin-bottom: 8px;
  }

  .drawer-brand strong {
    letter-spacing: 0.01em;
  }

  .drawer-links {
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.16) transparent;
  }

  .drawer-links a {
    opacity: 0;
    transform: translateX(-12px);
  }

  .app-drawer.is-open .drawer-links a {
    animation: drawerFadeSlide 0.28s ease forwards;
  }

  .app-drawer.is-open .drawer-links a:nth-of-type(1) { animation-delay: 0.02s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(2) { animation-delay: 0.05s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(3) { animation-delay: 0.08s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(4) { animation-delay: 0.11s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(5) { animation-delay: 0.14s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(6) { animation-delay: 0.17s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(7) { animation-delay: 0.20s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(8) { animation-delay: 0.23s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(9) { animation-delay: 0.26s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(10) { animation-delay: 0.29s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(11) { animation-delay: 0.32s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(12) { animation-delay: 0.35s; }
  .app-drawer.is-open .drawer-links a:nth-of-type(13) { animation-delay: 0.38s; }

  .drawer-links::-webkit-scrollbar {
    width: 8px;
  }

  .drawer-links::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.16);
    border-radius: 999px;
  }

  .drawer-section-label {
    display: block;
    padding: 8px 14px 10px;
    color: rgba(255, 255, 255, 0.58);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
  }

  .app-drawer a {
    position: relative;
  }

  .app-drawer a.active {
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.18), rgba(255, 255, 255, 0.08));
    border: 1px solid rgba(255, 255, 255, 0.16);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.14);
  }

  .app-drawer a.active::before {
    content: "";
    position: absolute;
    left: -4px;
    top: 10px;
    bottom: 10px;
    width: 4px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.92);
  }

  .app-drawer a.active .drawer-icon {
    background: rgba(255, 255, 255, 0.22);
    color: #fff;
    animation: activePulse 1.8s ease-out infinite;
  }

  .app-drawer a.active .drawer-label {
    font-weight: 700;
    color: #fff;
  }

</style>
<div id="appDrawer" class="app-drawer">
  <div class="drawer-shell">
    <div class="drawer-top">
      <button type="button" class="drawer-close" onclick="closeDrawer()" aria-label="Close drawer">&times;</button>
    </div>
    <div class="drawer-links">
      <span class="drawer-section-label">Core Navigation</span>
      <?php foreach ($adminDrawerItems as $item): ?>
        <a href="<?= htmlspecialchars($item['file'], ENT_QUOTES, 'UTF-8') ?>"<?= $currentAdminPage === $item['file'] ? ' class="active"' : '' ?>>
          <span class="drawer-icon"><?= $item['icon'] ?></span>
          <span class="drawer-label"><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
  (function() {
    var drawer = document.getElementById('appDrawer');
    if (!drawer || drawer.dataset.animBound === '1') {
      return;
    }
    drawer.dataset.animBound = '1';

    function syncDrawerState() {
      var width = drawer.style.width || '';
      var isOpen = width !== '' && width !== '0' && width !== '0px';
      drawer.classList.toggle('is-open', isOpen);
    }

    var observer = new MutationObserver(syncDrawerState);
    observer.observe(drawer, { attributes: true, attributeFilter: ['style'] });
    syncDrawerState();
  })();
</script>
