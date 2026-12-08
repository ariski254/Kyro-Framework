<?php

declare(strict_types=1);

namespace Core;

use InvalidArgumentException;

/**
 * HTTP response builder with header injection protection and non-exiting file/stream delivery.
 */
class Response {
    protected int $statusCode = 200;
    protected array $headers = [];
    protected array $cookies = [];
    protected string $content = '';
    protected ?string $downloadFilePath = null;
    protected mixed $streamCallback = null;

    public function __construct(string $content = '', int $statusCode = 200, array $headers = []) {
        $this->content = $content;
        $this->statusCode = $statusCode;
        $this->withHeaders($headers);
    }

    public static function make(string $content = '', int $statusCode = 200, array $headers = []): self {
        return new self($content, $statusCode, $headers);
    }

    public function status(int $code): self {
        $this->statusCode = $code;
        return $this;
    }

    public function header(string $name, string $value): self {
        $this->assertNoCrlf($name);
        $this->assertNoCrlf($value);
        $this->headers[$name] = $value;
        return $this;
    }

    public function withHeaders(array $headers): self {
        foreach ($headers as $name => $value) {
            $this->header((string)$name, (string)$value);
        }
        return $this;
    }

    public function withCookie(
        string $name,
        string $value,
        int $minutes = 0,
        string $path = '/',
        string $domain = '',
        bool $secure = false,
        bool $httpOnly = true,
        string $sameSite = 'Lax'
    ): self {
        $this->assertNoCrlf($name);
        $this->assertNoCrlf($value);
        $this->cookies[] = [
            'name' => $name,
            'value' => $value,
            'expires' => $minutes > 0 ? time() + ($minutes * 60) : ($minutes < 0 ? time() - 3600 : 0),
            'path' => $path,
            'domain' => $domain,
            'secure' => $secure,
            'httponly' => $httpOnly,
            'samesite' => $sameSite,
        ];
        return $this;
    }

    public function content(string $content): self {
        $this->content = $content;
        return $this;
    }

    public function getStatusCode(): int {
        return $this->statusCode;
    }

    public function getContent(): string {
        return $this->content;
    }

    public function getHeaders(): array {
        return $this->headers;
    }

    public function getHeader(string $name): ?string {
        $needle = strtolower($name);
        foreach ($this->headers as $k => $v) {
            if (strtolower($k) === $needle) {
                return $v;
            }
        }
        return null;
    }

    public static function json(mixed $data, int $statusCode = 200, array $headers = []): self {
        $headers['Content-Type'] = 'application/json; charset=UTF-8';
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return new self($encoded !== false ? $encoded : '{}', $statusCode, $headers);
    }

    public static function view(string $view, array $data = [], int $statusCode = 200): self {
        $content = View::render($view, $data);
        return new self($content, $statusCode, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function redirect(string $url, int $statusCode = 302): self {
        return new self('', $statusCode, ['Location' => $url]);
    }

    public static function noContent(int $statusCode = 204, array $headers = []): self {
        return new self('', $statusCode, $headers);
    }

    public static function download(string $filePath, ?string $fileName = null, array $headers = []): self {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return self::make('File not found.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $safeName = str_replace(['"', "\r", "\n"], '', $fileName ?? basename($filePath));
        $response = new self('', 200, array_merge([
            'Content-Description' => 'File Transfer',
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
            'Cache-Control' => 'must-revalidate',
            'Content-Length' => (string)filesize($filePath),
        ], $headers));
        $response->downloadFilePath = $filePath;
        return $response;
    }

    public static function stream(callable $callback, int $statusCode = 200, array $headers = []): self {
        $response = new self('', $statusCode, $headers);
        $response->streamCallback = $callback;
        return $response;
    }

    public function send(bool $withoutBody = false): void {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}");
            }
            foreach ($this->cookies as $cookie) {
                setcookie($cookie['name'], $cookie['value'], [
                    'expires' => $cookie['expires'],
                    'path' => $cookie['path'],
                    'domain' => $cookie['domain'],
                    'secure' => $cookie['secure'],
                    'httponly' => $cookie['httponly'],
                    'samesite' => $cookie['samesite'],
                ]);
            }
        }

        if ($withoutBody || $this->statusCode === 204 || $this->statusCode === 304) {
            return;
        }

        if ($this->downloadFilePath !== null) {
            readfile($this->downloadFilePath);
            return;
        }

        if ($this->streamCallback !== null) {
            ($this->streamCallback)();
            return;
        }

        echo $this->content;
    }

    private function assertNoCrlf(string $value): void {
        if (str_contains($value, "\r") || str_contains($value, "\n") || str_contains($value, "\0")) {
            throw new InvalidArgumentException('Header name or value must not contain CR/LF/NULL bytes.');
        }
    }
}
