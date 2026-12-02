<?php

namespace App\Services\Admin;

use RuntimeException;

class LaravelLogReader
{
    private const PAGE_SIZE = 25;

    private const MAX_ENTRY_BYTES = 524288;

    private const READ_BUFFER_BYTES = 65536;

    private const LEVELS = 'EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG';

    public function files(): array
    {
        $directory = realpath(storage_path('logs'));
        if ($directory === false || ! is_dir($directory)) {
            return [];
        }

        $files = [];
        foreach (glob($directory.DIRECTORY_SEPARATOR.'laravel*.log') ?: [] as $path) {
            $name = basename($path);
            if (! preg_match('/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/D', $name) || is_link($path)) {
                continue;
            }

            $realPath = realpath($path);
            if ($realPath === false || ! str_starts_with($realPath, $directory.DIRECTORY_SEPARATOR) || ! is_file($realPath)) {
                continue;
            }

            $files[] = [
                'name' => $name,
                'size' => filesize($realPath) ?: 0,
                'modified' => filemtime($realPath) ?: 0,
            ];
        }

        usort($files, fn ($left, $right) => $right['modified'] <=> $left['modified']);

        return $files;
    }

    public function page(array $filters, bool $errorsOnly = false): array
    {
        $files = $this->files();
        $selectedFile = $filters['file'] ?? ($files[0]['name'] ?? null);
        $path = $selectedFile === null ? null : $this->resolveFile($selectedFile);
        $summary = [
            'total' => 0,
            'errors' => 0,
            'critical' => 0,
            'warnings' => 0,
            'latest_error' => null,
        ];

        if ($path === null) {
            return [
                'files' => $files,
                'selected_file' => null,
                'entries' => [],
                'summary' => $summary,
                'total' => 0,
                'page' => 1,
                'last_page' => 1,
                'per_page' => self::PAGE_SIZE,
            ];
        }

        $total = 0;
        foreach ($this->records($path) as $record) {
            $summary['total']++;
            if ($record['level'] === 'error') {
                $summary['errors']++;
            } elseif ($record['level'] === 'critical') {
                $summary['critical']++;
            } elseif ($record['level'] === 'warning') {
                $summary['warnings']++;
            }

            if (in_array($record['level'], ['error', 'critical'], true)
                && ($summary['latest_error'] === null || $record['timestamp'] > $summary['latest_error'])) {
                $summary['latest_error'] = $record['timestamp'];
            }

            if ($this->matches($record, $filters, $errorsOnly)) {
                $total++;
            }
        }

        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, (int) ($filters['page'] ?? 1)), $lastPage);
        $start = max(0, $total - ($page * self::PAGE_SIZE));
        $end = $total - (($page - 1) * self::PAGE_SIZE);
        $entries = [];
        $matched = 0;

        foreach ($this->records($path) as $record) {
            if (! $this->matches($record, $filters, $errorsOnly)) {
                continue;
            }

            if ($matched >= $start && $matched < $end) {
                $entries[] = [
                    'offset' => $record['offset'],
                    'timestamp' => $record['timestamp'],
                    'level' => $record['level'],
                    'message' => $record['message'],
                    'source_file' => $record['source_file'],
                    'line_number' => $record['line_number'],
                ];
            }
            $matched++;
        }

        return [
            'files' => $files,
            'selected_file' => $selectedFile,
            'entries' => array_reverse($entries),
            'summary' => $summary,
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'per_page' => self::PAGE_SIZE,
        ];
    }

    public function entry(string $file, int $offset): array
    {
        $path = $this->resolveFile($file);
        if ($path === null || $offset < 0 || $offset >= (filesize($path) ?: 0)) {
            abort(404);
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open the selected Laravel log file.');
        }

        try {
            if (fseek($handle, $offset) !== 0) {
                abort(404);
            }

            $firstLine = fgets($handle, self::READ_BUFFER_BYTES);
            if ($firstLine === false || ! $this->isHeader($firstLine)) {
                abort(404);
            }

            $raw = $firstLine;
            $truncated = false;
            while (($line = fgets($handle, self::READ_BUFFER_BYTES)) !== false) {
                if ($this->isHeader($line)) {
                    break;
                }
                $this->appendEntry($raw, $line, $truncated);
            }

            return $this->parseRecord($raw, $offset, $truncated);
        } finally {
            fclose($handle);
        }
    }

    private function resolveFile(string $name): ?string
    {
        if (! preg_match('/^laravel(?:-\d{4}-\d{2}-\d{2})?\.log$/D', $name)) {
            return null;
        }

        foreach ($this->files() as $file) {
            if ($file['name'] === $name) {
                $directory = realpath(storage_path('logs'));
                $path = $directory.DIRECTORY_SEPARATOR.$name;
                $realPath = realpath($path);

                return $realPath !== false && str_starts_with($realPath, $directory.DIRECTORY_SEPARATOR)
                    ? $realPath
                    : null;
            }
        }

        return null;
    }

    private function records(string $path): \Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read the selected Laravel log file.');
        }

        try {
            $raw = null;
            $offset = 0;
            $truncated = false;
            while (($line = fgets($handle, self::READ_BUFFER_BYTES)) !== false) {
                $lineOffset = ftell($handle) - strlen($line);
                if ($this->isHeader($line)) {
                    if ($raw !== null) {
                        yield $this->parseRecord($raw, $offset, $truncated);
                    }
                    $raw = $line;
                    $offset = $lineOffset;
                    $truncated = false;
                } elseif ($raw !== null) {
                    $this->appendEntry($raw, $line, $truncated);
                }
            }

            if ($raw !== null) {
                yield $this->parseRecord($raw, $offset, $truncated);
            }
        } finally {
            fclose($handle);
        }
    }

    private function appendEntry(string &$entry, string $line, bool &$truncated): void
    {
        $remaining = self::MAX_ENTRY_BYTES - strlen($entry);
        if ($remaining <= 0) {
            $truncated = true;

            return;
        }

        $entry .= substr($line, 0, $remaining);
        if (strlen($line) > $remaining) {
            $truncated = true;
        }
    }

    private function isHeader(string $line): bool
    {
        return preg_match('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]\s+[^.\s]+\.('.self::LEVELS.'):/i', $line) === 1;
    }

    private function parseRecord(string $raw, int $offset, bool $truncated): array
    {
        $raw = $this->redact($raw);
        $lines = preg_split('/\r\n|\n|\r/', $raw) ?: [];
        $header = array_shift($lines) ?? '';
        preg_match(
            '/^\[(?<timestamp>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+[^.\s]+\.(?<raw_level>'.self::LEVELS.'):\s?(?<message>.*)$/i',
            $header,
            $matches,
        );

        $message = trim($matches['message'] ?? $header);
        $continuation = trim(implode(PHP_EOL, $lines));
        $fullMessage = trim($message.($continuation === '' ? '' : PHP_EOL.$continuation));
        $source = $this->sourceLocation($raw);
        $exceptionClass = null;
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_\\\\]*)(?::|$)/', $message, $classMatch)
            && (str_contains($classMatch[1], '\\') || preg_match('/(Exception|Error|Throwable)$/', $classMatch[1]))) {
            $exceptionClass = $classMatch[1];
        }

        return [
            'offset' => $offset,
            'timestamp' => $matches['timestamp'] ?? '',
            'raw_level' => strtoupper($matches['raw_level'] ?? 'INFO'),
            'level' => $this->normalizeLevel($matches['raw_level'] ?? 'INFO'),
            'message' => $message,
            'complete_message' => $fullMessage.($truncated ? PHP_EOL.'[Entry truncated for safety.]' : ''),
            'exception_class' => $exceptionClass,
            'source_file' => $source['path'],
            'line_number' => $source['line'],
            'stack_trace' => $continuation,
            'request_url' => $this->contextValue($raw, 'url|request_url'),
            'http_method' => $this->contextValue($raw, 'method|http_method'),
            'user_id' => $this->contextValue($raw, 'user_id|authenticated_user_id|userId'),
            'truncated' => $truncated,
        ];
    }

    private function sourceLocation(string $raw): array
    {
        $patterns = [
            '~(?<path>[A-Za-z]:[\\\\/][^\r\n()]+?\.php)\((?<line>\d+)\)~',
            '~(?<path>/[^\r\n():]+?\.php):(?<line>\d+)~',
            '~in (?<path>[^\s]+?\.php) on line (?<line>\d+)~i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $raw, $matches)) {
                return [
                    'path' => $matches['path'],
                    'line' => (int) $matches['line'],
                ];
            }
        }

        return ['path' => null, 'line' => null];
    }

    private function contextValue(string $raw, string $keys): ?string
    {
        $pattern = '~["\']?(?:'.$keys.')["\']?\s*(?:=>|:|=)\s*(?:"([^"]*)"|\'([^\']*)\'|([A-Za-z0-9_.:/?&=%+-]+))~i';
        if (! preg_match($pattern, $raw, $matches)) {
            return null;
        }

        foreach ([1, 2, 3] as $index) {
            if (isset($matches[$index]) && $matches[$index] !== '') {
                return $matches[$index];
            }
        }

        return null;
    }

    private function redact(string $value): string
    {
        $secretKeys = 'password|passwd|pwd|secret|token|api[_-]?key|access[_-]?key|client[_-]?secret|authorization|cookie|session[_-]?id|app[_-]?key|private[_-]?key|db[_-]?(?:user(?:name)?|password|pass)|database[_-]?(?:user(?:name)?|password|pass)|aws[_-]?(?:access[_-]?key(?:[_-]?id)?|secret[_-]?access[_-]?key)|mail[_-]?password|smtp[_-]?password';
        $value = preg_replace(
            '~(["\']?(?:'.$secretKeys.')["\']?\s*[:=]\s*)(?:"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|[^\r\n,;}\x22\x27]+)~i',
            '$1[REDACTED]',
            $value,
        ) ?? $value;
        $value = preg_replace('~(Authorization\s*:\s*)(?:Bearer|Basic)\s+\S+~i', '$1[REDACTED]', $value) ?? $value;
        $value = preg_replace('~\b(Bearer|Basic)\s+[A-Za-z0-9._\~+/-]+=*~i', '$1 [REDACTED]', $value) ?? $value;
        $value = preg_replace('~([?&](?:password|token|secret|key|signature|api_key|access_token)=)[^&#\s\x22\x27]+~i', '$1[REDACTED]', $value) ?? $value;
        $value = preg_replace('~(://[^:/@\s]+:)[^@\s/]+@~', '$1[REDACTED]@', $value) ?? $value;
        $value = preg_replace('~\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]*\b~', '[REDACTED_TOKEN]', $value) ?? $value;
        $value = preg_replace('~-----BEGIN [^-]*PRIVATE KEY-----.*?-----END [^-]*PRIVATE KEY-----~s', '[REDACTED_PRIVATE_KEY]', $value) ?? $value;

        return $value;
    }

    private function normalizeLevel(string $level): string
    {
        return match (strtoupper($level)) {
            'EMERGENCY', 'ALERT', 'CRITICAL' => 'critical',
            'ERROR' => 'error',
            'WARNING' => 'warning',
            'DEBUG' => 'debug',
            default => 'info',
        };
    }

    private function matches(array $record, array $filters, bool $errorsOnly): bool
    {
        if ($errorsOnly && ! in_array($record['level'], ['error', 'critical'], true)) {
            return false;
        }

        $date = substr($record['timestamp'], 0, 10);
        if (($filters['from'] ?? null) && $date < $filters['from']) {
            return false;
        }
        if (($filters['to'] ?? null) && $date > $filters['to']) {
            return false;
        }
        if (($filters['level'] ?? null) && $record['level'] !== $filters['level']) {
            return false;
        }
        if (($filters['message'] ?? null) && stripos($record['message'], $filters['message']) === false) {
            return false;
        }
        if (($filters['source_file'] ?? null) && stripos($record['source_file'] ?? '', $filters['source_file']) === false) {
            return false;
        }

        return true;
    }
}
