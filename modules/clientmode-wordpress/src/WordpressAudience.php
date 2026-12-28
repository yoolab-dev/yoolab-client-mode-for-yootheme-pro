<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Audience;

final class WordpressAudience implements Audience
{
    /** Given per user on the "Edit user" screen; a role editor may give it to a role. */
    public const CAPABILITY = 'yoolab_client_mode';

    public function isClient(): bool
    {
        return self::current();
    }

    /** `edit_theme_options` always means "agency": YOOtheme itself opens the whole customizer for it. */
    public static function current(): bool
    {
        return current_user_can(self::CAPABILITY) && !current_user_can('edit_theme_options');
    }
}
