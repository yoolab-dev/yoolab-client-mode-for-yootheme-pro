<?php

declare(strict_types=1);

namespace ClientMode;

/** The editor's field definitions, per audience. */
final class ElementType
{
    public const FIELDS = 'yoolab_client_fields';

    public const ITEMS = 'yoolab_client_items';

    /**
     * `builder.type|filter`: the agency gets two checkboxes per element; the client keeps the content fields only.
     *
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    public static function filter(array $type, bool $client): array
    {
        if (!isset($type['fieldset']['default']['fields'])) {
            return $type;
        }

        // For the pencil in the builder list (editor.js): no pencil where there is nothing to edit.
        $type[self::FIELDS] = array_keys(Content::fields($type));
        $type[self::ITEMS] = array_filter(
            $type['fields'] ?? [],
            static fn(mixed $field): bool => is_array($field) && ($field['type'] ?? '') === 'content-items',
        ) !== [];

        return $client ? self::clientType($type) : self::agencyType($type);
    }

    /**
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    private static function agencyType(array $type): array
    {
        $type['fields'][LayoutMerger::MARK] = [
            'label' => 'Client Mode',
            'description' => 'Clients can change the texts, images and links of this element and everything inside it.',
            'type' => 'checkbox',
            'text' => 'Client can edit',
        ];
        // editor.js shows it only inside something released.
        $type['fields'][LayoutMerger::LOCK] = [
            'description' => 'Clients cannot change this element or anything inside it, whatever else is ticked.',
            'type' => 'checkbox',
            'text' => 'Keep locked',
        ];
        $boxes = [LayoutMerger::MARK, LayoutMerger::LOCK];
        $tabs = &$type['fieldset']['default']['fields'];
        foreach ($tabs as &$tab) {
            if (is_array($tab) && ($tab['title'] ?? '') === 'Advanced' && is_array($tab['fields'] ?? null)) {
                array_unshift($tab['fields'], ...$boxes);

                return $type;
            }
        }
        unset($tab);
        array_push($tabs, ...(($type['fieldset']['default']['type'] ?? '') === 'tabs'
            ? [['title' => 'Client', 'fields' => $boxes]]
            : $boxes));

        return $type;
    }

    /**
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    private static function clientType(array $type): array
    {
        $fields = [];
        foreach ($type['fields'] as $name => $field) {
            if (!is_array($field)) {
                continue;
            }
            $items = ($field['type'] ?? '') === 'content-items';
            if (!$items && Content::kind((string) ($type['name'] ?? ''), (string) $name, $field) === null) {
                continue;
            }
            // No "Dynamic" button: bound values are edited where the content lives.
            unset($field['source'], $field['buttons']);
            if (!$items) {
                $show = isset($field['show']) ? " && ({$field['show']})" : '';
                $field['show'] = LayoutMerger::OPEN . ' && !' . LayoutMerger::BOUND . $name . $show;
                // In its place, why it cannot be edited here.
                $fields["_yoolab_client_bound_{$name}"] = array_intersect_key($field, ['label' => 1]) + [
                    'type' => 'description',
                    'description' => 'Filled in automatically from your site. To change it, ask your agency.',
                    'show' => LayoutMerger::OPEN . ' && ' . LayoutMerger::BOUND . $name . $show,
                ];
            }
            $fields[$name] = $field;
        }
        $fields['_yoolab_client_locked'] = [
            'type' => 'description',
            'description' => 'This element is managed by your agency.',
        ] + ($fields === [] ? [] : ['show' => '!' . LayoutMerger::OPEN]);
        $type['fields'] = $fields;
        // Tabs, even if only one: YOOtheme draws the panel's title with them.
        $type['fieldset'] = ['default' => ['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => array_keys($fields)]]]];

        return $type;
    }
}
