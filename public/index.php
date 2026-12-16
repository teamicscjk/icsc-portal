<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
$user = current_user();
$googleClientId = $ENV['GOOGLE_CLIENT_ID'] ?? '';
$allowDevLogin = ($ENV['ALLOW_DEV_LOGIN'] ?? '0') === '1';
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>ICSC / Three Lanterns — Project ROI & WIP Portal</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { darkMode: 'class' };
    (function () {
      const saved = localStorage.getItem('kds_theme');
      const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
      const isDark = saved ? saved === 'dark' : prefersDark;
      document.documentElement.classList.toggle('dark', isDark);
    })();
  </script>
  <?php if ($googleClientId !== ''): ?>
  <script src="https://accounts.google.com/gsi/client" async defer></script>
  <?php endif; ?>
</head>
<body class="bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100 min-h-screen font-sans antialiased transition-colors duration-150">

<?php if (!$user): ?>
  <!-- GOOGLE WORKSPACE SSO LOGIN VIEW -->
  <div class="min-h-screen flex items-center justify-center p-6 relative">
    <button onclick="toggleTheme()" type="button" title="Toggle dark/light mode" class="theme-toggle-btn absolute top-5 right-5 p-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 shadow-sm"></button>

    <div class="max-w-md w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-8 shadow-xl dark:shadow-2xl">
      <div class="flex items-center gap-3 mb-6">
        <div class="w-10 h-10 rounded-xl bg-indigo-600 flex items-center justify-center font-bold text-white">KDS</div>
        <div>
          <h1 class="text-lg font-semibold text-slate-900 dark:text-white">Project ROI & WIP Portal</h1>
          <p class="text-xs text-slate-500 dark:text-slate-400">ICSC &bull; Three Lanterns &bull; Kosakowski Design Services</p>
        </div>
      </div>

      <p class="text-sm text-slate-600 dark:text-slate-300 mb-6 leading-relaxed">
        Sign in with your authorized <strong>Google Workspace</strong> account to submit project requests, view ROI scores, and track active Work-in-Progress guardrails.
      </p>

      <div id="login-error" class="hidden mb-4 p-3 rounded-lg bg-rose-50 dark:bg-rose-950/80 border border-rose-300 dark:border-rose-800 text-rose-700 dark:text-rose-200 text-xs"></div>

      <?php if ($googleClientId !== '' && !str_starts_with($googleClientId, 'your-')): ?>
        <div class="flex justify-center py-2">
          <div id="g_id_onload"
               data-client_id="<?= htmlspecialchars($googleClientId) ?>"
               data-context="signin"
               data-ux_mode="popup"
               data-callback="handleGoogleCredential"
               data-auto_prompt="false">
          </div>
          <div class="g_id_signin"
               data-type="standard"
               data-shape="rectangular"
               data-theme="outline"
               data-text="signin_with"
               data-size="large"
               data-logo_alignment="left">
          </div>
        </div>
      <?php else: ?>
        <div class="p-3 rounded-lg bg-amber-50 dark:bg-amber-950/60 border border-amber-300 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs mb-4">
          Set <code>GOOGLE_CLIENT_ID</code> in <code>.env</code> to enable Google Workspace SSO.
        </div>
      <?php endif; ?>

      <div class="mt-3 flex justify-center">
        <button id="passkey-login-btn" type="button" onclick="loginWithPasskey()" class="hidden w-full max-w-[260px] inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-slate-900 hover:bg-slate-800 dark:bg-slate-800 dark:hover:bg-slate-700 text-white text-xs font-semibold border border-slate-700 transition-colors">
          <svg class="w-4 h-4 text-indigo-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
          <span>Sign in with Passkey</span>
        </button>
      </div>

      <label class="mt-4 flex items-center justify-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
        <input type="checkbox" id="stay-signed-in" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
        <span>Stay signed in for 30 days <span class="text-slate-400">(default: 8 hours)</span></span>
      </label>

      <?php if ($allowDevLogin): ?>
        <div class="mt-6 pt-5 border-t border-slate-200 dark:border-slate-800">
          <p class="text-[11px] uppercase tracking-wider text-slate-500 mb-2">Local Dev Quick Sign-In (ALLOW_DEV_LOGIN=1)</p>
          <div class="grid grid-cols-2 gap-2">
            <button onclick="devLogin('jonathan@kos-designs.com')" class="px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium">Jonathan (Admin)</button>
            <button onclick="devLogin('curtis.davis@team-icsc.com')" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 text-xs font-medium">Curtis (Client)</button>
            <button onclick="devLogin('kyle.mcnulty@team-icsc.com')" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 text-xs font-medium">Kyle (Client)</button>
            <button onclick="devLogin('billing@team-icsc.com')" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 text-xs font-medium">Billing</button>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <script>
    function renderThemeIcons() {
      const isDark = document.documentElement.classList.contains('dark');
      const svg = isDark
        ? '<svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/></svg>'
        : '<svg class="w-4 h-4 text-slate-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
      document.querySelectorAll('.theme-toggle-btn').forEach(btn => { btn.innerHTML = svg; });
    }
    function toggleTheme() {
      const isDark = document.documentElement.classList.toggle('dark');
      localStorage.setItem('kds_theme', isDark ? 'dark' : 'light');
      renderThemeIcons();
    }
    renderThemeIcons();

    async function handleGoogleCredential(response) {
      const staySignedIn = Boolean(document.getElementById('stay-signed-in')?.checked);
      const res = await fetch('/auth_google.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ credential: response.credential, stay_signed_in: staySignedIn })
      });
      const data = await res.json();
      if (data.ok) {
        window.location.reload();
      } else {
        const el = document.getElementById('login-error');
        el.textContent = data.error || 'Authentication failed';
        el.classList.remove('hidden');
      }
    }
    async function devLogin(email) {
      const staySignedIn = Boolean(document.getElementById('stay-signed-in')?.checked);
      const res = await fetch('/auth_google.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'dev_login', email, stay_signed_in: staySignedIn })
      });
      const data = await res.json();
      if (data.ok) {
        window.location.reload();
      } else {
        const el = document.getElementById('login-error');
        el.textContent = data.error || 'Dev login failed';
        el.classList.remove('hidden');
      }
    }

    function b64uToBuf(b64u) {
      const pad = b64u.length % 4 ? '='.repeat(4 - (b64u.length % 4)) : '';
      const bin = atob((b64u + pad).replace(/-/g, '+').replace(/_/g, '/'));
      return Uint8Array.from(bin, c => c.charCodeAt(0)).buffer;
    }
    function bufToB64u(buf) {
      const bytes = new Uint8Array(buf);
      let bin = '';
      for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
      return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    if (window.PublicKeyCredential && window.isSecureContext) {
      document.getElementById('passkey-login-btn')?.classList.remove('hidden');
    }

    async function loginWithPasskey() {
      const errEl = document.getElementById('login-error');
      const btn = document.getElementById('passkey-login-btn');
      if (errEl) errEl.classList.add('hidden');
      if (btn) { btn.disabled = true; }
      try {
        const optRes = await fetch('/passkey.php?action=login_options', { method: 'POST' });
        const optData = await optRes.json();
        if (!optRes.ok || !optData.ok) throw new Error(optData.error || 'Failed to start passkey login');
        const opts = optData.options;
        opts.challenge = b64uToBuf(opts.challenge);

        const cred = await navigator.credentials.get({ publicKey: opts });
        if (!cred) throw new Error('Passkey sign-in cancelled');

        const staySignedIn = Boolean(document.getElementById('stay-signed-in')?.checked);
        const verRes = await fetch('/passkey.php?action=login_verify', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            id: cred.id,
            clientDataJSON: bufToB64u(cred.response.clientDataJSON),
            authenticatorData: bufToB64u(cred.response.authenticatorData),
            signature: bufToB64u(cred.response.signature),
            stay_signed_in: staySignedIn
          })
        });
        const verData = await verRes.json();
        if (!verRes.ok || !verData.ok) throw new Error(verData.error || 'Passkey verification failed');
        window.location.reload();
      } catch (err) {
        if (errEl) {
          errEl.textContent = err.name === 'NotAllowedError'
            ? 'Passkey prompt cancelled or no matching passkey found for this site.'
            : (err.message || 'Passkey login failed');
          errEl.classList.remove('hidden');
        }
      } finally {
        if (btn) btn.disabled = false;
      }
    }
  </script>

