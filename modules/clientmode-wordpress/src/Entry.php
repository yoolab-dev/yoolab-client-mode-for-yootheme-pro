<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Typed;
use ClientMode\Guard;
use YOOtheme\Builder\Wordpress\PostHelper;
use YOOtheme\Url;

/**
 * The client's ways into the builder. YOOtheme shows its own only to `edit_theme_options`.
 *
 * No WordPress class as a native parameter type in hook methods: YOOtheme's loader would build a new, empty object.
 */
final class Entry
{
    /** A page with a builder layout that the current user may edit. */
    public static function editable(int $id): bool
    {
        return $id > 0
            && current_user_can('edit_post', $id)
            && PostHelper::matchContent(Typed::string(get_post_field('post_content', $id, 'raw'))) !== null;
    }

    /**
     * `page_row_actions` / `post_row_actions`.
     *
     * @param array<string, string> $actions
     * @param \WP_Post $post
     * @return array<string, string>
     */
    public static function rowAction(array $actions, $post): array
    {
        return Guard::run('row action', static function () use ($actions, $post): array {
            if (WordpressAudience::current() && self::editable($post->ID)) {
                $actions['yoolab-client-mode'] = sprintf('<a href="%s">%s</a>', esc_url(self::link($post->ID)), esc_html(self::label()));
            }

            return $actions;
        }, $actions);
    }

    /**
     * `admin_bar_menu`: on the page itself.
     *
     * @param \WP_Admin_Bar $bar
     */
    public static function adminBar($bar): void
    {
        Guard::run('admin bar', static function () use ($bar): void {
            $id = !is_admin() && is_singular() ? (int) get_queried_object_id() : 0;
            if ($id > 0 && WordpressAudience::current() && self::editable($id)) {
                $bar->add_node(['id' => 'yoolab-client-mode', 'title' => esc_html(self::label()), 'href' => self::link($id)]);
            }
        });
    }

    /** `admin_menu`: the list of pages this client can edit. */
    public static function menu(): void
    {
        Guard::run('menu', self::addMenu(...));
    }

    private static function addMenu(): void
    {
        // Without `edit_posts` WordPress refuses the customizer: no way in that ends at an error page.
        if (!WordpressAudience::current() || !current_user_can('edit_posts')) {
            return;
        }
        // Never the bare customizer address: YOOtheme's own menu item has it, and WordPress hides every item that shares
        // its address with one the user may not see.
        $slug = Url::relative(
            wp_make_link_relative(Url::route('customizer', ['section' => 'builder-pages'])),
            wp_make_link_relative(get_admin_url()),
        );
        // WordPress asks for an address that is not empty; without one there is no way in to offer.
        if ($slug === '' || $slug === '0') {
            return;
        }
        add_menu_page('', self::label(), WordpressAudience::CAPABILITY, $slug, '', 'dashicons-edit-page', 3);
    }

    /**
     * `admin_footer` on the post editors: YOOtheme prints a locked "YOOtheme" box for users without
     * `edit_theme_options`. For a client it becomes the way into the builder.
     */
    public static function editorBox(): void
    {
        Guard::run('editor box', self::printBox(...));
    }

    private static function printBox(): void
    {
        $id = (int) get_the_ID();
        if (get_current_screen()?->base !== 'post' || !WordpressAudience::current() || !self::editable($id)) {
            return;
        }
        // Printed after YOOtheme's box and before its script, which moves the box into the editor.
        wp_print_inline_script_tag(sprintf(
            'document.querySelectorAll(".tm-editor .tm-disabled").forEach((box) => {
                const link = document.createElement("a");
                link.className = "tm-button";
                link.href = %s;
                link.textContent = %s;
                box.replaceWith(link);
            });',
            wp_json_encode(self::link($id, (string) get_edit_post_link($id, 'raw')), JSON_HEX_TAG),
            wp_json_encode(self::label(), JSON_HEX_TAG),
        ));
    }

    private static function link(int $id, string $return = ''): string
    {
        $url = (string) get_permalink($id);

        return Url::route('customizer', [
            'site' => $url,
            'return' => $return !== '' ? $return : (is_admin() ? admin_url('edit.php?post_type=' . get_post_type($id)) : $url),
            'section' => 'builder',
        ]);
    }

    private static function label(): string
    {
        return __('Edit content', 'yoolab-client-mode-for-yootheme-pro');
    }
}
