<?php

declare(strict_types=1);

namespace ClientMode\Listener;

use ClientMode\Audience;
use ClientMode\ElementType;
use ClientMode\Guard;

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
        if ($this->audience->isClient()) {
            // Not guarded: a fault must stop the client's editor, not show it every field.
            return ElementType::filter($type, true);
        }

        return Guard::run('element types', static fn(): array => ElementType::filter($type, false), $type);
    }
}
