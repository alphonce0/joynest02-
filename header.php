<?php
require_once __DIR__ . '/includes/app_bootstrap.php';

include_once 'lang_loader.php';
include_once 'includes/db.php';
include_once 'includes/account_features.php';
include_once 'includes/rental_application_helper.php';
include_once 'includes/system_billing_helper.php';

$user = $_SESSION['user'] ?? null;
$user_type = $user['user_type'] ?? 'guest';
$page_title = $page_title ?? 'JoyNest';
$current_url = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$qs = $_GET;
unset($qs['lang']);
$language_links = [];
$language_options = [
    'en' => __('lang_name_en', 'English'),
    'sw' => __('lang_name_sw', 'Kiswahili'),
    'es' => __('lang_name_es', 'Spanish'),
    'ko' => __('lang_name_ko', 'Korean'),
    'zh' => __('lang_name_zh', 'Chinese'),
];
foreach ($language_options as $code => $label) {
    $language_links[$code] = [
        'label' => $label,
        'href' => $current_url . '?' . http_build_query(array_merge($qs, ['lang' => $code])),
    ];
}

$unreadCount = 0;
$trialInfo = null;
if ($user && isset($conn)) {
    rentalApplicationEnsureSchema($conn);
    systemBillingEnsureSchema($conn);
    $uid = (int) $user['id'];
    $headerCacheKey = '_joynest_header_cache_' . $uid;
    $headerCacheTtl = 30;
    $headerCache = $_SESSION[$headerCacheKey] ?? null;
    $headerCacheValid = is_array($headerCache)
        && isset($headerCache['cached_at'])
        && ((time() - (int) $headerCache['cached_at']) < $headerCacheTtl);

    if ($headerCacheValid) {
        $unreadCount = (int) ($headerCache['unread_count'] ?? 0);
        $trialInfo = is_array($headerCache['trial_info'] ?? null) ? $headerCache['trial_info'] : null;
    } else {
        $res = $conn->query("SELECT COUNT(*) AS unread FROM notifications WHERE user_id = {$uid} AND is_read = 0");
        if ($res) {
            $data = $res->fetch_assoc();
            $unreadCount = (int) ($data['unread'] ?? 0);
        }
        $trialInfo = ensureUserTrialStatus($conn, $uid);
        $_SESSION[$headerCacheKey] = [
            'cached_at' => time(),
            'unread_count' => $unreadCount,
            'trial_info' => $trialInfo,
        ];
    }
}

