<?php

declare(strict_types=1);

namespace ClientMode;

/** What a client may not do outside the builder, and what they read then. */
final class Refusal
{
    public const CONTENT = 'Not saved. The content of this page can only be changed with "Edit content". To restore an earlier version, please ask your agency.';

    public const COPY = 'Not saved. This content was built with YOOtheme Pro, and only your agency can copy it.';

    /**
     * Layout JSON or null for none. Compares the data and not the text: YOOtheme hands the same layout to the editors
     * with other escapes, and saving a title sends it back.
     */
    public static function sameLayout(?string $one, ?string $other): bool
    {
        return $one === $other
            || ($one !== null && $other !== null && json_validate($one) && json_encode(json_decode($one)) === json_encode(json_decode($other)));
    }
}
