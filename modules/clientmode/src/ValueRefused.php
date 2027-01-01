<?php

declare(strict_types=1);

namespace ClientMode;

/** A released value that cannot be stored. $text and $value are for the client, in their language; the message is the same in English. */
final class ValueRefused extends \RuntimeException
{
    private function __construct(public readonly string $text, public readonly string $value)
    {
        parent::__construct(sprintf($text, $value));
    }

    public static function of(string $kind, string $value): self
    {
        $value = mb_strimwidth(trim($value), 0, 80, '…');

        return new self(match ($kind) {
            'image' => "Not saved. Pictures must come from this site's media library. Pick or upload the file instead of entering this address: %s",
            'video' => "Not saved. A video must come from this site's media library, YouTube or Vimeo: %s",
            'date' => 'Not saved. This is not a date: %s',
            'location' => 'Not saved. This address was not found on the map. Pick a place from the list or on the map: %s',
            'link' => 'Not saved. This link cannot be used: %s',
            default => 'Not saved. This text contains only code that is not allowed: %s',
        }, $value);
    }
}
