<?php

declare(strict_types=1);

namespace ClientMode;

/**
 * Copies the released content values of a submitted layout onto the stored one.
 *
 * The stored layout is the only source of structure and settings: whatever else the browser sends is
 * dropped, never compared field by field. A different tree shape is refused as a whole.
 */
final class LayoutMerger
{
    /** Set by the agency on an element; everything inside inherits it. */
    public const MARK = 'yoolab_client';

    /** Set by the agency too: takes an element out of a release around it. Wins over every mark on it and inside it. */
    public const LOCK = 'yoolab_client_lock';

    /** Computed for the client's editor only, never stored. */
    public const OPEN = 'yoolab_client_open';

    /** Computed too: one flag per prop filled by dynamic content. */
    public const BOUND = 'yoolab_client_bound_';

    /** @var list<string> paths of values that differed but were not released, for the log */
    public array $refused = [];

    /** The first released value the sanitizer refused as a whole. The stored one stays. */
    public ?ValueRefused $rejected = null;

    public int $changed = 0;

    /**
     * @param \Closure(string $type): array<string, string> $contentFields field name => kind
     * @param \Closure(string $kind, string $value): string $sanitize '' for a non-empty value = refused
     */
    public function __construct(
        private readonly \Closure $contentFields,
        private readonly \Closure $sanitize,
    ) {}

    /** @throws StructureChanged */
    public function merge(\stdClass $stored, \stdClass $submitted, ?bool $around = false, string $path = '0'): \stdClass
    {
        $type = self::type($stored);
        $children = self::children($stored);
        $incoming = self::children($submitted);

        if ($type !== self::type($submitted) || count($children) !== count($incoming)) {
            throw new StructureChanged($path);
        }

        $props = self::props($stored);
        $new = self::props($submitted);
        $released = self::released($props, $around);
        $bound = self::boundProps($stored);

        foreach (($this->contentFields)($type) as $name => $kind) {
            $before = $props[$name] ?? '';
            $after = $new[$name] ?? '';

            if ($before === $after) {
                continue;
            }
            if (!$released || isset($bound[$name]) || !is_string($after)) {
                $this->refused[] = "{$path}.{$name}";
                continue;
            }

            $clean = ($this->sanitize)($kind, $after);
            if ($clean === '' && trim($after) !== '') {
                $this->refused[] = "{$path}.{$name}";
                $this->rejected ??= ValueRefused::of($kind, $after);
                continue;
            }
            if ($clean !== $before) {
                $props[$name] = $clean;
                $this->changed++;
            }
        }

        $stored->props = (object) $props;
        foreach ($children as $i => $child) {
            $children[$i] = $this->merge($child, $incoming[$i], $released, "{$path}-{$i}");
        }
        if ($children !== []) {
            $stored->children = $children;
        }

        return $stored;
    }

    /**
     * Released for clients, by its own mark or the one around it? Null = kept locked, and so is everything inside.
     *
     * @param array<string, mixed> $props
     */
    private static function released(array $props, ?bool $around): ?bool
    {
        return $around === null || !empty($props[self::LOCK]) ? null : $around || !empty($props[self::MARK]);
    }

    /**
     * Tells the client's editor which nodes are released (own mark or an ancestor's) and which props are dynamic.
     * The source definition itself is left out: merge() takes it from the stored layout. Encoded quotes are shown as typed.
     */
    public static function annotate(\stdClass $node, ?bool $around = false): \stdClass
    {
        $props = self::props($node);
        $released = self::released($props, $around);
        $props[self::OPEN] = $released === true;
        $bound = self::boundProps($node);
        foreach (array_keys($bound) as $name) {
            $props[self::BOUND . $name] = true;
        }
        // Released only: merge() would report any other value that comes back different.
        foreach ($released ? Content::ATTRIBUTE_FIELDS : [] as $name) {
            if (is_string($props[$name] ?? null) && !isset($bound[$name])) {
                $props[$name] = Markup::typed($props[$name]);
            }
        }
        unset($node->source);
        $node->props = (object) $props;
        foreach (self::children($node) as $child) {
            self::annotate($child, $released);
        }

        return $node;
    }

    private static function type(\stdClass $node): string
    {
        return is_string($node->type ?? null) ? $node->type : '';
    }

    /** @return array<string, mixed> */
    private static function props(\stdClass $node): array
    {
        $props = $node->props ?? [];

        return is_object($props) ? get_object_vars($props) : (is_array($props) ? $props : []);
    }

    /** @return list<\stdClass> */
    private static function children(\stdClass $node): array
    {
        $children = $node->children ?? [];
        if (!is_array($children)) {
            throw new StructureChanged('children');
        }
        foreach ($children as $child) {
            if (!$child instanceof \stdClass) {
                throw new StructureChanged('child');
            }
        }

        return array_values($children);
    }

    /** @return array<string, mixed> props filled by dynamic content: edited where the content lives */
    private static function boundProps(\stdClass $node): array
    {
        $bound = $node->source->props ?? null;

        return is_object($bound) ? get_object_vars($bound) : (is_array($bound) ? $bound : []);
    }
}
