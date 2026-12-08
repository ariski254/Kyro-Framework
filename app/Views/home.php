<!DOCTYPE html>
<html lang="id" data-theme="auto">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | <?= e($version) ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%23111317'/%3E%3Ctext x='16' y='22' text-anchor='middle' font-family='monospace' font-weight='700' font-size='18' fill='%23ffffff'%3EK%3C/text%3E%3C/svg%3E">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('kyro-theme');
                if (saved === 'light' || saved === 'dark') {
                    document.documentElement.setAttribute('data-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
    <style>
        :root {
            /* Layer 1: Primitive Tokens */
            --raw-stone-50: #f7f7f5;
            --raw-white: #ffffff;
            --raw-stone-100: #efefec;
            --raw-slate-950: #0b0c0e;
            --raw-slate-900: #121418;
            --raw-slate-850: #181b20;
            --raw-ink-900: #111317;
            --raw-ink-600: #4b5260;
            --raw-ink-100: #f4f4f5;
            --raw-ink-400: #a1a1aa;
            --raw-cobalt-700: #1d4ed8;
            --raw-cobalt-400: #60a5fa;
            --raw-emerald-700: #15803d;
            --raw-emerald-400: #34d399;
            --raw-amber-700: #b45309;
            --raw-amber-400: #fbbf24;
            --raw-crimson-700: #b91c1c;
            --raw-crimson-400: #f87171;

            /* Layer 2: Semantic Tokens (Light default) */
            --bg-canvas: var(--raw-stone-50);
            --bg-surface: var(--raw-white);
            --bg-inset: var(--raw-stone-100);
            --border-subtle: rgba(17, 19, 23, 0.11);
            --border-strong: rgba(17, 19, 23, 0.22);
            --text-primary: var(--raw-ink-900);
            --text-secondary: var(--raw-ink-600);
            --accent: var(--raw-cobalt-700);
            --accent-contrast: #ffffff;
            --status-ok: var(--raw-emerald-700);
            --status-warn: var(--raw-amber-700);
            --status-err: var(--raw-crimson-700);
            --shadow-lift: 0 0 0 1px rgba(17, 19, 23, 0.06), 0 1px 3px rgba(17, 19, 23, 0.06);

            /* Layer 3: Component Tokens */
            --font-sans: ui-sans-serif, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            --btn-height: 44px;
            --panel-radius: 10px;
            --control-radius: 7px;
            --ease-ui: cubic-bezier(0.2, 0, 0, 1);
        }

        @media (prefers-color-scheme: dark) {
            :root[data-theme="auto"] {
                --bg-canvas: var(--raw-slate-950);
                --bg-surface: var(--raw-slate-900);
                --bg-inset: var(--raw-slate-850);
                --border-subtle: rgba(255, 255, 255, 0.1);
                --border-strong: rgba(255, 255, 255, 0.22);
                --text-primary: var(--raw-ink-100);
                --text-secondary: var(--raw-ink-400);
                --accent: var(--raw-cobalt-400);
                --accent-contrast: #0b0c0e;
                --status-ok: var(--raw-emerald-400);
                --status-warn: var(--raw-amber-400);
                --status-err: var(--raw-crimson-400);
                --shadow-lift: 0 0 0 1px rgba(255, 255, 255, 0.08);
            }
        }

        :root[data-theme="dark"] {
            --bg-canvas: var(--raw-slate-950);
            --bg-surface: var(--raw-slate-900);
            --bg-inset: var(--raw-slate-850);
            --border-subtle: rgba(255, 255, 255, 0.1);
            --border-strong: rgba(255, 255, 255, 0.22);
            --text-primary: var(--raw-ink-100);
            --text-secondary: var(--raw-ink-400);
            --accent: var(--raw-cobalt-400);
            --accent-contrast: #0b0c0e;
            --status-ok: var(--raw-emerald-400);
            --status-warn: var(--raw-amber-400);
            --status-err: var(--raw-crimson-400);
            --shadow-lift: 0 0 0 1px rgba(255, 255, 255, 0.08);
        }

        :root.no-transitions *,
        :root.no-transitions *::before,
        :root.no-transitions *::after {
            transition: none !important;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-sans);
            background-color: var(--bg-canvas);
            color: var(--text-primary);
            line-height: 1.55;
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
            padding: 28px 16px 40px;
        }

        a[href],
        button {
            cursor: pointer;
        }

        button:disabled {
            cursor: not-allowed;
            opacity: 0.55;
        }

        a:focus-visible,
        button:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .shell,
        .stack {
            display: grid;
            gap: 24px;
        }

        .shell {
            max-width: 820px;
            margin: 0 auto;
        }

        /* Header */
        .topbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-subtle);
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--text-primary);
            font-weight: 700;
            font-size: 18px;
            letter-spacing: -0.02em;
            min-height: var(--btn-height);
        }

        .brand-mark {
            width: 30px;
            height: 30px;
            border-radius: var(--control-radius);
            background: var(--text-primary);
            color: var(--bg-canvas);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-family: var(--font-mono);
            font-size: 14px;
            font-weight: 700;
        }

        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .runtime-tag {
            font-family: var(--font-mono);
            font-size: 12px;
            color: var(--text-secondary);
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: var(--control-radius);
            padding: 6px 10px;
            font-variant-numeric: tabular-nums;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: var(--btn-height);
            padding: 0 14px;
            border-radius: var(--control-radius);
            border: 1px solid var(--border-subtle);
            background: var(--bg-surface);
            color: var(--text-primary);
            font-family: var(--font-sans);
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            transition: background-color 150ms var(--ease-ui), border-color 150ms var(--ease-ui), transform 150ms ease-out;
            -webkit-tap-highlight-color: transparent;
        }

        .btn-primary {
            background: var(--accent);
            border-color: var(--accent);
            color: var(--accent-contrast);
        }

        @media (hover: hover) {
            .btn:not(:disabled):hover {
                border-color: var(--border-strong);
                background: var(--bg-inset);
            }
            .btn-primary:not(:disabled):hover {
                opacity: 0.92;
                background: var(--accent);
                border-color: var(--accent);
            }
        }

        .btn:not(:disabled):active {
            transform: scale(0.96);
        }

        /* Hero Section */
        .hero {
            display: grid;
            gap: 12px;
        }

        h1 {
            font-size: clamp(26px, 4vw, 34px);
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1.15;
            text-wrap: balance;
        }

        .lead {
            font-size: 16px;
            color: var(--text-secondary);
            max-width: 65ch;
            text-wrap: pretty;
        }

        /* Telemetry Matrix (asymmetric 2-band hierarchy: primary status + runtime specs) */
        .telemetry-panel {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: var(--panel-radius);
            box-shadow: var(--shadow-lift);
            overflow: hidden;
        }

        .telemetry-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .telemetry-cell {
            padding: 16px;
            border-right: 1px solid var(--border-subtle);
        }

        .telemetry-cell:last-child {
            border-right: none;
        }

        .cell-label {
            font-size: 12px;
            font-weight: 500;
            color: var(--text-secondary);
            margin-bottom: 4px;
        }

        .cell-value {
            font-size: 15px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .dot-ok { background: var(--status-ok); }
        .dot-warn { background: var(--status-warn); }

        /* CLI & Live Health Workbench */
        .workbench {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 16px;
            align-items: start;
        }

        .panel {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: var(--panel-radius);
            padding: 16px;
            display: grid;
            gap: 14px;
            align-content: start;
        }

        .panel-title {
            font-size: 15px;
            font-weight: 600;
            letter-spacing: -0.01em;
        }

        .cmd-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .cmd-tab {
            min-height: 44px;
            padding: 0 12px;
            border-radius: var(--control-radius);
            border: 1px solid var(--border-subtle);
            background: var(--bg-canvas);
            color: var(--text-secondary);
            font-family: var(--font-mono);
            font-size: 12px;
            font-weight: 500;
            transition: background-color 150ms var(--ease-ui), color 150ms var(--ease-ui), border-color 150ms var(--ease-ui), transform 150ms ease-out;
        }

        .cmd-tab[aria-selected="true"] {
            background: var(--text-primary);
            color: var(--bg-canvas);
            border-color: var(--text-primary);
        }

        .cmd-tab:not(:disabled):active {
            transform: scale(0.96);
        }

        .cmd-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: var(--bg-inset);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            padding: 6px 6px 6px 14px;
            font-family: var(--font-mono);
            font-size: 13px;
            overflow-x: auto;
        }

        .cmd-box .btn {
            border-radius: 6px;
        }

        .cmd-code {
            white-space: nowrap;
        }

        .probe-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .probe-output {
            background: var(--bg-inset);
            border: 1px solid var(--border-subtle);
            border-radius: 6px;
            padding: 12px;
            font-family: var(--font-mono);
            font-size: 12px;
            line-height: 1.5;
            min-height: 96px;
            overflow-x: auto;
            white-space: pre-wrap;
            word-break: break-word;
            color: var(--text-secondary);
        }

        .probe-output[data-state="ok"] {
            color: var(--text-primary);
            border-color: var(--status-ok);
        }

        .probe-output[data-state="error"] {
            color: var(--status-err);
            border-color: var(--status-err);
        }

        /* Verified Route Index */
        .route-nav {
            display: grid;
            gap: 8px;
        }

        .route-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px;
            min-height: 52px;
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: var(--panel-radius);
            text-decoration: none;
            color: var(--text-primary);
            transition: background-color 150ms var(--ease-ui), border-color 150ms var(--ease-ui), transform 150ms ease-out;
        }

        @media (hover: hover) {
            .route-row:hover {
                background: var(--bg-inset);
                border-color: var(--border-strong);
            }
        }

        .route-row:active {
            transform: scale(0.99);
        }

        .route-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .route-name {
            font-size: 14px;
            font-weight: 600;
        }

        .route-desc {
            font-size: 13px;
            color: var(--text-secondary);
        }

        .route-path {
            font-family: var(--font-mono);
            font-size: 12.5px;
            color: var(--accent);
            flex-shrink: 0;
        }

        footer {
            padding-top: 16px;
            border-top: 1px solid var(--border-subtle);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 8px;
            font-size: 13px;
            color: var(--text-secondary);
            font-variant-numeric: tabular-nums;
        }

        @media (max-width: 760px) {
            .telemetry-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .telemetry-cell:nth-child(2n) {
                border-right: none;
            }
            .telemetry-cell:nth-child(1),
            .telemetry-cell:nth-child(2) {
                border-bottom: 1px solid var(--border-subtle);
            }
            .workbench {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .telemetry-grid {
                grid-template-columns: 1fr;
            }
            .telemetry-cell {
                border-right: none;
                border-bottom: 1px solid var(--border-subtle);
            }
            .telemetry-cell:last-child {
                border-bottom: none;
            }
            .route-row {
                flex-wrap: wrap;
                align-items: flex-start;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body>
    <div class="shell">
        <header class="topbar">
            <a href="/" class="brand">
                <span class="brand-mark" aria-hidden="true">K</span>
                <span>Kyro Framework</span>
            </a>

            <div class="topbar-actions">
                <span class="runtime-tag"><?= e($version) ?> | PHP <?= e($php_version) ?></span>
                <button type="button" class="btn" id="theme-toggle" aria-label="Ganti tema terang atau gelap">
                    Tema: <span id="theme-label">Otomatis</span>
                </button>
            </div>
        </header>

        <main class="stack">
            <section class="hero">
                <h1>Fondasi PHP MVC ringan dan terstruktur untuk skala perusahaan.</h1>
                <p class="lead">
                    Menyediakan routing statis O(1), container dependency injection, keamanan berlapis, query builder PDO, migrasi lintas driver, antrean job, dan caching atomik tanpa dependensi wajib.
                </p>
            </section>

            <section class="telemetry-panel" aria-label="Status Runtime">
                <div class="telemetry-grid">
                    <div class="telemetry-cell">
                        <div class="cell-label">Environment</div>
                        <div class="cell-value">
                            <span class="dot dot-ok" aria-hidden="true"></span>
                            <span><?= e((string)$app_env) ?> (<?= $app_debug ? 'Debug On' : 'Debug Off' ?>)</span>
                        </div>
                    </div>
                    <div class="telemetry-cell">
                        <div class="cell-label">Database (<?= e($db_driver) ?>)</div>
                        <div class="cell-value">
                            <span class="dot <?= $db_status ? 'dot-ok' : 'dot-warn' ?>" aria-hidden="true"></span>
                            <span><?= $db_status ? 'Terhubung' : 'Standby' ?></span>
                        </div>
                    </div>
                    <div class="telemetry-cell">
                        <div class="cell-label">OPcache</div>
                        <div class="cell-value">
                            <span class="dot <?= $opcache_enabled ? 'dot-ok' : 'dot-warn' ?>" aria-hidden="true"></span>
                            <span><?= $opcache_enabled ? 'Aktif' : 'Nonaktif' ?></span>
                        </div>
                    </div>
                    <div class="telemetry-cell">
                        <div class="cell-label">Rute Terdaftar</div>
                        <div class="cell-value"><?= e((string)$routes_count) ?> Rute</div>
                    </div>
                </div>
            </section>

            <section class="workbench" aria-label="Konsol Perintah dan Uji Kesehatan">
                <div class="panel">
                    <h2 class="panel-title">Perintah CLI Cepat</h2>
                    <div class="cmd-tabs" role="tablist" aria-label="Pilih perintah Kyro CLI">
                        <button type="button" class="cmd-tab" role="tab" aria-selected="true" data-cmd="php kyro serve">serve</button>
                        <button type="button" class="cmd-tab" role="tab" aria-selected="false" data-cmd="php kyro optimize">optimize</button>
                        <button type="button" class="cmd-tab" role="tab" aria-selected="false" data-cmd="php kyro migrate:status">migrate:status</button>
                        <button type="button" class="cmd-tab" role="tab" aria-selected="false" data-cmd="php kyro test">test</button>
                    </div>
                    <div class="cmd-box">
                        <code class="cmd-code" id="cli-command">php kyro serve</code>
                        <button type="button" class="btn" id="copy-cmd-btn">Salin</button>
                    </div>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Uji Readiness (/api/health)</h2>
                    <div class="probe-actions">
                        <button type="button" class="btn btn-primary" id="probe-run-btn">Jalankan Probe</button>
                        <button type="button" class="btn" id="probe-reset-btn">Bersihkan</button>
                    </div>
                    <pre class="probe-output" id="probe-output" data-state="empty" aria-live="polite">Belum dijalankan. Tekan "Jalankan Probe" untuk memeriksa respons langsung dari /api/health.</pre>
                </div>
            </section>

            <nav class="route-nav" aria-label="Endpoint Diagnostik Aktif">
                <a href="/api/status" class="route-row">
                    <div class="route-meta">
                        <span class="route-name">Status Aplikasi JSON</span>
                        <span class="route-desc">Mengembalikan versi framework, versi PHP, dan stempel waktu UTC</span>
                    </div>
                    <span class="route-path">GET /api/status</span>
                </a>
                <a href="/api/health" class="route-row">
                    <div class="route-meta">
                        <span class="route-name">Readiness &amp; Liveness Probe</span>
                        <span class="route-desc">Memeriksa koneksi database, izin tulis storage, OPcache, dan latensi</span>
                    </div>
                    <span class="route-path">GET /api/health</span>
                </a>
                <a href="/hello/Developer" class="route-row">
                    <div class="route-meta">
                        <span class="route-name">Ekstraksi Parameter Dinamis</span>
                        <span class="route-desc">Menguji pengikatan parameter rute pada controller</span>
                    </div>
                    <span class="route-path">GET /hello/{name}</span>
                </a>
            </nav>
        </main>

        <footer>
            <span>Kyro Framework <?= e($version) ?></span>
            <span>Zona Waktu: <?= e($timezone) ?></span>
        </footer>
    </div>

    <script>
        (function () {
            var root = document.documentElement;
            var themeBtn = document.getElementById('theme-toggle');
            var themeLabel = document.getElementById('theme-label');
            var themes = ['auto', 'light', 'dark'];
            var labels = { auto: 'Otomatis', light: 'Terang', dark: 'Gelap' };

            function syncThemeLabel() {
                var current = root.getAttribute('data-theme') || 'auto';
                themeLabel.textContent = labels[current] || 'Otomatis';
            }

            syncThemeLabel();

            themeBtn.addEventListener('click', function () {
                var current = root.getAttribute('data-theme') || 'auto';
                var next = themes[(themes.indexOf(current) + 1) % themes.length];
                root.classList.add('no-transitions');
                root.setAttribute('data-theme', next);
                try {
                    localStorage.setItem('kyro-theme', next);
                } catch (e) {}
                syncThemeLabel();
                void root.offsetHeight;
                requestAnimationFrame(function () {
                    root.classList.remove('no-transitions');
                });
            });

            var tabs = Array.prototype.slice.call(document.querySelectorAll('.cmd-tab'));
            var cmdEl = document.getElementById('cli-command');
            function selectTab(tab) {
                tabs.forEach(function (t) {
                    t.setAttribute('aria-selected', 'false');
                    t.setAttribute('tabindex', '-1');
                });
                tab.setAttribute('aria-selected', 'true');
                tab.setAttribute('tabindex', '0');
                cmdEl.textContent = tab.getAttribute('data-cmd') || 'php kyro serve';
            }
            tabs.forEach(function (tab, idx) {
                tab.setAttribute('tabindex', idx === 0 ? '0' : '-1');
                tab.addEventListener('click', function () {
                    selectTab(tab);
                });
                tab.addEventListener('keydown', function (ev) {
                    if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
                        ev.preventDefault();
                        var nextIdx = ev.key === 'ArrowRight'
                            ? (idx + 1) % tabs.length
                            : (idx - 1 + tabs.length) % tabs.length;
                        selectTab(tabs[nextIdx]);
                        tabs[nextIdx].focus();
                    }
                });
            });

            var copyBtn = document.getElementById('copy-cmd-btn');
            copyBtn.addEventListener('click', function () {
                var cmd = cmdEl.textContent || '';
                var finish = function () {
                    copyBtn.textContent = 'Tersalin';
                    setTimeout(function () {
                        copyBtn.textContent = 'Salin';
                    }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(cmd).then(finish).catch(finish);
                } else {
                    finish();
                }
            });

            var probeBtn = document.getElementById('probe-run-btn');
            var resetBtn = document.getElementById('probe-reset-btn');
            var probeOut = document.getElementById('probe-output');

            probeBtn.addEventListener('click', function () {
                probeBtn.disabled = true;
                probeOut.setAttribute('data-state', 'loading');
                probeOut.textContent = 'Memeriksa /api/health...';

                fetch('/api/health', { headers: { 'Accept': 'application/json' } })
                    .then(function (res) {
                        return res.json().then(function (data) {
                            if (!res.ok) {
                                throw new Error('HTTP ' + res.status + ': ' + JSON.stringify(data));
                            }
                            probeOut.setAttribute('data-state', 'ok');
                            probeOut.textContent = JSON.stringify(data, null, 2);
                        });
                    })
                    .catch(function (err) {
                        probeOut.setAttribute('data-state', 'error');
                        probeOut.textContent = 'Gagal memeriksa health endpoint: ' + (err && err.message ? err.message : 'Unknown error');
                    })
                    .finally(function () {
                        probeBtn.disabled = false;
                    });
            });

            resetBtn.addEventListener('click', function () {
                probeOut.setAttribute('data-state', 'empty');
                probeOut.textContent = 'Belum dijalankan. Tekan "Jalankan Probe" untuk memeriksa respons langsung dari /api/health.';
            });
        })();
    </script>
</body>
</html>
