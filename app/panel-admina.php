<?php
require_once __DIR__ . '/../api/helpers/session.php';
require_once __DIR__ . '/helpers/footer.php';
start_secure_session();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
  <link rel="icon" type="image/png" href="/favicon.png">
  <link rel="stylesheet" href="/assets/css/theme.css?v=1"> 
                                                                   
  <link rel="stylesheet" href="/assets/css/panel-admina.css?v=7">
  <link rel="stylesheet" href="/assets/css/panel-admina-blokady.css?v=2">
  <link rel="stylesheet" href="/assets/css/panel-admina-rezerwacje.css?v=2">
  <link rel="stylesheet" href="/assets/css/panel-admina-layout.css?v=20261110-mobile-2">
  <link rel="stylesheet" href="/assets/css/admin-personel.css?v=1">
  <link rel="stylesheet" href="/assets/css/admin-email.css?v=1">
  <link rel="stylesheet" href="/assets/css/admin-ustawienia.css?v=2">
  <link rel="stylesheet" href="/assets/css/admin-moje-konto.css?v=2">
  <link rel="stylesheet" href="/assets/css/panel-admina-przyciski.css?v=2">
  <link rel="stylesheet" href="/assets/css/admin-integracje.css?v=1">
  <link rel="stylesheet" href="/assets/css/admin-usluga-platnosci.css?v=2">
  <link rel="stylesheet" href="/assets/css/admin-dokumenty-prawne.css?v=1">
  <link rel="stylesheet" href="/assets/css/admin-informacje.css?v=2">
  <link rel="stylesheet" href="/assets/css/plany.css?v=3">
  <link rel="stylesheet" href="/assets/css/app-loader.css">
  <link rel="stylesheet" href="/assets/css/app-footer.css">
  <!-- Warstwa prezentacji: trzy motywy panelu. -->
  <link rel="stylesheet" href="/assets/css/panel-admina-modern.css?v=20261206-dark-k2">
  <title>Rezerwia Admin</title>
 

  <script src="/assets/js/app-loader.js"></script>
  <script src="/assets/js/app-loader-init.js"></script>
  <script src="/assets/js/admin-csrf.js"></script>
  <script src="/assets/js/auth.js?v=2" defer></script>
  <script src="/assets/js/buttons.js?v=8"></script>
  <script type="module" src="/assets/js/admin-api.js?v=2"></script>
  <script src="/assets/js/admin-email.js?v=smtp-fix-1" defer></script>
  <script src="/assets/js/admin-modal.js" defer></script>
  <script src="/assets/js/admin-kalendarz.js?v=20260615-2" defer></script>
  <script src="/assets/js/panel-admina.js?v=20261110-mobile-1" defer></script>
  <script src="/assets/js/admin-personel.js?v=2" defer></script>
  <script src="/assets/js/admin-ustawienia.js" defer></script>
  <script src="/assets/js/admin-integracje.js?v=2"></script>
  <script src="/assets/js/admin-usluga-platnosci.js?v=20260805-1"></script>
  <script src="/assets/js/seo-google.js?v=6" defer></script>
  <script src="/assets/js/admin-dokumenty-prawne.js?v=1" defer></script>
  <script src="/assets/js/admin-informacje.js?v=4" defer></script>
</head>
<body class="tenant-theme app-loading">
  <div id="appLoader" class="app-loader" role="status" aria-live="polite" aria-hidden="false">
    <div class="app-loader__box">
      <div class="app-loader__spinner" aria-hidden="true"></div>
      <p class="app-loader__text">Ładowanie panelu administracyjnego…</p>
      <p class="app-loader__error" data-loader-error></p>
      <button type="button" class="app-loader__refresh" data-loader-refresh>Odśwież stronę</button>
    </div>
  </div>
  <div class="admin-page">
    <div class="admin-layout">

      <!-- Przyciemnienie tła jest aktywne wyłącznie przy otwartym menu mobilnym. -->
      <div id="sidebarBackdrop" class="sidebar-backdrop" aria-hidden="true" hidden></div>

      <aside id="adminSidebar" class="sidebar" aria-label="Menu administratora">
        <div class="sidebar-header">
          <!-- Na komputerze zwija pasek, na telefonie zamyka wysunięte menu. -->
          <button id="sidebarToggle" class="sidebar-toggle" type="button"
                  aria-controls="adminSidebar" aria-expanded="true" aria-label="Zwiń menu">
            <span class="sidebar-toggle-icon" aria-hidden="true">☰</span>
          </button>
        </div>

        <nav class="sidebar-menu">
        <button class="menu-item active" type="button" aria-label="Rezerwacje">
  <span class="label">Rezerwacje</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">📅</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-13 5 2 2 4-4"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Blokady">
  <span class="label">Blokady</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">⛔</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m6 3-6 6m0-6 6 6"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Personel">
  <span class="label">Personel</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">👥</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Usługa i płatności">
  <span class="label">Usługa i płatności</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">💳</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Email">
  <span class="label">Email</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">✉️</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 6 10 7L22 6"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Integracje">
  <span class="label">Integracje</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">🔌</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 3v5m6-5v5M6 8h12v4a6 6 0 0 1-12 0V8m6 10v4"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Widoczność w Google">
  <span class="label">Widoczność w Google</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">🔎</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Dokumenty prawne">
  <span class="label">Dokumenty prawne</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">📄</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8m-8 4h8"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Informacje">
  <span class="label">Informacje</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">ℹ️</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Ustawienia">
  <span class="label">Ustawienia</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">⚙️</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2m0-14-2 2M7 17l-2 2"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg></span></span>
