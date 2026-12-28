<?php

declare(strict_types=1);

namespace ClientMode;

use YOOtheme\Builder;

/** Rebuilds what a client submitted from the stored layout, for the save and for the preview alike. */
final class LayoutGuard
{
    /**
     * @param string|null $stored layout JSON as stored, null when the page has none
     * @param \Closure(string $kind, string $value): string $sanitize
     * @return \stdClass|null null = refuse
     * @throws ValueRefused on a save; the preview shows the stored value instead
     */
    public static function rebuild(Builder $builder, ?string $stored, mixed $submitted, \Closure $sanitize, string $context, int $page, int $user): ?\stdClass
    {
        $layout = $stored === null ? null : $builder->load($stored);
        if ($layout === null || !$submitted instanceof \stdClass) {
            return null;
        }
        $fields = ['page' => $page, 'user' => $user, 'context' => $context];

        $merger = Content::merger($builder, $sanitize);
        try {
            $layout = $merger->merge($layout, $submitted);
        } catch (StructureChanged $e) {
            Log::write('WARN', 'structure_refused', $fields + ['path' => $e->getMessage()]);

            return null;
        }
        if ($merger->refused !== []) {
            Log::write('WARN', 'values_refused', $fields + ['paths' => $merger->refused]);
        }
        if ($context === 'save') {
            if ($merger->rejected !== null) {
                throw $merger->rejected;
            }
            Log::write('INFO', 'client_save', $fields + ['changed' => $merger->changed]);
        }

        return $layout;
    }
}
