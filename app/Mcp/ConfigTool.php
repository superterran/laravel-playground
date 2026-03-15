<?php

namespace App\Mcp;

use PhpMcp\Server\Attributes\McpTool;
use PhpMcp\Server\Attributes\McpResource;

class ConfigTool
{
    /**
     * Get a Laravel configuration value by dot-notation key.
     * Example keys: "app.name", "database.default", "mail.mailers.smtp".
     * Returns null if the key does not exist.
     */
    #[McpTool(name: 'get_config')]
    public function getConfig(string $key): mixed
    {
        return config($key);
    }

    /**
     * Get the application environment summary including app name,
     * environment, debug mode, URL, PHP version, Laravel version,
     * database driver, cache driver, and queue connection.
     */
    #[McpResource(
        uri: 'laravel://environment',
        name: 'app_environment',
        mimeType: 'application/json'
    )]
    public function getEnvironment(): array
    {
        return [
            'app_name' => config('app.name'),
            'environment' => config('app.env'),
            'debug' => config('app.debug'),
            'url' => config('app.url'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name' => config('database.connections.' . config('database.default') . '.database'),
            'cache_driver' => config('cache.default'),
            'queue_connection' => config('queue.default'),
            'mail_mailer' => config('mail.default'),
            'session_driver' => config('session.driver'),
        ];
    }
}
