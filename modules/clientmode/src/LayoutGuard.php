<?php

declare(strict_types=1);

namespace ClientMode;

use YOOtheme\Builder;

/** Rebuilds what a client submitted from the stored layout, for the save and for the preview alike. */
final class LayoutGuard
{
    /** @var array<string, int|string>|null the rebuilt save of this request, for logSave() */
    private static ?array $save = null;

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
            self::$save = $fields + ['changed' => $merger->changed];
        }

        return $layout;
    }

    /** After YOOtheme's controller: it may still answer with a newer version of the page instead of saving. */
    public static function logSave(string $answer): void
    {
        if (self::$save !== null && isset(Typed::map(json_decode($answer, true))['id'])) {
            Log::write('INFO', 'client_save', self::$save);
        }
        self::$save = null;
    }
}
