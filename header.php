<?php
/*
 * header.php - top of every page (head, styles, sidebar and top bar).
 * Set these before including it:
 *   App pages:  $page_title = 'Raw Materials'; $active = 'materials';
 *   Sign-in page only:  $page_mode = 'login'; $page_title = 'Sign in';
 * footer.php closes the page.
 */
$page_mode  = $page_mode  ?? 'app';
$page_title = $page_title ?? 'Crown Knitwear';
$active     = $active     ?? '';
if ($page_mode === 'app') {
    $nav_pages = [
        'dashboard' => ['Dashboard', 'dashboard.php'],
        'admin'     => ['Admin Stats', 'admin.php'],
        'materials' => ['Raw Materials', 'materials.php'],
        'products'  => ['Finished Products', 'products.php'],
        'orders'    => ['Orders', 'orders.php'],
    ];
    $nav_allowed = accessible_pages();
    $nav_flash   = flash_get();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($page_title) ?> | Crown Knitwear</title>
<?php if ($page_mode === 'login'): ?>
  <meta name="robots" content="noindex,nofollow">
<?php endif; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
/* =====================================================================
   Crown Knitwear Inventory System
   Plain in-house look, matched to the SIMEC System Ltd. workspace:
   navy sidebar, Inter type, soft grey tiles, rounded inputs, small pills.
   Follows the device's light / dark setting automatically.
   Every colour lives in :root (light) and the dark block below it.
   ===================================================================== */
:root{
  color-scheme:light;
  /* brand */
  --navy:#1b365d;        /* sidebar */
  --btn:#1b365d;         /* primary buttons */
  --btn-h:#244675;
  --accent:#1b365d;      /* links, focus, active tab text */
  --ring:rgba(27,54,93,.16);
  /* surfaces */
  --page:#fff;           /* main content area, cards, inputs */
  --soft:#f8fafc;        /* tiles, panel heads, row hover */
  --chip:#f1f5f9;        /* tab track, small chips */
  --chip2:#e2e8f0;       /* count chips in panel heads */
  --raised:#fff;         /* selected tab */
  /* text */
  --ink:#0f172a;         /* headings */
  --text:#374151;        /* body */
  --sub:#4b5563;         /* tile labels */
  --muted:#6b7280;       /* secondary */
  --faint:#9ca3af;       /* placeholders */
  /* lines */
  --line:#e5e7eb; --line2:#eef0f3; --field:#d1d5db; --field-h:#9ca3af;
  /* status text */
  --ok:#15803d; --low:#b45309; --crit:#dc2626;
  /* status pills: background / text */
  --ok-bg:#dcfce7;  --ok-fg:#166534;
  --low-bg:#fef3c7; --low-fg:#92400e;
  --crit-bg:#fee2e2;--crit-fg:#b91c1c;
  --info-bg:#dbeafe;--info-fg:#1e40af;
  --vio-bg:#ede9fe; --vio-fg:#5b21b6;
  --neu-bg:#f1f5f9; --neu-fg:#475569;
  /* messages */
  --good-box:#f0fdf4; --good-line:#bbf7d0;
  --bad-box:#fef2f2;  --bad-line:#fecaca;
  /* bars and dots */
  --g:#22c55e; --a:#f59e0b; --r:#ef4444;
  /* charts (admin.php uses --lav inline too) */
  --lav:#1b365d; --out:#94a3b8;
  /* sidebar */
  --side-text:#dbe3ee; --side-sub:#cbd5e1; --side-line:rgba(255,255,255,.14);
  --side-on-bg:#fff; --side-on-fg:#1b365d;
  /* login page */
  --login-bg:linear-gradient(135deg,#0b0c10 0%,#17191e 45%,#2a2d33 75%,#4a4e57 100%);
  --ring1:#9ca3af; --ring2:#c4c6ca;
  --shadow:0 24px 60px rgba(0,0,0,.35);
  --backdrop:rgba(100,116,139,.55);
  --sans:"Inter",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;
}
@media (prefers-color-scheme:dark){
  :root{
    color-scheme:dark;
    --navy:#152a47;
    --btn:#2d5a96; --btn-h:#3a6cb0;
    --accent:#8fb3e6;
    --ring:rgba(143,179,230,.25);
    --page:#111827; --soft:#182131; --chip:#1f2a3b; --chip2:#2a3648; --raised:#334155;
    --ink:#f1f5f9; --text:#d1d5db; --sub:#b6bec9; --muted:#9aa4b2; --faint:#6b7585;
    --line:#273142; --line2:#1f2836; --field:#374253; --field-h:#56637a;
    --ok:#4ade80; --low:#fbbf24; --crit:#f87171;
    --ok-bg:rgba(34,197,94,.16);   --ok-fg:#86efac;
    --low-bg:rgba(245,158,11,.16); --low-fg:#fcd34d;
    --crit-bg:rgba(239,68,68,.16); --crit-fg:#fca5a5;
    --info-bg:rgba(59,130,246,.18);--info-fg:#93c5fd;
    --vio-bg:rgba(139,92,246,.2);  --vio-fg:#c4b5fd;
    --neu-bg:#1f2a3b;              --neu-fg:#b6bec9;
    --good-box:rgba(34,197,94,.1); --good-line:rgba(74,222,128,.35);
    --bad-box:rgba(239,68,68,.1);  --bad-line:rgba(248,113,113,.4);
    --lav:#6b9bd8; --out:#4b5563;
    --side-on-bg:#2d4a73; --side-on-fg:#fff;
    --ring1:#3a3f48; --ring2:#454a53;
    --shadow:0 24px 60px rgba(0,0,0,.55);
    --backdrop:rgba(0,0,0,.6);
  }
}
*{box-sizing:border-box}
[hidden]{display:none!important}
html{overflow-x:clip}
body{margin:0;font-family:var(--sans);color:var(--text);background:var(--page);line-height:1.55;font-size:15px;-webkit-font-smoothing:antialiased}
h1,h2,h3,h4{font-family:var(--sans);font-weight:700;color:var(--ink);line-height:1.2;margin:0 0 .5em;letter-spacing:-.015em}
a{color:inherit;text-decoration:none}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.muted{color:var(--muted)}
.label{font-size:12.5px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:var(--muted)}

/* ---------- Buttons ---------- */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;cursor:pointer;font:600 15px var(--sans);padding:11px 20px;border:1px solid var(--field);border-radius:10px;background:var(--page);color:var(--ink);transition:background .15s,border-color .15s,color .15s;white-space:nowrap}
.btn:hover{background:var(--soft);border-color:var(--field-h)}
.btn-primary{background:var(--btn);border-color:var(--btn);color:#fff}
.btn-primary:hover{background:var(--btn-h);border-color:var(--btn-h)}
.btn-outline,.btn-outline-dark{background:var(--page)}
.btn-danger{color:var(--crit-fg);border-color:var(--bad-line);background:var(--page)}
.btn-danger:hover{background:var(--bad-box);border-color:var(--r)}
.btn-sm{padding:6px 12px;font-size:13.5px;border-radius:8px}
.btn-block{width:100%}
.circle{display:inline-grid;place-items:center;width:34px;height:34px;border:1px solid var(--field);border-radius:50%;color:var(--ink);background:var(--page);cursor:pointer;flex:none}
.circle:hover{background:var(--soft)}
.circle svg{width:15px;height:15px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}

@keyframes fade{from{opacity:0}to{opacity:1}}
@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;transition-duration:.01ms!important}}

