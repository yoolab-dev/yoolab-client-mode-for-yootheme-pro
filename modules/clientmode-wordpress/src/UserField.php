<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

/** Users → Edit (and Add New): the agency chooses who is a client. */
final class UserField
{
    private const string FIELD = 'yoolab_client_mode';
    private const string NONCE = 'yoolab_client_mode_nonce';

    /**
     * Untyped on purpose, see Entry.
     *
     * @param \WP_User|string $user the user, or the form name on "Add New User"
     */
    public static function render($user): void
    {
        if (!self::allowed()) {
            return;
        }
        $existing = $user instanceof \WP_User;
        $agency = $existing && $user->has_cap('edit_theme_options');
        // The user's own setting, not one inherited from a role.
        $checked = $existing && !empty($user->caps[WordpressAudience::CAPABILITY]);

        echo '<h2>' . esc_html__('Client Mode', 'yoolab-client-mode-for-yootheme-pro') . '</h2><table class="form-table" role="presentation"><tr><th scope="row">'
            . esc_html__('YOOtheme builder', 'yoolab-client-mode-for-yootheme-pro') . '</th><td>';
        if ($agency) {
            echo '<p>' . esc_html__('This user can change the theme, so Client Mode does not apply.', 'yoolab-client-mode-for-yootheme-pro') . '</p>';
        } else {
            wp_nonce_field(self::FIELD, self::NONCE, false);
            printf(
                '<label><input type="checkbox" name="%s" value="1"%s> %s</label><p class="description">%s</p>',
                esc_attr(self::FIELD),
                checked($checked, true, false),
                esc_html__('This user is a client', 'yoolab-client-mode-for-yootheme-pro'),
                esc_html__('Clients open the builder on the pages they may edit and change only the texts, images and links released with "Client can edit". The role must be able to edit pages, for example Editor.', 'yoolab-client-mode-for-yootheme-pro'),
            );
            if ($checked && !$user->has_cap('edit_posts')) {
                echo '<p><strong>' . esc_html__('This role cannot edit pages, so this user sees nothing of the builder. Choose another role, for example Editor.', 'yoolab-client-mode-for-yootheme-pro') . '</strong></p>';
            }
        }
        echo '</td></tr></table>';
    }

    /** `edit_user_profile_update` and `user_register`; the latter also fires for public registrations. */
    public static function save(int $userId): void
    {
        $nonce = $_POST[self::NONCE] ?? null;
        if (!is_string($nonce) || !self::allowed() || !current_user_can('edit_user', $userId)
            || wp_verify_nonce(sanitize_key($nonce), self::FIELD) === false) {
            return;
        }
        $user = get_userdata($userId);
        if ($user === false) {
            return;
        }
        if (empty($_POST[self::FIELD])) {
            $user->remove_cap(WordpressAudience::CAPABILITY);
        } else {
            $user->add_cap(WordpressAudience::CAPABILITY);
        }
    }

    private static function allowed(): bool
    {
        return current_user_can('promote_users') && current_user_can('edit_theme_options');
    }
}
