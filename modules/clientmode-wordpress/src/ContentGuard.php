<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Log;
use YOOtheme\Builder\Wordpress\PostHelper;

/**
 * `wp_insert_post_data` and `wp_insert_attachment_data`: the block editor, the media library, REST, XML-RPC and Quick
 * Edit all write post_content directly, and YOOtheme turns kses off for anything that carries a layout. A client
 * changes layouts through RouteGuard only.
 */
final class ContentGuard
{
    /** The page whose rebuilt layout is being saved in this request. */
    public static int $saving = 0;

    /**
     * @param array<string, mixed> $data slashed
     * @param array<string, mixed> $postarr
     * @return array<string, mixed>
     */
    public static function handle(array $data, array $postarr): array
    {
        if (!WordpressAudience::current()) {
            return $data;
        }
        $id = ($data['post_type'] ?? '') === 'revision' ? (int) ($data['post_parent'] ?? 0) : (int) ($postarr['ID'] ?? 0);
        $content = (string) wp_unslash((string) ($data['post_content'] ?? ''));
        if ($id > 0 && $id === self::$saving && self::onlyRebuilt($content)) {
            return $data;
        }

        $stored = $id > 0 ? (string) get_post_field('post_content', $id, 'raw') : '';
        if (PostHelper::matchContent($stored) !== null) {
            if ($content !== $stored) {
                Log::write('WARN', 'content_refused', ['page' => $id, 'user' => get_current_user_id()]);
            }
            $data['post_content'] = wp_slash($stored);
        } elseif (PostHelper::matchContent($content) !== null) {
            Log::write('WARN', 'layout_refused', ['page' => $id, 'user' => get_current_user_id()]);
            $data['post_content'] = '';
        }

        return $data;
    }

    /**
     * YOOtheme writes the rebuilt layout on the last line and reads the first one it finds: a layout inside the text
     * above would win.
     */
    private static function onlyRebuilt(string $content): bool
    {
        $content = rtrim($content);
        $rebuilt = PostHelper::matchContent(substr($content, (int) strrpos($content, "\n")));

        return $rebuilt !== null && $rebuilt === PostHelper::matchContent($content);
    }
}
