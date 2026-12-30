<?php

declare(strict_types=1);

namespace ClientMode;

use YOOtheme\Builder;

/** What counts as content. Allow-list: an unknown field is not content. Cleaning it is the CMS adapter's job. */
final class Content
{
    /** Raw-code elements: never editable by a client, marked or not. */
    private const array CODE_TYPES = ['html', 'code'];

    private const array TEXT_FIELDS = [
        'title', 'meta', 'content', 'link_text', 'label', 'author', 'footer', 'filter_all_label',
        'table_head_title', 'table_head_meta', 'table_head_content', 'table_head_image', 'table_head_link',
        'label_days', 'label_hours', 'label_minutes', 'label_seconds',
    ];

    /** Texts the templates print inside an HTML attribute, some of them without encoding quotes. */
    public const array ATTRIBUTE_FIELDS = [
        'link_aria_label', 'link_title', 'image_alt', 'background_image_alt', 'video_title',
        'label_email', 'label_button', 'label_first_name', 'label_last_name',
    ];

    private const array IMAGE_FIELDS = ['image', 'hover_image', 'thumbnail', 'background_image', 'poster'];

    private const array VIDEO_FIELDS = ['video', 'hover_video'];

    /** @param array<string, mixed> $field */
    public static function kind(string $type, string $name, array $field): ?string
    {
        if (in_array($type, self::CODE_TYPES, true) || ($field['editor'] ?? '') === 'code') {
            return null;
        }

        return match ($field['type'] ?? 'text') {
            'editor' => in_array($name, ['content', 'dialog'], true) ? 'html' : null,
            'image' => in_array($name, self::IMAGE_FIELDS, true) ? 'image' : null,
            'video' => in_array($name, self::VIDEO_FIELDS, true) ? 'video' : null,
            'datetime' => $name === 'date' ? 'date' : null,
            'location' => $name === 'location' ? 'location' : null,
            'link' => $name === 'link' ? 'link' : null,
            'text' => match (true) {
                $name === 'link' => 'link',
                in_array($name, self::TEXT_FIELDS, true) => 'text',
                in_array($name, self::ATTRIBUTE_FIELDS, true) => 'attribute',
                default => null,
            },
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $type element type as sent to the editor
     * @return array<string, string>
     */
    public static function fields(array $type): array
    {
        $kinds = [];
        foreach (Typed::map($type['fields'] ?? null) as $name => $field) {
            $kind = is_array($field) ? self::kind(Typed::string($type['name'] ?? ''), $name, Typed::map($field)) : null;
            if ($kind !== null) {
                $kinds[$name] = $kind;
            }
        }

        // A screen reader label alone (Social) is nothing a client would look for: the element stays with the agency.
        return array_keys($kinds) === ['link_aria_label'] ? [] : $kinds;
    }

    /** @param \Closure(string $kind, string $value): string $sanitize */
    public static function merger(Builder $builder, \Closure $sanitize): LayoutMerger
    {
        $cache = [];

        return new LayoutMerger(
            static function (string $type) use ($builder, &$cache): array {
                return $cache[$type] ??= ($definition = $builder->getType($type)) !== null
                    ? self::fields(['name' => $type] + $definition->jsonSerialize())
                    : [];
            },
            $sanitize,
        );
    }
}
