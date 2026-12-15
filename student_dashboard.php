<?php
require __DIR__ . '/../includes/db.php';
need('student');
$u = me($pdo); $unread = unread($pdo); $uid = $_SESSION['uid'];
$jobs  = job_rows($pdo, 'WHERE j.JobStatus=\'Open\'');
$apps  = my_apps($pdo);
$count = fn($s) => count(array_filter($apps, fn($a) => $a['status'] === $s));
$notes = my_notifications($pdo);
$h = (int)date('G'); $greet = $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');
$stats = [['briefcase','t-teal','Active opportunities',count($jobs),'Across verified PTJs'],['file','t-blue','Applications submitted',count($apps),''],
          ['clock','t-amber','Pending review',$count('pending'),''],['check','t-green','Approved',$count('approved'),'']];
$toast = take_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Earn &amp; Learn - Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
:root {
  --navy: #12284c; --navy-deep: #0c1c38; --teal: #0f8c82; --teal-dark: #0b7068; --mint: #5ed3c3;
  --ink: #14213d; --muted: #8b97a8; --line: #e3e8ee; --bg: #f3f6f8; --card: #fff;
  --tint-teal: #dff3f0; --tint-blue: #e1ebf7; --tint-amber: #fdecd0; --tint-green: #def3e6;
  --font: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
}
*, *::before, *::after { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; }
body { margin: 0; font-family: var(--font); color: var(--ink); background: var(--bg); }
svg.i { width: 1em; height: 1em; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; flex: none; }
a { color: inherit; text-decoration: none; }
button { font: inherit; cursor: pointer; }
:focus-visible { outline: 2px solid var(--teal); outline-offset: 2px; }

.app { display: grid; grid-template-columns: 250px minmax(0, 1fr); min-height: 100vh; min-height: 100dvh; }
.main { min-width: 0; }

/* Sidebar */
.sidebar { position: sticky; top: 0; height: 100vh; height: 100dvh; overflow-y: auto; display: flex; flex-direction: column; padding: 20px 14px; color: #c9d3e3;
  background: linear-gradient(180deg, var(--navy) 0%, var(--navy-deep) 100%); }
