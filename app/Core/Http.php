<?php
declare(strict_types=1);

namespace App\Core;

/** রিডাইরেক্টের জন্য exception — কন্ট্রোলার থেকে সহজে বের হওয়ার উপায় */
final class HttpRedirect extends \RuntimeException
{
    public function __construct(public readonly string $location)
    {
        parent::__construct('redirect');
    }
}

final class HttpError extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message);
    }
}

final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = 200,
        public array $headers = ['Content-Type' => 'text/html; charset=UTF-8'],
    ) {
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, ['Content-Type' => 'application/json'] + $headers);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header("$k: $v");
        }
        echo $this->body;
    }
}

final class Request
{
    /** @param array<string,mixed> $query @param array<string,mixed> $post @param array<string,string> $headers */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $post = [],
        public array $headers = [],
        public string $raw = '',
        public array $files = [],
        public array $params = [],
    ) {
    }

    public static function capture(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            request_path(),
            $_GET,
            $_POST,
            $headers,
            (string) file_get_contents('php://input'),
            $_FILES,
        );
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $v = $this->post[$key] ?? $this->query[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);
        return is_scalar($v) ? (string) $v : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = en_digits($this->str($key));
        return is_numeric($v) ? (int) $v : $default;
    }

    public function num(string $key, float $default = 0.0): float
    {
        $v = str_replace([',', '৳', ' '], '', en_digits($this->str($key)));
        return is_numeric($v) ? (float) $v : $default;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function json(): array
    {
        $d = json_decode($this->raw, true);
        return is_array($d) ? $d : [];
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function wantsJson(): bool
    {
        return str_contains((string) $this->header('accept'), 'application/json') || $this->header('x-requested-with') === 'XMLHttpRequest';
    }
}