</button>

<button class="menu-item" type="button" aria-label="Konto">
  <span class="label">Konto</span>
  <span class="icon" aria-hidden="true"><span class="aiiq-legacy-icon">👤</span><span class="aiiq-modern-menu-icon-wrap" hidden><svg class="aiiq-modern-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg></span></span>
</button>

         
 
        </nav>

        <div class="sidebar-account-summary" aria-label="Informacje o zalogowanym koncie">
          <div class="sidebar-account-row">
            <div class="sidebar-account-label">Firma:</div>
            <div id="sidebarCompanyName" class="sidebar-account-value">Ładowanie...</div>
          </div>

          <div class="sidebar-account-row">
            <div class="sidebar-account-label">Zalogowany administrator:</div>
            <div id="sidebarAdminName" class="sidebar-account-value">Ładowanie...</div>
          </div>
        </div>
      </aside>

      <div class="main-content">
        <header class="topbar">
          <div class="topbar-left">
            <div class="topbar-brand-row">
              <!-- Przycisk na telefonach: otwiera menu schowane poza ekranem. -->
              <button id="sidebarMobileOpen" class="sidebar-mobile-trigger" type="button"
                      aria-controls="adminSidebar" aria-expanded="false" aria-label="Otwórz menu">
                <span aria-hidden="true">☰</span>
              </button>
              <!-- Niezależne ciemnogranatowe tło gwarantuje kontrast białego logo w każdym motywie. -->
              <h1 class="topbar-brand">
                <img src="/assets/media/logo-rezerwia.png" alt="Rezerwia" width="2172" height="724" decoding="async">
              </h1>
            </div>
            <p>Panel administratora</p>
          </div>
          <div class="plan-upgrade-bar" id="planUpgradeNotice" hidden>
            <span id="planUpgradeNoticeText">Funkcje dostępne w wersji Pro. Aktywuj Plan Pro</span>
            <a
              class="btn btn-secondary plan-marketing-cta plan-marketing-cta-topbar"
              data-plan-marketing-cta
              href="https://rezerwacja-ai-iq.pl/"
              target="_blank"
              rel="noopener noreferrer"
              hidden
            >Poznaj wersję Pro</a>
          </div>
          <div class="topbar-actions">
            <div class="admin-notifications" id="adminNotifications">
              <button
                class="admin-notifications-toggle"
                id="adminNotificationsToggle"
                type="button"
                aria-label="Powiadomienia administratora"
                aria-haspopup="true"
                aria-expanded="false"
              >
                <span aria-hidden="true">🔔</span>
                <span class="admin-notifications-count" id="adminNotificationsCount" hidden>0</span>
              </button>
              <div class="admin-notifications-dropdown" id="adminNotificationsDropdown" hidden>
                <div class="admin-notifications-header">
                  <strong>Powiadomienia</strong>
                  <button class="admin-notifications-mark" id="adminNotificationsMarkRead" type="button">
                    Oznacz jako przeczytane
                  </button>
                </div>
                <div class="admin-notifications-list" id="adminNotificationsList">
                  <p class="admin-notifications-empty">Ładowanie powiadomień...</p>
                </div>
                <p class="admin-notifications-note">
                  Jeżeli nie wiesz, czego dotyczy blokada, skontaktuj się z pracownikiem.
                </p>
              </div>
            </div>
            <button class="logout-btn" id="logoutBtn" type="button">Wyloguj</button>
          </div>
        </header>

        <main class="container">
     
  <?php require __DIR__ . '/partials/rezerwacje.php'; ?>
  
  <?php require __DIR__ . '/partials/blokady.php'; ?>

  <?php require __DIR__ . '/partials/personel.php'; ?>
         
 <?php require __DIR__ . '/partials/usluga-platnosci.php'; ?>
  
  <?php require __DIR__ . '/partials/email.php'; ?>
  
 <?php require __DIR__ . '/partials/integracje.php'; ?>

<?php require __DIR__ . '/partials/widocznosc-google.php'; ?>

<?php require __DIR__ . '/partials/dokumenty-prawne.php'; ?>

<?php require __DIR__ . '/partials/informacje-admin.php'; ?>

<?php require __DIR__ . '/partials/ustawienia.php'; ?>

  <?php require __DIR__ . '/partials/moje-konto.php'; ?>
  
         </main>
      </div>
    </div>
<?php render_app_footer(['class' => 'footer']); ?>
   
  </div>
   
 </body>
</html>         
