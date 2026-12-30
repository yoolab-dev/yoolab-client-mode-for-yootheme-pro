<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Typed;
use ClientMode\LayoutGuard;
use ClientMode\LayoutMerger;
use YOOtheme\Builder;
use YOOtheme\Builder\Wordpress\PostHelper;
use YOOtheme\Config;

use function YOOtheme\app;

/** The live preview renders whatever the browser sends: a client's preview shows the rebuilt page and nothing else. */
final class PreviewGuard
{
    private static string|false $storedConfig = false;

    /** `theme_mod_config` at -11: the stored settings, before YOOtheme applies the ones sent by the browser. */
    public static function rememberConfig(mixed $config): mixed
    {
        self::$storedConfig = is_string($config) ? $config : false;

        return $config;
    }

    /** `theme_mod_config` at -9: no settings, templates or widgets from the browser. */
    public static function dropSettings(mixed $config): mixed
    {
        if (is_admin() || !WordpressAudience::current()) {
            return $config;
        }
        $yooconfig = app(Config::class);
        if ($yooconfig->get('req.customizer') !== null) {
            $page = $yooconfig->get('req.customizer.page');
            $yooconfig->set('req.customizer', is_array($page) ? ['page' => $page] : []);
        }

        return self::$storedConfig;
    }

    /** `template_include`, before YOOtheme renders the previewed page. */
    public static function rebuild(mixed $template): mixed
    {
        // Runs for every visitor too. A fault below stops a client's preview only: rather no page than an unchecked one.
        if (WordpressAudience::current()) {
            self::rebuildPage();
        }

        return $template;
    }

    private static function rebuildPage(): void
    {
        $config = app(Config::class);
        if (!$config->get('app.isCustomizer')) {
            return;
        }

        $post = is_singular() ? get_queried_object() : null;
        $page = Typed::map($config->get('req.customizer.page'));
        $config->set('req.customizer', []);
        if ($post instanceof \WP_Post && current_user_can('edit_post', $post->ID) && !empty($page['content'])) {
            $layout = LayoutGuard::rebuild(
                app(Builder::class),
                PostHelper::matchContent($post->post_content),
                // Objects again: the merger tells {} from [].
                json_decode((string) json_encode($page['content'])),
                Sanitizer::sanitize(...),
                'preview',
                $post->ID,
                get_current_user_id(),
            );
            if ($layout !== null) {
                $config->set('req.customizer', ['page' => ['id' => $post->ID, 'content' => $layout]]);
            }
        }
    }

    /** `template_include` after YOOtheme: tell the editor what is released, leave out pages this client may not edit. */
    public static function annotate(mixed $template): mixed
    {
        $config = app(Config::class);
        if (!$config->get('app.isCustomizer') || !WordpressAudience::current()) {
            return $template;
        }
        $page = Typed::map($config->get('customizer.page'));
        if ($page !== [] && !current_user_can('edit_post', Typed::int($page['id'] ?? 0))) {
            $config->del('customizer.page');
        } elseif (($page['content'] ?? null) instanceof \stdClass) {
            $config->set('customizer.page.content', LayoutMerger::annotate($page['content']));
        }
        $config->del('customizer.template');

        return $template;
    }
}
