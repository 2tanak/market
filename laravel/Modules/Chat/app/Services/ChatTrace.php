<?php

namespace Modules\Chat\Services;

use Illuminate\Support\Facades\Redis;
use Throwable;

class ChatTrace
{
    public const LOG_RELATIVE_PATH = 'logs/chat_trace.log';

    public static function enabled(): bool
    {
        return (bool) env('CHAT_TRACE', config('app.debug', false));
    }

    public static function logPath(): string
    {
        return storage_path(self::LOG_RELATIVE_PATH);
    }

    /**
     * Форматирует строку трассировки один в один как в терминале (make trace_chat), без ANSI-кодов.
     */
    public static function formatTerminalLine(array $entry): string
    {
        $time = (string) ($entry['time'] ?? now()->format('H:i:s.v'));
        $tag = str_pad((string) ($entry['tag'] ?? 'TRACE'), 9, ' ');
        $message = (string) ($entry['message'] ?? '');

        return "[{$time}] [{$tag}] {$message}" . PHP_EOL;
    }

    /**
     * Если лог-файл остался с предыдущего дня — автоматически очищает его перед записью нового дня.
     */
    public static function ensureFreshForToday(?string $path = null): void
    {
        $path = $path ?? self::logPath();

        clearstatcache(true, $path);
        if (! is_file($path) || filesize($path) === 0) {
            return;
        }

        $mtime = @filemtime($path);
        if ($mtime !== false && date('Y-m-d', $mtime) !== now()->format('Y-m-d')) {
            @file_put_contents($path, '');
        }
    }

    /**
     * Записывает шаг трассировки в storage/logs/chat_trace.log.
     */
    public static function writeToLogFile(array $entry): void
    {
        try {
            $path = self::logPath();
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            self::ensureFreshForToday($path);
            @file_put_contents($path, self::formatTerminalLine($entry), FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // Запись лога трассировки не должна влиять на основной поток выполнения
        }
    }

    /**
     * Принудительно очищает файл лога трассировки чата.
     */
    public static function clearLog(): string
    {
        $path = self::logPath();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        file_put_contents($path, '');

        return $path;
    }

    /**
     * Записывает шаг цепочки чата в storage/logs/chat_trace.log и публикует в Redis Pub/Sub канал chat_trace.
     */
    public static function step(string $tag, string $message, array $data = []): void
    {
        if (! self::enabled()) {
            return;
        }

        $payload = [
            'time' => now()->format('H:i:s.v'),
            'tag' => $tag,
            'message' => $message,
        ];

        if (! empty($data)) {
            $payload['data'] = $data;
        }

        self::writeToLogFile($payload);

        try {
            Redis::publish('chat_trace', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (Throwable) {
            // Трассировка никогда не должна ломать основной поток выполнения
        }
    }

    /**
     * Форматирует массив данных реквеста в наглядную строку перечислением ключей и значений.
     */
    public static function formatPairs(array $items): string
    {
        if (empty($items)) {
            return '(пусто)';
        }

        $parts = [];
        foreach ($items as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $formatted = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (is_null($value)) {
                $formatted = 'null';
            } elseif (is_bool($value)) {
                $formatted = $value ? 'true' : 'false';
            } elseif (is_string($value)) {
                $short = mb_strlen($value) > 80 ? mb_substr($value, 0, 80) . '…' : $value;
                $formatted = '"' . $short . '"';
            } else {
                $formatted = (string) $value;
            }
            $parts[] = "{$key}={$formatted}";
        }

        return implode(', ', $parts);
    }
}
