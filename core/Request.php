<?php

declare(strict_types=1);

namespace Core;

/**
 * Immutable-friendly HTTP request wrapper with lazy JSON body decoding and CIDR proxy trust.
 */
class Request {
    private static ?self $instance = null;
    private array $get;
    private array $post;
    private array $files;
    private array $server;
    private ?string $rawBody;
    private ?array $json = null;
    private array $attributes = [];

    private const ALLOWED_METHOD_OVERRIDES = ['PUT', 'PATCH', 'DELETE'];

    public function __construct(
        array $get = [],
        array $post = [],
        array $files = [],
        array $server = [],
        ?string $rawBody = null
    ) {
        $this->get = $get;
        $this->post = $post;
        $this->files = $files;
        $this->server = $server;
        $this->rawBody = $rawBody;
    }

    public static function capture(): self {
        if (!self::$instance) {
            self::$instance = new self($_GET, $_POST, $_FILES, $_SERVER);
        }
        return self::$instance;
    }

    public static function setInstance(?self $request): void {
        self::$instance = $request;
    }

    public static function instance(): self {
        return self::capture();
    }

    public function method(): string {
        $method = strtoupper((string)($this->server['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $override = $this->post['_method'] ?? $this->server['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;
            if ($override !== null) {
                $upper = strtoupper((string)$override);
                if (in_array($upper, self::ALLOWED_METHOD_OVERRIDES, true)) {
                    return $upper;
                }
            }
        }
        return $method;
    }

    public function isMethod(string $method): bool {
        return $this->method() === strtoupper($method);
    }

    public function uri(): string {
        $uri = (string)($this->server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $trimmed = trim((string)($path ?: '/'), '/');
        return $trimmed === '' ? '/' : '/' . $trimmed;
    }

    public function url(): string {
        $scheme = (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $this->server['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host . $this->uri();
    }

    public function fullUrl(): string {
        $url = $this->url();
        $query = $this->server['QUERY_STRING'] ?? '';
        return $query ? $url . '?' . $query : $url;
    }

    public function ip(): string {
        $remoteAddr = (string)($this->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $trustedProxies = (array)Config::get('security.trusted_proxies', []);

        if (empty($trustedProxies) || !$this->isIpTrusted($remoteAddr, $trustedProxies)) {
            return $remoteAddr;
        }

        if (!empty($this->server['HTTP_CF_CONNECTING_IP'])) {
            $cfIp = trim((string)$this->server['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
                return $cfIp;
            }
        }

        if (!empty($this->server['HTTP_X_FORWARDED_FOR'])) {
            $chain = array_reverse(array_map('trim', explode(',', (string)$this->server['HTTP_X_FORWARDED_FOR'])));
            foreach ($chain as $candidate) {
                if (!filter_var($candidate, FILTER_VALIDATE_IP)) {
                    continue;
                }
                if (!$this->isIpTrusted($candidate, $trustedProxies)) {
                    return $candidate;
                }
            }
        }

        return $remoteAddr;
    }

    public function getRawBody(): string {
        if ($this->rawBody === null) {
            $input = file_get_contents('php://input');
            $this->rawBody = $input !== false ? $input : '';
        }
        return $this->rawBody;
    }

    public function input(?string $key = null, mixed $default = null): mixed {
        $all = $this->all();
        if ($key === null) {
            return $all;
        }
        return $all[$key] ?? $default;
    }

    public function query(?string $key = null, mixed $default = null): mixed {
        if ($key === null) {
            return $this->get;
        }
        return $this->get[$key] ?? $default;
    }

    public function post(?string $key = null, mixed $default = null): mixed {
        if ($key === null) {
            return $this->post;
        }
        return $this->post[$key] ?? $default;
    }

    public function json(?string $key = null, mixed $default = null): mixed {
        if ($this->json === null) {
            $raw = $this->getRawBody();
            $decoded = $raw !== '' ? json_decode($raw, true) : [];
            $this->json = is_array($decoded) ? $decoded : [];
        }
        if ($key === null) {
            return $this->json;
        }
        return $this->json[$key] ?? $default;
    }

    public function all(): array {
        return array_merge($this->get, $this->post, $this->json());
    }

    public function only(array $keys): array {
        $all = $this->all();
        $result = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $result[$key] = $all[$key];
            }
        }
        return $result;
    }

    public function has(string $key): bool {
        $all = $this->all();
        return isset($all[$key]) && $all[$key] !== '';
    }

    public function header(string $key, mixed $default = null): mixed {
        $normalized = strtoupper(str_replace('-', '_', $key));
        if (isset($this->server['HTTP_' . $normalized])) {
            return $this->server['HTTP_' . $normalized];
        }
        if (in_array($normalized, ['CONTENT_TYPE', 'CONTENT_LENGTH', 'AUTHORIZATION'], true) && isset($this->server[$normalized])) {
            return $this->server[$normalized];
        }
        return $default;
    }

    public function bearerToken(): ?string {
        $header = (string)($this->header('Authorization') ?? '');
        if (preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
            return $matches[1];
        }
        return null;
    }

    public function isJson(): bool {
        $contentType = (string)($this->header('Content-Type') ?? '');
        $accept = (string)($this->header('Accept') ?? '');
        return str_contains($contentType, 'application/json') || str_contains($accept, 'application/json');
    }

    public function wantsJson(): bool {
        return $this->isJson() || str_starts_with($this->uri(), '/api/');
    }

    public function file(string $key): mixed {
        return $this->files[$key] ?? null;
    }

    public function setAttribute(string $key, mixed $value): self {
        $this->attributes[$key] = $value;
        return $this;
    }

    public function attribute(string $key, mixed $default = null): mixed {
        return $this->attributes[$key] ?? $default;
    }

    public function validate(array $rules, array $messages = []): array {
        return Validator::make($this->all(), $rules, $messages);
    }

    private function isIpTrusted(string $ip, array $trusted): bool {
        if (in_array('*', $trusted, true)) {
            return true;
        }
        foreach ($trusted as $range) {
            if (!is_string($range) || $range === '') {
                continue;
            }
            if ($ip === $range) {
                return true;
            }
            if (str_contains($range, '/') && $this->ipInCidr($ip, $range)) {
                return true;
            }
        }
        return false;
    }

    private function ipInCidr(string $ip, string $cidr): bool {
        [$subnet, $bitsStr] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }

        $bits = (int)$bitsStr;
        $maxBits = strlen($ipBin) * 8;
        if ($bits < 0 || $bits > $maxBits) {
            return false;
        }

        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($rem > 0) {
            $mask = (~((1 << (8 - $rem)) - 1)) & 0xFF;
            return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
        }
        return true;
    }

    public static function __callStatic(string $method, array $args): mixed {
        $instance = self::capture();
        return $instance->$method(...$args);
    }
}
