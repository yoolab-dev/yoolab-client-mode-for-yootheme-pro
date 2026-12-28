<?php

declare(strict_types=1);

namespace ClientMode;

/** The CMS side of "who is asking". */
interface Audience
{
    /** The current user may change released content only. Never true for the agency. */
    public function isClient(): bool;
}