<?php else: ?>
  <!-- AUTHENTICATED PORTAL -->
  <header id="portal-header" class="border-b border-slate-200 dark:border-slate-800 bg-white/90 dark:bg-slate-900/80 backdrop-blur sticky top-0 z-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-4">
      <a href="/" class="flex items-center gap-3 hover:opacity-90 transition-opacity" title="Return to main portal">
        <div class="w-9 h-9 rounded-lg bg-indigo-600 flex items-center justify-center font-bold text-sm text-white">KDS</div>
        <div>
          <h1 class="text-base font-semibold text-slate-900 dark:text-white">ICSC / Three Lanterns — Project ROI & WIP Tracker</h1>
          <p class="text-xs text-slate-500 dark:text-slate-400">1–3 Weighted Value Filter (15+ pts = Active Queue) &bull; FreshBooks Synced</p>
        </div>
      </a>

      <div class="flex items-center gap-2.5">
        <button onclick="toggleTheme()" type="button" title="Toggle dark/light mode" class="theme-toggle-btn p-2 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-200 dark:hover:bg-slate-700"></button>
        <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-200">
          <?= htmlspecialchars($user['name']) ?>
          <span class="ml-1 text-indigo-600 dark:text-indigo-400 uppercase text-[10px] font-bold">(<?= htmlspecialchars($user['role']) ?>)</span>
        </span>
        <button onclick="openPasskeysModal()" type="button" title="Manage Passkeys" class="px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">🔑 Passkeys</button>
        <button onclick="logout()" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700">Sign Out</button>
      </div>
    </div>
  </header>

  <main class="max-w-7xl mx-auto px-4 sm:px-6 py-6 space-y-6">
    <!-- OVERDUE / WIP ALERT BANNER -->
    <div id="guardrail-banner" class="hidden p-4 rounded-xl border text-sm font-medium"></div>

    <!-- TOP KPI CARDS -->
    <section class="grid grid-cols-1 <?= $user['role'] === 'operations' ? 'sm:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-5' ?> gap-4">
      <?php if ($user['role'] !== 'operations'): ?>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm dark:shadow-none">
        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider">Unbilled WIP</p>
        <p id="kpi-wip" class="text-2xl font-bold text-slate-900 dark:text-white mt-1">$0.00</p>
        <p id="kpi-wip-sub" class="text-xs text-slate-500 dark:text-slate-400 mt-1">Loading...</p>
      </div>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm dark:shadow-none">
        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider">WIP Guardrail Cap</p>
        <p id="kpi-cap" class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1">$2,000.00</p>
        <p id="kpi-headroom" class="text-xs text-slate-500 dark:text-slate-400 mt-1">Headroom: $0.00</p>
      </div>
      <button type="button" onclick="jumpToSection('cashflow')" class="text-left bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-emerald-400 dark:hover:border-emerald-700 rounded-xl p-4 shadow-sm dark:shadow-none transition-colors">
        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider">Projected Cash Flow</p>
        <p id="kpi-cashflow" class="text-2xl font-bold text-teal-600 dark:text-teal-400 mt-1">$0.00</p>
        <p id="kpi-cashflow-sub" class="text-xs text-slate-500 dark:text-slate-400 mt-1">In-process + open inv</p>
      </button>
      <?php endif; ?>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm dark:shadow-none">
        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider">Active Queue</p>
        <p id="kpi-active" class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">0</p>
        <p id="kpi-active-sub" class="text-xs text-slate-500 dark:text-slate-400 mt-1">Score &ge; 15 / 21 pts or Break / Fix</p>
      </div>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm dark:shadow-none">
        <p class="text-xs text-slate-500 dark:text-slate-400 uppercase tracking-wider">Backlog / Deposit Gate</p>
        <p id="kpi-backlog" class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1">0</p>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Score &lt; 15 pts (50% deposit unlocks)</p>
      </div>
    </section>

    <!-- NAVIGATION TABS & SEARCH -->
    <div id="portal-nav-sentinel" class="h-0 -mb-6"></div>
    <div id="portal-nav-bar" class="sticky top-16 z-10 bg-slate-50/95 dark:bg-slate-950/95 backdrop-blur flex flex-wrap items-center gap-2 border-b border-slate-200 dark:border-slate-800 py-3 -mx-4 px-4 sm:-mx-6 sm:px-6 transition-shadow">
      <button onclick="switchTab('all')" id="tab-btn-all" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 text-white">🌐 All</button>
      <button onclick="switchTab('queue')" id="tab-btn-queue" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">📋 Project Queue</button>
      <button onclick="switchTab('tasks')" id="tab-btn-tasks" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">🔧 Break / Fix &amp; Tasks <span id="tasks-tab-badge" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-rose-100 dark:bg-rose-950 text-rose-700 dark:text-rose-300">0</span></button>
      <?php if ($user['role'] !== 'operations'): ?>
      <button onclick="switchTab('invoices')" id="tab-btn-invoices" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">🧾 Invoices <span id="invoices-tab-badge" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">0</span></button>
      <button onclick="switchTab('unbilled')" id="tab-btn-unbilled" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">⏱️ Unbilled Work <span id="unbilled-tab-badge" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">0</span></button>
      <button onclick="switchTab('cashflow')" id="tab-btn-cashflow" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">💵 Cash Flow</button>
      <?php endif; ?>
      <button onclick="switchTab('client-actions')" id="tab-btn-client-actions" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">⏳ Waiting on Client <span id="client-actions-tab-badge" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">0</span></button>
      <?php if (in_array($user['role'], ['admin', 'operations', 'client'], true)): ?>
      <button onclick="switchTab('intake')" id="tab-btn-intake" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">➕ Submit Request</button>
      <?php endif; ?>
      <?php if ($user['role'] === 'admin'): ?>
      <button type="button" onclick="openQuickLogModal()" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition">⚡ Quick Log</button>
      <button onclick="switchTab('admin')" id="tab-btn-admin" class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800">⚙️ Admin &amp; Access Control <span id="admin-audit-badge" class="hidden ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-rose-100 dark:bg-rose-950 text-rose-700 dark:text-rose-300 font-bold">0</span></button>
      <?php endif; ?>
      <div class="relative w-full sm:w-72 sm:ml-auto">
        <input type="text" id="portal-search" oninput="onPortalSearch()" placeholder="🔍 Search projects, notes, invoices..." class="w-full rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 pl-3 pr-8 py-1.5 text-xs text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500" />
        <button type="button" id="portal-search-clear" onclick="clearPortalSearch()" class="hidden absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-sm font-bold">&times;</button>
      </div>
    </div>

    <!-- TAB 1: PROJECT QUEUE -->
    <section id="tab-queue" data-anchor="queue" class="space-y-4 scroll-mt-40">
      <div class="flex items-center justify-between px-1">
        <div class="flex items-center gap-2">
          <span id="queue-filter-summary" class="text-xs text-slate-500 dark:text-slate-400">Showing open projects</span>
          <a href="#queue" onclick="jumpToSection('queue', event)" class="text-[11px] font-mono text-slate-400 hover:text-indigo-500" title="Anchor link to Project Queue">#queue</a>
        </div>
        <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
          <input type="checkbox" id="toggle-show-archived" onchange="loadDashboard()" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
          <span>Show Closed / Archived (<span id="archived-count">0</span>)</span>
        </label>
      </div>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-x-auto shadow-sm dark:shadow-none">
        <table class="w-full text-left border-collapse text-sm">
          <thead>
            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-950/50">
              <th class="py-3 px-4">Project</th>
              <th class="py-3 px-3">Entity</th>
              <th class="py-3 px-3">Status</th>
              <th class="py-3 px-3">ROI Score (1–3)</th>
              <th class="py-3 px-3">Hours (Logged / Est)</th>
              <?php if ($user['role'] !== 'operations'): ?>
              <th class="py-3 px-3">Unbilled WIP</th>
              <?php endif; ?>
              <th class="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody id="projects-tbody" class="divide-y divide-slate-200 dark:divide-slate-800/80"></tbody>
        </table>
      </div>

      <!-- 1-3 SCORING LEGEND -->
      <div class="bg-white/80 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-800 rounded-xl p-4 text-xs text-slate-600 dark:text-slate-400 grid grid-cols-1 md:grid-cols-5 gap-3">
        <div><strong class="text-slate-900 dark:text-slate-200">Revenue & Retention (2x):</strong> 1=None, 2=Indirect, 3=New MRR / Stops Churn</div>
        <div><strong class="text-slate-900 dark:text-slate-200">Speed to ROI (2x):</strong> 1=3+ mos, 2=30–90d, 3=&le;30 days</div>
        <div><strong class="text-slate-900 dark:text-slate-200">Cost Savings (1x):</strong> 1=Minor, 2=Saves admin hrs, 3=Cuts license/fee</div>
        <div><strong class="text-slate-900 dark:text-slate-200">Customer CX (1x):</strong> 1=Internal, 2=Polish, 3=Cuts support tickets</div>
        <div><strong class="text-slate-900 dark:text-slate-200">Uptime/Risk (1x):</strong> 1=Low risk, 2=Minor bug, 3=Prevents outage/block</div>
      </div>
    </section>

    <!-- TAB 2: BREAK / FIX & TASKS -->
    <section id="tab-tasks" data-anchor="tasks" class="hidden space-y-4 scroll-mt-40">
      <div class="flex items-center justify-between px-1">
        <div class="flex items-center gap-2">
          <span id="tasks-filter-summary" class="text-xs text-slate-500 dark:text-slate-400">Showing open Break / Fix tasks</span>
          <a href="#tasks" onclick="jumpToSection('tasks', event)" class="text-[11px] font-mono text-slate-400 hover:text-indigo-500" title="Anchor link to Break / Fix & Tasks">#tasks</a>
        </div>
        <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
          <input type="checkbox" id="toggle-show-archived-tasks" onchange="renderDashboard()" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
          <span>Show Closed / Archived (<span id="tasks-archived-count">0</span>)</span>
        </label>
      </div>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-x-auto shadow-sm dark:shadow-none">
        <table class="w-full text-left border-collapse text-sm">
          <thead>
            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-950/50">
              <th class="py-3 px-4">Task</th>
              <th class="py-3 px-3">Entity</th>
              <th class="py-3 px-3">Status</th>
              <th class="py-3 px-3">Hours (Logged / Est)</th>
              <?php if ($user['role'] !== 'operations'): ?>
              <th class="py-3 px-3">Unbilled WIP</th>
              <?php endif; ?>
              <th class="py-3 px-4 text-right">Actions</th>
            </tr>
          </thead>
          <tbody id="tasks-tbody" class="divide-y divide-slate-200 dark:divide-slate-800/80"></tbody>
        </table>
      </div>
    </section>

    <!-- TAB 2: SUBMIT NEW REQUEST -->
    <!-- TAB: INVOICES -->
    <section id="tab-invoices" data-anchor="invoices" class="hidden space-y-4 scroll-mt-40">
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-x-auto shadow-sm dark:shadow-none">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">FreshBooks Invoices — Information and Communication Services <a href="#invoices" onclick="jumpToSection('invoices', event)" class="text-[11px] font-mono font-normal text-slate-400 hover:text-indigo-500 ml-1" title="Anchor link to Invoices">#invoices</a></h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Auto-syncs every 15 min &bull; <span id="last-sync-label" class="font-medium text-slate-700 dark:text-slate-300">Last synced: —</span></p>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
              <input type="checkbox" id="toggle-show-written-off" onchange="renderDashboard()" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
              <span>Show Written Off (<span id="written-off-count">0</span>)</span>
            </label>
            <div id="invoices-summary" class="text-xs font-semibold text-slate-700 dark:text-slate-300"></div>
            <button id="sync-now-btn" onclick="triggerFreshBooksSync()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold transition-colors">
              <svg id="sync-now-icon" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
              <span id="sync-now-text">Sync Now</span>
            </button>
          </div>
        </div>
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-500">
              <th class="py-3 px-4">Invoice #</th>
              <th class="py-3 px-3">Status</th>
              <th class="py-3 px-3">Issued</th>
              <th class="py-3 px-3">Due Date</th>
              <th class="py-3 px-3">Total</th>
              <th class="py-3 px-3">Outstanding</th>
              <th class="py-3 px-4 text-right">Action</th>
            </tr>
          </thead>
          <tbody id="invoices-tbody" class="divide-y divide-slate-200 dark:divide-slate-800/70 text-sm">
            <tr><td colspan="7" class="py-6 text-center text-xs text-slate-400">Loading invoices...</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- TAB: UNBILLED WORK & NOTES -->
    <section id="tab-unbilled" data-anchor="unbilled" class="hidden space-y-4 scroll-mt-40">
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl overflow-x-auto shadow-sm dark:shadow-none">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Unbilled Work &amp; Time Notes <a href="#unbilled" onclick="jumpToSection('unbilled', event)" class="text-[11px] font-mono font-normal text-slate-400 hover:text-indigo-500 ml-1" title="Anchor link to Unbilled Work">#unbilled</a></h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Logged time entries not yet billed in FreshBooks</p>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <div id="unbilled-summary" class="text-xs font-semibold text-slate-700 dark:text-slate-300"></div>
            <?php if ($user['role'] === 'admin'): ?>
            <div id="unbilled-selection-bar" class="hidden flex items-center gap-2 bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-800 rounded-lg px-3 py-1.5">
              <span id="unbilled-selected-summary" class="text-xs font-semibold text-indigo-700 dark:text-indigo-300">0 selected</span>
              <button type="button" onclick="openGenerateInvoiceModal()" class="px-2.5 py-1 rounded-md bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition">Generate Invoice</button>
            </div>
            <?php endif; ?>
          </div>
        </div>
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-500 bg-slate-50 dark:bg-slate-950/50">
              <?php if ($user['role'] === 'admin'): ?>
              <th class="py-3 px-3 w-8"><input type="checkbox" id="unbilled-select-all" onchange="toggleUnbilledSelectAll(this.checked)" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600 focus:ring-indigo-500" title="Select all visible unbilled entries"></th>
              <?php endif; ?>
              <th class="py-3 px-4">Date</th>
              <th class="py-3 px-3">Project / Task</th>
              <th class="py-3 px-3">Entity</th>
              <th class="py-3 px-3">Work Note</th>
              <th class="py-3 px-3 text-right">Hours</th>
              <th class="py-3 px-4 text-right">Amount</th>
            </tr>
          </thead>
          <tbody id="unbilled-tbody" class="divide-y divide-slate-200 dark:divide-slate-800/70 text-sm">
            <tr><td colspan="<?= $user['role'] === 'admin' ? '7' : '6' ?>" class="py-6 text-center text-xs text-slate-400">Loading unbilled work...</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <?php if ($user['role'] !== 'operations'): ?>
    <!-- TAB: PROJECTED CASH FLOW -->
    <section id="tab-cashflow" data-anchor="cashflow" class="hidden space-y-4 scroll-mt-40">
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-sm dark:shadow-none space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-3">
          <div>
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Projected Cash Flow <a href="#cashflow" onclick="jumpToSection('cashflow', event)" class="text-[11px] font-mono font-normal text-slate-400 hover:text-indigo-500 ml-1" title="Anchor link to Cash Flow">#cashflow</a></h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Collectible invoices + unbilled WIP + remaining estimated hours on in-process &amp; pipeline projects/tasks</p>
          </div>
          <div id="cashflow-total-pill" class="text-right"></div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/40 p-3.5">
            <div class="flex items-center justify-between text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
              <span>Open Invoices</span>
              <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
            </div>
            <div id="cf-open-inv" class="text-xl font-bold text-slate-900 dark:text-white mt-1">$0.00</div>
            <div id="cf-open-inv-sub" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">0 unpaid invoices</div>
          </div>
          <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/40 p-3.5">
            <div class="flex items-center justify-between text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
              <span>Unbilled WIP</span>
              <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
            </div>
            <div id="cf-unbilled-wip" class="text-xl font-bold text-slate-900 dark:text-white mt-1">$0.00</div>
            <div id="cf-unbilled-wip-sub" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">0h logged, not invoiced</div>
          </div>
          <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/40 p-3.5">
            <div class="flex items-center justify-between text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
              <span>In-Process Remaining</span>
              <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
            </div>
            <div id="cf-active-rem" class="text-xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">$0.00</div>
            <div id="cf-active-rem-sub" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">0h remaining on active work</div>
          </div>
          <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/40 p-3.5">
            <div class="flex items-center justify-between text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
              <span>Pipeline (Intake / Backlog)</span>
              <span class="w-2.5 h-2.5 rounded-full bg-sky-500"></span>
            </div>
            <div id="cf-pipeline" class="text-xl font-bold text-sky-600 dark:text-sky-400 mt-1">$0.00</div>
            <div id="cf-pipeline-sub" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">0h estimated</div>
          </div>
        </div>

        <div class="space-y-1.5">
          <div class="h-3 w-full rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden flex" id="cf-bar"></div>
          <div id="cf-bar-legend" class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400"></div>
        </div>

        <div class="overflow-x-auto border border-slate-200 dark:border-slate-800 rounded-xl">
          <table class="w-full text-left border-collapse text-sm">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-500 bg-slate-50 dark:bg-slate-950/50">
                <th class="py-2.5 px-4">Project / Task</th>
                <th class="py-2.5 px-3">Stage</th>
                <th class="py-2.5 px-3 text-right">Hours (Logged / Est)</th>
                <th class="py-2.5 px-3 text-right">Unbilled WIP</th>
                <th class="py-2.5 px-3 text-right">Remaining Est.</th>
                <th class="py-2.5 px-4 text-right">Projected Total</th>
              </tr>
            </thead>
            <tbody id="cashflow-tbody" class="divide-y divide-slate-200 dark:divide-slate-800/70"></tbody>
            <tfoot id="cashflow-tfoot" class="border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/50 text-xs font-semibold"></tfoot>
          </table>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <!-- TAB: WAITING ON CLIENT -->
    <section id="tab-client-actions" data-anchor="client-actions" class="hidden space-y-4 scroll-mt-40">
      <?php if (in_array($user['role'], ['admin', 'operations'], true)): ?>
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 shadow-sm dark:shadow-none">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-white mb-1">Post Item Waiting on Client <a href="#client-actions" onclick="jumpToSection('client-actions', event)" class="text-[11px] font-mono font-normal text-slate-400 hover:text-indigo-500 ml-1" title="Anchor link to Waiting on Client">#client-actions</a></h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">Track blockers, approvals, or account funding needed from the client before work can proceed.</p>
        <form id="client-action-form" class="space-y-3">
          <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2">
              <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Action Needed *</label>
              <input type="text" id="ca-title" required placeholder="e.g., Add funds to eNom for GoDaddy domain migration" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white" />
            </div>
            <div>
              <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Entity</label>
              <select id="ca-entity" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
                <option value="ICSC">ICSC</option>
                <option value="Three Lanterns">Three Lanterns</option>
                <option value="Both">Both</option>
              </select>
            </div>
            <div>
              <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Waiting On (Optional)</label>
              <input type="text" id="ca-waiting-on" placeholder="e.g., Curtis / Billing" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white" />
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-start">
            <div class="md:col-span-2">
              <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Details / Instructions</label>
              <textarea id="ca-details" rows="2" placeholder="Explain what needs to be done (e.g., We need to migrate domains from GoDaddy to eNom, but funds need to be added to eNom first)." class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
            </div>
            <div>
              <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Linked Project / Task (Optional)</label>
              <select id="ca-project-id" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
                <option value="">None / General</option>
              </select>
              <button id="ca-submit-btn" type="submit" class="mt-2.5 w-full py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold">Post Client Action</button>
            </div>
          </div>
        </form>
      </div>
      <?php endif; ?>

      <div class="flex items-center justify-between px-1">
        <span id="client-actions-summary" class="text-xs text-slate-500 dark:text-slate-400">Showing open items waiting on client</span>
        <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
          <input type="checkbox" id="toggle-show-resolved-actions" onchange="renderDashboard()" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
          <span>Show Resolved (<span id="ca-resolved-count">0</span>)</span>
        </label>
      </div>

      <div id="client-actions-list" class="space-y-3"></div>
    </section>

    <section id="tab-intake" class="hidden max-w-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 shadow-sm dark:shadow-none">
      <h2 class="text-base font-semibold text-slate-900 dark:text-white mb-1">Submit New Project / Task Request</h2>
      <p class="text-xs text-slate-500 dark:text-slate-400 mb-5">Projects use the 1–3 ROI matrix (15+ enters Active Queue). Tasks and Break / Fix items hide ROI scoring and enter Break / Fix &amp; Tasks directly.</p>

      <form id="intake-form" class="space-y-4">
        <div>
          <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1.5">Request Type *</label>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50/50 dark:has-[:checked]:bg-indigo-950/30">
              <input type="radio" name="request_type" value="project" checked onchange="toggleIntakeType('project')" class="mt-0.5 text-indigo-600" />
              <div>
                <div class="text-xs font-semibold text-slate-900 dark:text-white">ROI Project</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Scored 1–3 (15+ pts = Active)</div>
              </div>
            </label>
            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 cursor-pointer has-[:checked]:border-sky-500 has-[:checked]:bg-sky-50/50 dark:has-[:checked]:bg-sky-950/30">
              <input type="radio" name="request_type" value="task" onchange="toggleIntakeType('task')" class="mt-0.5 text-sky-600" />
              <div>
                <div class="text-xs font-semibold text-slate-900 dark:text-white">Task</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Operational task — no ROI scoring</div>
              </div>
            </label>
            <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 cursor-pointer has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50/50 dark:has-[:checked]:bg-rose-950/30">
              <input type="radio" name="request_type" value="breakfix" onchange="toggleIntakeType('breakfix')" class="mt-0.5 text-rose-600" />
              <div>
                <div class="text-xs font-semibold text-slate-900 dark:text-white">Break / Fix</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Urgent bug/outage — no ROI scoring</div>
              </div>
            </label>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div class="sm:col-span-2">
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Request Title *</label>
            <input type="text" name="title" required placeholder="e.g., Automated Splynx Past-Due SMS Reminder" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white" />
          </div>
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Entity / Domain</label>
            <select name="entity" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white">
              <option value="ICSC">ICSC</option>
              <option value="Three Lanterns">Three Lanterns</option>
              <option value="Both">Both</option>
            </select>
          </div>
        </div>

        <div>
          <label id="intake-goal-label" class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Business Goal / Problem Solved *</label>
          <textarea id="intake-goal-input" name="problem_goal" rows="3" required placeholder="How does this make money, save money, prevent churn, or cut support tickets?" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white"></textarea>
        </div>

        <div>
          <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Scope &amp; Deliverables (Optional)</label>
          <textarea name="scope_details" rows="2" placeholder="- Deliverable 1&#10;- Deliverable 2" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white"></textarea>
        </div>

        <div id="breakfix-notice" class="hidden p-3.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/80 text-xs text-rose-800 dark:text-rose-200">
          <strong>Break / Fix Fast-Track:</strong> This request will bypass the 15-pt ROI scoring gate and enter the <strong>Active Queue</strong> immediately, prioritized ahead of standard feature backlog items.
        </div>

        <div id="roi-scoring-fields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">1. Revenue & Retention (2x weight)</label>
            <select name="score_revenue" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="3">3 — High: Direct MRR, overage capture, or stops churn</option>
              <option value="2">2 — Moderate: Supports retention / upsell</option>
              <option value="1">1 — Low: No direct billing impact</option>
            </select>
          </div>
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">2. Speed to ROI (2x weight)</label>
            <select name="score_speed" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="3">3 — Immediate: Pays off within 30 days</option>
              <option value="2">2 — Moderate: 30–90 days</option>
              <option value="1">1 — Long-term: 3+ months</option>
            </select>
          </div>
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">3. Hard Cost Savings (1x weight)</label>
            <select name="score_savings" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="2">2 — Moderate: Saves recurring admin hours</option>
              <option value="3">3 — High: Eliminates license/carrier fee</option>
              <option value="1">1 — Low: Negligible savings</option>
            </select>
          </div>
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">4. Customer Support / CX (1x weight)</label>
            <select name="score_cx" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="2">2 — Moderate: Improves portal/onboarding flow</option>
              <option value="3">3 — High: Eliminates recurring support tickets</option>
              <option value="1">1 — Low: Internal convenience only</option>
            </select>
          </div>
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">5. Uptime & Compliance (1x weight)</label>
            <select name="score_uptime" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="2">2 — Moderate: Prevents minor bugs/cleanup</option>
              <option value="3">3 — High: Prevents outage, security, or 10DLC block</option>
              <option value="1">1 — Low: Cosmetic / low risk</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
          <div>
            <label class="block text-xs text-slate-700 dark:text-slate-300 mb-1">Estimated Hours (Optional)</label>
            <input type="number" step="0.01" min="0" name="est_hours" placeholder="e.g., 0.25" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white" />
          </div>
          <?php if (in_array($user['role'], ['admin', 'operations'], true)): ?>
          <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 pb-2 cursor-pointer">
            <input type="checkbox" name="require_client_approval" value="1" class="rounded bg-slate-50 dark:bg-slate-950 border-slate-300 dark:border-slate-700 text-indigo-600" />
            <span>Require client approval first</span>
          </label>
          <?php endif; ?>
        </div>

        <div class="pt-2 flex justify-end">
          <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-sm font-medium text-white">Submit to Queue</button>
        </div>
      </form>
    </section>

    <!-- TAB 3: ADMIN & ACCESS CONTROL -->
    <?php if ($user['role'] === 'admin'): ?>
    <section id="tab-admin" class="hidden grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 space-y-4 shadow-sm dark:shadow-none">
        <h2 class="text-base font-semibold text-slate-900 dark:text-white">WIP Guardrails &amp; Billing</h2>
        <div>
          <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">Max Unbilled WIP Cap (USD)</label>
          <input type="number" step="100" id="admin-wip-cap" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white" />
        </div>
        <div>
          <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">Default Hourly Rate (USD)</label>
          <input type="number" step="5" min="0" id="admin-default-rate" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white" />
        </div>
        <div>
          <label class="block text-xs text-slate-500 dark:text-slate-400 mb-1">Billing Notification Email</label>
          <input type="email" id="admin-billing-email" class="w-full rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-sm text-slate-900 dark:text-white" />
        </div>
        <div>
          <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 pt-1">
            <input type="checkbox" id="admin-overdue-lock" class="rounded bg-slate-50 dark:bg-slate-950 border-slate-300 dark:border-slate-700" />
            Lock new feature work (FreshBooks Overdue Invoice)
          </label>
          <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 pl-6">Auto-enabled when FreshBooks has overdue invoices; unchecking overrides until re-enabled or overdue invoices clear.</p>
        </div>
        <div>
          <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 pt-1">
            <input type="checkbox" id="admin-email-notifications" class="rounded bg-slate-50 dark:bg-slate-950 border-slate-300 dark:border-slate-700" />
            Enable outbound email notifications
          </label>
          <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 pl-6">Sends SMTP alerts for Waiting on Client items, approvals, ROI scoring, and status updates.</p>
        </div>
        <div class="flex gap-2">
          <button id="save-settings-btn" onclick="saveSettings()" class="flex-1 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-xs font-semibold text-white transition-colors">Save Guardrail Settings</button>
          <button id="send-test-email-btn" type="button" onclick="sendTestEmail()" class="px-3 py-2 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 text-xs font-semibold text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition-colors whitespace-nowrap">Send Test Email</button>
        </div>
        <div id="admin-settings-status" class="hidden text-xs font-medium rounded-lg px-3 py-2"></div>
      </div>

      <div class="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 space-y-4 shadow-sm dark:shadow-none">
        <div>
          <h2 class="text-base font-semibold text-slate-900 dark:text-white">Google Workspace SSO Access Control</h2>
          <p class="text-xs text-slate-500 dark:text-slate-400">Only active email addresses listed below can sign in via Google SSO.</p>
        </div>

        <form id="user-form" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
          <input type="email" name="email" required placeholder="user@team-icsc.com" class="rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white" />
          <input type="text" name="name" required placeholder="Full Name" class="rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white" />
          <select name="role" class="rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white">
            <option value="client">Client (Submit &amp; View)</option>
            <option value="operations">Operations (Full Access, No Billing)</option>
            <option value="billing">Billing (Invoices &amp; Deposits)</option>
            <option value="admin">Admin (Full Control)</option>
          </select>
          <button type="submit" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 text-xs font-semibold text-white px-3 py-2">Grant / Update Access</button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs border-collapse">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase">
                <th class="py-2 px-2">Name</th>
                <th class="py-2 px-2">Email</th>
                <th class="py-2 px-2">Role</th>
                <th class="py-2 px-2">Status</th>
                <th class="py-2 px-2">Last Login</th>
                <th class="py-2 px-2 text-right">Toggle</th>
              </tr>
            </thead>
            <tbody id="users-tbody" class="divide-y divide-slate-200 dark:divide-slate-800"></tbody>
          </table>
        </div>
      </div>

      <div class="lg:col-span-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 space-y-4 shadow-sm dark:shadow-none">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">Client &amp; User Access Log <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">Admin Only</span></h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Tracks sign-ins and portal visits (throttled every 15 min per IP) with location and device.</p>
          </div>
          <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
            <input type="checkbox" id="toggle-access-nonadmin" onchange="renderAccessLogs()" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
            <span>Clients / Ops / Billing only</span>
          </label>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs border-collapse">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase">
                <th class="py-2 px-2">Time</th>
                <th class="py-2 px-2">User</th>
                <th class="py-2 px-2">Role</th>
                <th class="py-2 px-2">Event</th>
                <th class="py-2 px-2">From (Location &amp; IP)</th>
                <th class="py-2 px-2">Device / Browser</th>
              </tr>
            </thead>
            <tbody id="access-logs-tbody" class="divide-y divide-slate-200 dark:divide-slate-800"></tbody>
          </table>
        </div>
      </div>

      <div class="lg:col-span-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 space-y-4 shadow-sm dark:shadow-none">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">Invoice &amp; WIP Audit <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">Admin Only</span></h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Cross-checks FreshBooks invoice line items against portal time logs to catch duplicate entries or unbilled-vs-invoiced mismatches.</p>
          </div>
          <span id="audit-status-pill" class="px-2.5 py-1 rounded-full text-xs font-semibold border bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700">Checking...</span>
        </div>

        <div id="audit-flags-list" class="space-y-2"></div>

        <div class="overflow-x-auto pt-1">
          <table class="w-full text-left text-xs border-collapse">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase">
                <th class="py-2 px-2">Project / Task</th>
                <th class="py-2 px-2">Status</th>
                <th class="py-2 px-2 text-right">Logged</th>
                <th class="py-2 px-2 text-right">Portal Billed</th>
                <th class="py-2 px-2 text-right">Portal Unbilled</th>
                <th class="py-2 px-2 text-right">FB Invoiced</th>
                <th class="py-2 px-2 text-right">FB Drafts</th>
                <th class="py-2 px-2">Invoices</th>
                <th class="py-2 px-2 text-right">Audit</th>
              </tr>
            </thead>
            <tbody id="audit-reconciliation-tbody" class="divide-y divide-slate-200 dark:divide-slate-800"></tbody>
          </table>
        </div>

        <div class="pt-3 border-t border-slate-200 dark:border-slate-800 space-y-2">
          <div>
            <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">Portal-Generated Invoices Audit Trail</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Invoices created from Unbilled Work &amp; reconciled against synced FreshBooks invoices and time_logs.</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase">
                  <th class="py-2 px-2">Invoice #</th>
                  <th class="py-2 px-2">Date / Due</th>
                  <th class="py-2 px-2">Projects</th>
                  <th class="py-2 px-2 text-right">Hours / Amount</th>
                  <th class="py-2 px-2">Status</th>
                  <th class="py-2 px-2">Created By</th>
                  <th class="py-2 px-2 text-right">Audit</th>
                </tr>
              </thead>
              <tbody id="audit-generated-tbody" class="divide-y divide-slate-200 dark:divide-slate-800"></tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="lg:col-span-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-5 space-y-4 shadow-sm dark:shadow-none">
        <div>
          <h2 class="text-base font-semibold text-slate-900 dark:text-white">Email Templates &amp; Recipient Routing <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">Admin Only</span></h2>
          <p class="text-xs text-slate-500 dark:text-slate-400">Customize notification subjects, headings, and intro messages, and toggle which roles receive each alert.</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
          <div id="email-templates-list" class="space-y-2"></div>

          <form id="email-template-form" onsubmit="saveEmailTemplate(event)" class="lg:col-span-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/40 p-4 space-y-4">
            <input type="hidden" id="tpl-key" />
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-3">
              <div>
                <h3 id="tpl-title" class="text-sm font-semibold text-slate-900 dark:text-white">Select a template</h3>
                <p id="tpl-desc" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5"></p>
              </div>
              <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer select-none">
                <input type="checkbox" id="tpl-enabled" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
                <span>Enabled</span>
              </label>
            </div>

            <div>
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-2">Who Should Receive This Email</div>
              <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                  <input type="checkbox" id="tpl-notify-requester" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
                  <span>Requester</span>
                </label>
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                  <input type="checkbox" id="tpl-notify-clients" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
                  <span>Clients</span>
                </label>
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                  <input type="checkbox" id="tpl-notify-admins" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
                  <span>Admins</span>
                </label>
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                  <input type="checkbox" id="tpl-notify-operations" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
                  <span>Operations</span>
                </label>
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-2 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                  <input type="checkbox" id="tpl-notify-billing" class="rounded border-slate-300 dark:border-slate-700 text-indigo-600" />
                  <span>Billing</span>
                </label>
              </div>
              <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5">The user who performs the action is automatically excluded from receiving their own alert.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="tpl-subject" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Subject Template</label>
                <input type="text" id="tpl-subject" required onfocus="trackTplFocus('tpl-subject')" class="w-full rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 px-3 py-1.5 text-xs text-slate-900 dark:text-white" />
              </div>
              <div>
                <label for="tpl-heading" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Heading</label>
                <input type="text" id="tpl-heading" required onfocus="trackTplFocus('tpl-heading')" class="w-full rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 px-3 py-1.5 text-xs text-slate-900 dark:text-white" />
              </div>
            </div>

            <div>
              <label for="tpl-body" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Intro Message Body</label>
              <textarea id="tpl-body" rows="3" onfocus="trackTplFocus('tpl-body')" class="w-full rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
            </div>

            <div>
              <div class="text-[11px] text-slate-500 dark:text-slate-400 mb-1">Available variables (click to insert into last focused field):</div>
              <div id="tpl-vars" class="flex flex-wrap gap-1.5"></div>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-1">
              <button id="tpl-save-btn" type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold">Save Template</button>
              <button id="tpl-test-btn" type="button" onclick="sendTemplateTestEmail()" class="px-3.5 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-50 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-semibold">Send Test</button>
              <button type="button" onclick="resetEmailTemplate()" class="px-3 py-1.5 rounded-lg text-xs text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white ml-auto">Reset Default</button>
            </div>
            <div id="tpl-status" class="hidden text-xs font-medium rounded-lg px-3 py-2"></div>
          </form>
        </div>
      </div>
    </section>
    <?php endif; ?>
  </main>

  <!-- ADMIN SCORING MODAL -->
  <div id="score-modal" class="hidden fixed inset-0 bg-black/70 flex items-center justify-center p-4 z-50">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl max-w-md w-full p-6 space-y-4 shadow-xl">
      <h3 id="score-modal-title" class="text-base font-semibold text-slate-900 dark:text-white">Score Project</h3>
      <input type="hidden" id="score-id" />
      <div class="grid grid-cols-2 gap-3 text-xs">
        <div>
          <label class="block text-slate-500 dark:text-slate-400 mb-1">Revenue & Retention (2x)</label>
          <select id="sc-rev" class="w-full rounded bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 p-2 text-slate-900 dark:text-white"><option value="1">1</option><option value="2">2</option><option value="3">3</option></select>
        </div>
        <div>
          <label class="block text-slate-500 dark:text-slate-400 mb-1">Speed to ROI (2x)</label>
          <select id="sc-spd" class="w-full rounded bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 p-2 text-slate-900 dark:text-white"><option value="1">1</option><option value="2">2</option><option value="3">3</option></select>
        </div>
        <div>
          <label class="block text-slate-500 dark:text-slate-400 mb-1">Hard Cost Savings (1x)</label>
          <select id="sc-sav" class="w-full rounded bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 p-2 text-slate-900 dark:text-white"><option value="1">1</option><option value="2">2</option><option value="3">3</option></select>
        </div>
        <div>
          <label class="block text-slate-500 dark:text-slate-400 mb-1">Customer CX (1x)</label>
          <select id="sc-cx" class="w-full rounded bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 p-2 text-slate-900 dark:text-white"><option value="1">1</option><option value="2">2</option><option value="3">3</option></select>
        </div>
        <div>
          <label class="block text-slate-500 dark:text-slate-400 mb-1">Uptime & Compliance (1x)</label>
          <select id="sc-upt" class="w-full rounded bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 p-2 text-slate-900 dark:text-white"><option value="1">1</option><option value="2">2</option><option value="3">3</option></select>
        </div>
        <div>
          <label class="block text-slate-500 dark:text-slate-400 mb-1">Est. Hours</label>
          <input type="number" step="0.01" min="0" id="sc-hours" class="w-full rounded bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 p-2 text-slate-900 dark:text-white" />
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button onclick="closeScoreModal()" class="px-3 py-1.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs">Cancel</button>
        <button onclick="submitScore()" class="px-4 py-1.5 rounded bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold text-white">Save Score & Route</button>
      </div>
    </div>
  </div>

  <script>
    const ROLE = <?= json_encode($user['role']) ?>;
    let STATE = null;

    function toggleIntakeType(type) {
      const isTaskOrBreakfix = type === 'breakfix' || type === 'task';
      const isBreakfix = type === 'breakfix';
      const roiFields = document.getElementById('roi-scoring-fields');
      const bfNotice = document.getElementById('breakfix-notice');
      const goalLabel = document.getElementById('intake-goal-label');
      const goalInput = document.getElementById('intake-goal-input');
      if (roiFields) roiFields.classList.toggle('hidden', isTaskOrBreakfix);
      if (bfNotice) {
        bfNotice.classList.toggle('hidden', !isTaskOrBreakfix);
        if (isBreakfix) {
          bfNotice.innerHTML = '<strong>Break / Fix Fast-Track:</strong> This request bypasses the 15-pt ROI scoring gate and enters <strong>Break / Fix &amp; Tasks</strong> directly as a <code>TSK-</code> item.';
        } else if (type === 'task') {
          bfNotice.innerHTML = '<strong>Task Fast-Track:</strong> Operational tasks skip ROI scoring and enter <strong>Break / Fix &amp; Tasks</strong> directly as a <code>TSK-</code> item.';
        }
      }
      if (goalLabel) {
        goalLabel.textContent = isBreakfix
          ? 'Issue Description / Impact *'
          : (type === 'task' ? 'Task Details / Scope *' : 'Business Goal / Problem Solved *');
      }
      if (goalInput) {
        goalInput.placeholder = isBreakfix
          ? 'What is broken, who is impacted, and what is the expected behavior?'
          : (type === 'task'
              ? 'Describe what needs to be done and any relevant links or context.'
              : 'How does this make money, save money, prevent churn, or cut support tickets?');
      }
    }

    function renderThemeIcons() {
      const isDark = document.documentElement.classList.contains('dark');
      const svg = isDark
        ? '<svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/></svg>'
        : '<svg class="w-4 h-4 text-slate-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
      document.querySelectorAll('.theme-toggle-btn').forEach(btn => { btn.innerHTML = svg; });
    }
    function toggleTheme() {
      const isDark = document.documentElement.classList.toggle('dark');
      localStorage.setItem('kds_theme', isDark ? 'dark' : 'light');
      renderThemeIcons();
    }
    renderThemeIcons();

    function fmtMoney(n) {
      return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtDuration(hours) {
      const totalSecs = Math.round(Number(hours || 0) * 3600);
      if (totalSecs <= 0) return '0m';
      const h = Math.floor(totalSecs / 3600);
      const m = Math.floor((totalSecs % 3600) / 60);
      const s = totalSecs % 60;
      const parts = [];
      if (h > 0) parts.push(`${h}h`);
      if (m > 0) parts.push(`${m}m`);
      if (s > 0) parts.push(`${s}s`);
      return parts.join(' ') || '0m';
    }

    async function revertBillable(id, code) {
      const ok = await appConfirm({
        title: `Revert ${code} to Billable`,
        message: `Revert ${code} back to a billable project and sync with FreshBooks?`,
        confirmText: 'Make Billable'
      });
      if (!ok) return;
      const res = await fetch('/api.php?action=revert_billable', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await res.json();
      if (data.ok) loadDashboard();
      else showToast(data.error || 'Failed to revert project', 'error');
    }

    let CURRENT_TAB = 'all';
    const OVERVIEW_TABS = ['queue', 'tasks', 'client-actions', 'unbilled', 'cashflow', 'invoices'];

    function onPortalSearch() {
      const inp = document.getElementById('portal-search');
      const clr = document.getElementById('portal-search-clear');
      if (clr) clr.classList.toggle('hidden', !(inp && inp.value.trim().length > 0));
      if (STATE) renderDashboard();
    }

    function clearPortalSearch() {
      const inp = document.getElementById('portal-search');
      if (inp) inp.value = '';
      onPortalSearch();
    }

    function switchTab(name) {
      CURRENT_TAB = name;
      ['all', 'queue', 'tasks', 'invoices', 'unbilled', 'cashflow', 'client-actions', 'intake', 'admin'].forEach(t => {
        const sec = document.getElementById('tab-' + t);
        const btn = document.getElementById('tab-btn-' + t);
        if (sec) {
          const showInAll = (name === 'all' && OVERVIEW_TABS.includes(t) && !(ROLE === 'operations' && (t === 'unbilled' || t === 'invoices' || t === 'cashflow')));
          sec.classList.toggle('hidden', !(t === name || showInAll));
        }
        if (btn) {
          if (t === name) {
            btn.className = 'tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 text-white';
          } else {
            btn.className = 'tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800';
          }
        }
      });
      if (STATE && name === 'all') renderDashboard();
    }
    switchTab('all');

    async function loadDashboard() {
      const res = await fetch('/api.php?action=dashboard');
      if (res.status === 401) { window.location.reload(); return; }
      STATE = await res.json();
      renderDashboard();
    }

    function buildRowActions(p, isBreakfix) {
      let actions = '';
      if (p.status === 'pending_approval' && ['admin', 'operations', 'client'].includes(ROLE)) {
        actions += `<button onclick="approveProject(${p.id}, '${escapeHtml(p.code)}')" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-medium mr-1" title="Approve & move to Active Queue">Approve</button>`;
      }
      if (ROLE === 'admin' || ROLE === 'operations') {
        actions += `<button onclick="openEditModal(${Number(p.id)})" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 text-xs mr-1" title="Edit details & view change log">Edit</button>`;
        if (!isBreakfix) {
          actions += `<button onclick="openScoreModal(${Number(p.id)})" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 text-xs mr-1">Score</button>`;
        }
        if (ROLE === 'admin') {
          if (p.status === 'active') {
            actions += `<button onclick="logTime(${p.id}, null)" class="px-2.5 py-1 rounded bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-xs font-medium mr-1" title="Log custom minutes (e.g., 5m or 8m)">+ Time</button>`;
            actions += `<button onclick="logTime(${p.id}, 0.25)" class="px-2.5 py-1 rounded bg-indigo-500 hover:bg-indigo-400 text-white text-xs mr-1" title="Log 15 minutes (0.25h)">+15m</button>`;
            actions += `<button onclick="logTime(${p.id}, 1)" class="px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-500 text-white text-xs mr-1" title="Log 1 hour">+1h</button>`;
            actions += `<button onclick="setStatus(${p.id}, 'completed', '${p.deposit_status}')" class="px-2.5 py-1 rounded bg-purple-600 hover:bg-purple-500 text-white text-xs mr-1" title="Mark work completed">Complete</button>`;
            actions += `<button onclick="setStatus(${p.id}, 'billed', '${p.deposit_status}')" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs mr-1" title="Archive as Billed">Mark Billed</button>`;
          } else if (p.status === 'completed') {
            actions += `<button onclick="setStatus(${p.id}, 'billed', '${p.deposit_status}')" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs mr-1" title="Archive as Billed">Mark Billed</button>`;
            actions += `<button onclick="setStatus(${p.id}, 'active', '${p.deposit_status}')" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs mr-1">Reopen</button>`;
          }
          if (p.status === 'non_billable') {
            actions += `<button onclick="revertBillable(${p.id}, '${escapeHtml(p.code)}')" class="px-2.5 py-1 rounded bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-xs font-medium mr-1" title="Revert back to Billable">Make Billable</button>`;
          } else if (p.status !== 'billed') {
            actions += `<button onclick="setStatus(${p.id}, 'non_billable', 'na')" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 text-xs mr-1" title="Dismiss as Non-Billable">Non-Billable</button>`;
          }
        }
      } else if (p.deposit_status === 'required' && p.status !== 'active') {
        actions += `<button onclick="approveDeposit(${p.id})" class="px-2.5 py-1 rounded bg-amber-600 hover:bg-amber-500 text-xs font-medium text-white">Approve 50% Deposit</button>`;
      }
      return actions;
    }

    function renderStatusBadge(p, badgeColors) {
      const label = p.status === 'non_billable' ? 'non‑billable' : p.status.replace(/_/g, ' ');
      const statusPill = `<span style="white-space: nowrap;" class="inline-block px-2 py-0.5 rounded-full text-[11px] border ${badgeColors[p.status] || badgeColors.backlog}">${label}</span>`;
      const closedPill = ['completed', 'billed', 'non_billable'].includes(p.status)
        ? `<span style="white-space: nowrap;" class="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase tracking-wide bg-rose-50 dark:bg-rose-950/70 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800" title="Closed / Locked">&#128274; Closed</span>`
        : '';
      const hideBilling = (ROLE === 'operations');
      const partialBillPill = (!hideBilling && !['completed', 'billed', 'non_billable'].includes(p.status) && Number(p.billed_hours || 0) > 0)
        ? `<span style="white-space: nowrap;" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800" title="${p.billed_hours}h already billed in FreshBooks (${p.unbilled_hours}h unbilled)">Partially Billed</span>`
        : '';
      let fbBadge = '';
      if (!hideBilling && (p.fb_invoice_number || p.freshbooks_invoice_id)) {
        const invLabel = p.fb_invoice_number ? `FB #${escapeHtml(p.fb_invoice_number)}` : `FB Inv`;
        const rawInvStatus = p.fb_invoice_status === 'pending' ? 'payment pending' : p.fb_invoice_status;
        const invStatus = rawInvStatus ? ` (${escapeHtml(rawInvStatus)})` : '';
        const invColorMap = {
          paid: 'bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
          overdue: 'bg-rose-50 dark:bg-rose-950/70 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800',
          pending: 'bg-sky-50 dark:bg-sky-950/70 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800',
          sent: 'bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800',
          partial: 'bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800'
        };
        const invCls = invColorMap[p.fb_invoice_status] || 'bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800';
        fbBadge = p.fb_invoice_local_id
          ? `<button type="button" onclick="openInvoiceModal(${Number(p.fb_invoice_local_id)})" style="white-space: nowrap;" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border hover:opacity-80 ${invCls}" title="View FreshBooks invoice details">${invLabel}${invStatus}</button>`
          : `<span style="white-space: nowrap;" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border ${invCls}">${invLabel}${invStatus}</span>`;
      }
      return `<div class="flex flex-wrap items-center gap-1">${statusPill}${partialBillPill}${closedPill}${fbBadge}</div>`;
    }

    function renderDashboard() {
      const { settings, unbilled_wip, projects, users } = STATE;
      const cap = Number(settings.wip_cap_usd || 0);
      const wipVal = Number(unbilled_wip || 0);
      const headroom = cap - wipVal;
      const capReached = (ROLE !== 'operations') && cap > 0 && wipVal >= cap;

      const kpiWipEl = document.getElementById('kpi-wip');
      const kpiWipSubEl = document.getElementById('kpi-wip-sub');
      const kpiCapEl = document.getElementById('kpi-cap');
      const kpiHeadroomEl = document.getElementById('kpi-headroom');
      const wipHrs = Number(STATE.unbilled_wip_hours || 0);
      const wipHrsText = `${wipHrs.toFixed(2).replace(/\.00$/, '')}h unbilled`;
      if (kpiWipEl) kpiWipEl.textContent = fmtMoney(wipVal);
      if (kpiWipSubEl) {
        kpiWipSubEl.textContent = capReached
          ? `${wipHrsText} • WIP cap reached — new work paused`
          : `${wipHrsText} • Within active WIP threshold`;
      }
      if (kpiCapEl) kpiCapEl.textContent = fmtMoney(cap);
      if (kpiHeadroomEl) kpiHeadroomEl.textContent = 'Headroom: ' + fmtMoney(Math.max(0, headroom));

      const standardProjects = projects.filter(p => (p.request_type || 'project') === 'project');
      const breakfixTasks = projects.filter(p => p.request_type === 'breakfix' || p.request_type === 'task');

      const activeProjects = projects.filter(p => p.status === 'active');
      const activeBreakfix = activeProjects.filter(p => p.request_type === 'breakfix').length;
      const activeTasks = activeProjects.filter(p => p.request_type === 'task').length;
      const activeStandard = activeProjects.length - activeBreakfix - activeTasks;
      const backlogCount = standardProjects.filter(p => ['backlog', 'waiting_deposit'].includes(p.status)).length;
      document.getElementById('kpi-active').textContent = activeProjects.length;
      const activeSubEl = document.getElementById('kpi-active-sub');
      if (activeSubEl) {
        const parts = [];
        if (activeStandard > 0) parts.push(`${activeStandard} Project${activeStandard === 1 ? '' : 's'}`);
        if (activeTasks > 0) parts.push(`${activeTasks} Task${activeTasks === 1 ? '' : 's'}`);
        if (activeBreakfix > 0) parts.push(`${activeBreakfix} Break / Fix`);
        activeSubEl.textContent = parts.length ? parts.join(' • ') : 'Score ≥ 15 / 21 pts or TSK-';
      }
      document.getElementById('kpi-backlog').textContent = backlogCount;

      const banner = document.getElementById('guardrail-banner');
      if (ROLE === 'operations') {
        banner.classList.add('hidden');
      } else if (settings.overdue_lock) {
        banner.className = 'p-4 rounded-xl border text-sm font-medium bg-rose-50 dark:bg-rose-950/70 border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200';
        banner.textContent = 'BILLING HOLD: FreshBooks reports an overdue invoice. New feature work is paused until the balance clears (Break / Fix items remain prioritized).';
        banner.classList.remove('hidden');
      } else if (capReached) {
        banner.className = 'p-4 rounded-xl border text-sm font-medium bg-amber-50 dark:bg-amber-950/70 border-amber-300 dark:border-amber-800 text-amber-800 dark:text-amber-200';
        banner.textContent = `WIP GUARDRAIL REACHED (${fmtMoney(wipVal)} / ${fmtMoney(cap)}): New feature tasks will queue in Backlog until current WIP is invoiced (Break / Fix items remain prioritized).`;
        banner.classList.remove('hidden');
      } else {
        banner.classList.add('hidden');
      }

      const badgeColors = {
        intake: 'bg-sky-50 dark:bg-sky-950 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800',
        pending_approval: 'bg-violet-50 dark:bg-violet-950 text-violet-700 dark:text-violet-300 border-violet-200 dark:border-violet-800',
        active: 'bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
        backlog: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-700',
        waiting_deposit: 'bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800',
        completed: 'bg-purple-50 dark:bg-purple-950 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800',
        billed: 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
        non_billable: 'bg-orange-50 dark:bg-orange-950/60 text-orange-700 dark:text-orange-300 border-orange-200 dark:border-orange-800'
      };

      const searchQ = (document.getElementById('portal-search')?.value || '').trim().toLowerCase();
      const matchesQ = (...vals) => !searchQ || vals.some(v => String(v || '').toLowerCase().includes(searchQ));
      const notesByPid = {};
      (STATE.unbilled_logs || []).forEach(l => {
        const pid = Number(l.project_id);
        if (!notesByPid[pid]) notesByPid[pid] = [];
        notesByPid[pid].push(l.note || '');
      });

      const allInvList = STATE.invoices || [];
      const writtenOffInvoices = allInvList.filter(i => Number(i.written_off) === 1);
      const woCountEl = document.getElementById('written-off-count');
      if (woCountEl) woCountEl.textContent = String(writtenOffInvoices.length);
      const showWrittenOff = Boolean(document.getElementById('toggle-show-written-off')?.checked);
      const baseInvList = showWrittenOff ? allInvList : allInvList.filter(i => Number(i.written_off) !== 1);
      const invList = searchQ
        ? baseInvList.filter(i => matchesQ(i.invoice_number, i.fb_invoice_id, i.status, i.notes, i.lines_json))
        : baseInvList;
      const openInvoices = allInvList.filter(i => Number(i.written_off) !== 1 && Number(i.outstanding || 0) > 0 && i.status !== 'paid');
      const totalDue = openInvoices.reduce((acc, i) => acc + Number(i.outstanding || 0), 0);
      const invBadge = document.getElementById('invoices-tab-badge');
      if (invBadge) invBadge.textContent = String(openInvoices.length || baseInvList.length);
      const sumEl = document.getElementById('invoices-summary');
      if (sumEl) {
        sumEl.textContent = `Open Balance: ${fmtMoney(totalDue)} (${openInvoices.length} unpaid)` + (writtenOffInvoices.length > 0 && !showWrittenOff ? ` • ${writtenOffInvoices.length} written off hidden` : '');
      }
      const syncLbl = document.getElementById('last-sync-label');
      if (syncLbl) {
        if (settings.last_fb_sync) {
          const dt = new Date(settings.last_fb_sync.replace(' ', 'T') + 'Z');
          syncLbl.textContent = isNaN(dt) ? `Last synced: ${settings.last_fb_sync} UTC` : `Last synced: ${dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' })}`;
        } else {
          syncLbl.textContent = 'Last synced: Pending first sync';
        }
      }

      const invTbody = document.getElementById('invoices-tbody');
      if (invTbody) {
        const invColors = {
          overdue: 'bg-rose-50 dark:bg-rose-950 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800',
          pending: 'bg-sky-50 dark:bg-sky-950 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800',
          sent: 'bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800',
          partial: 'bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800',
          paid: 'bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
          draft: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
        };
        invTbody.innerHTML = invList.length ? invList.map(inv => {
          const isWo = Number(inv.written_off) === 1;
          const invStatusLabel = inv.status === 'pending' ? 'payment pending' : (inv.status || 'draft');
          const showPayBtn = !isWo && Boolean(inv.payment_url) && !['pending', 'paid'].includes(inv.status);
          const showSendBtn = ROLE === 'admin' && !isWo && inv.status === 'draft';
          const woBtnHtml = ROLE === 'admin'
            ? `<button type="button" onclick="toggleInvoiceWriteOff(${Number(inv.id)}, ${isWo ? 0 : 1})" class="px-2.5 py-1 rounded ${isWo ? 'bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : 'bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'} border text-xs mr-1">${isWo ? 'Restore' : 'Write Off'}</button>`
            : '';
          return `
          <tr onclick="openInvoiceModal(${Number(inv.id)})" class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors ${isWo ? 'opacity-60' : ''}">
            <td class="py-3.5 px-4 font-mono text-xs font-semibold text-indigo-600 dark:text-indigo-400 underline decoration-indigo-300 dark:decoration-indigo-700">${escapeHtml(inv.invoice_number || inv.fb_invoice_id)}</td>
            <td class="py-3.5 px-3"><span style="white-space: nowrap;" class="inline-block px-2 py-0.5 rounded-full text-[11px] border uppercase ${invColors[inv.status] || invColors.draft}">${escapeHtml(invStatusLabel)}</span>${isWo ? '<span style="white-space: nowrap;" class="inline-block ml-1.5 px-2 py-0.5 rounded-full text-[10px] border uppercase bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-700">Written Off</span>' : ''}</td>
            <td class="py-3.5 px-3 text-xs text-slate-600 dark:text-slate-400">${escapeHtml(inv.create_date || '—')}</td>
            <td class="py-3.5 px-3 text-xs text-slate-600 dark:text-slate-400">${escapeHtml(inv.due_date || '—')}</td>
            <td class="py-3.5 px-3 text-xs font-medium text-slate-900 dark:text-white">${fmtMoney(inv.amount || 0)}</td>
            <td class="py-3.5 px-3 text-xs font-semibold ${!isWo && Number(inv.outstanding || 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500'}">${fmtMoney(inv.outstanding || 0)}</td>
            <td class="py-3.5 px-4 text-right whitespace-nowrap" onclick="event.stopPropagation()">
              <button type="button" onclick="openInvoiceModal(${Number(inv.id)})" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 text-xs mr-1">Details</button>
              ${showSendBtn ? `<button type="button" onclick="openSendInvoiceModal(${Number(inv.id)})" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-medium mr-1">Send</button>` : ''}
              ${woBtnHtml}
              ${showPayBtn ? `<a href="${escapeHtml(inv.payment_url)}" target="_blank" rel="noopener" class="px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-medium">Pay</a>` : ''}
            </td>
          </tr>`;
        }).join('') : `<tr><td colspan="7" class="py-6 text-center text-xs text-slate-400">${searchQ ? 'No matching invoices.' : (writtenOffInvoices.length > 0 && !showWrittenOff ? `No active invoices (${writtenOffInvoices.length} written off hidden).` : 'No synced FreshBooks invoices found.')}</td></tr>`;
      }

      const allUnbilledLogs = STATE.unbilled_logs || [];
      const unbilledLogs = searchQ
        ? allUnbilledLogs.filter(l => matchesQ(l.code, l.title, l.entity, l.note, l.logged_at))
        : allUnbilledLogs;
      const unbilledBadge = document.getElementById('unbilled-tab-badge');
      if (unbilledBadge) unbilledBadge.textContent = String(allUnbilledLogs.length);
      const unbilledSumEl = document.getElementById('unbilled-summary');
      if (unbilledSumEl) {
        const totHrs = unbilledLogs.reduce((acc, l) => acc + Number(l.hours || 0), 0);
        const totAmt = unbilledLogs.reduce((acc, l) => acc + Number(l.amount || 0), 0);
        unbilledSumEl.textContent = `${unbilledLogs.length} entr${unbilledLogs.length === 1 ? 'y' : 'ies'} • ${fmtDuration(totHrs)} • ${fmtMoney(totAmt)}`;
      }
      const validUnbilledIds = new Set(allUnbilledLogs.map(l => Number(l.id)));
      for (const id of Array.from(SELECTED_UNBILLED_IDS)) {
        if (!validUnbilledIds.has(id)) SELECTED_UNBILLED_IDS.delete(id);
      }
      const unbilledTbody = document.getElementById('unbilled-tbody');
      if (unbilledTbody) {
        const colCount = ROLE === 'admin' ? 7 : 6;
        unbilledTbody.innerHTML = unbilledLogs.length ? unbilledLogs.map(l => {
          let loggedDate = escapeHtml(l.logged_at || '—');
          if (l.logged_at) {
            const dt = new Date(String(l.logged_at).replace(' ', 'T') + 'Z');
            if (!isNaN(dt)) loggedDate = dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
          }
          const lId = Number(l.id);
          const checked = SELECTED_UNBILLED_IDS.has(lId) ? 'checked' : '';
          const cbCell = ROLE === 'admin'
            ? `<td class="py-3 px-3"><input type="checkbox" ${checked} onchange="toggleUnbilledRow(${lId}, this.checked)" class="unbilled-row-cb rounded border-slate-300 dark:border-slate-700 text-indigo-600 focus:ring-indigo-500"></td>`
            : '';
          return `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
              ${cbCell}
              <td class="py-3 px-4 text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">${loggedDate}</td>
              <td class="py-3 px-3">
                <div class="font-medium text-slate-900 dark:text-white"><span class="text-xs font-mono text-indigo-600 dark:text-indigo-400 mr-1.5">${escapeHtml(l.code)}</span>${escapeHtml(l.title)}</div>
              </td>
              <td class="py-3 px-3 text-xs text-slate-600 dark:text-slate-400 whitespace-nowrap">${escapeHtml(l.entity || '—')}</td>
              <td class="py-3 px-3 text-xs text-slate-700 dark:text-slate-300 max-w-md whitespace-pre-line">${escapeHtml(l.note || '—')}</td>
              <td class="py-3 px-3 text-xs text-right font-medium text-slate-900 dark:text-white whitespace-nowrap">${fmtDuration(l.hours || 0)}</td>
              <td class="py-3 px-4 text-xs text-right font-semibold text-slate-900 dark:text-white whitespace-nowrap">${fmtMoney(l.amount || 0)}</td>
            </tr>
          `;
        }).join('') : `<tr><td colspan="${colCount}" class="py-6 text-center text-xs text-slate-400">${searchQ ? 'No matching unbilled work notes.' : 'No unbilled work logged yet.'}</td></tr>`;
      }
      if (ROLE === 'admin') updateUnbilledSelectionUI();

      const clientActions = STATE.client_actions || [];
      const openClientActions = clientActions.filter(ca => ca.status !== 'resolved');
      const resolvedClientActions = clientActions.filter(ca => ca.status === 'resolved');
      const caBadge = document.getElementById('client-actions-tab-badge');
      if (caBadge) {
        caBadge.textContent = String(openClientActions.length);
        caBadge.className = openClientActions.length > 0
          ? 'ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-amber-100 dark:bg-amber-950 text-amber-800 dark:text-amber-300 font-bold'
          : 'ml-1 px-1.5 py-0.2 rounded-full text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300';
      }
      const caProjSelect = document.getElementById('ca-project-id');
      if (caProjSelect) {
        const prevVal = caProjSelect.value;
        caProjSelect.innerHTML = '<option value="">None / General</option>' + projects.map(p => `<option value="${Number(p.id)}">${escapeHtml(p.code)} — ${escapeHtml(p.title)}</option>`).join('');
        if (prevVal) caProjSelect.value = prevVal;
      }
      const caResolvedCount = document.getElementById('ca-resolved-count');
      if (caResolvedCount) caResolvedCount.textContent = String(resolvedClientActions.length);
      const showResolvedActions = Boolean(document.getElementById('toggle-show-resolved-actions')?.checked);
      const baseClientActions = showResolvedActions ? clientActions : openClientActions;
      const visibleClientActions = searchQ
        ? baseClientActions.filter(ca => matchesQ(ca.title, ca.details, ca.client_note, ca.waiting_on, ca.entity, ca.project_code, ca.project_title))
        : baseClientActions;
      const caSummaryEl = document.getElementById('client-actions-summary');
      if (caSummaryEl) {
        caSummaryEl.textContent = showResolvedActions
          ? `Showing all ${clientActions.length} client action items`
          : `Showing ${openClientActions.length} open item${openClientActions.length === 1 ? '' : 's'} waiting on client (${resolvedClientActions.length} resolved hidden)`;
      }
      const caListEl = document.getElementById('client-actions-list');
      if (caListEl) {
        caListEl.innerHTML = visibleClientActions.length ? visibleClientActions.map(ca => {
          const isResolved = ca.status === 'resolved';
          const statusBadge = isResolved
            ? '<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">Resolved</span>'
            : '<span class="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">Waiting on Client</span>';
          const projBadge = ca.project_code
            ? `<span class="inline-block px-2 py-0.5 rounded text-[11px] font-mono bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">${escapeHtml(ca.project_code)}</span>`
            : '';
          let createdStr = escapeHtml(ca.created_at || '');
          if (ca.created_at) {
            const dt = new Date(String(ca.created_at).replace(' ', 'T') + 'Z');
            if (!isNaN(dt)) createdStr = dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
          }
          return `
            <div class="bg-white dark:bg-slate-900 border ${isResolved ? 'border-slate-200 dark:border-slate-800 opacity-80' : 'border-amber-200/80 dark:border-amber-800/60'} rounded-xl p-4 shadow-sm dark:shadow-none flex flex-col sm:flex-row sm:items-start justify-between gap-4">
              <div class="space-y-1.5 min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                  ${statusBadge}
                  <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">${escapeHtml(ca.entity || 'ICSC')}</span>
                  ${projBadge}
                  ${ca.waiting_on ? `<span class="text-[11px] text-slate-500 dark:text-slate-400">Waiting on: <strong class="text-slate-700 dark:text-slate-200">${escapeHtml(ca.waiting_on)}</strong></span>` : ''}
                </div>
                <div class="font-semibold text-sm text-slate-900 dark:text-white [overflow-wrap:anywhere]">${escapeHtml(ca.title)}</div>
                ${ca.details ? `<div class="text-xs text-slate-600 dark:text-slate-300 whitespace-pre-line [overflow-wrap:anywhere]">${escapeHtml(ca.details)}</div>` : ''}
                ${ca.client_note ? `<div class="text-xs text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 rounded-lg px-2.5 py-1.5 mt-1 whitespace-pre-line [overflow-wrap:anywhere]"><span class="font-semibold">Client Note:</span> ${escapeHtml(ca.client_note)}</div>` : ''}
                <div class="text-[11px] text-slate-500 dark:text-slate-400 pt-0.5">
                  Posted by ${escapeHtml(ca.created_by || 'Admin')} &bull; ${createdStr}
                  ${isResolved && ca.resolved_by ? ` &bull; Resolved by ${escapeHtml(ca.resolved_by)}` : ''}
                </div>
              </div>
              <div class="flex flex-wrap sm:flex-nowrap items-center gap-1.5 shrink-0">
                ${!isResolved
                  ? `<button type="button" onclick="openResolveClientActionModal(${Number(ca.id)})" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-medium">Mark Done</button>`
                  : `<button type="button" onclick="reopenClientAction(${Number(ca.id)})" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs">Reopen</button>`}
                ${(ROLE === 'admin' || ROLE === 'operations')
                  ? `<button type="button" onclick="openEditClientActionModal(${Number(ca.id)})" class="px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 text-xs">Edit</button>
                     <button type="button" onclick="deleteClientAction(${Number(ca.id)}, '${escapeHtml(ca.title).replace(/'/g, "\\'")}')" class="px-2.5 py-1 rounded bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs">Delete</button>`
                  : ''}
              </div>
            </div>
          `;
        }).join('') : `<div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-6 text-center text-xs text-slate-400">${searchQ ? 'No matching client action items.' : 'No items currently waiting on the client.'}</div>`;
      }

      const isClosedStatus = (s) => ['completed', 'billed', 'non_billable'].includes(s);
      const hideBilling = (ROLE === 'operations');
      const projectMatches = (p) => matchesQ(p.code, p.title, p.problem_goal, p.scope_details, p.requested_by, p.entity, p.status, ...(notesByPid[Number(p.id)] || []));

      // Render Project Queue (ROI-scored projects only)
      const tbody = document.getElementById('projects-tbody');
      const archivedProjects = standardProjects.filter(p => isClosedStatus(p.status));
      const archCountEl = document.getElementById('archived-count');
      if (archCountEl) archCountEl.textContent = String(archivedProjects.length);
      const showArchived = Boolean(document.getElementById('toggle-show-archived')?.checked);
      const baseProjects = showArchived
        ? standardProjects
        : standardProjects.filter(p => !isClosedStatus(p.status));
      const visibleProjects = searchQ ? baseProjects.filter(projectMatches) : baseProjects;
      const filterSumEl = document.getElementById('queue-filter-summary');
      if (filterSumEl) {
        filterSumEl.textContent = showArchived
          ? `Showing all ${standardProjects.length} projects`
          : `Showing open projects (${archivedProjects.length} closed / archived hidden)`;
      }
      tbody.innerHTML = visibleProjects.length ? visibleProjects.map(p => {
        const scoreHtml = p.total_score !== null
          ? `<span class="font-bold ${p.total_score >= settings.active_score_threshold ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}">${p.total_score} / 21</span>
             <div class="text-[11px] text-slate-500">R:${p.score_revenue} S:${p.score_speed} C:${p.score_savings} X:${p.score_cx} U:${p.score_uptime}</div>`
          : `<span class="text-xs text-slate-500 italic">Needs Score</span>`;
        const actions = buildRowActions(p, false);
        return `
          <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
            <td class="py-3.5 px-4 max-w-md">
              <div class="font-medium text-slate-900 dark:text-white break-words"><span class="text-xs font-mono text-indigo-600 dark:text-indigo-400 mr-1.5">${p.code}</span>${escapeHtml(p.title)}</div>
              ${renderGoalHtml(p.problem_goal)}
              ${p.scope_details ? `<div class="text-xs text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 mt-1.5 max-w-md whitespace-pre-line [overflow-wrap:anywhere]"><span class="font-semibold text-[11px] uppercase tracking-wide text-indigo-600 dark:text-indigo-400 block mb-0.5">Scope & Deliverables</span>${escapeHtml(p.scope_details)}</div>` : ''}
              <div class="text-[11px] text-slate-500 mt-1">Requested by ${escapeHtml(p.requested_by)}</div>
            </td>
            <td class="py-3.5 px-3 text-xs text-slate-700 dark:text-slate-300">${escapeHtml(p.entity)}</td>
            <td class="py-3.5 px-3">
              ${renderStatusBadge(p, badgeColors)}
              ${!hideBilling && p.deposit_status === 'paid' ? '<div class="text-[10px] text-emerald-600 dark:text-emerald-400 mt-1">50% Deposit Paid</div>' : ''}
              ${!hideBilling && p.deposit_status === 'required' && !['intake', 'pending_approval'].includes(p.status) && (p.total_score === null || p.total_score < settings.active_score_threshold) ? '<div class="text-[10px] text-amber-600 dark:text-amber-400 mt-1">50% Deposit Req.</div>' : ''}
            </td>
            <td class="py-3.5 px-3">${scoreHtml}</td>
            <td class="py-3.5 px-3 text-xs text-slate-700 dark:text-slate-300">
              <div>${p.logged_hours}h / ${p.est_hours}h</div>
              ${!hideBilling ? `<div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-0.5">Est. ${fmtMoney((p.est_hours || 0) * (p.hourly_rate || 90))} <span class="text-[10px] opacity-80">(@ $${Number(p.hourly_rate || 90)}/h)</span></div>` : ''}
            </td>
            ${!hideBilling ? `<td class="py-3.5 px-3 font-medium text-slate-900 dark:text-white">
              <div>${fmtMoney(p.unbilled_wip)}</div>
              ${p.unbilled_hours > 0 && !['billed', 'non_billable'].includes(p.status) ? `<div class="text-[11px] text-slate-500 dark:text-slate-400 font-normal">${p.unbilled_hours}h unbilled</div>` : ''}
              ${p.billed_hours > 0 && !['billed', 'non_billable'].includes(p.status) ? `<div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-normal">${p.billed_hours}h billed</div>` : ''}
            </td>` : ''}
            <td class="py-3.5 px-4 text-right"><div class="flex flex-wrap justify-end gap-y-1">${actions}</div></td>
          </tr>
        `;
      }).join('') : `<tr><td colspan="${hideBilling ? 6 : 7}" class="py-6 text-center text-xs text-slate-400">${searchQ ? 'No matching projects.' : 'No open projects in queue.'}</td></tr>`;

      // Render Break / Fix & Tasks Tab
      const tasksTbody = document.getElementById('tasks-tbody');
      const archivedTasks = breakfixTasks.filter(p => isClosedStatus(p.status));
      const openTasks = breakfixTasks.filter(p => !isClosedStatus(p.status));
      const tasksBadge = document.getElementById('tasks-tab-badge');
      if (tasksBadge) tasksBadge.textContent = String(openTasks.length);
      const tasksArchCountEl = document.getElementById('tasks-archived-count');
      if (tasksArchCountEl) tasksArchCountEl.textContent = String(archivedTasks.length);
      const showArchivedTasks = Boolean(document.getElementById('toggle-show-archived-tasks')?.checked);
      const baseTasks = showArchivedTasks ? breakfixTasks : openTasks;
      const visibleTasks = searchQ ? baseTasks.filter(projectMatches) : baseTasks;
      const tasksSumEl = document.getElementById('tasks-filter-summary');
      if (tasksSumEl) {
        tasksSumEl.textContent = showArchivedTasks
          ? `Showing all ${breakfixTasks.length} Break / Fix tasks`
          : `Showing open Break / Fix tasks (${archivedTasks.length} closed / archived hidden)`;
      }
      if (tasksTbody) {
        tasksTbody.innerHTML = visibleTasks.length ? visibleTasks.map(p => {
          const actions = buildRowActions(p, true);
          const typeBadge = p.request_type === 'breakfix'
            ? '<span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide bg-rose-100 dark:bg-rose-950 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 mr-1.5">Break / Fix</span>'
            : '<span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide bg-sky-100 dark:bg-sky-950 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 mr-1.5">Task</span>';
          return `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
              <td class="py-3.5 px-4 max-w-md">
                <div class="font-medium text-slate-900 dark:text-white break-words">${typeBadge}<span class="text-xs font-mono text-indigo-600 dark:text-indigo-400 mr-1.5">${p.code}</span>${escapeHtml(p.title)}</div>
                ${renderGoalHtml(p.problem_goal)}
                ${p.scope_details ? `<div class="text-xs text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-lg px-2.5 py-1.5 mt-1.5 max-w-md whitespace-pre-line [overflow-wrap:anywhere]"><span class="font-semibold text-[11px] uppercase tracking-wide text-indigo-600 dark:text-indigo-400 block mb-0.5">Scope & Deliverables</span>${escapeHtml(p.scope_details)}</div>` : ''}
                <div class="text-[11px] text-slate-500 mt-1">Requested by ${escapeHtml(p.requested_by)}</div>
              </td>
              <td class="py-3.5 px-3 text-xs text-slate-700 dark:text-slate-300">${escapeHtml(p.entity)}</td>
              <td class="py-3.5 px-3">
                ${renderStatusBadge(p, badgeColors)}
              </td>
              <td class="py-3.5 px-3 text-xs text-slate-700 dark:text-slate-300">
                <div>${p.logged_hours}h / ${p.est_hours}h</div>
                ${!hideBilling ? `<div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-0.5">Est. ${fmtMoney((p.est_hours || 0) * (p.hourly_rate || 90))} <span class="text-[10px] opacity-80">(@ $${Number(p.hourly_rate || 90)}/h)</span></div>` : ''}
              </td>
              ${!hideBilling ? `<td class="py-3.5 px-3 font-medium text-slate-900 dark:text-white">
                <div>${fmtMoney(p.unbilled_wip)}</div>
                ${p.unbilled_hours > 0 && !['billed', 'non_billable'].includes(p.status) ? `<div class="text-[11px] text-slate-500 dark:text-slate-400 font-normal">${p.unbilled_hours}h unbilled</div>` : ''}
                ${p.billed_hours > 0 && !['billed', 'non_billable'].includes(p.status) ? `<div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-normal">${p.billed_hours}h billed</div>` : ''}
              </td>` : ''}
              <td class="py-3.5 px-4 text-right"><div class="flex flex-wrap justify-end gap-y-1">${actions}</div></td>
            </tr>
          `;
        }).join('') : `<tr><td colspan="${hideBilling ? 5 : 6}" class="py-6 text-center text-xs text-slate-400">${searchQ ? 'No matching Break / Fix tasks.' : 'No open Break / Fix tasks. Submit one from &ldquo;+ Submit Request&rdquo; or via email with [BREAKFIX].'}</td></tr>`;
      }

      const cfItemsFiltered = renderCashFlow(searchQ, matchesQ);

      if (CURRENT_TAB === 'all') {
        const countsByTab = {
          queue: visibleProjects.length,
          tasks: visibleTasks.length,
          'client-actions': visibleClientActions.length,
          unbilled: unbilledLogs.length,
          cashflow: cfItemsFiltered.length,
          invoices: invList.length
        };
        ['queue', 'tasks', 'client-actions', 'unbilled', 'cashflow', 'invoices'].forEach(t => {
          const sec = document.getElementById('tab-' + t);
          if (!sec) return;
          if (ROLE === 'operations' && (t === 'unbilled' || t === 'invoices' || t === 'cashflow')) {
            sec.classList.add('hidden');
          } else if (searchQ) {
            sec.classList.toggle('hidden', countsByTab[t] === 0);
          } else {
            sec.classList.remove('hidden');
          }
        });
      }

      if (ROLE === 'admin') {
        document.getElementById('admin-wip-cap').value = settings.wip_cap_usd;
        document.getElementById('admin-default-rate').value = settings.default_rate_usd;
        document.getElementById('admin-billing-email').value = settings.billing_notify_email;
        document.getElementById('admin-overdue-lock').checked = settings.overdue_lock;
        document.getElementById('admin-email-notifications').checked = settings.email_notifications_enabled !== false;

        const uTbody = document.getElementById('users-tbody');
        uTbody.innerHTML = users.map(u => {
          let lastLogin = 'Never';
          if (u.last_login_at) {
            const dt = new Date(u.last_login_at.replace(' ', 'T') + 'Z');
            lastLogin = isNaN(dt) ? escapeHtml(u.last_login_at) : dt.toLocaleString([], { dateStyle: 'short', timeStyle: 'short' });
          }
          return `
          <tr>
            <td class="py-2 px-2 text-slate-900 dark:text-white font-medium">${escapeHtml(u.name)}</td>
            <td class="py-2 px-2 text-slate-600 dark:text-slate-300">${escapeHtml(u.email)}</td>
            <td class="py-2 px-2">
              <select onchange="changeUserRole(${Number(u.id)}, this.value)" class="rounded bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-2 py-1 text-[11px] uppercase font-semibold text-indigo-600 dark:text-indigo-400 cursor-pointer">
                <option value="client" ${u.role === 'client' ? 'selected' : ''}>CLIENT</option>
                <option value="operations" ${u.role === 'operations' ? 'selected' : ''}>OPERATIONS</option>
                <option value="billing" ${u.role === 'billing' ? 'selected' : ''}>BILLING</option>
                <option value="admin" ${u.role === 'admin' ? 'selected' : ''}>ADMIN</option>
              </select>
            </td>
            <td class="py-2 px-2">${Number(u.active) ? '<span class="text-emerald-600 dark:text-emerald-400">Active</span>' : '<span class="text-rose-600 dark:text-rose-400">Revoked</span>'}</td>
            <td class="py-2 px-2 text-slate-500 dark:text-slate-400">${lastLogin}</td>
            <td class="py-2 px-2 text-right">
              <button onclick="toggleUser(${Number(u.id)})" class="px-2 py-1 rounded bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 text-[11px]">
                ${Number(u.active) ? 'Revoke' : 'Enable'}
              </button>
            </td>
          </tr>
        `;
        }).join('');
        renderAccessLogs();
        renderBillingAudit();
        renderEmailTemplates();
      }
    }

    function renderCashFlow(searchQ, matchesQ) {
      const cf = STATE?.cash_flow;
      if (!cf || ROLE === 'operations') return [];

      const kpiCfEl = document.getElementById('kpi-cashflow');
      const kpiCfSubEl = document.getElementById('kpi-cashflow-sub');
      if (kpiCfEl) kpiCfEl.textContent = fmtMoney(cf.near_term_total_usd || 0);
      if (kpiCfSubEl) {
        const pipe = Number(cf.pipeline_total_usd || 0);
        const tot = Number(cf.total_projected_usd || 0);
        kpiCfSubEl.textContent = pipe > 0
          ? `Pipeline: +${fmtMoney(pipe)} • Total: ${fmtMoney(tot)}`
          : `Projects/Tasks: ${fmtMoney(cf.in_process_projects_usd || 0)}`;
      }

      const openInv = Number(cf.open_invoices_usd || 0);
      const unbWip = Number(cf.unbilled_wip_usd || 0);
      const actRem = Number(cf.active_remaining_usd || 0);
      const pipeTot = Number(cf.pipeline_total_usd || 0);
      const nearTot = Number(cf.near_term_total_usd || 0);
      const grandTot = Number(cf.total_projected_usd || 0);

      const setTxt = (id, txt) => { const el = document.getElementById(id); if (el) el.textContent = txt; };
      setTxt('cf-open-inv', fmtMoney(openInv));
      setTxt('cf-open-inv-sub', `${cf.open_invoices_count || 0} unpaid invoice${(cf.open_invoices_count || 0) === 1 ? '' : 's'}`);
      setTxt('cf-unbilled-wip', fmtMoney(unbWip));
      setTxt('cf-unbilled-wip-sub', `${Number(cf.unbilled_wip_hours || 0).toFixed(2).replace(/\.00$/, '')}h logged, not invoiced`);
      setTxt('cf-active-rem', fmtMoney(actRem));
      setTxt('cf-active-rem-sub', `${Number(cf.active_remaining_hours || 0).toFixed(2).replace(/\.00$/, '')}h remaining across ${cf.active_count || 0} in-process`);
      setTxt('cf-pipeline', fmtMoney(pipeTot));
      const pipeHrs = Number(cf.intake_pending_hours || 0) + Number(cf.backlog_deposit_hours || 0);
      const depUnlock = Number(cf.deposit_unlock_usd || 0);
      setTxt('cf-pipeline-sub', `${pipeHrs.toFixed(2).replace(/\.00$/, '')}h est.` + (depUnlock > 0 ? ` • 50% deposits: ${fmtMoney(depUnlock)}` : ''));

      const totalPill = document.getElementById('cashflow-total-pill');
      if (totalPill) {
        totalPill.innerHTML = `
          <div class="text-xs text-slate-500 dark:text-slate-400">In-Process + Collectible: <strong class="text-teal-600 dark:text-teal-400 text-sm">${fmtMoney(nearTot)}</strong></div>
          <div class="text-[11px] text-slate-500 dark:text-slate-400">Total Incl. Pipeline: <strong class="text-slate-900 dark:text-white">${fmtMoney(grandTot)}</strong></div>
        `;
      }

      const bar = document.getElementById('cf-bar');
      const legend = document.getElementById('cf-bar-legend');
      if (bar) {
        const denom = grandTot > 0 ? grandTot : 1;
        const pct = (v) => Math.max(0, Math.round((v / denom) * 1000) / 10);
        bar.innerHTML = `
          <div style="width:${pct(openInv)}%" class="bg-rose-500 h-full" title="Open Invoices: ${fmtMoney(openInv)}"></div>
          <div style="width:${pct(unbWip)}%" class="bg-amber-500 h-full" title="Unbilled WIP: ${fmtMoney(unbWip)}"></div>
          <div style="width:${pct(actRem)}%" class="bg-emerald-500 h-full" title="In-Process Remaining: ${fmtMoney(actRem)}"></div>
          <div style="width:${pct(pipeTot)}%" class="bg-sky-500 h-full" title="Pipeline: ${fmtMoney(pipeTot)}"></div>
        `;
      }
      if (legend) {
        legend.innerHTML = `
          <span>In-Process Projects/Tasks (Unbilled + Remaining): <strong class="text-slate-800 dark:text-slate-200">${fmtMoney(cf.in_process_projects_usd || 0)}</strong></span>
          <span>Grand Total Projected: <strong class="text-slate-800 dark:text-slate-200">${fmtMoney(grandTot)}</strong></span>
        `;
      }

      const allItems = cf.items || [];
      const items = searchQ
        ? allItems.filter(it => matchesQ(it.code, it.title, it.entity, it.status, it.stage))
        : allItems;

      const tbody = document.getElementById('cashflow-tbody');
      const tfoot = document.getElementById('cashflow-tfoot');
      if (tbody) {
        tbody.innerHTML = items.length ? items.map(it => {
          const isInProc = it.stage === 'in_process';
          const stageBadge = isInProc
            ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">In Process</span>'
            : '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-sky-50 dark:bg-sky-950 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">Pipeline</span>';
          const stLabel = escapeHtml(String(it.status || '').replace(/_/g, ' '));
          const typeTag = it.request_type === 'breakfix'
            ? '<span class="text-[10px] font-bold uppercase text-rose-600 dark:text-rose-400 mr-1">[BF]</span>'
            : (it.request_type === 'task' ? '<span class="text-[10px] font-bold uppercase text-sky-600 dark:text-sky-400 mr-1">[TSK]</span>' : '');
          return `
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
              <td class="py-2.5 px-4">
                <div class="font-medium text-slate-900 dark:text-white">${typeTag}<span class="font-mono text-xs text-indigo-600 dark:text-indigo-400 mr-1.5">${escapeHtml(it.code)}</span>${escapeHtml(it.title)}</div>
                <div class="text-[11px] text-slate-500">${escapeHtml(it.entity)} &bull; $${Number(it.hourly_rate || 0)}/hr</div>
              </td>
              <td class="py-2.5 px-3 whitespace-nowrap">
                <div class="flex items-center gap-1.5">${stageBadge}<span class="text-[11px] text-slate-500 capitalize">${stLabel}</span></div>
              </td>
              <td class="py-2.5 px-3 text-right text-xs text-slate-700 dark:text-slate-300 whitespace-nowrap">${Number(it.logged_hours || 0).toFixed(2).replace(/\.00$/, '')}h / ${Number(it.est_hours || 0).toFixed(2).replace(/\.00$/, '')}h</td>
              <td class="py-2.5 px-3 text-right text-xs text-slate-900 dark:text-white whitespace-nowrap">${fmtMoney(it.unbilled_wip || 0)}</td>
              <td class="py-2.5 px-3 text-right text-xs text-slate-700 dark:text-slate-300 whitespace-nowrap">
                <div>${fmtMoney(it.remaining_est_usd || 0)}</div>
                <div class="text-[10px] text-slate-400">${Number(it.remaining_hours || 0).toFixed(2).replace(/\.00$/, '')}h left</div>
              </td>
              <td class="py-2.5 px-4 text-right text-xs font-bold text-slate-900 dark:text-white whitespace-nowrap">${fmtMoney(it.projected_total || 0)}</td>
            </tr>
          `;
        }).join('') : `<tr><td colspan="6" class="py-6 text-center text-xs text-slate-400">${searchQ ? 'No matching projects or tasks in cash flow.' : 'No open estimated or unbilled projects/tasks.'}</td></tr>`;
      }
      if (tfoot) {
        const sumUnb = items.reduce((a, x) => a + Number(x.unbilled_wip || 0), 0);
        const sumRem = items.reduce((a, x) => a + Number(x.remaining_est_usd || 0), 0);
        const sumProj = items.reduce((a, x) => a + Number(x.projected_total || 0), 0);
        tfoot.innerHTML = items.length ? `
          <tr>
            <td colspan="3" class="py-2.5 px-4 text-slate-600 dark:text-slate-300">Project / Task Subtotal (${items.length} item${items.length === 1 ? '' : 's'})</td>
            <td class="py-2.5 px-3 text-right text-slate-900 dark:text-white">${fmtMoney(sumUnb)}</td>
            <td class="py-2.5 px-3 text-right text-slate-900 dark:text-white">${fmtMoney(sumRem)}</td>
            <td class="py-2.5 px-4 text-right text-teal-600 dark:text-teal-400">${fmtMoney(sumProj)}</td>
          </tr>
        ` : '';
      }
      return items;
    }

    let SELECTED_TEMPLATE_KEY = 'client_action_created';
    let LAST_TPL_INPUT_ID = 'tpl-body';

    function trackTplFocus(id) {
      LAST_TPL_INPUT_ID = id;
    }

    function insertTemplateVar(varName) {
      const el = document.getElementById(LAST_TPL_INPUT_ID) || document.getElementById('tpl-body');
      if (!el) return;
      const token = `{{${varName}}}`;
      const start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
      const end = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length;
      el.value = el.value.slice(0, start) + token + el.value.slice(end);
      el.focus();
      const pos = start + token.length;
      if (typeof el.setSelectionRange === 'function') el.setSelectionRange(pos, pos);
    }

    function renderEmailTemplates() {
      if (ROLE !== 'admin') return;
      const list = STATE?.email_templates || [];
      const listBox = document.getElementById('email-templates-list');
      if (!listBox) return;
      if (!list.length) {
        listBox.innerHTML = '<div class="text-xs text-slate-400 p-3">No templates available.</div>';
        return;
      }
      if (!list.some(t => t.template_key === SELECTED_TEMPLATE_KEY)) {
        SELECTED_TEMPLATE_KEY = list[0].template_key;
      }
      listBox.innerHTML = list.map(t => {
        const active = t.template_key === SELECTED_TEMPLATE_KEY;
        const roles = [];
        if (Number(t.notify_requester)) roles.push('Requester');
        if (Number(t.notify_clients)) roles.push('Clients');
        if (Number(t.notify_admins)) roles.push('Admins');
        if (Number(t.notify_operations)) roles.push('Ops');
        if (Number(t.notify_billing)) roles.push('Billing');
        const enabledBadge = Number(t.enabled)
          ? '<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">On</span>'
          : '<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-500 border border-slate-200 dark:border-slate-700">Off</span>';
        const rolePills = roles.length
          ? roles.map(r => `<span class="px-1.5 py-0.5 rounded text-[10px] bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800/70">${r}</span>`).join('')
          : '<span class="text-[10px] text-amber-600 dark:text-amber-400">No recipients selected</span>';
        return `
          <button type="button" onclick="selectEmailTemplate('${escapeHtml(t.template_key)}')" class="w-full text-left rounded-xl border p-3 transition-colors ${active ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/30' : 'border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/40 hover:bg-slate-100 dark:hover:bg-slate-800/60'}">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-semibold text-slate-900 dark:text-white">${escapeHtml(t.label)}</span>
              ${enabledBadge}
            </div>
            <div class="flex flex-wrap gap-1 mt-1.5">${rolePills}</div>
          </button>
        `;
      }).join('');
      populateEmailTemplateEditor();
    }

    function selectEmailTemplate(key) {
      SELECTED_TEMPLATE_KEY = key;
      const st = document.getElementById('tpl-status');
      if (st) st.classList.add('hidden');
      renderEmailTemplates();
    }

    function populateEmailTemplateEditor() {
      const tpl = (STATE?.email_templates || []).find(t => t.template_key === SELECTED_TEMPLATE_KEY);
      if (!tpl) return;
      document.getElementById('tpl-key').value = tpl.template_key;
      document.getElementById('tpl-title').textContent = tpl.label || tpl.template_key;
      document.getElementById('tpl-desc').textContent = tpl.description || '';
      document.getElementById('tpl-enabled').checked = Boolean(Number(tpl.enabled));
      document.getElementById('tpl-notify-requester').checked = Boolean(Number(tpl.notify_requester));
      document.getElementById('tpl-notify-clients').checked = Boolean(Number(tpl.notify_clients));
      document.getElementById('tpl-notify-admins').checked = Boolean(Number(tpl.notify_admins));
      document.getElementById('tpl-notify-operations').checked = Boolean(Number(tpl.notify_operations));
      document.getElementById('tpl-notify-billing').checked = Boolean(Number(tpl.notify_billing));
      document.getElementById('tpl-subject').value = tpl.subject_template || '';
      document.getElementById('tpl-heading').value = tpl.heading_template || '';
      document.getElementById('tpl-body').value = tpl.body_template || '';

      const varsBox = document.getElementById('tpl-vars');
      if (varsBox) {
        const vars = String(tpl.available_vars || '').split(',').map(s => s.trim()).filter(Boolean);
        varsBox.innerHTML = vars.map(v =>
          `<button type="button" onclick="insertTemplateVar('${escapeHtml(v)}')" class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 font-mono text-[11px]" title="Click to insert {{${escapeHtml(v)}}}">{{${escapeHtml(v)}}}</button>`
        ).join('');
      }
    }

    async function saveEmailTemplate(e) {
      e.preventDefault();
      const btn = document.getElementById('tpl-save-btn');
      const statusEl = document.getElementById('tpl-status');
      if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
      if (statusEl) statusEl.classList.add('hidden');
      try {
        const payload = {
          template_key: document.getElementById('tpl-key').value,
          enabled: document.getElementById('tpl-enabled').checked,
          notify_requester: document.getElementById('tpl-notify-requester').checked,
          notify_clients: document.getElementById('tpl-notify-clients').checked,
          notify_admins: document.getElementById('tpl-notify-admins').checked,
          notify_operations: document.getElementById('tpl-notify-operations').checked,
          notify_billing: document.getElementById('tpl-notify-billing').checked,
          subject_template: document.getElementById('tpl-subject').value,
          heading_template: document.getElementById('tpl-heading').value,
          body_template: document.getElementById('tpl-body').value
        };
        const res = await fetch('/api.php?action=save_email_template', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to save template');
        STATE.email_templates = data.email_templates || STATE.email_templates;
        renderEmailTemplates();
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300';
          statusEl.textContent = '✓ Email template and recipient toggles saved.';
        }
        showToast('Email template saved.', 'success');
      } catch (err) {
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300';
          statusEl.textContent = err.message || 'Failed to save template.';
        }
        showToast(err.message || 'Failed to save template', 'error');
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Save Template'; }
      }
    }

    async function resetEmailTemplate() {
      const key = document.getElementById('tpl-key')?.value;
      if (!key) return;
      const ok = await appConfirm({
        title: 'Reset Email Template',
        message: 'Restore the default subject, heading, message body, and recipient toggles for this template?',
        confirmText: 'Reset Default'
      });
      if (!ok) return;
      const res = await fetch('/api.php?action=save_email_template', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ template_key: key, reset: true })
      });
      const data = await res.json();
      if (res.ok && data.ok) {
        STATE.email_templates = data.email_templates || STATE.email_templates;
        renderEmailTemplates();
        showToast('Template reset to defaults.', 'success');
      } else {
        showToast(data.error || 'Failed to reset template', 'error');
      }
    }

    async function sendTemplateTestEmail() {
      const key = document.getElementById('tpl-key')?.value;
      const btn = document.getElementById('tpl-test-btn');
      const statusEl = document.getElementById('tpl-status');
      if (!key) return;
      if (btn) { btn.disabled = true; btn.textContent = 'Sending...'; }
      if (statusEl) statusEl.classList.add('hidden');
      try {
        const res = await fetch('/api.php?action=send_test_email', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ template_key: key })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to send test email');
        const msg = `Test email for "${key}" sent to ${data.to}.`;
        showToast(msg, 'success');
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300';
          statusEl.textContent = `✓ ${msg}`;
        }
      } catch (err) {
        const msg = err.message || 'Failed to send test email';
        showToast(msg, 'error');
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300';
          statusEl.textContent = msg;
        }
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Send Test'; }
      }
    }

    function renderBillingAudit() {
      if (ROLE !== 'admin') return;
      const audit = STATE?.billing_audit;
      const pill = document.getElementById('audit-status-pill');
      const flagsBox = document.getElementById('audit-flags-list');
      const recTbody = document.getElementById('audit-reconciliation-tbody');
      const tabBadge = document.getElementById('admin-audit-badge');
      if (!audit || !pill || !flagsBox || !recTbody) return;

      const flags = audit.flags || [];
      if (tabBadge) {
        tabBadge.textContent = String(flags.length);
        tabBadge.classList.toggle('hidden', flags.length === 0);
      }

      if (flags.length === 0) {
        pill.className = 'px-2.5 py-1 rounded-full text-xs font-semibold border bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
        pill.textContent = '✓ All Clear (0 Flags)';
        flagsBox.innerHTML = '<div class="text-xs text-emerald-700 dark:text-emerald-300 bg-emerald-50/70 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 rounded-lg px-3 py-2">No duplicate time entries, overlapping invoice lines, or double-billing risks detected.</div>';
      } else {
        const hasHigh = flags.some(f => f.severity === 'high');
        pill.className = hasHigh
          ? 'px-2.5 py-1 rounded-full text-xs font-semibold border bg-rose-50 dark:bg-rose-950 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800'
          : 'px-2.5 py-1 rounded-full text-xs font-semibold border bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800';
        pill.textContent = `${flags.length} Flag${flags.length === 1 ? '' : 's'} Found`;
        flagsBox.innerHTML = flags.map(f => {
          const isHigh = f.severity === 'high';
          const cls = isHigh
            ? 'bg-rose-50 dark:bg-rose-950/50 border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200'
            : 'bg-amber-50 dark:bg-amber-950/50 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200';
          return `
            <div class="rounded-lg border px-3 py-2 text-xs ${cls}">
              <span class="font-bold uppercase text-[10px] mr-1.5">[${escapeHtml(f.type)}]</span>
              <span>${escapeHtml(f.message)}</span>
            </div>
          `;
        }).join('');
      }

      const rows = audit.reconciliation || [];
      recTbody.innerHTML = rows.length ? rows.map(r => {
        const stBadge = r.audit_status === 'warning'
          ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-950 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800">Check</span>'
          : (r.audit_status === 'partial'
              ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">Partial</span>'
              : '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">OK</span>');
        const invLinks = [...(r.invoice_numbers || []).map(n => `<span class="font-mono text-[11px] text-indigo-600 dark:text-indigo-400 mr-1">#${escapeHtml(n)}</span>`), ...(r.draft_invoices || []).map(n => `<span class="font-mono text-[11px] text-slate-500 dark:text-slate-400 mr-1">#${escapeHtml(n)} (draft)</span>`)];
        const invHtml = invLinks.length ? invLinks.join('') : '<span class="text-slate-400">—</span>';
        const draftCell = Number(r.draft_qty || 0) > 0 || Number(r.draft_amount || 0) > 0
          ? `${Number(r.draft_qty || 0).toFixed(2).replace(/\.00$/, '')}h (${fmtMoney(r.draft_amount || 0)})`
          : '<span class="text-slate-400">—</span>';
        return `
          <tr>
            <td class="py-2 px-2">
              <span class="font-mono text-indigo-600 dark:text-indigo-400 font-semibold mr-1.5">${escapeHtml(r.code)}</span>
              <span class="text-slate-800 dark:text-slate-200">${escapeHtml(r.title)}</span>
            </td>
            <td class="py-2 px-2 text-slate-500 dark:text-slate-400">${escapeHtml(String(r.status || '').replace(/_/g, ' '))}</td>
            <td class="py-2 px-2 text-right font-medium text-slate-900 dark:text-white">${Number(r.logged_hours || 0).toFixed(2).replace(/\.00$/, '')}h</td>
            <td class="py-2 px-2 text-right text-emerald-600 dark:text-emerald-400">${Number(r.billed_hours || 0).toFixed(2).replace(/\.00$/, '')}h</td>
            <td class="py-2 px-2 text-right text-amber-600 dark:text-amber-400">${Number(r.unbilled_hours || 0).toFixed(2).replace(/\.00$/, '')}h</td>
            <td class="py-2 px-2 text-right font-medium text-slate-900 dark:text-white">${Number(r.invoiced_qty || 0).toFixed(2).replace(/\.00$/, '')}h (${fmtMoney(r.invoiced_amount || 0)})</td>
            <td class="py-2 px-2 text-right text-slate-600 dark:text-slate-400">${draftCell}</td>
            <td class="py-2 px-2">${invHtml}</td>
            <td class="py-2 px-2 text-right">${stBadge}</td>
          </tr>
        `;
      }).join('') : '<tr><td colspan="9" class="py-4 text-center text-xs text-slate-400">No billable time or invoiced projects to reconcile yet.</td></tr>';

      const genTbody = document.getElementById('audit-generated-tbody');
      if (genTbody) {
        const gens = audit.generated_invoices || [];
        genTbody.innerHTML = gens.length ? gens.map(g => {
          const gBadge = g.audit_status === 'warning'
            ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-950 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800" title="${escapeHtml((g.audit_issues || []).join('; '))}">Check</span>`
            : '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">OK</span>';
          const codesHtml = (g.project_codes || []).map(c => `<span class="font-mono text-[11px] text-indigo-600 dark:text-indigo-400 mr-1">${escapeHtml(c)}</span>`).join('') || '—';
          const warnNote = (g.audit_warnings || []).length > 0 ? `<div class="text-[10px] text-amber-600 dark:text-amber-400">${g.audit_warnings.length} acknowledged warning(s)</div>` : '';
          const issueNote = (g.audit_issues || []).length > 0 ? `<div class="text-[10px] text-rose-600 dark:text-rose-400">${escapeHtml(g.audit_issues.join('; '))}</div>` : '';
          return `
            <tr>
              <td class="py-2 px-2 font-mono font-semibold text-indigo-600 dark:text-indigo-400">#${escapeHtml(g.invoice_number || g.fb_invoice_id)}${warnNote}</td>
              <td class="py-2 px-2 text-slate-500 dark:text-slate-400 whitespace-nowrap">${escapeHtml(g.create_date || '—')} <span class="text-[10px]">(due ${escapeHtml(g.due_date || '—')})</span></td>
              <td class="py-2 px-2">${codesHtml}</td>
              <td class="py-2 px-2 text-right font-medium text-slate-900 dark:text-white whitespace-nowrap">${Number(g.total_hours || 0).toFixed(2).replace(/\.00$/, '')}h • ${fmtMoney(g.total_amount || 0)}</td>
              <td class="py-2 px-2 uppercase text-[10px] font-semibold text-slate-600 dark:text-slate-300">${escapeHtml(g.status || 'draft')}</td>
              <td class="py-2 px-2 text-slate-500 dark:text-slate-400">${escapeHtml(g.created_by || '—')}</td>
              <td class="py-2 px-2 text-right">${gBadge}${issueNote}</td>
            </tr>
          `;
        }).join('') : '<tr><td colspan="7" class="py-4 text-center text-xs text-slate-400">No portal-generated invoices yet.</td></tr>';
      }
    }

    function formatUa(ua) {
      const s = String(ua || '');
      if (!s) return '—';
      let browser = 'Browser';
      if (/Edg\//i.test(s)) browser = 'Edge';
      else if (/Chrome\//i.test(s) && !/Chromium/i.test(s)) browser = 'Chrome';
      else if (/Firefox\//i.test(s)) browser = 'Firefox';
      else if (/Safari\//i.test(s) && !/Chrome/i.test(s)) browser = 'Safari';
      let os = '';
      if (/iPhone|iPad/i.test(s)) os = 'iOS';
      else if (/Android/i.test(s)) os = 'Android';
      else if (/Mac OS X|Macintosh/i.test(s)) os = 'macOS';
      else if (/Windows/i.test(s)) os = 'Windows';
      else if (/Linux/i.test(s)) os = 'Linux';
      return os ? `${browser} • ${os}` : browser;
    }

    function renderAccessLogs() {
      const tbody = document.getElementById('access-logs-tbody');
      if (!tbody || ROLE !== 'admin') return;
      const nonAdminOnly = Boolean(document.getElementById('toggle-access-nonadmin')?.checked);
      const logs = (STATE?.access_logs || []).filter(l => !nonAdminOnly || l.role !== 'admin');
      tbody.innerHTML = logs.length ? logs.map(l => {
        let when = escapeHtml(l.created_at || '—');
        if (l.created_at) {
          const dt = new Date(String(l.created_at).replace(' ', 'T') + 'Z');
          if (!isNaN(dt)) when = dt.toLocaleString([], { dateStyle: 'short', timeStyle: 'short' });
        }
        const evBadge = l.event_type === 'login'
          ? '<span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[10px] font-semibold uppercase">Login</span>'
          : '<span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 text-[10px] font-semibold uppercase">Visit</span>';
        const locHtml = l.location
          ? `<div class="text-slate-800 dark:text-slate-200 font-medium">${escapeHtml(l.location)}</div><div class="font-mono text-[11px] text-slate-500">${escapeHtml(l.ip_address || '—')}</div>`
          : `<span class="font-mono text-slate-600 dark:text-slate-300">${escapeHtml(l.ip_address || '—')}</span>`;
        return `
          <tr>
            <td class="py-2 px-2 text-slate-500 dark:text-slate-400 whitespace-nowrap">${when}</td>
            <td class="py-2 px-2">
              <div class="font-medium text-slate-900 dark:text-white">${escapeHtml(l.name || l.email)}</div>
              <div class="text-[11px] text-slate-500">${escapeHtml(l.email)}</div>
            </td>
            <td class="py-2 px-2"><span class="uppercase text-[10px] font-bold text-indigo-600 dark:text-indigo-400">${escapeHtml(l.role || '—')}</span></td>
            <td class="py-2 px-2">${evBadge}</td>
            <td class="py-2 px-2">${locHtml}</td>
            <td class="py-2 px-2 text-slate-600 dark:text-slate-400" title="${escapeHtml(l.user_agent || '')}">${escapeHtml(formatUa(l.user_agent))}</td>
          </tr>
        `;
      }).join('') : '<tr><td colspan="6" class="py-4 text-center text-xs text-slate-400">No access events recorded yet.</td></tr>';
    }

    function escapeHtml(str) {
      return String(str ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));
    }

    function toggleGoalExpand(btn) {
      const wrap = btn.closest('.goal-wrap');
      if (!wrap) return;
      const shortEl = wrap.querySelector('.goal-short');
      const fullEl = wrap.querySelector('.goal-full');
      if (!shortEl || !fullEl) return;
      const isExpanding = fullEl.classList.contains('hidden');
      shortEl.classList.toggle('hidden', isExpanding);
      fullEl.classList.toggle('hidden', !isExpanding);
      btn.textContent = isExpanding ? 'Show less' : 'Show more';
    }

    function renderGoalHtml(text, maxChars = 180) {
      const raw = String(text ?? '').trim();
      if (!raw) return '';
      const lineCount = raw.split(/\r?\n/).length;
      if (raw.length <= maxChars && lineCount <= 3) {
        return `<div class="text-xs text-slate-600 dark:text-slate-400 mt-0.5 max-w-md whitespace-pre-line [overflow-wrap:anywhere]">${escapeHtml(raw)}</div>`;
      }
      const compact = raw.replace(/\s+/g, ' ').trim();
      let preview = compact.slice(0, maxChars);
      if (compact.length > maxChars) {
        const lastSpace = preview.lastIndexOf(' ');
        if (lastSpace > maxChars * 0.6) preview = preview.slice(0, lastSpace);
        preview += '…';
      }
      return `
        <div class="goal-wrap text-xs text-slate-600 dark:text-slate-400 mt-0.5 max-w-md [overflow-wrap:anywhere]">
          <span class="goal-short">${escapeHtml(preview)}</span>
          <span class="goal-full hidden whitespace-pre-line">${escapeHtml(raw)}</span>
          <button type="button" onclick="toggleGoalExpand(this)" class="ml-1 text-[11px] font-medium text-indigo-600 dark:text-indigo-400 hover:underline">Show more</button>
        </div>
      `;
    }

    document.getElementById('intake-form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const payload = Object.fromEntries(fd.entries());
      const res = await fetch('/api.php?action=create_project', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (data.ok) {
        e.target.reset();
        toggleIntakeType('project');
        switchTab((payload.request_type === 'breakfix' || payload.request_type === 'task') ? 'tasks' : 'queue');
        loadDashboard();
      } else showToast(data.error || 'Error submitting project', 'error');
    });

    function openScoreModal(projOrId) {
      const p = typeof projOrId === 'object' ? projOrId : (STATE?.projects || []).find(x => Number(x.id) === Number(projOrId));
      if (!p) return;
      document.getElementById('score-id').value = p.id;
      document.getElementById('score-modal-title').textContent = `Score ${p.code}: ${p.title}`;
      document.getElementById('sc-rev').value = p.score_revenue || 2;
      document.getElementById('sc-spd').value = p.score_speed || 2;
      document.getElementById('sc-sav').value = p.score_savings || 2;
      document.getElementById('sc-cx').value  = p.score_cx || 2;
      document.getElementById('sc-upt').value = p.score_uptime || 2;
      document.getElementById('sc-hours').value = p.est_hours || 4;
      document.getElementById('score-modal').classList.remove('hidden');
    }
    function closeScoreModal() { document.getElementById('score-modal').classList.add('hidden'); }

    async function submitScore() {
      const payload = {
        id: document.getElementById('score-id').value,
        score_revenue: document.getElementById('sc-rev').value,
        score_speed: document.getElementById('sc-spd').value,
        score_savings: document.getElementById('sc-sav').value,
        score_cx: document.getElementById('sc-cx').value,
        score_uptime: document.getElementById('sc-upt').value,
        est_hours: document.getElementById('sc-hours').value
      };
      const res = await fetch('/api.php?action=score_project', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (data.ok) { closeScoreModal(); loadDashboard(); }
      else showToast(data.error || 'Failed to score', 'error');
    }

    function pad2(n) { return String(n).padStart(2, '0'); }

    function formatLocalDateInput(dt) {
      return `${dt.getFullYear()}-${pad2(dt.getMonth() + 1)}-${pad2(dt.getDate())}`;
    }

    function formatLocalTimeInput(dt) {
      return `${pad2(dt.getHours())}:${pad2(dt.getMinutes())}`;
    }

    function updateLogTimePreview() {
      const mins = Number(document.getElementById('log-time-minutes')?.value || 0);
      const badge = document.getElementById('log-time-badge');
      const preview = document.getElementById('log-time-hours-preview');
      if (mins > 0) {
        const hrs = Math.round((mins / 60) * 100) / 100;
        if (badge) badge.textContent = `+${mins}m`;
        if (preview) preview.textContent = `= ${hrs}h`;
      } else {
        if (badge) badge.textContent = 'Custom';
        if (preview) preview.textContent = '';
      }
    }

    function syncEndTimeFromMinutes() {
      const dateStr = document.getElementById('log-time-date')?.value;
      const startStr = document.getElementById('log-time-start')?.value;
      const mins = Number(document.getElementById('log-time-minutes')?.value || 0);
      const endInput = document.getElementById('log-time-end');
      if (dateStr && startStr && mins > 0 && endInput) {
        const startDt = new Date(`${dateStr}T${startStr}`);
        if (!isNaN(startDt)) {
          const endDt = new Date(startDt.getTime() + mins * 60000);
          endInput.value = formatLocalTimeInput(endDt);
        }
      }
      updateLogTimePreview();
    }

    function syncMinutesFromRange() {
      const dateStr = document.getElementById('log-time-date')?.value;
      const startStr = document.getElementById('log-time-start')?.value;
      const endStr = document.getElementById('log-time-end')?.value;
      const minsInput = document.getElementById('log-time-minutes');
      if (!dateStr || !startStr || !endStr || !minsInput) return;
      const startDt = new Date(`${dateStr}T${startStr}`);
      const endDt = new Date(`${dateStr}T${endStr}`);
      if (!isNaN(startDt) && !isNaN(endDt)) {
        let diffMins = Math.round((endDt.getTime() - startDt.getTime()) / 60000);
        if (diffMins <= 0) diffMins += 24 * 60;
        if (diffMins > 0) {
          minsInput.value = String(diffMins);
          updateLogTimePreview();
        }
      }
    }

    function logTime(projectId, hours) {
      const p = (STATE?.projects || []).find(x => Number(x.id) === Number(projectId));
      document.getElementById('log-time-project-id').value = String(projectId);
      const minsInput = document.getElementById('log-time-minutes');
      const noteInput = document.getElementById('log-time-note');
      const dateInput = document.getElementById('log-time-date');
      const startInput = document.getElementById('log-time-start');
      const endInput = document.getElementById('log-time-end');
      const now = new Date();
      if (hours === null || hours === undefined || hours === '') {
        minsInput.value = '';
        if (dateInput) dateInput.value = formatLocalDateInput(now);
        if (startInput) startInput.value = formatLocalTimeInput(now);
        if (endInput) endInput.value = '';
      } else {
        const mins = Math.round(Number(hours) * 60);
        minsInput.value = String(mins);
        const startDt = new Date(now.getTime() - mins * 60000);
        if (dateInput) dateInput.value = formatLocalDateInput(startDt);
        if (startInput) startInput.value = formatLocalTimeInput(startDt);
        if (endInput) endInput.value = formatLocalTimeInput(now);
      }
      document.getElementById('log-time-project-label').textContent = p ? `${p.code} — ${p.title}` : '';
      noteInput.value = 'Sprint development & testing';
      updateLogTimePreview();
      document.getElementById('log-time-modal').classList.remove('hidden');
      setTimeout(() => {
        if (!minsInput.value) minsInput.focus();
        else { noteInput.focus(); noteInput.select(); }
      }, 20);
    }

    function closeLogTimeModal() {
      document.getElementById('log-time-modal').classList.add('hidden');
    }

    async function submitLogTime(e) {
      e.preventDefault();
      const btn = document.getElementById('log-time-submit-btn');
      const projectId = Number(document.getElementById('log-time-project-id').value);
      const mins = Number(document.getElementById('log-time-minutes').value);
      if (!mins || mins <= 0) {
        showToast('Enter at least 1 minute.', 'error');
        return;
      }
      const dateStr = document.getElementById('log-time-date')?.value;
      const startStr = document.getElementById('log-time-start')?.value;
      let loggedAt = null;
      if (dateStr && startStr) {
        const localDt = new Date(`${dateStr}T${startStr}`);
        if (!isNaN(localDt)) {
          loggedAt = localDt.toISOString().slice(0, 19).replace('T', ' ');
        }
      }
      const hours = Math.round((mins / 60) * 10000) / 10000;
      const note = document.getElementById('log-time-note').value.trim() || 'Sprint development & testing';
      if (btn) { btn.disabled = true; btn.textContent = 'Logging...'; }
      try {
        const res = await fetch('/api.php?action=log_time', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ project_id: projectId, hours, note, ...(loggedAt ? { logged_at: loggedAt } : {}) })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to log time');
        closeLogTimeModal();
        await loadDashboard();
      } catch (err) {
        showToast(err.message || 'Failed to log time', 'error');
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Log Time'; }
      }
    }

    async function setStatus(id, status, deposit_status) {
      await fetch('/api.php?action=update_project_status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, status, deposit_status })
      });
      loadDashboard();
    }

    async function approveDeposit(id) {
      const ok = await appConfirm({
        title: 'Approve 50% Deposit',
        message: 'Confirm 50% upfront deposit authorization to move this project into the active queue?',
        confirmText: 'Approve Deposit'
      });
      if (!ok) return;
      await setStatus(id, 'active', 'paid');
    }

    async function triggerFreshBooksSync() {
      const btn = document.getElementById('sync-now-btn');
      const icon = document.getElementById('sync-now-icon');
      const label = document.getElementById('sync-now-text');
      if (btn) btn.disabled = true;
      if (icon) icon.classList.add('animate-spin');
      if (label) label.textContent = 'Syncing...';
      try {
        const res = await fetch('/api.php?action=sync_freshbooks', { method: 'POST' });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          showToast(data.error || 'FreshBooks sync failed.', 'error');
        } else if (data.throttled) {
          showToast(`Synced recently — next manual sync available in ${data.wait || 30}s.`, 'success');
        } else {
          await loadDashboard();
          showToast('FreshBooks invoices & time synced.', 'success');
        }
      } catch (e) {
        showToast('Network error while syncing with FreshBooks.', 'error');
      } finally {
        if (btn) btn.disabled = false;
        if (icon) icon.classList.remove('animate-spin');
        if (label) label.textContent = 'Sync Now';
      }
    }

    async function approveProject(id, code) {
      const ok = await appConfirm({
        title: `Approve ${code}`,
        message: `Approve ${code} and route it to the queue?`,
        confirmText: 'Approve'
      });
      if (!ok) return;
      const res = await fetch('/api.php?action=approve_project', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await res.json();
      if (data.ok) loadDashboard();
      else showToast(data.error || 'Failed to approve', 'error');
    }

    let settingsStatusTimer = null;
    async function saveSettings() {
      const btn = document.getElementById('save-settings-btn');
      const statusEl = document.getElementById('admin-settings-status');
      if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
      if (statusEl) statusEl.classList.add('hidden');
      try {
        const res = await fetch('/api.php?action=update_settings', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            wip_cap_usd: document.getElementById('admin-wip-cap').value,
            default_rate_usd: document.getElementById('admin-default-rate').value,
            billing_notify_email: document.getElementById('admin-billing-email').value,
            overdue_lock: document.getElementById('admin-overdue-lock').checked,
            email_notifications_enabled: document.getElementById('admin-email-notifications').checked
          })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to save settings');
        await loadDashboard();
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300';
          statusEl.textContent = '✓ Guardrail settings saved.';
          clearTimeout(settingsStatusTimer);
          settingsStatusTimer = setTimeout(() => statusEl.classList.add('hidden'), 4000);
        }
      } catch (err) {
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300';
          statusEl.textContent = err.message || 'Failed to save settings.';
        }
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Save Guardrail Settings'; }
      }
    }

    async function sendTestEmail() {
      const btn = document.getElementById('send-test-email-btn');
      const statusEl = document.getElementById('admin-settings-status');
      if (btn) { btn.disabled = true; btn.textContent = 'Sending...'; }
      if (statusEl) statusEl.classList.add('hidden');
      try {
        const res = await fetch('/api.php?action=send_test_email', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({})
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          throw new Error(data.error || 'Failed to send test email');
        }
        const msg = `Test email sent to ${data.to}.`;
        showToast(msg, 'success');
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300';
          statusEl.textContent = `✓ ${msg}`;
          clearTimeout(settingsStatusTimer);
          settingsStatusTimer = setTimeout(() => statusEl.classList.add('hidden'), 5000);
        }
      } catch (err) {
        const msg = err.message || 'Failed to send test email';
        showToast(msg, 'error');
        if (statusEl) {
          statusEl.className = 'text-xs font-medium rounded-lg px-3 py-2 bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300';
          statusEl.textContent = msg;
        }
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Send Test Email'; }
      }
    }

    document.getElementById('user-form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const payload = Object.fromEntries(fd.entries());
      payload.active = 1;
      const res = await fetch('/api.php?action=save_user', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (data.ok) { e.target.reset(); loadDashboard(); }
      else showToast(data.error || 'Error saving user', 'error');
    });

    async function changeUserRole(userId, newRole) {
      const u = (STATE?.users || []).find(x => Number(x.id) === Number(userId));
      if (!u || u.role === newRole) return;
      const res = await fetch('/api.php?action=save_user', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email: u.email, name: u.name, role: newRole, active: Number(u.active) ? 1 : 0 })
      });
      const data = await res.json();
      if (data.ok) {
        showToast(`Updated ${u.name} to ${newRole.toUpperCase()}.`, 'success');
        loadDashboard();
      } else {
        showToast(data.error || 'Failed to update role', 'error');
        loadDashboard();
      }
    }

    async function toggleUser(userOrId) {
      const u = typeof userOrId === 'object' ? userOrId : (STATE?.users || []).find(x => Number(x.id) === Number(userOrId));
      if (!u) return;
      await fetch('/api.php?action=save_user', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email: u.email, name: u.name, role: u.role, active: Number(u.active) ? 0 : 1 })
      });
      loadDashboard();
    }

    async function logout() {
      await fetch('/auth_google.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'logout' })
      });
      window.location.reload();
    }

    loadDashboard();
  </script>
