<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int,array{method:string,regex:string,keys:string[],handler:array|callable,mw:string[]}> */
    private array $routes = [];
    /** @var string[] */
    private array $groupMw = [];

    public function get(string $path, array|callable $handler, array $mw = []): void
    {
        $this->add('GET', $path, $handler, $mw);
    }

    public function post(string $path, array|callable $handler, array $mw = []): void
    {
        $this->add('POST', $path, $handler, $mw);
    }

    public function group(array $mw, callable $fn): void
    {
        $prev = $this->groupMw;
        $this->groupMw = array_merge($this->groupMw, $mw);
        $fn($this);
        $this->groupMw = $prev;
    }

    private function add(string $method, string $path, array|callable $handler, array $mw): void
    {
        $keys = [];
        $regex = preg_replace_callback('#\{([a-z_]+)\}#', function ($m) use (&$keys) {
            $keys[] = $m[1];
            return '([^/]+)';
        }, '/' . trim($path, '/'));
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . ($regex === '/' ? '/' : $regex) . '$#',
            'keys' => $keys,
            'handler' => $handler,
            'mw' => array_merge($this->groupMw, $mw),
        ];
    }

    public function dispatch(Request $req): Response
    {
        $allowed = false;
        foreach ($this->routes as $r) {
            if (!preg_match($r['regex'], $req->path, $m)) {
                continue;
            }
            if ($r['method'] !== $req->method) {
                $allowed = true;
                continue;
            }
            array_shift($m);
            $req->params = array_combine($r['keys'], array_map('rawurldecode', $m)) ?: [];
            foreach ($r['mw'] as $mw) {
                Middleware::handle($mw, $req);
            }
            $h = $r['handler'];
            if (is_array($h)) {
                [$class, $method] = $h;
                $result = (new $class())->$method($req, ...array_values($req->params));
            } else {
                $result = $h($req, ...array_values($req->params));
            }
            return $result instanceof Response ? $result : new Response((string) $result);
        }
        throw new HttpError($allowed ? 405 : 404);
    }
}
