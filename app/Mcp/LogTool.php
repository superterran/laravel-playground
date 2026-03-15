<?php

namespace App\Mcp;

use Illuminate\Support\Facades\File;
use PhpMcp\Server\Attributes\McpTool;

class LogTool
{
    /**
     * Read the most recent entries from the Laravel application log.
     * Returns the last N lines from storage/logs/laravel.log.
     * Useful for debugging errors, checking recent activity, or monitoring the app.
     */
    #[McpTool(name: 'read_logs')]
    public function readLogs(int $lines = 50, string $level = null): array
    {
        $logFile = storage_path('logs/laravel.log');

        if (!File::exists($logFile)) {
            return [
                'success' => false,
                'error' => 'Log file does not exist at storage/logs/laravel.log',
            ];
        }

        $lines = min($lines, 500);

        // Read last N lines efficiently
        $content = $this->tailFile($logFile, $lines);

        if ($level) {
            // Filter to only entries matching the requested log level
            $level = strtolower($level);
            $validLevels = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

            if (!in_array($level, $validLevels)) {
                return [
                    'success' => false,
                    'error' => "Invalid level '{$level}'. Valid: " . implode(', ', $validLevels),
                ];
            }

            $pattern = '/\b' . strtoupper($level) . '\b/i';
            $filteredLines = array_filter(
                explode("\n", $content),
                fn($line) => preg_match($pattern, $line)
            );
            $content = implode("\n", $filteredLines);
        }

        return [
            'success' => true,
            'file' => 'storage/logs/laravel.log',
            'file_size' => File::size($logFile),
            'content' => $content,
        ];
    }

    /**
     * Clear the Laravel application log file.
     */
    #[McpTool(name: 'clear_logs')]
    public function clearLogs(): array
    {
        $logFile = storage_path('logs/laravel.log');

        if (!File::exists($logFile)) {
            return ['success' => true, 'message' => 'Log file did not exist.'];
        }

        File::put($logFile, '');

        return ['success' => true, 'message' => 'Log file cleared.'];
    }

    /**
     * Read the last N lines of a file without loading the entire file.
     */
    private function tailFile(string $path, int $lines): string
    {
        $file = new \SplFileObject($path, 'r');
        $file->seek(PHP_INT_MAX);
        $totalLines = $file->key();

        $start = max(0, $totalLines - $lines);
        $file->seek($start);

        $output = [];
        while (!$file->eof()) {
            $line = $file->fgets();
            if ($line !== false) {
                $output[] = rtrim($line);
            }
        }

        return implode("\n", $output);
    }
}