function navItem(string $href, string $icon, string $label, string $current_url): string
{
    $active = $current_url === basename($href) ? ' active' : '';
    return '<a class="sidebar-link' . $active . '" href="' . htmlspecialchars($href) . '"><i class="' . htmlspecialchars($icon) . '"></i><span>' . htmlspecialchars($label) . '</span></a>';
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($_SESSION['lang'] ?? 'en') ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($page_title) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Outfit:wght@500;600;700&family=Sora:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="includes/vendor/fontawesome/css/all.min.css">
  <link rel="stylesheet" href="includes/css/joynest-theme.css">
  <style>
    :root { --shell-bg:#f3f2ef; --shell-bg-2:#f8faf9; --shell-card:rgba(255,251,247,.78); --shell-card-strong:rgba(255,252,249,.9); --shell-text:#164d5c; --shell-muted:#5f7077; --shell-line:rgba(15,97,116,.16); --shell-brand:#f58a07; --shell-brand-2:#0f6174; --shell-brand-soft:rgba(15,97,116,.12); --shell-shadow:0 20px 52px rgba(15,97,116,.12); --shell-radius:24px; --shell-sidebar-line:rgba(255,255,255,.14); --shell-topbar:rgba(255,250,246,.72); --shell-topbar-line:rgba(15,97,116,.08); --shell-main-width:1400px; }
    body.dark-mode { --shell-bg:#0f1d22; --shell-bg-2:#13282f; --shell-card:rgba(24,48,57,.9); --shell-card-strong:rgba(33,65,76,.94); --shell-text:#edf7f9; --shell-muted:#b7c7cd; --shell-line:rgba(255,255,255,.14); --shell-brand:#ff9d1f; --shell-brand-2:#4ab3c4; --shell-brand-soft:rgba(74,179,196,.16); --shell-shadow:0 20px 60px rgba(0,0,0,.4); --shell-sidebar-line:rgba(255,255,255,.08); --shell-topbar:rgba(16,30,35,.78); --shell-topbar-line:rgba(255,255,255,.08); }
    * { box-sizing:border-box; }
    html, body { margin:0; min-height:100%; scroll-behavior:smooth; }
    body { font-family:'Manrope',sans-serif; background:radial-gradient(circle at top left, rgba(245,138,7,.12), transparent 28%), radial-gradient(circle at top right, rgba(15,97,116,.14), transparent 30%), linear-gradient(180deg, var(--shell-bg), var(--shell-bg-2)); color:var(--shell-text); transition:background .25s ease,color .25s ease; }
    a { color:inherit; text-decoration:none; }
    a[href], button, input[type=""submit""], input[type=""button""] { transition:transform .22s ease, box-shadow .22s ease, border-color .22s ease, background-color .22s ease, color .22s ease, filter .22s ease; }
    a[href], button:not(:disabled), input[type=""submit""], input[type=""button""] { position:relative; }
    a[href]:not(.sidebar-link):not(.brand-mark):not(.topbar-home-link):not(.notification-link):not(.joy-footer-brand):hover,
    button:not(:disabled):hover,
    input[type=""submit""]:hover,
    input[type=""button""]:hover { transform:translateY(-2px); filter:saturate(1.06); }
    a[href]:focus-visible, button:focus-visible, input[type=""submit""]:focus-visible, input[type=""button""]:focus-visible { outline:3px solid rgba(245,138,7,.22); outline-offset:3px; }
    a[href]:active, button:not(:disabled):active, input[type=""submit""]:active, input[type=""button""]:active { transform:translateY(0) scale(.985); }
    .app-main a[href]:not(.btn-brand):not(.btn-brand-outline):not(.sidebar-link):not(.brand-mark):not(.topbar-home-link):not(.notification-link):not(.joy-footer-brand),
    .site-footer a[href]:not(.btn-brand):not(.btn-brand-outline):not(.joy-footer-brand) {
      text-decoration: underline;
      text-decoration-color: rgba(245,138,7,.2);
      text-decoration-thickness: 2px;
      text-underline-offset: .22em;
    }
    .app-main a[href]:not(.btn-brand):not(.btn-brand-outline):not(.sidebar-link):not(.brand-mark):not(.topbar-home-link):not(.notification-link):not(.joy-footer-brand):hover,
    .site-footer a[href]:not(.btn-brand):not(.btn-brand-outline):not(.joy-footer-brand):hover {
      text-decoration-color: rgba(245,138,7,.78);
    }
    .app-shell { min-height:100vh; display:grid; grid-template-columns:338px minmax(0,1fr); transition:grid-template-columns .28s ease; }
    body.sidebar-collapsed .app-shell { grid-template-columns:112px minmax(0,1fr); }
    .sidebar-scrim { display:none; position:fixed; inset:0; background:rgba(9,12,16,.48); z-index:18; }
    .app-sidebar { position:sticky; top:0; height:100vh; min-height:100vh; padding:18px 16px 12px; color:#f5fbf8; border-right:1px solid var(--shell-sidebar-line); backdrop-filter:blur(20px); display:flex; flex-direction:column; gap:14px; z-index:20; transition:transform .3s ease, width .28s ease, padding .28s ease; overflow:hidden; }
    .app-sidebar::before { content:''; position:absolute; inset:0; background:linear-gradient(180deg, #0f6174, #1a7f91 48%, #f58a07 100%); }
    .app-sidebar::after { content:''; position:absolute; inset:auto -90px -90px auto; width:220px; height:220px; border-radius:999px; background:rgba(255,255,255,.12); filter:blur(8px); }
    .app-sidebar > * { position:relative; z-index:1; }
    body.sidebar-collapsed .app-sidebar { padding-left:12px; padding-right:12px; }
    .brand-mark { display:flex; align-items:center; gap:12px; padding:14px 16px; border-radius:22px; background:rgba(255,255,255,.12); border:1px solid rgba(255,255,255,.1); box-shadow:inset 0 1px 0 rgba(255,255,255,.1); transition:transform .2s ease, background .2s ease, border-color .2s ease; }
    .brand-mark:hover,.brand-mark:focus-visible { transform:translateY(-1px); background:rgba(255,255,255,.18); border-color:rgba(255,255,255,.2); outline:none; }
    .brand-mark img { object-fit:contain; flex:0 0 auto; }
    .brand-symbol { width:58px; height:58px; border-radius:18px; background:rgba(255,255,255,.16); padding:8px; box-shadow:0 14px 28px rgba(5,30,37,.18); }
    .brand-wordmark { width:190px; max-width:100%; height:auto; display:block; }
    .brand-compact-logo { display:none; width:50px; height:50px; }
    .brand-copy { min-width:0; display:grid; gap:4px; }
    .brand-mark span { color:rgba(245,251,248,.82); font-size:.8rem; line-height:1.35; }
    .sidebar-scroll { flex:1 1 auto; min-height:0; overflow-y:auto; overflow-x:hidden; padding-right:6px; padding-bottom:16px; display:grid; align-content:start; gap:14px; scrollbar-width:thin; scrollbar-color:rgba(255,255,255,.34) transparent; }
    .sidebar-scroll::-webkit-scrollbar { width:8px; }
    .sidebar-scroll::-webkit-scrollbar-thumb { background:rgba(255,255,255,.28); border-radius:999px; }
    .sidebar-scroll::-webkit-scrollbar-track { background:transparent; }
    .sidebar-menu-card { padding:12px; border-radius:22px; background:rgba(6, 28, 34, .28); border:1px solid rgba(255,255,255,.16); box-shadow:inset 0 1px 0 rgba(255,255,255,.08); }
    .sidebar-group-title { margin:0 10px 10px; font-size:.72rem; font-weight:800; text-transform:uppercase; letter-spacing:.16em; color:rgba(255,244,226,.9); }
    .sidebar-links { display:grid; gap:6px; }
    .sidebar-link { display:flex; align-items:center; gap:12px; padding:12px 14px; border-radius:16px; color:#ffffff; background:rgba(255,255,255,.06); transition:transform .2s ease, background .2s ease, color .2s ease, box-shadow .2s ease; white-space:nowrap; overflow:hidden; }
    .sidebar-link:hover,.sidebar-link:focus-visible { background:rgba(255,255,255,.18); transform:translateX(4px); color:#fff; outline:none; }
    .sidebar-link.active { background:linear-gradient(135deg, rgba(245,138,7,.98), rgba(255,173,58,.92)); color:#082c36; box-shadow:0 12px 24px rgba(0,0,0,.18); }
    .sidebar-link i { width:18px; text-align:center; color:#ffd48b; flex:0 0 18px; }
    .sidebar-link.active i { color:#082c36; }
    .sidebar-bottom { margin-top:auto; padding-top:8px; border-top:1px solid rgba(255,255,255,.12); display:grid; gap:8px; flex:0 0 auto; }
    .sidebar-help { padding:10px 12px; border-radius:16px; background:rgba(6, 28, 34, .24); border:1px solid rgba(255,255,255,.12); color:#fff; }
    .sidebar-help strong { display:block; font-size:.82rem; }
    .sidebar-help span { display:block; margin-top:3px; font-size:.74rem; color:rgba(245,251,248,.72); line-height:1.45; }
    .lang-switcher { display:flex; gap:8px; flex-wrap:wrap; align-items:center; font-size:.8rem; color:#fff; padding:10px 12px; border-radius:16px; background:rgba(6, 28, 34, .2); border:1px solid rgba(255,255,255,.1); }
    .lang-switcher a { padding:6px 10px; border-radius:999px; background:rgba(255,255,255,.08); color:#fff; font-weight:700; border:1px solid rgba(255,255,255,.1); box-shadow:0 10px 20px rgba(5,30,37,.08); }
    .lang-switcher a:hover,.lang-switcher a:focus-visible { background:rgba(255,255,255,.18); border-color:rgba(255,255,255,.26); box-shadow:0 14px 24px rgba(5,30,37,.16); outline:none; }
    .trial-chip { padding:10px 12px; border-radius:16px; background:rgba(245,138,7,.2); border:1px solid rgba(255,221,168,.28); color:#fffef8; }
    .trial-chip strong { display:block; font-size:.78rem; }
    .trial-chip span { display:block; opacity:.9; font-size:.72rem; margin-top:3px; line-height:1.4; }
    body.sidebar-collapsed .brand-symbol, body.sidebar-collapsed .brand-wordmark, body.sidebar-collapsed .brand-copy, body.sidebar-collapsed .sidebar-group-title, body.sidebar-collapsed .sidebar-link span, body.sidebar-collapsed .trial-chip span, body.sidebar-collapsed .trial-chip strong, body.sidebar-collapsed .sidebar-help, body.sidebar-collapsed .lang-switcher span { display:none; }
    body.sidebar-collapsed .brand-compact-logo { display:block; }
    body.sidebar-collapsed .sidebar-menu-card, body.sidebar-collapsed .trial-chip, body.sidebar-collapsed .lang-switcher { padding-left:8px; padding-right:8px; }
    body.sidebar-collapsed .sidebar-link { justify-content:center; padding-left:10px; padding-right:10px; }
    body.sidebar-collapsed .sidebar-link:hover, body.sidebar-collapsed .sidebar-link:focus-visible { transform:none; }
    body.sidebar-collapsed .lang-switcher { justify-content:center; }
    body.sidebar-collapsed .brand-mark { justify-content:center; padding:12px 8px; }
    .app-main-wrap { min-width:0; display:flex; flex-direction:column; }
    .app-topbar { position:sticky; top:0; z-index:15; display:flex; align-items:center; justify-content:space-between; gap:18px; padding:18px 26px; background:var(--shell-topbar); backdrop-filter:blur(22px) saturate(1.08); border-bottom:1px solid var(--shell-topbar-line); box-shadow:0 10px 30px rgba(15,97,116,.05); }
    .app-topbar-left { display:flex; align-items:center; gap:14px; min-width:0; }
    .menu-toggle,.sidebar-collapse-btn { border:0; width:40px; height:40px; border-radius:12px; background:var(--shell-card-strong); color:var(--shell-text); box-shadow:var(--shell-shadow); }
    .menu-toggle { display:inline-flex; align-items:center; justify-content:center; }
    .sidebar-collapse-btn { display:none; }
    .topbar-home-link { display:inline-flex; align-items:center; gap:12px; min-width:0; padding:8px 10px; border-radius:18px; transition:background .2s ease, transform .2s ease; }
    .topbar-home-link:hover,.topbar-home-link:focus-visible { background:rgba(15,97,116,.08); transform:translateY(-1px); outline:none; }
    .topbar-home-link img { width:46px; height:46px; object-fit:contain; flex:0 0 auto; }
    .topbar-wordmark { width:205px !important; height:auto !important; }
    .topbar-title-wrap { min-width:0; }
    .page-kicker { margin:0; font-size:.84rem; text-transform:uppercase; letter-spacing:.14em; font-weight:800; }
    .brand-joynest { background:linear-gradient(90deg, #f58a07 0 38%, #0f6174 38% 100%); -webkit-background-clip:text; background-clip:text; color:transparent !important; }
    .page-kicker.brand-joynest { display:inline-block; }
    .page-heading { margin:2px 0 0; font-family:'Outfit',sans-serif; font-size:clamp(1.25rem,2vw,1.8rem); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .app-topbar-actions { display:flex; align-items:center; gap:12px; }
    .topbar-chip,.notification-link,.mode-toggle { position:relative; display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:44px; padding:0 14px; border-radius:14px; border:1px solid var(--shell-line); background:var(--shell-card-strong); color:var(--shell-text); box-shadow:0 8px 22px rgba(18,46,39,.06); transition:transform .2s ease,border-color .2s ease, box-shadow .2s ease, background .2s ease; }
    .topbar-chip:hover,.notification-link:hover,.mode-toggle:hover,.menu-toggle:hover { transform:translateY(-1px); border-color:rgba(15,97,116,.24); box-shadow:0 14px 26px rgba(15,97,116,.1); background:rgba(255,250,246,.9); }
    .account-menu { position:relative; }
    .account-trigger { cursor:pointer; }
    .account-dropdown { position:absolute; top:calc(100% + 10px); right:0; min-width:220px; padding:10px; border-radius:18px; background:var(--shell-card-strong); border:1px solid var(--shell-line); box-shadow:0 18px 38px rgba(15,97,116,.14); display:none; z-index:40; }
    .account-dropdown.open { display:grid; gap:6px; }
    .account-summary { padding:10px 12px; border-radius:14px; background:rgba(15,97,116,.06); }
    .account-summary strong { display:block; font-size:.92rem; }
    .account-summary span { display:block; margin-top:4px; font-size:.78rem; color:var(--shell-muted); }
    .account-link { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:14px; color:var(--shell-text); font-weight:700; text-decoration:none !important; }
    .account-link:hover,.account-link:focus-visible { background:rgba(15,97,116,.08); outline:none; }
    .account-link.logout-link { color:#9f2f2f; }
    .notification-badge { position:absolute; top:-6px; right:-6px; min-width:22px; height:22px; padding:0 6px; border-radius:999px; display:inline-flex; align-items:center; justify-content:center; background:linear-gradient(135deg,#f06767,#d93838); color:#fff; font-size:.74rem; font-weight:800; }
    .account-trigger span { max-width:140px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .app-main { width:min(100%, var(--shell-main-width)); margin:0 auto; padding:28px 26px 36px; }
    .page-shell { display:grid; gap:24px; }
    .section-card { background:var(--shell-card); border:1px solid var(--shell-line); border-radius:var(--shell-radius); box-shadow:var(--shell-shadow); backdrop-filter:blur(18px) saturate(1.04); }
    .page-hero { position:relative; overflow:hidden; padding:28px; background:radial-gradient(circle at top right, rgba(245,138,7,.12), transparent 28%), linear-gradient(145deg, rgba(255,250,246,.88), rgba(239,246,247,.78)); }
    body.dark-mode .page-hero { background:radial-gradient(circle at top right, rgba(255,157,31,.14), transparent 28%), linear-gradient(145deg, rgba(29,53,62,.98), rgba(21,39,46,.94)); }
    .hero-title { margin:0; font-family:'Outfit',sans-serif; font-size:clamp(1.8rem,3.8vw,3.2rem); line-height:1.05; }
    .hero-text { max-width:760px; margin:14px 0 0; color:var(--shell-muted); font-size:1.02rem; line-height:1.7; }
    .hero-actions { display:flex; flex-wrap:wrap; gap:12px; margin-top:22px; }
    .btn-brand,.btn-brand-outline { display:inline-flex; align-items:center; gap:10px; min-height:48px; padding:0 18px; border-radius:16px; font-weight:800; border:1px solid transparent; overflow:hidden; }
    .btn-brand { background:linear-gradient(135deg,var(--shell-brand), var(--shell-brand-2)); color:#fff; box-shadow:0 14px 26px rgba(15,97,116,.24); }
    .btn-brand-outline { background:transparent; color:var(--shell-text); border-color:var(--shell-line); }
    .btn-brand:hover,.btn-brand-outline:hover { box-shadow:0 18px 30px rgba(15,97,116,.18); }
    .info-pill { display:inline-flex; align-items:center; gap:8px; padding:8px 12px; border-radius:999px; background:var(--shell-brand-soft); color:var(--shell-brand); font-weight:800; font-size:.85rem; }
    .stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; }
    .glass-stat { padding:20px; border-radius:20px; background:var(--shell-card-strong); border:1px solid var(--shell-line); box-shadow:0 12px 26px rgba(15,97,116,.08); }
    .glass-stat strong { display:block; font-size:2rem; font-family:'Outfit',sans-serif; }
    .glass-stat span { color:var(--shell-muted); font-weight:700; font-size:.88rem; text-transform:uppercase; letter-spacing:.08em; }
    .site-footer { width:min(100%, var(--shell-main-width)); margin:0 auto 28px; padding:0 26px; }
    @media (max-width:991px) {
      .app-shell, body.sidebar-collapsed .app-shell { grid-template-columns:1fr; }
      .sidebar-scrim.active { display:block; }
      .app-sidebar { position:fixed; inset:0 auto 0 0; width:min(88vw,338px); transform:translateX(-100%); }
      .app-sidebar.active { transform:translateX(0); }
      .sidebar-collapse-btn { display:none; }
      body.sidebar-collapsed .brand-symbol, body.sidebar-collapsed .brand-wordmark, body.sidebar-collapsed .brand-copy, body.sidebar-collapsed .sidebar-group-title, body.sidebar-collapsed .sidebar-link span, body.sidebar-collapsed .trial-chip span, body.sidebar-collapsed .trial-chip strong, body.sidebar-collapsed .sidebar-help, body.sidebar-collapsed .lang-switcher span { display:initial; }
      body.sidebar-collapsed .brand-compact-logo { display:none; }
      body.sidebar-collapsed .sidebar-link { justify-content:flex-start; }
      body.sidebar-collapsed .brand-mark { justify-content:flex-start; padding:16px; }
      .brand-symbol, .brand-wordmark { display:block; }
    }
    @media (max-width:640px) {
      .app-topbar { padding:14px 16px; }
      .app-topbar-left { gap:8px; flex:1 1 auto; min-width:0; }
      .app-topbar-actions { gap:8px; flex:0 0 auto; }
      .app-main { padding:20px 16px 28px; }
      .site-footer { padding:0 16px; }
      .page-hero { padding:22px; }
      .menu-toggle,.notification-link,.mode-toggle { width:38px; min-width:38px; height:38px; min-height:38px; padding:0; border-radius:12px; }
      .topbar-home-link { padding:4px 6px; min-width:0; flex:1 1 auto; overflow:hidden; }
      .topbar-home-link img { width:32px; height:32px; }
      .topbar-wordmark { width:min(140px, 42vw) !important; max-width:100%; height:auto !important; }
      .topbar-chip.account-trigger { min-height:38px; padding:0 10px; gap:6px; font-size:.82rem; border-radius:12px; max-width:120px; }
      .account-trigger span { max-width:56px; }
      .account-trigger .fa-chevron-down { display:none; }
      .brand-mark { gap:10px; padding:12px 14px; }
      .brand-symbol { width:52px; height:52px; padding:7px; }
      .brand-wordmark { width:160px; }
    }
    @media (max-width:420px) {
      .app-topbar { gap:10px; }
      .topbar-wordmark { width:min(116px, 34vw) !important; }
      .topbar-chip.account-trigger { min-width:38px; width:38px; padding:0; justify-content:center; }
      .account-trigger span { display:none; }
    }
  </style>
</head>
<body>
<div class="app-shell">
  <div class="sidebar-scrim" id="sidebarScrim" onclick="closeSidebar()"></div>
  <aside class="app-sidebar" id="sidebar" aria-label="<?= htmlspecialchars(__('sidebar_navigation', 'Sidebar navigation')) ?>">
    <a class="brand-mark brand-mark-full" href="index.php" aria-label="<?= htmlspecialchars(__('go_to_home', 'Go to JoyNest home')) ?>">
      <img src="uploads/joynest-wordmark.svg" alt="JoyNest Find your happy home" class="brand-wordmark">
      <img src="uploads/joynest-logo.svg" alt="JoyNest logo" class="brand-compact-logo">
    </a>

    <div class="sidebar-scroll">
      <section class="sidebar-menu-card">
        <h2 class="sidebar-group-title"><?= htmlspecialchars(__('main_menu', 'Main Menu')) ?></h2>
        <div class="sidebar-links">
          <?= navItem('index.php', 'fas fa-house', __('home', 'Home'), $current_url) ?>
          <?= navItem('features.php', 'fas fa-star', __('features', 'Features'), $current_url) ?>
          <?= navItem('map.php', 'fas fa-map-location-dot', __('live_map', 'Live Map'), $current_url) ?>
        </div>
      </section>

      <?php if (!$user): ?>
        <section class="sidebar-menu-card">
          <h2 class="sidebar-group-title"><?= htmlspecialchars(__('account', 'Account')) ?></h2>
          <div class="sidebar-links">
            <?= navItem('register.php', 'fas fa-user-plus', __('register', 'Register'), $current_url) ?>
            <?= navItem('login.php', 'fas fa-right-to-bracket', __('login', 'Login'), $current_url) ?>
          </div>
        </section>
      <?php else: ?>
        <section class="sidebar-menu-card">
          <h2 class="sidebar-group-title"><?= htmlspecialchars(__('workspace', 'Workspace')) ?></h2>
          <div class="sidebar-links">
            <?= navItem('dashboard.php', 'fas fa-chart-line', __('dashboard', 'Dashboard'), $current_url) ?>
            <?= navItem('messages.php', 'fas fa-comments', __('messages', 'Messages'), $current_url) ?>
            <?= navItem('profile.php', 'fas fa-user', __('profile', 'Profile'), $current_url) ?>
          </div>
        </section>

        <?php if ($user_type === 'tenant'): ?>
          <section class="sidebar-menu-card">
            <h2 class="sidebar-group-title"><?= htmlspecialchars(__('tenant_menu', 'Tenant Menu')) ?></h2>
            <div class="sidebar-links">
              <?= navItem('houses.php', 'fas fa-building', __('browse_houses', 'Browse Houses'), $current_url) ?>
              <?= navItem('wishlist.php', 'fas fa-heart', __('wishlist', 'Wishlist'), $current_url) ?>
              <?= navItem('fetch_tenant_bookings.php', 'fas fa-file-signature', __('my_bookings', 'My Applications'), $current_url) ?>
              <?= navItem('rent_payments.php', 'fas fa-wallet', 'Rent Payments', $current_url) ?>
              <?= navItem('system_billing.php', 'fas fa-credit-card', 'System Billing', $current_url) ?>
              <?= navItem('maintenance_requests.php', 'fas fa-screwdriver-wrench', 'Maintenance', $current_url) ?>
            </div>
          </section>
        <?php endif; ?>

        <?php if ($user_type === 'landlord'): ?>
          <section class="sidebar-menu-card">
            <h2 class="sidebar-group-title"><?= htmlspecialchars(__('landlord_menu', 'Landlord Menu')) ?></h2>
            <div class="sidebar-links">
              <?= navItem('add_house.php', 'fas fa-circle-plus', __('add_house', 'Add House'), $current_url) ?>
              <?= navItem('my_houses.php', 'fas fa-city', __('my_houses', 'My Houses'), $current_url) ?>
              <?= navItem('landlord_bookings.php', 'fas fa-clipboard-list', __('manage_bookings', 'Rental Applications'), $current_url) ?>
              <?= navItem('rent_payments.php', 'fas fa-wallet', 'Rent Payments', $current_url) ?>
              <?= navItem('system_billing.php', 'fas fa-credit-card', 'System Billing', $current_url) ?>
              <?= navItem('maintenance_requests.php', 'fas fa-screwdriver-wrench', 'Maintenance', $current_url) ?>
            </div>
          </section>
        <?php endif; ?>

        <?php if ($user_type === 'admin'): ?>
          <section class="sidebar-menu-card">
            <h2 class="sidebar-group-title"><?= htmlspecialchars(__('admin_menu', 'Admin Menu')) ?></h2>
            <div class="sidebar-links">
              <?= navItem('admin_panel.php', 'fas fa-screwdriver-wrench', __('admin_panel', 'Admin Panel'), $current_url) ?>
              <?= navItem('view_all_houses.php', 'fas fa-list-check', __('all_houses', 'All Houses'), $current_url) ?>
              <?= navItem('manage_users.php', 'fas fa-users', __('manage_users', 'Manage Users'), $current_url) ?>
              <?= navItem('manage_bookings.php', 'fas fa-calendar-days', __('manage_bookings', 'Rental Applications'), $current_url) ?>
              <?= navItem('rent_payments.php', 'fas fa-wallet', 'Rent Payments', $current_url) ?>
              <?= navItem('system_billing.php', 'fas fa-credit-card', 'System Billing', $current_url) ?>
              <?= navItem('maintenance_requests.php', 'fas fa-screwdriver-wrench', 'Maintenance', $current_url) ?>
            </div>
          </section>
        <?php endif; ?>

        <section class="sidebar-menu-card">
          <h2 class="sidebar-group-title"><?= htmlspecialchars(__('system_menu', 'System')) ?></h2>
          <div class="sidebar-links">
            <?= navItem('security_center.php', 'fas fa-shield-halved', __('security_center', 'Security Center'), $current_url) ?>
            <?= navItem('subscription.php', 'fas fa-gift', __('plans_trial', 'Plans & Trial'), $current_url) ?>
            <?= navItem('reports.php', 'fas fa-chart-pie', __('reports', 'Reports'), $current_url) ?>
            <?= navItem('support.php', 'fas fa-life-ring', __('support', 'Support'), $current_url) ?>
            <?= navItem('logout.php', 'fas fa-arrow-right-from-bracket', __('logout', 'Logout'), $current_url) ?>
          </div>
        </section>
      <?php endif; ?>
    </div>

    <div class="sidebar-bottom">

      <?php if ($trialInfo): ?>
        <a class="trial-chip" href="subscription.php">
          <strong><?= $trialInfo['subscription_status'] === 'trial' ? htmlspecialchars(__('trial_free_title', '3-Month Free Trial')) : htmlspecialchars(__('subscription_status', 'Subscription Status')) ?></strong>
          <span>
            <?php if ($trialInfo['subscription_status'] === 'trial'): ?>
              <?= htmlspecialchars(sprintf(__('trial_days_left', '%d day(s) left with no subscription fee.'), (int) $trialInfo['days_left'])) ?>
            <?php else: ?>
              <?= ucfirst($trialInfo['subscription_status']) ?>
            <?php endif; ?>
          </span>
        </a>
      <?php endif; ?>
      <div class="sidebar-help">
        <strong><?= htmlspecialchars(__('quick_help', 'Quick Help')) ?></strong>
        <span><?= htmlspecialchars(__('quick_help_text', 'Use the menu to move between houses, tenants, messages, and your main tools.')) ?></span>
      </div>
      <div class="lang-switcher" aria-label="Language switcher">
        <span><?= htmlspecialchars(__('language', 'Language')) ?></span>
        <?php foreach ($language_links as $code => $link): ?>
          <a href="<?= htmlspecialchars($link['href']) ?>" title="<?= htmlspecialchars($link['label']) ?>"><?= strtoupper($code) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </aside>

  <div class="app-main-wrap">
    <header class="app-topbar">
      <div class="app-topbar-left">
        <button class="menu-toggle" type="button" aria-label="<?= htmlspecialchars(__('toggle_sidebar', 'Toggle sidebar')) ?>" aria-controls="sidebar" aria-expanded="false" onclick="toggleSidebarMenu()">
          <i class="fas fa-bars" id="sidebarCollapseIcon"></i>
        </button>
        <a class="topbar-home-link" href="index.php" aria-label="<?= htmlspecialchars(__('open_home_page', 'Open JoyNest home page')) ?>">
          <img src="uploads/joynest-wordmark.svg" alt="JoyNest Find your happy home" class="topbar-wordmark">
        </a>
      </div>

      <div class="app-topbar-actions">
        <?php if ($user): ?>
          <div class="account-menu">
            <button class="topbar-chip account-trigger" id="accountMenuButton" type="button" aria-haspopup="menu" aria-expanded="false" onclick="toggleAccountMenu()">
              <i class="fas fa-user-circle"></i><span><?= htmlspecialchars($user['name']) ?></span><i class="fas fa-chevron-down" style="font-size:.78rem;"></i>
            </button>
            <div class="account-dropdown" id="accountDropdown" role="menu" aria-labelledby="accountMenuButton">
              <div class="account-summary">
                <strong><?= htmlspecialchars($user['name']) ?></strong>
                <span><?= htmlspecialchars(ucfirst((string) $user['user_type'])) ?></span>
              </div>
              <a class="account-link" href="profile.php" role="menuitem"><i class="fas fa-user"></i><?= htmlspecialchars(__('profile', 'Profile')) ?></a>
              <a class="account-link logout-link" href="logout.php" role="menuitem"><i class="fas fa-arrow-right-from-bracket"></i><?= htmlspecialchars(__('log_out', 'Log Out')) ?></a>
            </div>
          </div>
          <a class="notification-link" href="notifications.php" aria-label="<?= htmlspecialchars(__('notifications', 'Notifications')) ?>">
            <i class="fas fa-bell"></i>
            <?php if ($unreadCount > 0): ?>
              <span class="notification-badge"><?= $unreadCount ?></span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
        <button id="darkModeToggle" class="mode-toggle" type="button" aria-label="<?= htmlspecialchars(__('toggle_dark_mode', 'Toggle dark mode')) ?>">
          <i class="fas fa-moon" id="darkModeIcon"></i>
        </button>
      </div>
    </header>

    <main class="app-main">







