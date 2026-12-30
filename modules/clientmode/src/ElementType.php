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
        $fieldset = Typed::map($type['fieldset'] ?? null);
        $default = Typed::map($fieldset['default'] ?? null);
        if (!isset($default['fields'])) {
            return $type;
        }
        $fields = Typed::map($type['fields'] ?? null);

        // For the pencil in the builder list (editor.js): no pencil where there is nothing to edit.
        $type[self::FIELDS] = array_keys(Content::fields($type));
        $type[self::ITEMS] = array_filter($fields, self::holdsElements(...)) !== [];

        if ($client) {
            return self::clientType($type, $fields);
        }

        return ['fields' => $fields + self::boxes(), 'fieldset' => ['default' => self::withBoxes($default)] + $fieldset] + $type;
    }

    /** The items of a grid, gallery…, or the layout inside a Sublayout: each has its own panel and its own release. */
    private static function holdsElements(mixed $field): bool
    {
        return is_array($field) && in_array($field['type'] ?? '', ['content-items', 'builder-fragment'], true);
    }

    /** @return array<string, array<string, string>> */
    private static function boxes(): array
    {
        $boxes[LayoutMerger::MARK] = [
            'label' => 'Client Mode',
            'description' => 'Clients can change the texts, images, videos and links of this element and everything inside it.',
            'type' => 'checkbox',
            'text' => 'Client can edit',
        ];
        // editor.js shows it only inside something released.
        $boxes[LayoutMerger::LOCK] = [
            'description' => 'Clients cannot change this element or anything inside it, whatever else is ticked.',
            'type' => 'checkbox',
            'text' => 'Keep locked',
        ];

        return $boxes;
    }

    /**
     * On top of the tab "Advanced", or in a tab of their own.
     *
     * @param array<string, mixed> $default the element's panel
     * @return array<string, mixed>
     */
    private static function withBoxes(array $default): array
    {
        $boxes = array_keys(self::boxes());
        $tabs = (array) $default['fields'];
        foreach ($tabs as $key => $tab) {
            if (is_array($tab) && ($tab['title'] ?? '') === 'Advanced' && is_array($tab['fields'] ?? null)) {
                $tab['fields'] = [...$boxes, ...$tab['fields']];
                $tabs[$key] = $tab;

                return ['fields' => $tabs] + $default;
            }
        }
        array_push($tabs, ...(($default['type'] ?? '') === 'tabs' ? [['title' => 'Client', 'fields' => $boxes]] : $boxes));

        return ['fields' => $tabs] + $default;
    }

    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $all
     * @return array<string, mixed>
     */
    private static function clientType(array $type, array $all): array
    {
        $fields = [];
        foreach ($all as $name => $field) {
            if (!is_array($field)) {
                continue;
            }
            $field = Typed::map($field);
            $items = self::holdsElements($field);
            if (!$items && Content::kind(Typed::string($type['name'] ?? ''), $name, $field) === null) {
                continue;
            }
            // No "Dynamic" button: bound values are edited where the content lives.
            unset($field['source'], $field['buttons']);
            // Some texts have only a placeholder ("Hours"), which is gone once they are filled in.
            $label = $field['label'] ?? Typed::map($field['attrs'] ?? null)['placeholder'] ?? null;
            if (!$items && is_string($label)) {
                $field['label'] = $label;
            }
            if (!$items) {
                $show = isset($field['show']) ? ' && (' . Typed::string($field['show']) . ')' : '';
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
