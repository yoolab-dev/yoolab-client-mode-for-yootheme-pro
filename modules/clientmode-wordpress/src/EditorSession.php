<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\EditorData;
use YOOtheme\Config;

use function YOOtheme\app;

final class EditorSession
{
    /** `admin_footer` / `wp_footer`, right before YOOtheme exports the customizer data. */
    public static function scrub(): void
    {
        $config = app(Config::class);
        if ($config->get('app.isCustomizer') && WordpressAudience::current()) {
            EditorData::scrub($config);
        }
    }

    /**
     * `wp_refresh_nonces`: YOOtheme renews its tokens for `edit_theme_options` only, so a client's editor would expire
     * after a day. Same tokens, for a client; what they open is still decided per route.
     *
     * @param array<string, mixed> $response
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function refreshTokens(array $response, array $data): array
    {
        if (!empty($data['yootheme-customizer-tokens']) && WordpressAudience::current()) {
            $response['yootheme-customizer-tokens'] = [
                'csrf' => wp_create_nonce(),
                'session' => wp_create_nonce('yootheme_session'),
            ];
        }

        return $response;
    }
}