<?php endif; ?>
  <!-- EDIT PROJECT & CHANGE LOG MODAL -->
  <div id="edit-modal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Project <span id="edit-modal-code" class="font-mono text-indigo-600 dark:text-indigo-400"></span></h3>
          <p class="text-xs text-slate-500">All changes are automatically recorded in the audit log below.</p>
        </div>
        <button onclick="closeEditModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>

      <form id="edit-project-form" onsubmit="submitEditProject(event)" class="space-y-3">
        <input type="hidden" id="edit-id" />
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
          <div class="md:col-span-2">
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Project Title</label>
            <input type="text" id="edit-title" required class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Entity</label>
            <select id="edit-entity" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white">
              <option value="ICSC">ICSC</option>
              <option value="Three Lanterns">Three Lanterns</option>
              <option value="Both">Both</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Request Type</label>
            <select id="edit-request-type" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white">
              <option value="project">ROI Project</option>
              <option value="task">Task</option>
              <option value="breakfix">Break / Fix</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Status</label>
            <select id="edit-status" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white">
              <option value="intake">Intake</option>
              <option value="pending_approval">Pending Approval</option>
              <option value="active">Active</option>
              <option value="backlog">Backlog</option>
              <option value="waiting_deposit">Waiting Deposit</option>
              <?php if ($user['role'] === 'admin'): ?>
              <option value="completed">Completed</option>
              <option value="billed">Billed</option>
              <option value="non_billable">Non-Billable</option>
              <?php endif; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Requested By</label>
            <input type="text" id="edit-requested-by" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Estimated Hours</label>
            <input type="number" step="0.01" min="0" id="edit-est-hours" oninput="updateEditCostPreview()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
          </div>
          <?php if ($user['role'] !== 'operations'): ?>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Hourly Rate ($) <span id="edit-cost-preview" class="text-indigo-600 dark:text-indigo-400 font-semibold ml-1"></span></label>
            <input type="number" step="1" min="0" id="edit-hourly-rate" oninput="updateEditCostPreview()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
          </div>
          <?php endif; ?>
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Problem / Business Goal</label>
          <textarea id="edit-problem-goal" rows="3" required class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white"></textarea>
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Scope & Deliverables</label>
          <textarea id="edit-scope-details" rows="4" placeholder="- Deliverable 1&#10;- Deliverable 2" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white"></textarea>
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Change Log Note (optional)</label>
          <input type="text" id="edit-note" placeholder="e.g., Added Splynx webhook deliverable after scope call with Curtis" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="closeEditModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Cancel</button>
          <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold">Save Changes & Log</button>
        </div>
      </form>

      <div class="border-t border-slate-200 dark:border-slate-800 pt-3">
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Edit & Activity History</h4>
        <div id="edit-logs-list" class="space-y-2 max-h-48 overflow-y-auto text-xs">
          <div class="text-slate-400 italic">Loading history...</div>
        </div>
      </div>
    </div>
  </div>

  <script>
    async function openEditModal(projOrId) {
      const p = typeof projOrId === 'object' ? projOrId : (STATE?.projects || []).find(x => Number(x.id) === Number(projOrId));
      if (!p) return;
      document.getElementById('edit-id').value = p.id;
      document.getElementById('edit-modal-code').textContent = p.code;
      document.getElementById('edit-title').value = p.title || '';
      document.getElementById('edit-request-type').value = p.request_type || 'project';
      document.getElementById('edit-status').value = p.status || 'intake';
      document.getElementById('edit-entity').value = p.entity || 'ICSC';
      document.getElementById('edit-requested-by').value = p.requested_by || '';
      document.getElementById('edit-est-hours').value = p.est_hours ?? 0;
      const rateInput = document.getElementById('edit-hourly-rate');
      if (rateInput) rateInput.value = p.hourly_rate ?? 90;
      document.getElementById('edit-problem-goal').value = p.problem_goal || '';
      document.getElementById('edit-scope-details').value = p.scope_details || '';
      document.getElementById('edit-note').value = '';
      updateEditCostPreview();
      document.getElementById('edit-modal').classList.remove('hidden');

      const logBox = document.getElementById('edit-logs-list');
      logBox.innerHTML = '<div class="text-slate-400 italic">Loading history...</div>';
      try {
        const res = await fetch(`/api.php?action=project_logs&project_id=${Number(p.id)}`);
        const data = await res.json();
        const logs = data.logs || [];
        if (!logs.length) {
          logBox.innerHTML = '<div class="text-slate-400 italic">No edits logged yet.</div>';
        } else {
          logBox.innerHTML = logs.map(l => {
            let when = `${escapeHtml(l.created_at)} UTC`;
            if (l.created_at) {
              const dt = new Date(String(l.created_at).replace(' ', 'T') + 'Z');
              if (!isNaN(dt)) when = dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
            }
            return `
            <div class="rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 p-2.5">
              <div class="flex items-center justify-between text-[11px] text-slate-500 mb-0.5">
                <span class="font-semibold text-slate-700 dark:text-slate-300">${escapeHtml(l.user_name)}</span>
                <span>${when}</span>
              </div>
              <div class="text-slate-800 dark:text-slate-200">${escapeHtml(l.summary)}</div>
              ${l.note ? `<div class="text-indigo-600 dark:text-indigo-400 mt-0.5 whitespace-pre-line [overflow-wrap:anywhere]">Note: ${escapeHtml(l.note)}</div>` : ''}
            </div>
          `;
          }).join('');
        }
      } catch (err) {
        logBox.innerHTML = '<div class="text-rose-500">Unable to load history.</div>';
      }
    }

    function updateEditCostPreview() {
      const el = document.getElementById('edit-cost-preview');
      if (!el || ROLE === 'operations') return;
      const hrs = Number(document.getElementById('edit-est-hours')?.value || 0);
      const rate = Number(document.getElementById('edit-hourly-rate')?.value || 0);
      el.textContent = `• Est. ${fmtMoney(hrs * rate)}`;
    }

    function closeEditModal() {
      document.getElementById('edit-modal').classList.add('hidden');
    }

    async function submitEditProject(e) {
      e.preventDefault();
      const rateEl = document.getElementById('edit-hourly-rate');
      const payload = {
        id: Number(document.getElementById('edit-id').value),
        title: document.getElementById('edit-title').value,
        request_type: document.getElementById('edit-request-type').value,
        status: document.getElementById('edit-status').value,
        entity: document.getElementById('edit-entity').value,
        requested_by: document.getElementById('edit-requested-by').value,
        est_hours: Number(document.getElementById('edit-est-hours').value),
        ...(rateEl ? { hourly_rate: Number(rateEl.value) } : {}),
        problem_goal: document.getElementById('edit-problem-goal').value,
        scope_details: document.getElementById('edit-scope-details').value,
        edit_note: document.getElementById('edit-note').value
      };
      const res = await fetch('/api.php?action=edit_project', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (data.ok) {
        closeEditModal();
        loadDashboard();
      } else {
        showToast(data.error || 'Failed to save changes', 'error');
      }
    }
  </script>
  <!-- INVOICE DETAILS MODAL -->
  <div id="invoice-modal" onclick="if(event.target===this) closeInvoiceModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Invoice <span id="inv-modal-num" class="font-mono text-indigo-600 dark:text-indigo-400"></span></h3>
          <p id="inv-modal-dates" class="text-xs text-slate-500 mt-0.5"></p>
        </div>
        <button type="button" onclick="closeInvoiceModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>

      <div class="grid grid-cols-3 gap-3 bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl p-3 text-xs">
        <div>
          <span class="text-slate-500 block">Status</span>
          <span id="inv-modal-status" class="font-bold uppercase text-slate-900 dark:text-white"></span>
        </div>
        <div>
          <span class="text-slate-500 block">Invoice Total</span>
          <span id="inv-modal-total" class="font-bold text-slate-900 dark:text-white"></span>
        </div>
        <div>
          <span class="text-slate-500 block">Balance Due</span>
          <span id="inv-modal-outstanding" class="font-bold"></span>
        </div>
      </div>

      <div>
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Line Items</h4>
        <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase text-slate-500">
                <th class="py-2 px-3">Item / Description</th>
                <th class="py-2 px-3 text-right">Qty</th>
                <th class="py-2 px-3 text-right">Rate</th>
                <th class="py-2 px-3 text-right">Amount</th>
              </tr>
            </thead>
            <tbody id="inv-modal-lines" class="divide-y divide-slate-200 dark:divide-slate-800"></tbody>
          </table>
        </div>
      </div>

      <div id="inv-modal-notes-wrap" class="hidden">
        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Notes</h4>
        <div id="inv-modal-notes" class="text-xs text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-lg p-3 whitespace-pre-line"></div>
      </div>

      <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
        <?php if ($user['role'] === 'admin'): ?>
        <button type="button" id="inv-modal-writeoff-btn" class="mr-auto px-3.5 py-1.5 rounded-lg border text-xs font-medium transition-colors"></button>
        <button type="button" id="inv-modal-send-btn" class="hidden px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">Send Invoice</button>
        <?php endif; ?>
        <button type="button" onclick="closeInvoiceModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Close</button>
        <a id="inv-modal-pay-link" href="#" target="_blank" rel="noopener" class="hidden px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold">Open / Pay in FreshBooks</a>
      </div>
    </div>
  </div>

  <script>
    function openInvoiceModal(invId) {
      const inv = (STATE.invoices || []).find(i => Number(i.id) === Number(invId));
      if (!inv) return;

      document.getElementById('inv-modal-num').textContent = inv.invoice_number || inv.fb_invoice_id || '';
      let invSyncedText = '';
      if (inv.updated_at) {
        const sdt = new Date(String(inv.updated_at).replace(' ', 'T') + 'Z');
        invSyncedText = isNaN(sdt) ? `${inv.updated_at} UTC` : sdt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
      }
      document.getElementById('inv-modal-dates').textContent = `Issued: ${inv.create_date || '—'}  •  Due: ${inv.due_date || '—'}${invSyncedText ? `  •  Last synced: ${invSyncedText}` : ''}`;
      const isWo = Number(inv.written_off) === 1;
      document.getElementById('inv-modal-status').textContent = (inv.status === 'pending' ? 'payment pending' : (inv.status || 'draft')) + (isWo ? ' (WRITTEN OFF)' : '');
      document.getElementById('inv-modal-total').textContent = fmtMoney(inv.amount || 0);

      const outEl = document.getElementById('inv-modal-outstanding');
      const outVal = Number(inv.outstanding || 0);
      outEl.textContent = fmtMoney(outVal);
      outEl.className = outVal > 0 ? 'font-bold text-rose-600 dark:text-rose-400' : 'font-bold text-emerald-600 dark:text-emerald-400';

      let lines = [];
      try {
        lines = typeof inv.lines_json === 'string' ? JSON.parse(inv.lines_json || '[]') : (inv.lines_json || []);
      } catch (e) {
        lines = [];
      }

      const linesBody = document.getElementById('inv-modal-lines');
      if (Array.isArray(lines) && lines.length) {
        linesBody.innerHTML = lines.map(ln => {
          const title = ln.name || ln.description || ln.task || 'Line item';
          const desc = (ln.name && ln.description && ln.name !== ln.description) ? ln.description : '';
          const qty = ln.qty ?? ln.quantity ?? 1;
          const unitCost = typeof ln.unit_cost === 'object' ? (ln.unit_cost?.amount ?? 0) : (ln.unit_cost ?? ln.rate ?? 0);
          const lineTotal = typeof ln.amount === 'object' ? (ln.amount?.amount ?? (qty * unitCost)) : (ln.amount ?? (qty * unitCost));
          return `
            <tr>
              <td class="py-2.5 px-3 text-slate-800 dark:text-slate-200">
                <div class="font-medium">${escapeHtml(String(title))}</div>
                ${desc ? `<div class="text-[11px] text-slate-500 mt-0.5 whitespace-pre-line">${escapeHtml(String(desc))}</div>` : ''}
              </td>
              <td class="py-2.5 px-3 text-right text-slate-600 dark:text-slate-400">${escapeHtml(String(qty))}</td>
              <td class="py-2.5 px-3 text-right text-slate-600 dark:text-slate-400">${fmtMoney(unitCost)}</td>
              <td class="py-2.5 px-3 text-right font-medium text-slate-900 dark:text-white">${fmtMoney(lineTotal)}</td>
            </tr>
          `;
        }).join('');
      } else {
        linesBody.innerHTML = '<tr><td colspan="4" class="py-4 px-3 text-center text-slate-400 italic">No line item breakdown synced for this invoice.</td></tr>';
      }

      const notesWrap = document.getElementById('inv-modal-notes-wrap');
      const notesEl = document.getElementById('inv-modal-notes');
      if (inv.notes && String(inv.notes).trim()) {
        notesEl.textContent = inv.notes;
        notesWrap.classList.remove('hidden');
      } else {
        notesWrap.classList.add('hidden');
      }

      const payLink = document.getElementById('inv-modal-pay-link');
      if (!isWo && inv.payment_url && !['pending', 'paid'].includes(inv.status)) {
        payLink.href = inv.payment_url;
        payLink.classList.remove('hidden');
      } else {
        payLink.classList.add('hidden');
      }

      const woBtn = document.getElementById('inv-modal-writeoff-btn');
      if (woBtn) {
        woBtn.textContent = isWo ? 'Restore Invoice' : 'Write Off / Exclude';
        woBtn.className = isWo
          ? 'mr-auto px-3.5 py-1.5 rounded-lg border border-emerald-300 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 text-xs font-medium transition-colors'
          : 'mr-auto px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-medium transition-colors';
        woBtn.onclick = () => toggleInvoiceWriteOff(Number(inv.id), isWo ? 0 : 1);
      }

      const sendBtn = document.getElementById('inv-modal-send-btn');
      if (sendBtn) {
        if (ROLE === 'admin' && !isWo) {
          sendBtn.textContent = inv.status === 'draft' ? 'Send Invoice' : 'Send / Copy Link';
          sendBtn.onclick = () => { closeInvoiceModal(); openSendInvoiceModal(Number(inv.id)); };
          sendBtn.classList.remove('hidden');
        } else {
          sendBtn.classList.add('hidden');
        }
      }

      document.getElementById('invoice-modal').classList.remove('hidden');
    }

    function closeInvoiceModal() {
      document.getElementById('invoice-modal').classList.add('hidden');
    }

    async function toggleInvoiceWriteOff(id, writeOff) {
      if (writeOff === 1) {
        const ok = await appConfirm({
          title: 'Write Off / Exclude Invoice',
          message: 'Exclude this invoice from Open Balance, Projected Cash Flow, Billing Audit, and Overdue Billing Hold? It will stay hidden by default and persist across FreshBooks syncs.',
          confirmText: 'Write Off'
        });
        if (!ok) return;
      }
      try {
        await api('toggle_invoice_writeoff', { method: 'POST', body: JSON.stringify({ id, written_off: writeOff }) });
        closeInvoiceModal();
        await loadDashboard();
        showToast(writeOff === 1 ? 'Invoice written off and excluded from totals.' : 'Invoice restored to active totals.', 'success');
      } catch (err) {
        showToast(err.message || 'Failed to update invoice write-off status.', 'error');
      }
    }
  </script>
  <!-- LOG TIME MODAL -->
  <div id="log-time-modal" onclick="if(event.target===this) closeLogTimeModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <form onsubmit="submitLogTime(event)" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <div class="flex items-center gap-2">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Log Time</h3>
            <span id="log-time-badge" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800"></span>
          </div>
          <p id="log-time-project-label" class="text-xs text-slate-500 mt-0.5 truncate max-w-sm"></p>
        </div>
        <button type="button" onclick="closeLogTimeModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>
      <input type="hidden" id="log-time-project-id" />
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div>
          <label for="log-time-date" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Date</label>
          <input type="date" id="log-time-date" required onchange="syncMinutesFromRange()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500" />
        </div>
        <div>
          <label for="log-time-start" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Start Time</label>
          <input type="time" id="log-time-start" required onchange="syncMinutesFromRange()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500" />
        </div>
        <div>
          <label for="log-time-end" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">End Time <span class="text-slate-400 font-normal">(optional)</span></label>
          <input type="time" id="log-time-end" onchange="syncMinutesFromRange()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500" />
        </div>
      </div>
      <div>
        <label for="log-time-minutes" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Minutes <span id="log-time-hours-preview" class="text-indigo-600 dark:text-indigo-400 font-semibold ml-1"></span></label>
        <input type="number" id="log-time-minutes" min="1" step="1" required placeholder="e.g., 5, 8, 15, 30" oninput="syncEndTimeFromMinutes()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500" />
      </div>
      <div>
        <label for="log-time-note" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Work Note</label>
        <textarea id="log-time-note" rows="5" required placeholder="Describe what was completed (supports multiple lines)..." class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 resize-y"></textarea>
      </div>
      <div class="flex justify-end gap-2 pt-1">
        <button type="button" onclick="closeLogTimeModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Cancel</button>
        <button id="log-time-submit-btn" type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold">Log Time</button>
      </div>
    </form>
  </div>

  <!-- APP CONFIRMATION MODAL -->
  <div id="confirm-modal" onclick="if(event.target===this) resolveAppConfirm(false)" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between">
        <h3 id="confirm-modal-title" class="text-base font-bold text-slate-900 dark:text-white">Confirm Action</h3>
        <button type="button" onclick="resolveAppConfirm(false)" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>
      <p id="confirm-modal-message" class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed"></p>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="resolveAppConfirm(false)" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Cancel</button>
        <button id="confirm-modal-ok" type="button" onclick="resolveAppConfirm(true)" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold">Confirm</button>
      </div>
    </div>
  </div>

  <!-- APP TOAST NOTICE -->
  <div id="app-toast" class="hidden fixed bottom-5 right-5 z-50 max-w-sm rounded-xl border px-4 py-3 shadow-lg text-xs font-medium flex items-center gap-3"></div>

  <script>
    let confirmResolver = null;
    function appConfirm({ title = 'Confirm', message = '', confirmText = 'Confirm' }) {
      return new Promise(resolve => {
        confirmResolver = resolve;
        document.getElementById('confirm-modal-title').textContent = title;
        document.getElementById('confirm-modal-message').textContent = message;
        document.getElementById('confirm-modal-ok').textContent = confirmText;
        document.getElementById('confirm-modal').classList.remove('hidden');
        setTimeout(() => document.getElementById('confirm-modal-ok')?.focus(), 20);
      });
    }
    function resolveAppConfirm(val) {
      document.getElementById('confirm-modal').classList.add('hidden');
      if (confirmResolver) { const r = confirmResolver; confirmResolver = null; r(val); }
    }

    let toastTimer = null;
    function showToast(message, type = 'error') {
      const el = document.getElementById('app-toast');
      if (!el) return;
      const cls = type === 'success'
        ? 'bg-emerald-50 dark:bg-emerald-950/95 border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200'
        : 'bg-rose-50 dark:bg-rose-950/95 border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200';
      el.className = `fixed bottom-5 right-5 z-50 max-w-sm rounded-xl border px-4 py-3 shadow-lg text-xs font-medium flex items-center gap-3 ${cls}`;
      el.innerHTML = `<span>${escapeHtml(message)}</span><button type="button" onclick="this.parentElement.classList.add('hidden')" class="opacity-70 hover:opacity-100 font-bold">&times;</button>`;
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => el.classList.add('hidden'), 5000);
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeLogTimeModal();
        closeEditModal();
        closeScoreModal();
        closeInvoiceModal();
        closeSendInvoiceModal();
        closeGenerateInvoiceModal();
        closeQuickLogModal();
        closeResolveClientActionModal();
        closeEditClientActionModal();
        closePasskeysModal();
        resolveAppConfirm(false);
      }
    });
  </script>

  <!-- RESOLVE CLIENT ACTION MODAL -->
  <div id="client-action-resolve-modal" onclick="if(event.target===this) closeResolveClientActionModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <form onsubmit="submitResolveClientAction(event)" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Mark Client Action Done</h3>
          <p id="ca-resolve-title" class="text-xs text-slate-500 mt-0.5 truncate max-w-xs"></p>
        </div>
        <button type="button" onclick="closeResolveClientActionModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>
      <input type="hidden" id="ca-resolve-id" />
      <div>
        <label for="ca-resolve-note" class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Resolution Note (optional)</label>
        <textarea id="ca-resolve-note" rows="3" placeholder="e.g., Added $250 to eNom account — ready for domain transfers" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
      </div>
      <div class="flex justify-end gap-2 pt-1">
        <button type="button" onclick="closeResolveClientActionModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Cancel</button>
        <button id="ca-resolve-btn" type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-semibold">Mark Resolved</button>
      </div>
    </form>
  </div>

  <!-- EDIT CLIENT ACTION MODAL -->
  <div id="client-action-edit-modal" onclick="if(event.target===this) closeEditClientActionModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <form onsubmit="submitEditClientAction(event)" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Client Action Item</h3>
        <button type="button" onclick="closeEditClientActionModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>
      <input type="hidden" id="ca-edit-id" />
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="sm:col-span-2">
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Action Needed *</label>
          <input type="text" id="ca-edit-title" required class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Entity</label>
          <select id="ca-edit-entity" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white">
            <option value="ICSC">ICSC</option>
            <option value="Three Lanterns">Three Lanterns</option>
            <option value="Both">Both</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Waiting On (optional)</label>
          <input type="text" id="ca-edit-waiting-on" placeholder="e.g., Curtis, Billing" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white" />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Linked Project / Task</label>
          <select id="ca-edit-project-id" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white"></select>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Status</label>
          <select id="ca-edit-status" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white">
            <option value="open">Waiting on Client</option>
            <option value="resolved">Resolved</option>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Details / Instructions</label>
          <textarea id="ca-edit-details" rows="3" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-1.5 text-sm text-slate-900 dark:text-white"></textarea>
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-1">
        <button type="button" onclick="closeEditClientActionModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Cancel</button>
        <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold">Save Changes</button>
      </div>
    </form>
  </div>

  <script>
    document.getElementById('client-action-form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const btn = document.getElementById('ca-submit-btn');
      const payload = {
        title: document.getElementById('ca-title').value.trim(),
        entity: document.getElementById('ca-entity').value,
        project_id: document.getElementById('ca-project-id').value || null,
        waiting_on: document.getElementById('ca-waiting-on').value.trim(),
        details: document.getElementById('ca-details').value.trim()
      };
      if (btn) { btn.disabled = true; btn.textContent = 'Posting...'; }
      try {
        const res = await fetch('/api.php?action=create_client_action', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to post client action');
        e.target.reset();
        await loadDashboard();
        showToast('Client action item posted.', 'success');
      } catch (err) {
        showToast(err.message || 'Failed to post client action', 'error');
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Post Client Action'; }
      }
    });

    function openResolveClientActionModal(id) {
      const item = (STATE?.client_actions || []).find(x => Number(x.id) === Number(id));
      if (!item) return;
      document.getElementById('ca-resolve-id').value = String(item.id);
      document.getElementById('ca-resolve-title').textContent = item.title || '';
      document.getElementById('ca-resolve-note').value = item.client_note || '';
      document.getElementById('client-action-resolve-modal').classList.remove('hidden');
      setTimeout(() => document.getElementById('ca-resolve-note')?.focus(), 20);
    }
    function closeResolveClientActionModal() {
      document.getElementById('client-action-resolve-modal')?.classList.add('hidden');
    }

    async function submitResolveClientAction(e) {
      e.preventDefault();
      const btn = document.getElementById('ca-resolve-btn');
      const id = Number(document.getElementById('ca-resolve-id').value);
      const client_note = document.getElementById('ca-resolve-note').value.trim();
      if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
      try {
        const res = await fetch('/api.php?action=resolve_client_action', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id, status: 'resolved', client_note })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to mark resolved');
        closeResolveClientActionModal();
        await loadDashboard();
      } catch (err) {
        showToast(err.message || 'Failed to mark resolved', 'error');
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Mark Resolved'; }
      }
    }

    async function reopenClientAction(id) {
      const res = await fetch('/api.php?action=resolve_client_action', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, status: 'open' })
      });
      const data = await res.json();
      if (data.ok) loadDashboard();
      else showToast(data.error || 'Failed to reopen', 'error');
    }

    function openEditClientActionModal(id) {
      const item = (STATE?.client_actions || []).find(x => Number(x.id) === Number(id));
      if (!item) return;
      document.getElementById('ca-edit-id').value = String(item.id);
      document.getElementById('ca-edit-title').value = item.title || '';
      document.getElementById('ca-edit-entity').value = item.entity || 'ICSC';
      document.getElementById('ca-edit-waiting-on').value = item.waiting_on || '';
      document.getElementById('ca-edit-status').value = item.status || 'open';
      document.getElementById('ca-edit-details').value = item.details || '';
      const projSelect = document.getElementById('ca-edit-project-id');
      if (projSelect) {
        const opts = ['<option value="">None / General</option>'].concat(
          (STATE?.projects || []).map(p => `<option value="${Number(p.id)}">${escapeHtml(p.code)} — ${escapeHtml(p.title)}</option>`)
        );
        projSelect.innerHTML = opts.join('');
        projSelect.value = item.project_id ? String(item.project_id) : '';
      }
      document.getElementById('client-action-edit-modal').classList.remove('hidden');
    }
    function closeEditClientActionModal() {
      document.getElementById('client-action-edit-modal')?.classList.add('hidden');
    }

    async function submitEditClientAction(e) {
      e.preventDefault();
      const payload = {
        id: Number(document.getElementById('ca-edit-id').value),
        title: document.getElementById('ca-edit-title').value.trim(),
        entity: document.getElementById('ca-edit-entity').value,
        waiting_on: document.getElementById('ca-edit-waiting-on').value.trim(),
        project_id: document.getElementById('ca-edit-project-id').value || null,
        status: document.getElementById('ca-edit-status').value,
        details: document.getElementById('ca-edit-details').value.trim()
      };
      const res = await fetch('/api.php?action=update_client_action', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (data.ok) {
        closeEditClientActionModal();
        loadDashboard();
      } else {
        showToast(data.error || 'Failed to update action item', 'error');
      }
    }

    async function deleteClientAction(id, title) {
      const ok = await appConfirm({
        title: 'Delete Client Action',
        message: `Remove "${title}" from the Waiting on Client list?`,
        confirmText: 'Delete'
      });
      if (!ok) return;
      const res = await fetch('/api.php?action=delete_client_action', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await res.json();
      if (data.ok) loadDashboard();
      else showToast(data.error || 'Failed to delete action item', 'error');
    }
  </script>
  <!-- PASSKEYS MODAL -->
  <div id="passkeys-modal" onclick="if(event.target===this) closePasskeysModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">🔑 Passkeys</h3>
          <p class="text-xs text-slate-500 mt-0.5">Sign in with Touch ID, Face ID, Windows Hello, or a hardware security key.</p>
        </div>
        <button type="button" onclick="closePasskeysModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>

      <form onsubmit="registerPasskey(event)" class="flex flex-col sm:flex-row gap-2">
        <input type="text" id="passkey-label-input" placeholder="Device name (e.g., MacBook Touch ID)" class="flex-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500" />
        <button id="passkey-add-btn" type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white text-xs font-semibold whitespace-nowrap">+ Register Passkey</button>
      </form>

      <div id="passkeys-unsupported" class="hidden text-xs text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 rounded-lg px-3 py-2">
        Passkeys require HTTPS (or localhost) and a WebAuthn-capable browser.
      </div>

      <div id="passkeys-list" class="space-y-2 max-h-60 overflow-y-auto text-xs">
        <div class="text-slate-400 italic">Loading passkeys...</div>
      </div>

      <div class="flex justify-end pt-2 border-t border-slate-200 dark:border-slate-800">
        <button type="button" onclick="closePasskeysModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300">Close</button>
      </div>
    </div>
  </div>

  <script>
    function pkB64uToBuf(b64u) {
      const pad = b64u.length % 4 ? '='.repeat(4 - (b64u.length % 4)) : '';
      const bin = atob((b64u + pad).replace(/-/g, '+').replace(/_/g, '/'));
      return Uint8Array.from(bin, c => c.charCodeAt(0)).buffer;
    }
    function pkBufToB64u(buf) {
      const bytes = new Uint8Array(buf);
      let bin = '';
      for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
      return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    function openPasskeysModal() {
      const modal = document.getElementById('passkeys-modal');
      if (!modal) return;
      const supported = Boolean(window.PublicKeyCredential && window.isSecureContext);
      document.getElementById('passkeys-unsupported')?.classList.toggle('hidden', supported);
      const addBtn = document.getElementById('passkey-add-btn');
      if (addBtn) addBtn.disabled = !supported;
      modal.classList.remove('hidden');
      loadPasskeys();
    }
    function closePasskeysModal() {
      document.getElementById('passkeys-modal')?.classList.add('hidden');
    }

    async function loadPasskeys() {
      const box = document.getElementById('passkeys-list');
      if (!box) return;
      box.innerHTML = '<div class="text-slate-400 italic">Loading passkeys...</div>';
      try {
        const res = await fetch('/passkey.php?action=list');
        const data = await res.json();
        const items = data.passkeys || [];
        if (!items.length) {
          box.innerHTML = '<div class="text-slate-400 italic py-2">No passkeys registered yet. Add one above to sign in without Google SSO.</div>';
          return;
        }
        box.innerHTML = items.map(pk => {
          const fmtDt = (s) => {
            if (!s) return 'Never';
            const dt = new Date(String(s).replace(' ', 'T') + 'Z');
            return isNaN(dt) ? escapeHtml(s) : dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
          };
          return `
            <div class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 px-3 py-2.5">
              <div>
                <div class="font-semibold text-slate-900 dark:text-white">${escapeHtml(pk.label || 'Passkey')}</div>
                <div class="text-[11px] text-slate-500">Added ${fmtDt(pk.created_at)} &bull; Last used: ${fmtDt(pk.last_used_at)}</div>
              </div>
              <button type="button" onclick="deletePasskey(${Number(pk.id)}, '${escapeHtml(pk.label || 'Passkey').replace(/'/g, "\\'")}')" class="px-2.5 py-1 rounded bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-[11px]">Remove</button>
            </div>
          `;
        }).join('');
      } catch (err) {
        box.innerHTML = '<div class="text-rose-500">Unable to load passkeys.</div>';
      }
    }

    async function registerPasskey(e) {
      e.preventDefault();
      if (!window.PublicKeyCredential || !window.isSecureContext) {
        showToast('Passkeys require HTTPS or localhost.', 'error');
        return;
      }
      const btn = document.getElementById('passkey-add-btn');
      const labelEl = document.getElementById('passkey-label-input');
      const label = (labelEl?.value || '').trim() || (navigator.platform || 'Passkey');
      if (btn) { btn.disabled = true; btn.textContent = 'Waiting for device...'; }
      try {
        const optRes = await fetch('/passkey.php?action=register_options', { method: 'POST' });
        const optData = await optRes.json();
        if (!optRes.ok || !optData.ok) throw new Error(optData.error || 'Failed to start passkey registration');
        const opts = optData.options;
        opts.challenge = pkB64uToBuf(opts.challenge);
        opts.user.id = pkB64uToBuf(opts.user.id);
        if (Array.isArray(opts.excludeCredentials)) {
          opts.excludeCredentials = opts.excludeCredentials.map(c => ({ ...c, id: pkB64uToBuf(c.id) }));
        }

        const cred = await navigator.credentials.create({ publicKey: opts });
        if (!cred) throw new Error('Passkey creation cancelled');

        const transports = typeof cred.response.getTransports === 'function' ? cred.response.getTransports() : [];
        const verRes = await fetch('/passkey.php?action=register_verify', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            label,
            clientDataJSON: pkBufToB64u(cred.response.clientDataJSON),
            attestationObject: pkBufToB64u(cred.response.attestationObject),
            transports
          })
        });
        const verData = await verRes.json();
        if (!verRes.ok || !verData.ok) throw new Error(verData.error || 'Failed to save passkey');
        if (labelEl) labelEl.value = '';
        showToast('Passkey registered! You can now sign in with it.', 'success');
        await loadPasskeys();
      } catch (err) {
        if (err.name === 'InvalidStateError') {
          showToast('This device already has a passkey registered for your account.', 'error');
        } else if (err.name === 'NotAllowedError') {
          showToast('Passkey registration was cancelled.', 'error');
        } else {
          showToast(err.message || 'Passkey registration failed', 'error');
        }
      } finally {
        if (btn) { btn.disabled = false; btn.textContent = '+ Register Passkey'; }
      }
    }

    async function deletePasskey(id, label) {
      const ok = await appConfirm({
        title: 'Remove Passkey',
        message: `Remove "${label}"? You can still sign in with Google SSO or another passkey.`,
        confirmText: 'Remove'
      });
      if (!ok) return;
      const res = await fetch('/passkey.php?action=delete', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await res.json();
      if (data.ok) {
        showToast('Passkey removed.', 'success');
        loadPasskeys();
      } else {
        showToast(data.error || 'Failed to remove passkey', 'error');
      }
    }
  </script>
  <!-- SCROLL TO TOP BUTTON -->
  <button id="scroll-top-btn" type="button" onclick="scrollToPortalTop()" title="Scroll back to top" class="hidden fixed bottom-6 right-6 z-30 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-lg transition-all">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
    <span>Top</span>
  </button>

  <?php $portalVer = get_portal_version(); ?>
  <footer class="max-w-7xl mx-auto px-4 sm:px-6 py-6 mt-4 border-t border-slate-200/80 dark:border-slate-800/80 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400">
    <span>KDS Project ROI &amp; WIP Portal &bull; Version <code class="font-mono text-slate-700 dark:text-slate-300"><?= htmlspecialchars($portalVer['version']) ?></code></span>
    <span>Last updated: <time id="portal-last-updated" datetime="<?= htmlspecialchars($portalVer['updated_at']) ?>"><?= htmlspecialchars($portalVer['updated_at']) ?></time></span>
  </footer>
  <script>
    (function () {
      const el = document.getElementById('portal-last-updated');
      if (el && el.dateTime) {
        const dt = new Date(el.dateTime);
        if (!isNaN(dt)) {
          el.textContent = dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
        }
      }
    })();

    function updateStickyLayout() {
      const hdr = document.getElementById('portal-header');
      const nav = document.getElementById('portal-nav-bar');
      if (!hdr || !nav) return;
      const hdrH = hdr.offsetHeight || 64;
      nav.style.top = hdrH + 'px';
      const offset = hdrH + (nav.offsetHeight || 56) + 16;
      document.querySelectorAll('section[data-anchor]').forEach(sec => {
        sec.style.scrollMarginTop = offset + 'px';
      });
    }

    function updateScrollState() {
      const sentinel = document.getElementById('portal-nav-sentinel');
      const nav = document.getElementById('portal-nav-bar');
      const btn = document.getElementById('scroll-top-btn');
      if (!sentinel || !nav || !btn) return;
      const hdr = document.getElementById('portal-header');
      const hdrH = hdr ? hdr.offsetHeight : 64;
      const passedLine = sentinel.getBoundingClientRect().top < hdrH;
      nav.classList.toggle('shadow-md', passedLine);
      btn.classList.toggle('hidden', !passedLine);
    }

    function scrollToPortalTop() {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function jumpToSection(anchor, ev) {
      if (ev) ev.preventDefault();
      if (typeof CURRENT_TAB !== 'undefined' && CURRENT_TAB !== 'all' && ['queue', 'tasks', 'invoices', 'unbilled', 'cashflow', 'client-actions'].includes(anchor)) {
        switchTab('all');
      }
      const target = document.querySelector(`section[data-anchor="${anchor}"]`);
      if (target) {
        history.replaceState(null, '', '#' + anchor);
        updateStickyLayout();
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    window.addEventListener('resize', updateStickyLayout);
    window.addEventListener('scroll', updateScrollState, { passive: true });
    window.addEventListener('hashchange', () => {
      const h = window.location.hash.replace(/^#/, '');
      if (h) jumpToSection(h);
    });
    updateStickyLayout();
    updateScrollState();
    if (window.location.hash) {
      const h = window.location.hash.replace(/^#/, '');
      if (h) setTimeout(() => jumpToSection(h), 150);
    }
  </script>
  <!-- GENERATE INVOICE MODAL -->
  <div id="generate-invoice-modal" onclick="if(event.target===this) closeGenerateInvoiceModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <form onsubmit="submitGenerateInvoice(event)" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-2xl w-full p-6 shadow-xl space-y-4 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 class="text-base font-semibold text-slate-900 dark:text-white">Generate FreshBooks Draft Invoice</h3>
          <p class="text-xs text-slate-500 dark:text-slate-400">Grouped by project/task from selected unbilled time entries</p>
        </div>
        <button type="button" onclick="closeGenerateInvoiceModal()" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg font-bold">&times;</button>
      </div>
      <div id="gen-inv-audit-warning" class="hidden rounded-xl border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/50 p-3 space-y-2">
        <div class="text-xs font-bold text-amber-800 dark:text-amber-200">Pre-Generation Audit Warnings Detected</div>
        <div id="gen-inv-audit-flags" class="space-y-1 text-xs text-amber-800 dark:text-amber-200"></div>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-medium text-slate-600 dark:text-slate-300">Line Item Format</span>
        <div class="flex items-center gap-1.5">
          <button type="button" id="gen-inv-mode-grouped" onclick="setInvoiceLineMode('grouped')" class="px-2.5 py-1 rounded-md text-[11px] font-semibold border border-indigo-500 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 transition">Combined by Project</button>
          <button type="button" id="gen-inv-mode-itemized" onclick="setInvoiceLineMode('itemized')" class="px-2.5 py-1 rounded-md text-[11px] font-semibold border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition">Break Down by Time Entry</button>
        </div>
      </div>
      <div class="overflow-x-auto border border-slate-200 dark:border-slate-800 rounded-xl">
        <table class="w-full text-left text-xs border-collapse">
          <thead>
            <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/50 text-slate-500 uppercase">
              <th class="py-2 px-3">Line Item / Notes</th>
              <th class="py-2 px-3 text-right">Hours</th>
              <th class="py-2 px-3 text-right">Rate</th>
              <th class="py-2 px-3 text-right">Subtotal</th>
            </tr>
          </thead>
          <tbody id="gen-inv-lines-tbody" class="divide-y divide-slate-200 dark:divide-slate-800"></tbody>
          <tfoot>
            <tr class="border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/50 font-semibold">
              <td class="py-2 px-3">Total</td>
              <td id="gen-inv-total-hours" class="py-2 px-3 text-right">0h</td>
              <td class="py-2 px-3"></td>
              <td id="gen-inv-total-amount" class="py-2 px-3 text-right">$0.00</td>
            </tr>
          </tfoot>
        </table>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Invoice Date</label>
          <input type="date" id="gen-inv-create-date" required class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white">
        </div>
        <div>
          <div class="flex items-center justify-between mb-1">
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">Due Date</label>
            <div class="flex items-center gap-1">
              <button type="button" id="gen-inv-net15-btn" onclick="setInvoiceNetDays(15)" class="px-2 py-0.5 rounded text-[10px] font-semibold border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition">Net 15</button>
              <button type="button" id="gen-inv-net30-btn" onclick="setInvoiceNetDays(30)" class="px-2 py-0.5 rounded text-[10px] font-semibold border border-indigo-500 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 transition">Net 30</button>
            </div>
          </div>
          <input type="date" id="gen-inv-due-date" oninput="updateNetButtonsState(0)" required class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white">
        </div>
      </div>
      <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Invoice Notes (optional)</label>
        <textarea id="gen-inv-notes" rows="2" placeholder="Payment terms or summary notes..." class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
      </div>
      <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
        <button type="button" onclick="closeGenerateInvoiceModal()" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">Cancel</button>
        <button type="submit" id="gen-inv-submit-btn" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition">Create Draft Invoice</button>
      </div>
    </form>
  </div>

  <script>
    const SELECTED_UNBILLED_IDS = new Set();
    let GEN_INV_ACK_WARNINGS = false;

    function toggleUnbilledSelectAll(checked) {
      const cbs = document.querySelectorAll('.unbilled-row-cb');
      const logs = STATE?.unbilled_logs || [];
      const searchQ = (document.getElementById('global-search')?.value || '').trim().toLowerCase();
      const visible = searchQ
        ? logs.filter(l => `${l.code} ${l.title} ${l.entity} ${l.note}`.toLowerCase().includes(searchQ))
        : logs;
      visible.forEach(l => {
        if (checked) SELECTED_UNBILLED_IDS.add(Number(l.id));
        else SELECTED_UNBILLED_IDS.delete(Number(l.id));
      });
      cbs.forEach(cb => { cb.checked = checked; });
      updateUnbilledSelectionUI();
    }

    function toggleUnbilledRow(id, checked) {
      if (checked) SELECTED_UNBILLED_IDS.add(Number(id));
      else SELECTED_UNBILLED_IDS.delete(Number(id));
      updateUnbilledSelectionUI();
    }

    function updateUnbilledSelectionUI() {
      const bar = document.getElementById('unbilled-selection-bar');
      const summary = document.getElementById('unbilled-selected-summary');
      const selectAllCb = document.getElementById('unbilled-select-all');
      if (!bar || !summary) return;
      const selectedLogs = (STATE?.unbilled_logs || []).filter(l => SELECTED_UNBILLED_IDS.has(Number(l.id)));
      if (selectedLogs.length === 0) {
        bar.classList.add('hidden');
        if (selectAllCb) selectAllCb.checked = false;
        return;
      }
      const hrs = selectedLogs.reduce((a, l) => a + Number(l.hours || 0), 0);
      const amt = selectedLogs.reduce((a, l) => a + Number(l.amount || 0), 0);
      summary.textContent = `${selectedLogs.length} selected • ${fmtDuration(hrs)} • ${fmtMoney(amt)}`;
      bar.classList.remove('hidden');
      if (selectAllCb) {
        const visibleCbs = document.querySelectorAll('.unbilled-row-cb');
        selectAllCb.checked = visibleCbs.length > 0 && Array.from(visibleCbs).every(cb => cb.checked);
      }
    }

    function openGenerateInvoiceModal() {
      const selectedLogs = (STATE?.unbilled_logs || []).filter(l => SELECTED_UNBILLED_IDS.has(Number(l.id)));
      if (selectedLogs.length === 0) {
        showToast('Select at least one unbilled time entry first.', 'error');
        return;
      }
      GEN_INV_ACK_WARNINGS = false;
      document.getElementById('gen-inv-audit-warning').classList.add('hidden');
      document.getElementById('gen-inv-audit-flags').innerHTML = '';
      const btn = document.getElementById('gen-inv-submit-btn');
      btn.textContent = 'Create Draft Invoice';
      btn.className = 'px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition';

      const today = new Date();
      const toLocalYmd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
      document.getElementById('gen-inv-create-date').value = toLocalYmd(today);
      setInvoiceNetDays(30);
      document.getElementById('gen-inv-notes').value = '';

      GEN_INV_LINE_MODE = 'grouped';
      updateLineModeButtons();
      renderGenerateInvoiceLines();
      document.getElementById('generate-invoice-modal').classList.remove('hidden');
    }

    let GEN_INV_LINE_MODE = 'grouped';

    function formatTimeLogDate(raw) {
      if (!raw) return '';
      const dt = new Date(String(raw).replace(' ', 'T') + 'Z');
      if (isNaN(dt)) return String(raw);
      return dt.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
    }

    function updateLineModeButtons() {
      const gBtn = document.getElementById('gen-inv-mode-grouped');
      const iBtn = document.getElementById('gen-inv-mode-itemized');
      const activeCls = 'px-2.5 py-1 rounded-md text-[11px] font-semibold border border-indigo-500 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 transition';
      const idleCls = 'px-2.5 py-1 rounded-md text-[11px] font-semibold border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition';
      if (gBtn) gBtn.className = GEN_INV_LINE_MODE === 'grouped' ? activeCls : idleCls;
      if (iBtn) iBtn.className = GEN_INV_LINE_MODE === 'itemized' ? activeCls : idleCls;
    }

    function setInvoiceLineMode(mode) {
      GEN_INV_LINE_MODE = mode === 'itemized' ? 'itemized' : 'grouped';
      updateLineModeButtons();
      renderGenerateInvoiceLines();
    }

    function renderGenerateInvoiceLines() {
      const selectedLogs = (STATE?.unbilled_logs || []).filter(l => SELECTED_UNBILLED_IDS.has(Number(l.id)));
      let totH = 0;
      let totA = 0;
      let rowsHtml = '';

      if (GEN_INV_LINE_MODE === 'itemized') {
        const sorted = [...selectedLogs].sort((a, b) => String(a.code).localeCompare(String(b.code)) || String(a.logged_at).localeCompare(String(b.logged_at)));
        rowsHtml = sorted.map(l => {
          const h = Number(l.hours || 0);
          const r = Number(l.hourly_rate || 0);
          const a = Number(l.amount || 0);
          totH += h;
          totA += a;
          const dtStr = formatTimeLogDate(l.logged_at);
          const noteStr = String(l.note || '').trim();
          const desc = dtStr ? (noteStr ? `${dtStr}: ${noteStr}` : dtStr) : (noteStr || '—');
          return `
            <tr>
              <td class="py-2 px-3">
                <div class="font-medium text-slate-900 dark:text-white"><span class="font-mono text-indigo-600 dark:text-indigo-400 mr-1">${escapeHtml(l.code)}</span>${escapeHtml(l.title)}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">${escapeHtml(desc)}</div>
              </td>
              <td class="py-2 px-3 text-right whitespace-nowrap">${fmtDuration(h)}</td>
              <td class="py-2 px-3 text-right whitespace-nowrap">${fmtMoney(r)}</td>
              <td class="py-2 px-3 text-right font-semibold whitespace-nowrap">${fmtMoney(a)}</td>
            </tr>
          `;
        }).join('');
      } else {
        const grouped = new Map();
        selectedLogs.forEach(l => {
          const pid = Number(l.project_id);
          if (!grouped.has(pid)) {
            grouped.set(pid, { code: l.code, title: l.title, rate: Number(l.hourly_rate || 0), hours: 0, amount: 0, notes: [] });
          }
          const g = grouped.get(pid);
          g.hours += Number(l.hours || 0);
          g.amount += Number(l.amount || 0);
          totH += Number(l.hours || 0);
          totA += Number(l.amount || 0);
          const dtStr = formatTimeLogDate(l.logged_at);
          const durStr = fmtDuration(l.hours || 0);
          const n = String(l.note || '').trim();
          const prefix = dtStr ? `${dtStr} (${durStr})` : `(${durStr})`;
          const dated = n ? `${prefix}: ${n}` : prefix;
          if (dated && !g.notes.includes(dated)) g.notes.push(dated);
        });
        rowsHtml = Array.from(grouped.values()).map(g => `
          <tr>
            <td class="py-2 px-3">
              <div class="font-medium text-slate-900 dark:text-white"><span class="font-mono text-indigo-600 dark:text-indigo-400 mr-1">${escapeHtml(g.code)}</span>${escapeHtml(g.title)}</div>
              <div class="text-[11px] text-slate-500 dark:text-slate-400">${escapeHtml(g.notes.join(' | ') || '—')}</div>
            </td>
            <td class="py-2 px-3 text-right whitespace-nowrap">${fmtDuration(g.hours)}</td>
            <td class="py-2 px-3 text-right whitespace-nowrap">${fmtMoney(g.rate)}</td>
            <td class="py-2 px-3 text-right font-semibold whitespace-nowrap">${fmtMoney(g.amount)}</td>
          </tr>
        `).join('');
      }

      document.getElementById('gen-inv-lines-tbody').innerHTML = rowsHtml;
      document.getElementById('gen-inv-total-hours').textContent = fmtDuration(totH);
      document.getElementById('gen-inv-total-amount').textContent = fmtMoney(totA);
    }

    function updateNetButtonsState(activeDays) {
      const n15 = document.getElementById('gen-inv-net15-btn');
      const n30 = document.getElementById('gen-inv-net30-btn');
      const activeCls = 'px-2 py-0.5 rounded text-[10px] font-semibold border border-indigo-500 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 transition';
      const idleCls = 'px-2 py-0.5 rounded text-[10px] font-semibold border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition';
      if (n15) n15.className = activeDays === 15 ? activeCls : idleCls;
      if (n30) n30.className = activeDays === 30 ? activeCls : idleCls;
    }

    function setInvoiceNetDays(days) {
      const createEl = document.getElementById('gen-inv-create-date');
      const dueEl = document.getElementById('gen-inv-due-date');
      if (!dueEl) return;
      const parts = String(createEl?.value || '').trim().split('-').map(Number);
      const base = (parts.length === 3 && parts.every(n => !isNaN(n) && n > 0))
        ? new Date(parts[0], parts[1] - 1, parts[2])
        : new Date();
      base.setDate(base.getDate() + Number(days));
      dueEl.value = `${base.getFullYear()}-${String(base.getMonth() + 1).padStart(2, '0')}-${String(base.getDate()).padStart(2, '0')}`;
      updateNetButtonsState(Number(days));
    }

    function closeGenerateInvoiceModal() {
      document.getElementById('generate-invoice-modal')?.classList.add('hidden');
    }

    async function submitGenerateInvoice(e) {
      e.preventDefault();
      const ids = Array.from(SELECTED_UNBILLED_IDS);
      if (ids.length === 0) return;
      const btn = document.getElementById('gen-inv-submit-btn');
      btn.disabled = true;
      const origTxt = btn.textContent;
      btn.textContent = 'Generating...';
      try {
        const res = await fetch('/api.php?action=generate_invoice', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            time_log_ids: ids,
            create_date: document.getElementById('gen-inv-create-date').value,
            due_date: document.getElementById('gen-inv-due-date').value,
            notes: document.getElementById('gen-inv-notes').value,
            line_mode: GEN_INV_LINE_MODE,
            acknowledge_audit_warnings: GEN_INV_ACK_WARNINGS,
          }),
        });
        const data = await res.json();
        if (data.audit_warning && Array.isArray(data.flags)) {
          GEN_INV_ACK_WARNINGS = true;
          document.getElementById('gen-inv-audit-warning').classList.remove('hidden');
          document.getElementById('gen-inv-audit-flags').innerHTML = data.flags.map(f =>
            `<div><span class="font-bold uppercase text-[10px] mr-1">[${escapeHtml(f.type)}]</span>${escapeHtml(f.message)}</div>`
          ).join('');
          btn.textContent = 'Acknowledge & Generate Anyway';
          btn.className = 'px-4 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-semibold transition';
          return;
        }
        if (!res.ok || !data.ok) {
          throw new Error(data.error || 'Failed to generate invoice');
        }
        SELECTED_UNBILLED_IDS.clear();
        closeGenerateInvoiceModal();
        showToast(`Created FreshBooks draft invoice #${data.invoice_number} (${fmtMoney(data.amount)})`, 'success');
        await loadDashboard();
      } catch (err) {
        showToast(err.message || 'Failed to generate invoice', 'error');
        btn.textContent = origTxt;
      } finally {
        btn.disabled = false;
      }
    }
  </script>
  <!-- QUICK LOG (AD-HOC) MODAL -->
  <div id="quick-log-modal" onclick="if(event.target===this) closeQuickLogModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <form onsubmit="submitQuickLog(event)" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 class="text-base font-semibold text-slate-900 dark:text-white">⚡ Quick Log (Ad-Hoc)</h3>
          <p class="text-xs text-slate-500 dark:text-slate-400">Create a new TSK- Break/Fix or log time to an existing one</p>
        </div>
        <button type="button" onclick="closeQuickLogModal()" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-lg font-bold">&times;</button>
      </div>

      <div class="flex items-center gap-2">
        <button type="button" id="ql-mode-new" onclick="setQuickLogMode('new_task')" class="flex-1 px-3 py-1.5 rounded-lg text-xs font-semibold border border-indigo-500 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 transition">New Ad-Hoc TSK</button>
        <button type="button" id="ql-mode-existing" onclick="setQuickLogMode('existing')" class="flex-1 px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition">Existing Project / Task</button>
      </div>

      <div id="ql-new-fields" class="space-y-3">
        <div>
          <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Task Title</label>
          <input type="text" id="ql-title" placeholder="e.g., Email bounce troubleshooting" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Entity</label>
            <select id="ql-entity" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="ICSC">ICSC</option>
              <option value="Three Lanterns">Three Lanterns</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Task Status</label>
            <select id="ql-status" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white">
              <option value="active">Active (stay open)</option>
              <option value="completed">Completed (one-off done)</option>
            </select>
          </div>
        </div>
      </div>

      <div id="ql-existing-fields" class="hidden">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Project / Task</label>
        <select id="ql-project-id" onchange="updateQuickLogPreview()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white"></select>
      </div>

      <div class="space-y-2">
        <div class="flex items-center justify-between">
          <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">Duration (minutes)</label>
          <span id="ql-duration-preview" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400">15m • $22.50</span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
          <input type="number" id="ql-minutes" min="1" step="1" value="15" oninput="updateQuickLogPreview()" required class="w-24 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-1.5 text-xs text-slate-900 dark:text-white">
          <button type="button" onclick="setQuickLogMinutes(5)" class="px-2 py-1 rounded-md text-[11px] font-medium border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">5m</button>
          <button type="button" onclick="setQuickLogMinutes(10)" class="px-2 py-1 rounded-md text-[11px] font-medium border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">10m</button>
          <button type="button" onclick="setQuickLogMinutes(15)" class="px-2 py-1 rounded-md text-[11px] font-medium border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">15m</button>
          <button type="button" onclick="setQuickLogMinutes(30)" class="px-2 py-1 rounded-md text-[11px] font-medium border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">30m</button>
          <button type="button" onclick="setQuickLogMinutes(45)" class="px-2 py-1 rounded-md text-[11px] font-medium border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">45m</button>
          <button type="button" onclick="setQuickLogMinutes(60)" class="px-2 py-1 rounded-md text-[11px] font-medium border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">1h</button>
        </div>
      </div>

      <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Work Note</label>
        <textarea id="ql-note" rows="2" placeholder="What did you work on or fix?" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
      </div>

      <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Date &amp; Time</label>
        <input type="datetime-local" id="ql-logged-at" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white">
      </div>

      <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
        <button type="button" onclick="closeQuickLogModal()" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">Cancel</button>
        <button type="submit" id="ql-submit-btn" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">Save &amp; Log Time</button>
      </div>
    </form>
  </div>

  <script>
    let QL_MODE = 'new_task';

    function openQuickLogModal() {
      const sel = document.getElementById('ql-project-id');
      if (sel) {
        const activeItems = (STATE?.projects || [])
          .filter(p => !['billed', 'non_billable'].includes(String(p.status || '')))
          .sort((a, b) => String(b.code).startsWith('TSK') - String(a.code).startsWith('TSK'));
        sel.innerHTML = activeItems.map(p => `<option value="${Number(p.id)}" data-rate="${Number(p.hourly_rate || 90)}">${escapeHtml(p.code)} — ${escapeHtml(p.title)}</option>`).join('');
      }
      document.getElementById('ql-title').value = '';
      document.getElementById('ql-note').value = '';
      document.getElementById('ql-minutes').value = '15';
      const now = new Date();
      const pad = n => String(n).padStart(2, '0');
      document.getElementById('ql-logged-at').value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
      setQuickLogMode('new_task');
      updateQuickLogPreview();
      document.getElementById('quick-log-modal').classList.remove('hidden');
      setTimeout(() => document.getElementById('ql-title')?.focus(), 50);
    }

    function closeQuickLogModal() {
      document.getElementById('quick-log-modal')?.classList.add('hidden');
    }

    function setQuickLogMode(mode) {
      QL_MODE = mode === 'existing' ? 'existing' : 'new_task';
      const newBtn = document.getElementById('ql-mode-new');
      const exBtn = document.getElementById('ql-mode-existing');
      const activeCls = 'flex-1 px-3 py-1.5 rounded-lg text-xs font-semibold border border-indigo-500 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 transition';
      const idleCls = 'flex-1 px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition';
      if (newBtn) newBtn.className = QL_MODE === 'new_task' ? activeCls : idleCls;
      if (exBtn) exBtn.className = QL_MODE === 'existing' ? activeCls : idleCls;
      document.getElementById('ql-new-fields').classList.toggle('hidden', QL_MODE !== 'new_task');
      document.getElementById('ql-existing-fields').classList.toggle('hidden', QL_MODE !== 'existing');
      updateQuickLogPreview();
    }

    function setQuickLogMinutes(mins) {
      document.getElementById('ql-minutes').value = String(mins);
      updateQuickLogPreview();
    }

    function updateQuickLogPreview() {
      const mins = Math.max(0, Number(document.getElementById('ql-minutes')?.value || 0));
      const hrs = mins / 60;
      let rate = Number(STATE?.settings?.default_rate_usd || 90);
      if (QL_MODE === 'existing') {
        const sel = document.getElementById('ql-project-id');
        const opt = sel?.options[sel.selectedIndex];
        if (opt?.dataset?.rate) rate = Number(opt.dataset.rate);
      }
      const el = document.getElementById('ql-duration-preview');
      if (el) el.textContent = `${fmtDuration(hrs)} • ${fmtMoney(hrs * rate)}`;
    }

    async function submitQuickLog(e) {
      e.preventDefault();
      const mins = Number(document.getElementById('ql-minutes').value || 0);
      if (mins <= 0) {
        showToast('Enter duration in minutes.', 'error');
        return;
      }
      if (QL_MODE === 'new_task' && !document.getElementById('ql-title').value.trim()) {
        showToast('Enter a task title.', 'error');
        return;
      }
      const btn = document.getElementById('ql-submit-btn');
      btn.disabled = true;
      const origTxt = btn.textContent;
      btn.textContent = 'Saving...';
      try {
        const rawDt = document.getElementById('ql-logged-at').value;
        const isoDt = rawDt ? new Date(rawDt).toISOString() : '';
        const res = await fetch('/api.php?action=quick_log', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            mode: QL_MODE,
            title: document.getElementById('ql-title').value.trim(),
            entity: document.getElementById('ql-entity').value,
            status: document.getElementById('ql-status').value,
            project_id: Number(document.getElementById('ql-project-id').value || 0),
            minutes: mins,
            note: document.getElementById('ql-note').value.trim(),
            logged_at: isoDt,
          }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Quick log failed');
        closeQuickLogModal();
        showToast(`Logged ${fmtDuration(data.hours)} on ${data.code}`, 'success');
        await loadDashboard();
      } catch (err) {
        showToast(err.message || 'Quick log failed', 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = origTxt;
      }
    }
  </script>

  <!-- SEND INVOICE MODAL -->
  <div id="send-invoice-modal" onclick="if(event.target===this) closeSendInvoiceModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <form onsubmit="submitSendInvoice(event, 'send_email')" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-xl w-full p-6 shadow-xl space-y-4">
      <div class="flex items-start justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Send by Email</p>
          <h3 class="text-lg font-bold text-slate-900 dark:text-white">Send Invoice <span id="send-inv-num" class="font-mono text-indigo-600 dark:text-indigo-400"></span></h3>
        </div>
        <button type="button" onclick="closeSendInvoiceModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg font-bold px-2">&times;</button>
      </div>

      <input type="hidden" id="send-inv-id">

      <div id="send-inv-smtp-note" class="hidden bg-amber-50 dark:bg-amber-950/50 border border-amber-300 dark:border-amber-800 rounded-xl p-3 text-xs text-amber-900 dark:text-amber-200">
        <span class="font-bold">Note: Portal email sending is not set up yet (doesn't work yet).</span> Clicking <strong>Send Invoice</strong> will still mark the invoice as sent in FreshBooks and generate the payment link, or you can use <strong>Or mark sent &amp; copy link</strong> below.
      </div>

      <div class="space-y-3">
        <div class="grid grid-cols-[72px_1fr] items-center gap-3">
          <label for="send-inv-to" class="text-xs font-semibold text-slate-700 dark:text-slate-300 text-right">To:</label>
          <input type="text" id="send-inv-to" required placeholder="billing@team-icsc.com" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div class="grid grid-cols-[72px_1fr] items-center gap-3">
          <label for="send-inv-subject" class="text-xs font-semibold text-slate-700 dark:text-slate-300 text-right">Subject:</label>
          <input type="text" id="send-inv-subject" required class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div class="grid grid-cols-[72px_1fr] items-start gap-3">
          <label for="send-inv-message" class="text-xs font-semibold text-slate-700 dark:text-slate-300 text-right pt-2">Message:</label>
          <textarea id="send-inv-message" rows="4" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
        </div>

        <div class="pl-[84px]">
          <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer select-none">
            <input type="checkbox" id="send-inv-attach-pdf" checked class="rounded border-slate-300 dark:border-slate-700 text-indigo-600 focus:ring-indigo-500">
            <span>Attach a PDF copy of this invoice</span>
          </label>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200 dark:border-slate-800">
        <button type="button" id="send-inv-link-btn" onclick="submitSendInvoice(event, 'mark_sent_only')" class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">Or mark sent &amp; copy link</button>
        <div class="flex items-center gap-2 ml-auto">
          <button type="button" onclick="closeSendInvoiceModal()" class="px-3.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">Cancel</button>
          <button type="submit" id="send-inv-submit-btn" class="px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">Send Invoice</button>
        </div>
      </div>
    </form>
  </div>

  <script>
    function formatLongDate(isoStr) {
      if (!isoStr) return 'upon receipt';
      const parts = String(isoStr).split('-');
      if (parts.length !== 3) return isoStr;
      const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
      if (isNaN(dt)) return isoStr;
      return dt.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
    }

    function openSendInvoiceModal(invId) {
      const inv = (STATE.invoices || []).find(i => Number(i.id) === Number(invId));
      if (!inv) return;

      const invNum = inv.invoice_number || inv.fb_invoice_id || '';
      document.getElementById('send-inv-id').value = String(inv.id);
      document.getElementById('send-inv-num').textContent = invNum;
      document.getElementById('send-inv-to').value = (STATE.settings && STATE.settings.billing_notify_email) ? STATE.settings.billing_notify_email : 'billing@team-icsc.com';
      document.getElementById('send-inv-subject').value = `Kosakowski Design Services sent you an invoice (${invNum})`;
      document.getElementById('send-inv-message').value = `Kosakowski Design Services sent you an invoice (${invNum}) for ${fmtMoney(inv.amount || 0)} that's due on ${formatLongDate(inv.due_date)}`;
      document.getElementById('send-inv-attach-pdf').checked = true;

      const smtpNote = document.getElementById('send-inv-smtp-note');
      if (smtpNote) {
        const smtpReady = Boolean(STATE.settings && STATE.settings.smtp_configured);
        smtpNote.classList.toggle('hidden', smtpReady);
      }

      document.getElementById('send-invoice-modal').classList.remove('hidden');
    }

    function closeSendInvoiceModal() {
      const m = document.getElementById('send-invoice-modal');
      if (m) m.classList.add('hidden');
    }

    async function submitSendInvoice(e, mode) {
      if (e && e.preventDefault) e.preventDefault();
      const id = Number(document.getElementById('send-inv-id').value || 0);
      const to = document.getElementById('send-inv-to').value.trim();
      const subject = document.getElementById('send-inv-subject').value.trim();
      const message = document.getElementById('send-inv-message').value.trim();
      const attachPdf = document.getElementById('send-inv-attach-pdf').checked;
      if (!id) return;

      const submitBtn = document.getElementById('send-inv-submit-btn');
      const linkBtn = document.getElementById('send-inv-link-btn');
      const origSubmitTxt = submitBtn.textContent;
      const origLinkTxt = linkBtn.textContent;
      submitBtn.disabled = true;
      linkBtn.disabled = true;
      if (mode === 'mark_sent_only') {
        linkBtn.textContent = 'Marking sent...';
      } else {
        submitBtn.textContent = 'Sending...';
      }

      try {
        const res = await fetch('api.php?action=send_invoice', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id, mode, to, subject, message, attach_pdf: attachPdf }),
        });
        const data = await res.json();
        if (!res.ok || !data.ok) throw new Error(data.error || 'Failed to send invoice');

        closeSendInvoiceModal();

        if (mode === 'mark_sent_only') {
          if (data.payment_url && navigator.clipboard && navigator.clipboard.writeText) {
            try {
              await navigator.clipboard.writeText(data.payment_url);
              showToast(`Invoice #${data.invoice_number} marked sent & payment link copied!`, 'success');
            } catch (_) {
              showToast(`Invoice #${data.invoice_number} marked sent. Link: ${data.payment_url}`, 'success');
            }
          } else {
            showToast(`Invoice #${data.invoice_number} marked sent${data.payment_url ? `: ${data.payment_url}` : '.'}`, 'success');
          }
        } else if (data.email_sent) {
          showToast(`Invoice #${data.invoice_number} marked sent & emailed${data.pdf_attached ? ' with PDF' : ''}!`, 'success');
        } else {
          const reason = data.email_error || 'SMTP is not configured yet';
          showToast(`Invoice #${data.invoice_number} marked sent in FreshBooks, but email was not sent (${reason}).`, 'warning');
        }
        await loadDashboard();
      } catch (err) {
        showToast(err.message || 'Send invoice failed', 'error');
      } finally {
        submitBtn.disabled = false;
        linkBtn.disabled = false;
        submitBtn.textContent = origSubmitTxt;
        linkBtn.textContent = origLinkTxt;
      }
    }
  </script>
</body>
</html>
