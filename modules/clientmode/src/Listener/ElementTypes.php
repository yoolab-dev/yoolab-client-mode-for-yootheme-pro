<?php

declare(strict_types=1);

namespace ClientMode\Listener;

use ClientMode\Audience;
use ClientMode\ElementType;

/** `builder.type|filter`: the agency gets the checkboxes, the client the content fields only. */
final class ElementTypes
{
    public function __construct(private readonly Audience $audience) {}

    /**
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    public function handle(array $type): array
    {
        return ElementType::filter($type, $this->audience->isClient());
    }
}
