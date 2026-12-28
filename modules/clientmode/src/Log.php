<?php

declare(strict_types=1);

namespace ClientMode;

/** One JSON line per event on the PHP error log. Ids and field paths only: never content, names or tokens. */
final class Log
{
    /** @param array<string, scalar|list<string>|null> $fields */
    public static function write(string $level, string $event, array $fields = []): void
    {
        error_log((string) json_encode(['plugin' => 'clientmode', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES));
    }
}
