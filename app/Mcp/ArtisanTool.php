<?php

namespace App\Mcp;

use Illuminate\Support\Facades\Artisan;
use PhpMcp\Server\Attributes\McpTool;

class ArtisanTool
{
    /**
     * Allowed artisan command patterns. Commands must match one of these
     * patterns to be executed. Uses fnmatch-style wildcards.
     */
    private const ALLOWED_COMMANDS = [
        'migrate',
        'migrate:status',
        'migrate:rollback',
        'db:seed',
        'make:*',
        'route:list',
        'route:clear',
        'config:clear',
        'cache:clear',
        'view:clear',
        'optimize',
        'optimize:clear',
        'test',
        'about',
        'env',
        'schedule:list',
        'queue:work',
        'queue:retry',
        'queue:failed',
        'storage:link',
        'key:generate',
        'tinker',
        'inspire',
        'mcp:list',
        'mcp:discover',
    ];

    /**
     * Run a Laravel Artisan command and return its output.
     * Only commands matching the allowlist are permitted.
     * Pass arguments as a space-separated string (e.g. "make:model Post -m").
     */
    #[McpTool(name: 'run_artisan')]
    public function runArtisan(string $command, string $arguments = ''): array
    {
        // Validate against allowlist
        $allowed = false;
        foreach (self::ALLOWED_COMMANDS as $pattern) {
            if (fnmatch($pattern, $command)) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            return [
                'success' => false,
                'error' => "Command '{$command}' is not in the allowlist. Allowed: " . implode(', ', self::ALLOWED_COMMANDS),
            ];
        }

        // Parse arguments string into array
        $args = [];
        if ($arguments) {
            // Simple parsing: split by spaces, handle --key=value and --flag
            $parts = preg_split('/\s+/', trim($arguments));
            foreach ($parts as $part) {
                if (str_starts_with($part, '--')) {
                    $part = ltrim($part, '-');
                    if (str_contains($part, '=')) {
                        [$key, $value] = explode('=', $part, 2);
                        $args["--{$key}"] = $value;
                    } else {
                        $args["--{$part}"] = true;
                    }
                } elseif (str_starts_with($part, '-')) {
                    $args[$part] = true;
                } else {
                    // Positional argument — use 'name' key for make commands
                    if (str_starts_with($command, 'make:') && !isset($args['name'])) {
                        $args['name'] = $part;
                    }
                }
            }
        }

        try {
            $exitCode = Artisan::call($command, $args);
            $output = Artisan::output();

            return [
                'success' => $exitCode === 0,
                'exit_code' => $exitCode,
                'output' => trim($output),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * List all available artisan commands that are in the allowlist.
     */
    #[McpTool(name: 'list_artisan_commands')]
    public function listAllowedCommands(): array
    {
        return [
            'allowed_patterns' => self::ALLOWED_COMMANDS,
            'description' => 'Use run_artisan with any command matching these patterns. Wildcards (*) match any suffix.',
        ];
    }
}
