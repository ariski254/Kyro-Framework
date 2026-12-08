<?php

declare(strict_types=1);

namespace Core;

use Core\Exceptions\HttpException;
use Core\Exceptions\ValidationException;
use ErrorException;
use Throwable;

/**
 * Converts uncaught exceptions into structured JSON or accessible HTML responses.
 */
class ExceptionHandler {
    private static bool $registered = false;

    public static function register(): void {
        if (self::$registered) {
            return;
        }
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        self::$registered = true;
    }

    public static function handleError(int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    public static function handleException(Throwable $e): void {
        if (php_sapi_name() === 'cli') {
            fwrite(STDERR, "\n\033[41;37m Exception: " . $e->getMessage() . " \033[0m\n");
            fwrite(STDERR, "In \033[33m" . $e->getFile() . "\033[0m on line \033[32m" . $e->getLine() . "\033[0m\n\n");
            fwrite(STDERR, $e->getTraceAsString() . "\n\n");
            return;
        }

        $request = Request::capture();
        self::toResponse($e, $request)->send($request->method() === 'HEAD');
    }

    public static function toResponse(Throwable $e, Request $request): Response {
        if ($e instanceof ValidationException) {
            if ($request->wantsJson()) {
                return Response::json([
                    'message' => 'Validasi gagal.',
                    'errors' => $e->getErrors(),
                ], 422);
            }

            $old = $request->all();
            unset($old['password'], $old['password_confirmation'], $old['_csrf_token']);
            Session::flash('errors', $e->getErrors());
            Session::flash('old', $old);
            $target = $request->header('Referer') ?? '/';
            return Response::redirect((string)$target, 302);
        }

        $statusCode = $e instanceof HttpException ? $e->getStatusCode() : 500;
        $headers = $e instanceof HttpException ? $e->getHeaders() : [];
        $debug = (bool)Config::get('app.debug', false);

        if ($statusCode >= 500 && class_exists(Logger::class)) {
            Logger::error($e->getMessage(), [
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'request_id' => $request->attribute('request_id'),
                'uri' => $request->uri(),
            ]);
        }

        if ($request->wantsJson()) {
            $payload = [
                'error' => true,
                'message' => ($debug || $statusCode < 500) ? $e->getMessage() : 'Internal Server Error',
            ];
            if ($debug) {
                $payload['exception'] = get_class($e);
                $payload['file'] = $e->getFile();
                $payload['line'] = $e->getLine();
                $payload['trace'] = explode("\n", $e->getTraceAsString());
            }
            return Response::json($payload, $statusCode, $headers);
        }

        $html = $debug
            ? self::renderDebugHtml($e, $statusCode)
            : self::renderProductionHtml($statusCode);

        return Response::make($html, $statusCode, array_merge(
            ['Content-Type' => 'text/html; charset=UTF-8'],
            $headers
        ));
    }

    public static function renderDebugHtml(Throwable $e, int $statusCode = 500): string {
        $file = $e->getFile();
        $line = $e->getLine();
        $lines = [];

        if (is_file($file) && is_readable($file)) {
            $fileContent = file($file) ?: [];
            $start = max(0, $line - 7);
            $end = min(count($fileContent) - 1, $line + 7);
            for ($i = $start; $i <= $end; $i++) {
                $lines[$i + 1] = $fileContent[$i];
            }
        }

        $trace = $e->getTrace();
        $message = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $exceptionClass = htmlspecialchars(get_class($e), ENT_QUOTES, 'UTF-8');
        $safeFile = htmlspecialchars($file, ENT_QUOTES, 'UTF-8');
        $baseFile = htmlspecialchars(basename($file), ENT_QUOTES, 'UTF-8');

        $codeRows = '';
        foreach ($lines as $num => $content) {
            $activeClass = $num === $line ? ' is-error-line' : '';
            $safeLine = htmlspecialchars($content, ENT_QUOTES, 'UTF-8');
            $codeRows .= "<div class=\"code-row{$activeClass}\"><span class=\"line-no\">{$num}</span><code class=\"line-src\">{$safeLine}</code></div>";
        }

        $traceRows = '';
        foreach ($trace as $idx => $t) {
            $call = htmlspecialchars(($t['class'] ?? '') . ($t['type'] ?? '') . ($t['function'] ?? '') . '()', ENT_QUOTES, 'UTF-8');
            $loc = isset($t['file'])
                ? htmlspecialchars((string)$t['file'], ENT_QUOTES, 'UTF-8') . ':' . (int)($t['line'] ?? 0)
                : '[internal]';
            $traceRows .= "<li class=\"trace-row\"><span class=\"trace-idx\">#{$idx}</span><div><div class=\"trace-fn\">{$call}</div><div class=\"trace-loc\">{$loc}</div></div></li>";
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>HTTP {$statusCode} | Kyro Debugger</title>
<style>
:root{--bg:#0b0c0e;--surface:#121418;--inset:#090a0c;--border:rgba(255,255,255,.1);--text:#f4f4f5;--muted:#9ca3af;--danger:#f87171;--danger-surface:rgba(248,113,113,.12);--danger-border:rgba(248,113,113,.35);--link:#93c5fd}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:ui-sans-serif,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.55;padding:24px 16px}
.wrap{max-width:1040px;margin:0 auto;display:grid;gap:20px}
.panel{background:var(--surface);border:1px solid var(--border);border-radius:10px;overflow:hidden}
.summary{padding:20px 24px;border-color:var(--danger-border)}
.meta-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px}
.status-pill{display:inline-flex;align-items:center;padding:3px 10px;border-radius:6px;font-size:12px;font-weight:600;background:var(--danger-surface);border:1px solid var(--danger-border);color:var(--danger);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
.class-name{font-size:13px;color:var(--muted);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
h1{font-size:22px;font-weight:600;letter-spacing:-.02em;margin-bottom:8px;word-break:break-word}
.location{font-size:13px;color:var(--muted);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
.location strong{color:var(--link);font-weight:600}
.panel-head{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;font-size:13px;font-weight:600}
.panel-sub{color:var(--muted);font-weight:400;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px}
.code-block{background:var(--inset);padding:10px 0;overflow-x:auto;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px}
.code-row{display:flex;padding:2px 16px;gap:16px}
.code-row.is-error-line{background:var(--danger-surface);box-shadow:inset 0 0 0 1px var(--danger-border)}
.line-no{min-width:38px;text-align:right;color:var(--muted);user-select:none}
.is-error-line .line-no{color:var(--danger);font-weight:700}
.line-src{white-space:pre;color:var(--text)}
.trace-list{list-style:none}
.trace-row{display:flex;gap:14px;padding:12px 16px;border-bottom:1px solid var(--border);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12.5px}
.trace-row:last-child{border-bottom:none}
.trace-idx{min-width:28px;text-align:right;color:var(--muted)}
.trace-fn{color:var(--link);font-weight:600;word-break:break-all}
.trace-loc{color:var(--muted);margin-top:2px;word-break:break-all}
</style>
</head>
<body>
<main class="wrap">
<section class="panel summary">
<div class="meta-row"><span class="status-pill">HTTP {$statusCode}</span><span class="class-name">{$exceptionClass}</span></div>
<h1>{$message}</h1>
<p class="location">{$safeFile} baris <strong>{$line}</strong></p>
</section>
<section class="panel">
<header class="panel-head"><span>Cuplikan Kode</span><span class="panel-sub">{$baseFile}:{$line}</span></header>
<div class="code-block">{$codeRows}</div>
</section>
<section class="panel">
<header class="panel-head"><span>Stack Trace</span><span class="panel-sub">Urutan Panggilan</span></header>
<ol class="trace-list">{$traceRows}</ol>
</section>
</main>
</body>
</html>
HTML;
    }

    public static function renderProductionHtml(int $statusCode = 500): string {
        $title = $statusCode === 503 ? 'Layanan Sedang Pemeliharaan' : 'Terjadi Kesalahan Server';
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$statusCode} | Kyro Framework</title>
<style>
:root{--bg:#f7f7f5;--surface:#ffffff;--border:rgba(17,19,23,.12);--text:#111317;--muted:#525866;--btn-bg:#111317;--btn-fg:#ffffff}
@media(prefers-color-scheme:dark){:root{--bg:#0b0c0e;--surface:#121418;--border:rgba(255,255,255,.12);--text:#f4f4f5;--muted:#a1a1aa;--btn-bg:#f4f4f5;--btn-fg:#0b0c0e}}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:ui-sans-serif,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
main{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:32px 28px;max-width:440px;width:100%}
.code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;font-weight:600;color:var(--muted);margin-bottom:8px}
h1{font-size:22px;font-weight:600;letter-spacing:-.02em;margin-bottom:10px}
p{color:var(--muted);font-size:15px;line-height:1.55;margin-bottom:20px}
a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 18px;border-radius:8px;background:var(--btn-bg);color:var(--btn-fg);text-decoration:none;font-size:14px;font-weight:500}
a:focus-visible{outline:2px solid currentColor;outline-offset:3px}
</style>
</head>
<body>
<main>
<div class="code">HTTP {$statusCode}</div>
<h1>{$title}</h1>
<p>Permintaan Anda belum dapat diproses saat ini. Periksa log server atau coba kembali beberapa saat lagi.</p>
<a href="/">Kembali ke Beranda</a>
</main>
</body>
</html>
HTML;
    }
}
