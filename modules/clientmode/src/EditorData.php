<?php

declare(strict_types=1);

namespace ClientMode;

use YOOtheme\Config;

/** Theme settings (API keys included) stay on the server: a client's editor receives the builder only. */
final class EditorData
{
    public static function scrub(Config $config): void
    {
        if ($config->get('customizer.config') !== null) {
            $config->set('customizer.config', []);
        }
        // Replaced as a whole: some panel names contain a dot, which Config would read as a path.
        foreach (['sections' => 'builder-pages', 'panels' => 'builder'] as $group => $keep) {
            $entries = (array) $config->get("customizer.{$group}");
            if ($entries !== []) {
                $config->set("customizer.{$group}", array_intersect_key($entries, [$keep => true]));
            }
        }
        $config->del('customizer.template');
    }
}