.logo { display: flex; align-items: center; gap: 12px; padding: 0 6px 22px; color: #fff; }
.logo__icon { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 11px; background: var(--teal); font-size: 19px; }
.logo b { display: block; font-size: 13px; letter-spacing: .02em; }
.logo small { font-size: 10px; color: #9fb0c9; }
.side-label { margin: 8px 8px 10px; font-size: 10px; font-weight: 600; letter-spacing: .08em; color: #8196b5; }
.nav { display: flex; flex-direction: column; gap: 4px; }
.nav a { display: flex; align-items: center; gap: 12px; padding: 11px 12px; border-radius: 10px; font-size: 12.5px; font-weight: 500; transition: background .15s; }
.nav a:hover { background: rgba(255,255,255,.07); }
.nav a.active { background: var(--teal); color: #fff; font-weight: 600; }
.nav a .i { font-size: 16px; }
.nav .count[hidden], .bell em[hidden] { display: none; }
.nav .count { margin-left: auto; display: grid; place-items: center; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 99px; background: #7b6cf0; color: #fff; font-size: 10px; font-weight: 700; }
.side-foot { margin-top: auto; padding-top: 14px; border-top: 1px solid rgba(255,255,255,.1); }
.side-foot a { display: flex; align-items: center; gap: 12px; padding: 10px 12px; border-radius: 10px; font-size: 12.5px; }
.side-foot a:hover { background: rgba(255,255,255,.07); }
.side-foot small { display: block; padding: 10px 12px 0; font-size: 10px; color: #6f84a5; }

/* Top bar */
.topbar { display: flex; align-items: center; gap: 16px; height: 64px; padding: 0 32px; background: #fff; border-bottom: 1px solid var(--line); }
.topbar .uni { font-size: 12px; color: var(--muted); margin-right: auto; }
.menu-btn { display: none; border: 0; background: none; font-size: 22px; color: var(--ink); }
.bell { position: relative; display: grid; place-items: center; width: 38px; height: 38px; border: 1px solid var(--line); border-radius: 10px; background: #fff; font-size: 17px; }
.bell em { position: absolute; top: -6px; right: -6px; display: grid; place-items: center; width: 17px; height: 17px; border-radius: 50%; background: #7b6cf0; color: #fff; font: 700 9px var(--font); }
.user { display: flex; align-items: center; gap: 10px; font-size: 12px; }
.avatar { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; background: var(--tint-teal); color: var(--teal-dark); font-size: 12px; font-weight: 700; }
.user b { display: block; font-weight: 600; }
.user small { color: var(--muted); font-size: 10.5px; }

/* Content */
.content { padding: 28px 32px 48px; max-width: 1280px; width: 100%; margin: 0 auto; }
.eyebrow { margin: 0 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .06em; color: var(--teal); }
.page-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 24px; }
h1 { margin: 0; font-size: 1.9rem; font-weight: 600; letter-spacing: -.015em; }
.sub { margin: 8px 0 0; font-size: 12.5px; color: var(--muted); }
.btn { display: inline-flex; align-items: center; gap: 10px; height: 42px; padding: 0 20px; border: 0; border-radius: 10px; background: var(--teal); color: #fff; font-size: 12.5px; font-weight: 600; transition: background .15s; }
.btn:hover { background: var(--teal-dark); }
.btn--ghost { height: 34px; padding: 0 14px; background: #fff; color: var(--ink); border: 1px solid var(--line); font-size: 12px; }
.btn--ghost:hover { background: var(--bg); }

.stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 20px; }
.card { background: var(--card); border: 1px solid var(--line); border-radius: 14px; }
.stat { display: flex; align-items: center; gap: 14px; padding: 18px; }
.stat__icon { display: grid; place-items: center; width: 42px; height: 42px; border-radius: 11px; font-size: 18px; }
.stat small { display: block; font-size: 11px; color: var(--muted); }
.stat strong { font-size: 1.5rem; font-weight: 600; }
.stat div span { display: block; font-size: 10px; color: var(--muted); }
.stat__icon { flex: none; }
.t-teal { background: var(--tint-teal); color: var(--teal-dark); } .t-blue { background: var(--tint-blue); color: #2f5d9b; }
.t-amber { background: var(--tint-amber); color: #b9751a; } .t-green { background: var(--tint-green); color: #2c8a56; }

.grid-2 { display: grid; grid-template-columns: 1.9fr 1fr; gap: 20px; }
.panel { padding: 22px; }
.panel__head { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px; }
.panel h2 { margin: 0; font-size: 15px; font-weight: 600; }
.panel .sub { margin-top: 4px; font-size: 11px; }
.link { color: var(--teal); font-size: 11.5px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
.link:hover { text-decoration: underline; }

.opp { display: flex; align-items: center; gap: 14px; padding: 16px 0; border-top: 1px solid var(--line); width: 100%; background: none; border-left: 0; border-right: 0; border-bottom: 0; text-align: left; color: inherit; }
#recent { margin-top: 10px; }
.opp:hover { background: #fafcfc; }
.opp__icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: var(--tint-teal); color: var(--teal-dark); font-size: 16px; }
.opp__body { flex: 1; min-width: 0; }
.opp__body b { display: block; font-size: 12.5px; font-weight: 600; }
.opp__body .dept { display: block; margin: 3px 0 5px; font-size: 11px; font-weight: 600; color: var(--teal); }
.meta { display: flex; flex-wrap: wrap; gap: 4px 14px; font-size: 10.5px; color: var(--muted); }
.meta span { display: inline-flex; align-items: center; gap: 5px; }
.pill { padding: 4px 12px; border-radius: 99px; background: var(--tint-green); color: #2c8a56; font-size: 10.5px; font-weight: 600; }
.chev { color: var(--muted); font-size: 14px; }

.update { display: flex; gap: 12px; padding: 14px 0; font-size: 11px; color: var(--muted); }
.update + .update { border-top: 1px solid var(--line); }
.update .dot { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--tint-teal); color: var(--teal-dark); font-size: 13px; flex: none; }
.update b { display: block; margin-bottom: 4px; color: var(--ink); font-size: 11.5px; }
.update p { margin: 0 0 6px; line-height: 1.45; }
.update small { font-size: 10.5px; }
.panel > .btn--ghost { width: 100%; justify-content: center; height: 42px; margin-top: 12px; }

/* Jobs page */
.filters { display: grid; grid-template-columns: 1fr 190px 190px; gap: 12px; margin-bottom: 16px; }
.field { display: flex; align-items: center; gap: 10px; height: 42px; padding: 0 14px; background: #fff; border: 1px solid var(--line); border-radius: 10px; color: var(--muted); }
.field:focus-within { border-color: var(--teal); box-shadow: 0 0 0 3px rgba(15,140,130,.15); }
.field input, .field select { flex: 1; width: 100%; height: 100%; border: 0; outline: 0; background: transparent; font: inherit; font-size: 12px; color: var(--ink); }
.field select { cursor: pointer; }
.result-bar { display: flex; justify-content: space-between; margin-bottom: 14px; font-size: 11px; color: var(--muted); }
.result-bar b { color: var(--ink); font-weight: 600; }
.jobs { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 18px; }
.job { display: flex; flex-direction: column; padding: 20px; }
.job__top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
.job h3 { margin: 0 0 6px; font-size: 14px; font-weight: 600; }
.job .dept { font-size: 11.5px; font-weight: 600; color: var(--teal); }
.job p { margin: 12px 0 0; font-size: 11px; line-height: 1.55; color: var(--muted); }
.job .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 12px; margin: 16px 0; padding: 14px 0; border-top: 1px solid var(--line); }
.job__foot { display: flex; justify-content: space-between; align-items: flex-end; margin-top: auto; }
.job__foot small { display: block; font-size: 9px; letter-spacing: .06em; color: var(--muted); }
.job__foot strong { font-size: 13px; font-weight: 600; }
.empty { grid-column: 1 / -1; padding: 40px; text-align: center; font-size: 13px; color: var(--muted); }

dialog { width: min(480px, 92vw); padding: 26px; border: 0; border-radius: 16px; color: var(--ink); font-family: var(--font); }
dialog::backdrop { background: rgba(12,28,56,.55); }
dialog h3 { margin: 0 0 4px; font-size: 17px; }
dialog p { font-size: 12.5px; line-height: 1.6; color: #4b5870; }
dialog .meta { margin: 14px 0 20px; font-size: 12px; gap: 8px 18px; }
dialog .actions { display: flex; gap: 10px; justify-content: flex-end; }
.scrim { display: none; position: fixed; inset: 0; z-index: 15; background: rgba(12,28,56,.45); }
.toast { z-index: 50; max-width: 92vw; text-align: center; position: fixed; bottom: 24px; left: 50%; transform: translate(-50%, 20px); padding: 12px 20px; border-radius: 10px; background: var(--navy); color: #fff; font-size: 12.5px; opacity: 0; pointer-events: none; transition: .25s; }
.toast.show { opacity: 1; transform: translate(-50%, 0); }

@media (max-width: 1100px) { .stats { grid-template-columns: repeat(2, 1fr); } .grid-2 { grid-template-columns: 1fr; } }
@media (max-width: 860px) {
  .app { grid-template-columns: 1fr; }
  .sidebar { position: fixed; z-index: 20; inset: 0 auto 0 0; width: 250px; transform: translateX(-100%); transition: transform .25s; }
  .sidebar.open { transform: none; box-shadow: 8px 0 30px rgba(0,0,0,.25); }
  .menu-btn { display: block; }
  .topbar, .content { padding-left: 18px; padding-right: 18px; }
  .user div { display: none; } .filters { grid-template-columns: 1fr; }
  .topbar { gap: 12px; }
  .scrim.show { display: block; }
}
@media (max-width: 520px) { .stats { grid-template-columns: 1fr; } .page-head > .btn { width: 100%; justify-content: center; } .content { padding-top: 20px; } h1 { font-size: 1.5rem; } }
@media (prefers-reduced-motion: reduce) { * { transition: none !important; } }

/* ---------- My Applications / Application History ---------- */
.summary { display: grid; grid-template-columns: repeat(4, 1fr); margin-bottom: 20px; padding: 8px 0; }
.summary div { padding: 14px 24px; border-left: 1px solid var(--line); }
.summary div:first-child { border-left: 0; }
.summary strong { display: block; font-size: 1.5rem; font-weight: 600; }
.summary small { font-size: 11px; color: var(--muted); }
.table { padding: 6px 0; overflow: hidden; }
.trow { display: grid; grid-template-columns: 2.2fr 1.6fr 1.2fr 1fr 120px; align-items: center; gap: 12px; padding: 18px 24px; border-top: 1px solid var(--line); font-size: 11.5px; }
.trow.thead { border-top: 0; padding-top: 16px; padding-bottom: 12px; font-size: 10px; font-weight: 600; letter-spacing: .06em; color: var(--muted); }
.tjob b { display: block; font-size: 12.5px; font-weight: 600; }
.tjob small { display: block; margin-top: 5px; font-size: 10.5px; color: var(--muted); }
.tcell { color: #4b5870; }
.tact { text-align: right; }
.pill--pending { background: var(--tint-amber); color: #b9751a; }
.pill--approved { background: var(--tint-green); color: #2c8a56; }
.pill--rejected { background: #fbe0dc; color: var(--danger); }
.table .empty { padding: 40px 24px; }
@media (max-width: 860px) {
  .summary { grid-template-columns: repeat(2, 1fr); }
  .summary div:nth-child(3) { border-left: 0; }
  .trow.thead { display: none; }
  .trow { grid-template-columns: 1fr auto; gap: 10px 12px; }
  .tjob { grid-column: 1 / -1; }
  .tcell[data-l]::before { content: attr(data-l) ": "; color: var(--muted); }
  .tact { grid-column: 2; grid-row: 4; }
}
.dlg-dept { display: block; margin: 2px 0 10px; color: var(--teal); font-weight: 600; font-size: 12px; }
dialog { max-height: 90vh; overflow-y: auto; }
.btn:disabled { opacity: .55; cursor: not-allowed; }
.pill { white-space: nowrap; }

/* ---------- Notifications ---------- */
.notes { padding: 6px 0; }
.note { display: flex; gap: 14px; padding: 18px 24px; font-size: 12px; color: #4b5870; border-left: 3px solid transparent; }
.note + .note { border-top: 1px solid var(--line); }
.note.unread { background: #f1faf8; border-left-color: var(--teal); }
.note .dot { display: grid; place-items: center; flex: none; width: 32px; height: 32px; border-radius: 50%; background: var(--tint-teal); color: var(--teal-dark); font-size: 15px; }
.note b { color: var(--ink); font-size: 12.5px; margin-right: 6px; }
.note p { margin: 6px 0; line-height: 1.5; }
.note small { color: var(--muted); font-size: 10.5px; }
.notes .empty { padding: 40px 24px; }

/* ---------- Profile ---------- */
.profile { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: 20px; align-items: start; }
.profile__side { padding: 32px 20px; text-align: center; }
.profile__side h3 { margin: 14px 0 0; font-size: 16px; font-weight: 600; }
.profile__side .sub { margin: 4px 0 14px; }
.avatar--lg { width: 90px; height: 90px; margin: 0 auto; font-size: 28px; }
.profile__main { padding: 24px; }
.head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.head h3 { margin: 0; font-size: 15px; font-weight: 600; }
.details { display: grid; grid-template-columns: 1fr 1fr; gap: 20px 24px; margin: 22px 0; font-size: 13px; overflow-wrap: anywhere; }
.details small { display: block; margin-bottom: 6px; font-size: 10px; letter-spacing: .06em; color: var(--muted); }
.sec-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding-top: 18px; border-top: 1px solid var(--line); font-size: 12.5px; }
.sec-row small { display: block; margin-top: 4px; font-size: 11px; color: var(--muted); }
@media (max-width: 860px) { .profile { grid-template-columns: 1fr; } }
@media (max-width: 520px) { .details { grid-template-columns: 1fr; } .note { padding: 16px; } }

/* ---------- Extra small screens ---------- */
@media (max-width: 520px) {
  .summary div { padding: 12px 16px; }
  .trow { padding: 16px; }
  .panel { padding: 16px; }
  .job__foot { gap: 10px; }
}

  </style>
</head>
<body data-page="dashboard" data-toast="<?= e($toast) ?>">
  <div class="app">
    <?php sidebar('dashboard', $unread); ?>
    <div class="main">
      <?php topbar($u, $unread); ?>
      <main class="content">
        <div class="page-head">
          <div><p class="eyebrow">STUDENT DASHBOARD</p><h1><?= $greet ?>, <?= e($u['first']) ?>.</h1><p class="sub">Here's what's happening with your opportunities and applications.</p></div>
          <a class="btn" href="browse-jobs.php">Browse opportunities <?= ic('arrow') ?></a>
        </div>
        <section class="stats" aria-label="Summary">
          <?php foreach ($stats as $s): ?>
          <div class="card stat"><span class="stat__icon <?= $s[1] ?>"><?= ic($s[0]) ?></span><div><small><?= $s[2] ?></small><strong><?= $s[3] ?></strong><?= $s[4] ? '<span>' . $s[4] . '</span>' : '' ?></div></div>
          <?php endforeach; ?>
        </section>
        <div class="grid-2">
          <section class="card panel">
            <div class="panel__head"><div><h2>Recent opportunities</h2><p class="sub">Newly posted by verified PTJs</p></div><a class="link" href="browse-jobs.php">View all</a></div>
            <div>
              <?php foreach ($jobs as $j): ?>
              <a class="opp" href="browse-jobs.php#job-<?= $j['id'] ?>">
                <span class="opp__icon"><?= ic('briefcase') ?></span>
                <div class="opp__body"><b><?= e($j['title']) ?></b><span class="dept"><?= e($j['dept']) ?></span>
                  <div class="meta"><span><?= ic('pin') ?><?= e($j['place']) ?></span><span><?= e($j['pay']) ?></span></div></div>
                <span class="pill">Open</span><span class="chev"><?= ic('chev') ?></span>
              </a>
              <?php endforeach; ?>
            </div>
          </section>
          <section class="card panel">
            <div class="panel__head"><div><h2>Recent updates</h2><p class="sub">Your latest activity</p></div></div>
            <div>
              <?php foreach ($notes as $n): ?>
              <div class="update"><span class="dot"><?= ic(stripos($n['title'], 'approved') !== false ? 'check' : 'bell') ?></span>
                <div><b><?= e($n['title']) ?></b><p><?= e($n['message']) ?></p><small><?= note_time($n['created_at']) ?></small></div></div>
              <?php endforeach; ?>
            </div>
            <a class="btn btn--ghost" href="student_notifications.php">View all notifications</a>
          </section>
        </div>
      </main>
    </div>
  </div>
  <script>
  // ----- shared by every page: toast, mobile menu, pop-up dialog -----
  function toast(msg) {
    var t = document.querySelector('.toast');
    if (!t) { t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = msg; t.classList.add('show');
    clearTimeout(toast.id); toast.id = setTimeout(function () { t.classList.remove('show'); }, 2600);
  }
  var sidebar = document.getElementById('sidebar'), menuBtn = document.getElementById('menuBtn');
  var scrim = document.createElement('div'); scrim.className = 'scrim'; document.body.appendChild(scrim);
  function setOpen(open) {
    sidebar.classList.toggle('open', open); scrim.classList.toggle('show', open);
    menuBtn.setAttribute('aria-expanded', String(open));
  }
  menuBtn.addEventListener('click', function () { setOpen(!sidebar.classList.contains('open')); });
  scrim.addEventListener('click', function () { setOpen(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
  window.addEventListener('resize', function () { if (innerWidth > 860) setOpen(false); });

  var dlg = document.getElementById('detail');          // <dialog> used for "View details"
  function openTpl(id) {
    var t = document.getElementById(id); if (!t || !dlg) return;
    dlg.innerHTML = t.innerHTML; dlg.showModal();
    dlg.querySelectorAll('[data-close]').forEach(function (b) { b.onclick = function () { dlg.close(); }; });
  }
  if (dlg) dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-open]'); if (b) openTpl(b.dataset.open); });
  if (document.body.dataset.toast) toast(document.body.dataset.toast);
  </script>
</body>
</html>
