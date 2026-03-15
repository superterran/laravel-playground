<?php

namespace App\Mcp;

use Illuminate\Support\Facades\Artisan;
use PhpMcp\Server\Attributes\McpTool;

class RoutesTool
{
    /**
     * List all registered routes in the Laravel application.
     * Returns route method, URI, name, action, and middleware.
     */
    #[McpTool(name: 'list_routes')]
    public function listRoutes(string $method = null, string $path = null): array
    {
        Artisan::call('route:list', ['--json' => true]);
        $routes = json_decode(Artisan::output(), true) ?? [];

        if ($method) {
            $method = strtoupper($method);
            $routes = array_filter($routes, fn($r) => str_contains($r['method'] ?? '', $method));
        }

        if ($path) {
            $routes = array_filter($routes, fn($r) => str_contains($r['uri'] ?? '', $path));
        }

        return [
            'count' => count($routes),
            'routes' => array_values($routes),
        ];
    }
}
