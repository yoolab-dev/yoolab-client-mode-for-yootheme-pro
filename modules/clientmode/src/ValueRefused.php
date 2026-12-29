<?php

declare(strict_types=1);

namespace ClientMode;

/** A released value that cannot be stored. The message is for the client. */
final class ValueRefused extends \RuntimeException
{
    public static function of(string $kind, string $value): self
    {
        $value = mb_strimwidth(trim($value), 0, 80, '…');

        return new self(match ($kind) {
            'image' => "Not saved. Pictures must come from this site's media library. Pick or upload the file instead of entering this address: {$value}",
            'video' => "Not saved. A video must come from this site's media library, YouTube or Vimeo: {$value}",
            'date' => "Not saved. This is not a date: {$value}",
            'location' => "Not saved. This address was not found on the map. Pick a place from the list or on the map: {$value}",
            'link' => "Not saved. This link cannot be used: {$value}",
            default => "Not saved. This text contains only code that is not allowed: {$value}",
        });
    }
}
