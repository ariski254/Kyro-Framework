<!DOCTYPE html>
<html lang="id" data-theme="auto">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 | Halaman Tidak Ditemukan</title>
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
            --bg-canvas: #f7f7f5;
            --bg-surface: #ffffff;
            --border-subtle: rgba(17, 19, 23, 0.12);
            --text-primary: #111317;
            --text-secondary: #4b5260;
            --accent: #1d4ed8;
            --btn-bg: #111317;
            --btn-fg: #ffffff;
            --font-sans: ui-sans-serif, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        @media (prefers-color-scheme: dark) {
            :root[data-theme="auto"] {
                --bg-canvas: #0b0c0e;
                --bg-surface: #121418;
                --border-subtle: rgba(255, 255, 255, 0.11);
                --text-primary: #f4f4f5;
                --text-secondary: #a1a1aa;
                --accent: #60a5fa;
                --btn-bg: #f4f4f5;
                --btn-fg: #0b0c0e;
            }
        }

        :root[data-theme="dark"] {
            --bg-canvas: #0b0c0e;
            --bg-surface: #121418;
            --border-subtle: rgba(255, 255, 255, 0.11);
            --text-primary: #f4f4f5;
            --text-secondary: #a1a1aa;
            --accent: #60a5fa;
            --btn-bg: #f4f4f5;
            --btn-fg: #0b0c0e;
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
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            -webkit-font-smoothing: antialiased;
        }

        main {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 32px 28px;
            max-width: 440px;
            width: 100%;
        }

        .code {
            font-family: var(--font-mono);
            font-size: 13px;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }

        h1 {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.02em;
            margin-bottom: 10px;
        }

        p {
            color: var(--text-secondary);
            font-size: 15px;
            line-height: 1.55;
            margin-bottom: 20px;
        }

        .path {
            display: inline-block;
            font-family: var(--font-mono);
            font-size: 12.5px;
            color: var(--text-primary);
            background: var(--bg-canvas);
            border: 1px solid var(--border-subtle);
            padding: 2px 7px;
            border-radius: 5px;
            margin-bottom: 20px;
            word-break: break-all;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            background: var(--btn-bg);
            color: var(--btn-fg);
            text-decoration: none;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: opacity 150ms cubic-bezier(0.2, 0, 0, 1), transform 150ms ease-out;
        }

        @media (hover: hover) {
            .btn:hover {
                opacity: 0.9;
            }
        }

        .btn:active {
            transform: scale(0.96);
        }

        .btn:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 3px;
        }

        @media (prefers-reduced-motion: reduce) {
            .btn {
                transition: none;
            }
        }
    </style>
</head>
<body>
    <main>
        <div class="code">HTTP 404</div>
        <h1>Halaman tidak ditemukan</h1>
        <p>Rute yang Anda tuju tidak terdaftar atau telah dipindahkan pada aplikasi Kyro ini.</p>
        <?php if (!empty($uri)): ?>
            <div class="path"><?= e((string)$uri) ?></div><br>
        <?php endif; ?>
        <a href="/" class="btn">Kembali ke Beranda</a>
    </main>
</body>
</html>