/* =====================================================================
   LOGIN PAGE
   ===================================================================== */
.login-page{min-height:100vh;min-height:100dvh;color:#fff;background:#14161a var(--login-bg) fixed;position:relative;overflow:hidden;display:flex;flex-direction:column}

/* the two grey rings in the corners */
.photo{position:absolute;inset:0;z-index:0;pointer-events:none}
.photo::before,.photo::after{content:"";position:absolute;border-radius:50%;border-style:solid}
.photo::before{left:-200px;top:32%;width:400px;height:400px;border-width:68px;border-color:var(--ring1)}
.photo::after{right:-240px;bottom:-260px;width:540px;height:540px;border-width:88px;border-color:var(--ring2)}

.utility{position:relative;z-index:2;color:#9ca3af;font-size:12.5px;border-bottom:1px solid rgba(255,255,255,.07)}
.utility-inner{display:flex;justify-content:space-between;gap:24px;padding:8px 40px}
.utility-inner div{display:flex;gap:24px}


.login-main{position:relative;z-index:2;flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:22px;padding:8px 20px 16px;text-align:center}
.hero-copy{max-width:920px}
.hero-copy .label{display:block;margin-bottom:12px;color:#cbd5e1;font-size:13px;letter-spacing:.2em}
.hero h1{font-size:clamp(28px,3vw,40px);font-weight:800;color:#fff;margin:0 0 10px;letter-spacing:-.025em}
.hero h1 span+span::before{content:" "}
.hero .lead{font-size:16px;color:#d1d5db;margin:0}

.login-card{width:min(440px,100%);background:var(--page);color:var(--text);border-radius:16px;padding:26px 30px 22px;text-align:left;box-shadow:var(--shadow);border:1px solid var(--line)}
.login-card h2{font-size:26px;font-weight:800;margin-bottom:4px;letter-spacing:-.02em}
.login-card .sub{color:var(--muted);margin:0;font-size:15px}
.login-card label{display:block;font-size:14px;font-weight:500;color:var(--ink);margin:14px 0 6px}
.login-card input,.login-card select{width:100%;font:400 15px var(--sans);color:var(--ink);background:var(--page);border:1px solid var(--field);border-radius:10px;padding:11px 16px;outline:none;appearance:none;-webkit-appearance:none;transition:border-color .15s,box-shadow .15s}
.login-card input:focus,.login-card select:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--ring)}
.select-wrap{position:relative}
.select-wrap::after{content:"";position:absolute;right:18px;top:50%;width:7px;height:7px;border-right:1.6px solid var(--muted);border-bottom:1.6px solid var(--muted);transform:translateY(-70%) rotate(45deg);pointer-events:none}
.pw-wrap{position:relative}
.pw-wrap input{padding-right:70px}
.pw-toggle{position:absolute;right:6px;top:50%;transform:translateY(-50%);background:none;border:0;font:600 13px var(--sans);color:var(--accent);cursor:pointer;padding:10px}
.login-card .btn{margin-top:20px;padding:12px 20px}
.alert{padding:12px 14px;font-size:14px;margin:14px 0 0;border:1px solid;border-radius:10px}
.alert-error{background:var(--bad-box);color:var(--crit-fg);border-color:var(--bad-line)}
.hint{font-size:13px;color:var(--muted);margin:18px 0 0;padding-top:14px;border-top:1px solid var(--line);text-align:center}
.hint code{color:var(--accent);background:var(--chip);padding:1px 6px;border-radius:4px;font-size:12.5px}

.login-foot{position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;gap:4px;padding:0 20px 14px}
.foot-meta{display:flex;flex-wrap:wrap;justify-content:center;font-size:13px;color:#9ca3af}
.foot-meta span{padding:0 12px;border-left:1px solid rgba(255,255,255,.15)}
.foot-meta span:first-child{border-left:0}

/* =====================================================================
   APP (after login): full screen, sidebar on the left
   ===================================================================== */
/* sidebar sits on the left and slides out of view when hidden */
.app{min-height:100vh}
.sidebar{position:fixed;left:0;top:0;bottom:0;width:264px;z-index:50;background:var(--navy);color:#fff;display:flex;flex-direction:column;overflow-y:auto;padding:12px 20px 22px;transition:transform .25s ease}
.side-closed .sidebar{transform:translateX(-100%)}
.side-brand{display:flex;align-items:center;min-height:58px;padding:0 0 12px 58px;border-bottom:1px solid var(--side-line)}
.side-brand .word{font-weight:700;font-size:16px;color:#fff;letter-spacing:-.01em}

/* the menu button: white on the navy sidebar, navy when the sidebar is hidden */
.side-toggle{position:fixed;left:20px;top:12px;z-index:60;display:grid;place-items:center;width:46px;height:46px;border-radius:8px;border:0;background:#fff;cursor:pointer;transition:background .2s}
.side-toggle i{display:block;width:20px;height:2px;border-radius:2px;background:#1b365d;box-shadow:0 6px 0 #1b365d;margin-top:-6px;transition:background .2s,box-shadow .2s}
.side-closed .side-toggle{background:var(--btn)}
.side-closed .side-toggle i{background:#fff;box-shadow:0 6px 0 #fff}
.side-toggle:hover{filter:brightness(.94)}
.side-nav{padding:22px 0;display:flex;flex-direction:column;gap:4px}
.side-nav a{display:block;padding:12px 18px;border-radius:8px;font-size:15px;font-weight:600;color:var(--side-text);transition:background .15s,color .15s}
.side-nav a:hover{background:rgba(255,255,255,.08);color:#fff}
.side-nav a.active{background:var(--side-on-bg);color:var(--side-on-fg)}
.side-user{margin-top:auto;padding-top:18px;border-top:1px solid var(--side-line)}
.side-user strong{display:block;color:#fff;font-size:15px;font-weight:700}
.side-user small{display:block;color:var(--side-sub);font-size:13px;margin:2px 0 14px}
.side-user .btn{width:100%;justify-content:flex-start;padding:11px 18px;font-size:15px;border-radius:8px;background:transparent;color:#fff;border-color:rgba(255,255,255,.3)}
.side-user .btn:hover{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.5)}

.main{min-width:0;min-height:100vh;display:flex;flex-direction:column;background:var(--page);margin-left:264px;transition:margin-left .25s ease}
.side-closed .main{margin-left:0}
.topbar{position:sticky;top:0;z-index:40;display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:70px;padding:12px 44px;font-size:13.5px;color:var(--muted);background:var(--page);border-bottom:1px solid var(--line2)}
.role-chip{margin-left:auto;background:var(--chip);color:var(--sub);font-weight:600;padding:4px 12px;border-radius:999px;white-space:nowrap}
.content{padding:36px 44px 56px;flex:1}
.page-head{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-bottom:28px}
.page-head h1{font-size:34px;font-weight:800;letter-spacing:-.025em;margin:4px 0 0}
.page-head p{margin:8px 0 0;color:var(--muted);max-width:640px;font-size:15.5px}
.page-head a.label{letter-spacing:.06em;text-transform:none;font-size:14px;color:var(--accent)}
.page-head a.label:hover{text-decoration:underline;text-underline-offset:3px}
.flash{padding:12px 16px;margin-bottom:22px;border:1px solid;border-radius:10px;font-weight:500;font-size:14.5px}
.flash-ok{background:var(--good-box);border-color:var(--good-line);color:var(--ok-fg)}
.flash-error{background:var(--bad-box);border-color:var(--bad-line);color:var(--crit-fg)}

/* stat tiles */
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:28px}
.kpi{padding:20px 22px;background:var(--soft);border:1px solid var(--line);border-radius:12px;min-width:0}
.kpi small{display:block;font-size:14px;font-weight:500;color:var(--sub)}
.kpi strong{display:block;font-size:32px;font-weight:700;line-height:1.2;color:var(--ink);margin-top:6px;overflow-wrap:anywhere}
.kpis-3{grid-template-columns:repeat(3,1fr)}
.kpi.crit strong{color:var(--crit)} .kpi.low strong{color:var(--low)} .kpi.ok strong{color:var(--ok)}

/* toolbar, tabs and fields */
.toolbar{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:18px}
.tabs{display:inline-flex;flex-wrap:wrap;gap:2px;padding:4px;background:var(--chip);border-radius:10px}
.tabs a{padding:7px 14px;border-radius:8px;font-size:14px;font-weight:600;color:var(--sub);transition:background .15s,color .15s}
.tabs a:hover{color:var(--ink)}
.tabs a.active{background:var(--raised);color:var(--accent);box-shadow:0 1px 2px rgba(15,23,42,.12)}
.toolbar .grow{flex:1}
.field,.toolbar input,.toolbar select,.inline-form select,.inline-form input,.comment-form textarea,.dlg-body input,.dlg-body select,.dlg-body textarea,.recipe-pick select,.mini-form input{font:400 15px var(--sans);color:var(--ink);background:var(--page);border:1px solid var(--field);border-radius:10px;padding:11px 14px;outline:none;min-width:0;transition:border-color .15s,box-shadow .15s}
.field:focus,.toolbar input:focus,.toolbar select:focus,.inline-form select:focus,.inline-form input:focus,.comment-form textarea:focus,.dlg-body input:focus,.dlg-body select:focus,.dlg-body textarea:focus,.recipe-pick select:focus,.mini-form input:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--ring)}
.toolbar input{min-width:260px}
.toolbar input[type=search]{padding-left:40px;background:var(--page) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2' stroke-linecap='round'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E") no-repeat 14px 50%}
::placeholder{color:var(--faint)}

/* tables */
.table-wrap{border:1px solid var(--line);border-radius:12px;background:var(--page);overflow-x:auto}
table.data{width:100%;border-collapse:collapse;font-size:14.5px}
table.data th{text-align:left;font-size:13.5px;font-weight:500;color:var(--muted);background:var(--page);padding:13px 16px;white-space:nowrap;border-bottom:1px solid var(--line)}
table.data td{padding:14px 16px;border-top:1px solid var(--line2);vertical-align:middle}
table.data tbody tr:first-child td{border-top:0}
table.data tbody tr:hover td{background:var(--soft)}
table.data td .sub{display:block;font-size:13px;color:var(--muted)}
table.data td.name{font-size:15px;font-weight:600;color:var(--ink);min-width:200px}
table.data td.name a:hover{color:var(--accent);text-decoration:underline;text-underline-offset:3px}
table.data td.name .sub{font-weight:400;max-width:300px}
.num-r{text-align:right;white-space:nowrap}
table.data th.num-r{text-align:right}
.actions{display:flex;gap:6px;justify-content:flex-end;align-items:center;white-space:nowrap}
.empty{margin:18px;padding:34px 20px;text-align:center;color:var(--muted);font-size:15px;background:var(--soft);border:1px dashed var(--field);border-radius:12px}

/* status pills and stock bars */
.pill{display:inline-flex;align-items:center;padding:3px 11px;border-radius:999px;font-size:13px;font-weight:600;line-height:1.5;white-space:nowrap;background:var(--neu-bg);color:var(--neu-fg)}
.pill.ok{background:var(--ok-bg);color:var(--ok-fg)}
.pill.low{background:var(--low-bg);color:var(--low-fg)}
.pill.crit{background:var(--crit-bg);color:var(--crit-fg)}
.pill.neutral{background:var(--neu-bg);color:var(--neu-fg)}
.pill.info{background:var(--info-bg);color:var(--info-fg)}
.pill.violet{background:var(--vio-bg);color:var(--vio-fg)}
.bar{height:6px;background:var(--line);border-radius:999px;margin-top:8px;min-width:110px;overflow:hidden}
.bar i{display:block;height:100%;border-radius:999px}
.bar.ok i{background:var(--g)} .bar.low i{background:var(--a)} .bar.crit i{background:var(--r)}

/* dialogs */
dialog{border:1px solid var(--line);border-radius:16px;padding:0;background:var(--page);color:var(--text);width:min(580px,94vw);max-height:92vh;box-shadow:var(--shadow)}
dialog[open]{animation:fade .15s ease}
dialog::backdrop{background:var(--backdrop);backdrop-filter:blur(4px)}
.dlg-head{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:22px 28px 16px;border-bottom:1px solid var(--line)}
.dlg-head h3{margin:0;font-size:21px}
.dlg-x{background:none;border:0;color:var(--muted);font-size:24px;line-height:1;cursor:pointer;padding:4px 8px;border-radius:6px}
.dlg-x:hover{color:var(--ink);background:var(--chip)}
.dlg-body{padding:22px 28px 26px;display:grid;grid-template-columns:1fr 1fr;gap:16px 18px}
.dlg-body .full{grid-column:1/-1}
.dlg-body label{display:block;font-size:14px;font-weight:500;color:var(--ink);margin-bottom:8px}
.dlg-body input,.dlg-body select,.dlg-body textarea{width:100%}
.dlg-foot{grid-column:1/-1;display:flex;justify-content:flex-end;gap:10px;margin-top:6px}
.dlg-note{grid-column:1/-1;margin:0;color:var(--muted);font-size:14px}
/* stock change box at the top of the Edit dialog */
.dlg-stock{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr;gap:12px 18px;padding:14px 16px 16px;background:var(--soft);border:1px solid var(--line);border-radius:12px}
.dlg-stock .dlg-note{color:var(--ink);font-weight:500}

/* panels */
.panel{border:1px solid var(--line);border-radius:12px;background:var(--page);margin-bottom:24px;overflow:hidden}
.panel-head{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:14px 22px;background:var(--soft);border-bottom:1px solid var(--line2)}
.panel-head h2{font-size:17px;margin:0}
.panel-head .label{font-size:13px;letter-spacing:0;text-transform:none;font-weight:600;color:var(--ink);background:var(--chip2);padding:3px 11px;border-radius:999px;white-space:nowrap}
.panel-head .field{padding:7px 12px;font-size:14px}
.panel-note{margin:0;padding:14px 22px;font-size:14px;color:var(--muted);border-top:1px solid var(--line2)}
.panel-note a{color:var(--accent);text-decoration:underline;text-underline-offset:3px}

/* dashboard shortcuts */
.quick{display:grid;grid-template-columns:repeat(var(--cols,3),minmax(0,1fr));gap:16px;margin-bottom:28px}
.quick a{position:relative;padding:20px 44px 20px 22px;border:1px solid var(--line);border-radius:12px;background:var(--page);transition:border-color .15s,background .15s}
.quick a::after{content:"\2192";position:absolute;right:20px;top:20px;color:var(--muted);transition:transform .15s}
.quick a:hover{border-color:var(--accent);background:var(--soft)}
.quick a:hover::after{transform:translateX(3px);color:var(--accent)}
.quick .label{font-size:12px}
.quick h3{font-size:17px;margin:6px 0 4px}
.quick p{margin:0;color:var(--muted);font-size:14px}

/* ---------- Orders ---------- */
.stepper{list-style:none;margin:0 0 24px;padding:0;display:flex;gap:8px}
.stepper li{flex:1;display:flex;align-items:center;gap:10px;padding:11px 14px;border:1px solid var(--line);border-radius:10px;background:var(--page);font-size:14px;font-weight:600;color:var(--muted)}
.stepper li span{display:grid;place-items:center;width:26px;height:26px;border-radius:50%;background:var(--chip);color:var(--sub);font-size:13px;font-weight:700;flex:none}
.stepper li.done{color:var(--ok-fg);background:var(--good-box);border-color:var(--good-line)}
.stepper li.done span{background:var(--ok-bg);color:var(--ok-fg)}
.stepper li.now{background:var(--btn);border-color:var(--btn);color:#fff}
.stepper li.now span{background:#fff;color:#1b365d}
.inline-form{display:flex;gap:10px;flex-wrap:wrap;padding:16px 22px;border-top:1px solid var(--line2);background:var(--soft)}
.inline-form select{flex:2;min-width:220px}.inline-form input{flex:1;min-width:140px}
.facts{display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr;margin:0}
.facts div{padding:18px 22px;border-right:1px solid var(--line2)}
.facts div:last-child{border-right:0}
.facts dt{font-size:13.5px;font-weight:500;color:var(--muted);margin-bottom:4px}
.facts dd{margin:0;font-size:15px;font-weight:600;color:var(--ink)}
.comment{padding:16px 22px;border-top:1px solid var(--line2)}
.comment-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.comment-head strong{font-size:15px;color:var(--ink)}
.comment-head span{font-size:13px;color:var(--muted)}
.comment p{margin:6px 0 0}
.link-btn{background:none;border:0;color:var(--crit);font:600 13px var(--sans);cursor:pointer;padding:4px}
.link-btn:hover{text-decoration:underline}
.comment-form{display:flex;flex-direction:column;gap:10px;align-items:flex-start;padding:16px 22px;border-top:1px solid var(--line2);background:var(--soft)}
.comment-form textarea{width:100%;resize:vertical}

/* ---------- Admin stats ---------- */
.kpis-5{grid-template-columns:repeat(5,1fr)}
.kpi-sub{display:block;font-size:13px;margin-top:2px}
.grid-3{display:grid;grid-template-columns:repeat(3,1fr);gap:24px}
.grid-3 .panel{min-width:0}
.grid-3 .span-2{grid-column:span 2}
.chart-wrap{padding:16px 20px 18px}
svg.chart{width:100%;height:auto;display:block}
svg.chart .grid{stroke:var(--line);stroke-width:1}
svg.chart text{font:11px var(--sans);fill:var(--muted)}
svg.chart .bar-in{fill:var(--lav)}
svg.chart .bar-out{fill:var(--out)}
.legend{display:flex;gap:20px;flex-wrap:wrap;font-size:13.5px;margin-top:10px;align-items:center}
.legend i{display:inline-block;width:11px;height:11px;border-radius:3px;margin-right:7px;vertical-align:-1px}
.sw-in{background:var(--lav)} .sw-out{background:var(--out)}
.alerts{list-style:none;margin:0;padding:0}
.alerts li a{display:flex;align-items:center;gap:14px;padding:13px 22px;border-top:1px solid var(--line2);border-left:3px solid transparent;transition:background .15s}
.alerts li:first-child a{border-top:0}
.alerts li a:hover{background:var(--soft)}
.alerts li.crit a{border-left-color:var(--r)} .alerts li.low a{border-left-color:var(--a)}
.alerts strong{font-size:22px;font-weight:700;min-width:36px;color:var(--ink)}
.alerts li.crit strong{color:var(--crit)} .alerts li.low strong{color:var(--low)}
.alerts span{font-size:14.5px}
.share{padding:8px 22px 20px}
.share-row{padding:10px 0}
.share-top{display:flex;justify-content:space-between;font-size:14.5px;margin-bottom:6px}
.share-top strong{color:var(--ink)}
.seg{display:flex;height:10px;margin:18px 22px 4px;border-radius:999px;overflow:hidden;gap:2px}
.seg i{display:block;height:100%}
.status-list{list-style:none;margin:10px 0 0;padding:0 22px 8px}
.status-list li{display:flex;justify-content:space-between;padding:8px 0;border-top:1px solid var(--line2);font-size:14.5px}
.status-list li:first-child{border-top:0}
.status-list strong{color:var(--ink)}
.status-list i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:10px}
.feed{list-style:none;margin:0;padding:6px 22px 14px}
.feed li{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-top:1px solid var(--line2)}
.feed li:first-child{border-top:0}
.feed li>div{flex:1;min-width:0}
.feed strong{font-size:15px;font-weight:600;display:block;color:var(--ink)}
.feed .sub{display:block;font-size:13px;color:var(--muted)}
.feed em{font-style:normal;font-weight:700;font-size:14px;white-space:nowrap}
.feed em.up{color:var(--ok)} .feed em.down{color:var(--crit)}
.dot{width:8px;height:8px;border-radius:50%;margin-top:8px;flex:none}
.dot.up{background:var(--g)} .dot.down{background:var(--r)}
.qty-up{color:var(--ok);font-weight:700} .qty-down{color:var(--crit);font-weight:700}
.pager{display:flex;justify-content:space-between;align-items:center;padding:12px 22px;border-top:1px solid var(--line2);font-size:13.5px;color:var(--muted)}
.pager .btns{display:flex;gap:8px}
.recipe-pick{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:22px}
.recipe-pick select{min-width:320px}
.mini-form{display:inline-flex;gap:6px;align-items:center;margin:0}
.mini-form input{width:96px;padding:6px 9px;font-size:14px;border-radius:8px}

/* ---------- Responsive ---------- */
@media (max-width:1250px){.kpis-5{grid-template-columns:repeat(3,1fr)}.grid-3{grid-template-columns:1fr 1fr}.grid-3 .span-2{grid-column:1/-1}}
@media (max-width:900px){
  .main,.side-closed .main{margin-left:0}
  .sidebar,.side-closed .sidebar{transform:translateX(-100%)}
  .side-open .sidebar{transform:none;box-shadow:0 0 40px rgba(0,0,0,.3)}
  .side-toggle,.side-closed .side-toggle{background:var(--btn)}
  .side-toggle i,.side-closed .side-toggle i{background:#fff;box-shadow:0 6px 0 #fff}
  .side-open .side-toggle{background:#fff}
  .side-open .side-toggle i{background:#1b365d;box-shadow:0 6px 0 #1b365d}
  .kpis{grid-template-columns:repeat(2,1fr)}
  .content{padding:26px 20px 44px}
  .topbar{padding:12px 20px 12px 80px}
  .grid-3,.kpis-5{grid-template-columns:1fr 1fr}
  .grid-3{grid-template-columns:1fr}
  .stepper{flex-wrap:wrap}.stepper li{flex:1 1 45%}
  .facts{grid-template-columns:1fr 1fr}.facts div{border-bottom:1px solid var(--line2)}
  .utility-inner{padding-left:20px;padding-right:20px}
  .photo{opacity:.35}
}
@media (max-height:860px) and (min-width:641px){
  .utility-inner{padding-top:6px;padding-bottom:6px}
  .login-main{gap:14px;padding:4px 20px 10px}
  .hero-copy .label{margin-bottom:8px}
  .hero h1{font-size:30px;margin-bottom:4px}
  .hero .lead{font-size:15px}
  .login-card{width:min(460px,100%);padding:18px 28px 14px}
  .login-card h2{font-size:22px;margin-bottom:2px}
  .login-card .sub{font-size:14px}
  .login-card label{margin:9px 0 4px}
  .login-card input,.login-card select{padding:8px 14px}
  .login-card .btn{margin-top:14px;padding:9px 20px}
  .hint{margin-top:10px;padding-top:8px;font-size:12.5px}
  .login-foot{padding-bottom:8px}
}
@media (max-width:640px){
  .utility-inner div:last-child{display:none}
  .kpis,.kpis-5{grid-template-columns:repeat(2,1fr)}
  .quick{grid-template-columns:1fr}
  .kpi{padding:16px}.kpi strong{font-size:26px}
  .dlg-body,.dlg-stock{grid-template-columns:1fr}
  .toolbar input{min-width:0;width:100%}.toolbar select{width:100%}
  .page-head .btn{width:100%}
  .page-head h1{font-size:28px}
  .login-card{padding:26px 22px}
  .recipe-pick select{min-width:0;width:100%}
}

  </style>
</head>
<?php if ($page_mode === 'login'): ?>
<body class="login-page">
<?php else: ?>
<body>
<script>
  // Keep the sidebar the way it was left (hidden or shown) when moving between pages
  try { if (localStorage.getItem('ck_side') === 'closed') document.body.classList.add('side-closed'); } catch (e) {}
</script>
<button class="side-toggle" id="sideToggle" type="button" aria-controls="sidebar" aria-expanded="true" aria-label="Hide menu"><i></i></button>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="side-brand" href="dashboard.php"><span class="word">Crown Knitwear</span></a>
    <nav class="side-nav" aria-label="App">
      <?php foreach ($nav_pages as $nav_key => [$nav_label, $nav_href]): if (!in_array($nav_key, $nav_allowed, true)) continue; ?>
        <a href="<?= e($nav_href) ?>" class="<?= $nav_key === $active ? 'active' : '' ?>"><?= e($nav_label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-user">
      <strong><?= e($_SESSION['full_name']) ?></strong>
      <small><?= is_admin() ? 'Admin' : e($_SESSION['section_name']) ?></small>
      <a class="btn btn-outline-dark btn-sm" href="logout.php">Log out</a>
    </div>
  </aside>

  <div class="main">
    <div class="topbar">
      <span class="role-chip"><?= is_admin() ? 'Admin &middot; All sections' : e($_SESSION['section_name']) ?></span>
    </div>
    <main class="content">
      <?php if ($nav_flash): ?>
        <div class="flash flash-<?= $nav_flash['type'] === 'ok' ? 'ok' : 'error' ?>" role="status"><?= e($nav_flash['msg']) ?></div>
      <?php endif; ?>
<?php endif; ?>
