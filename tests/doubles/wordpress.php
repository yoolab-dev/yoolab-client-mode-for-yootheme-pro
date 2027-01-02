<?php

declare(strict_types=1);

// The few WordPress and YOOtheme names the WordPress adapter touches, for unit tests. WordPress's own filters let
// everything through here, so what a test sees cleaned is this plugin's work.

namespace YOOtheme\Builder\Wordpress {
    final class PostHelper
    {
        /** The first layout comment, as YOOtheme finds it. */
        public static function matchContent(?string $content): ?string
        {
            return preg_match('/<!--\s?({.*})\s?-->/', (string) $content, $match) === 1 ? $match[1] : null;
        }
    }
}

namespace {
    defined('ABSPATH') || define('ABSPATH', '/');

    class WP_HTML_Tag_Processor
    {
        public function __construct(private string $html) {}

        public function next_tag(): bool
        {
            return false;
        }

        public function get_updated_html(): string
        {
            return $this->html;
        }
    }

    function wp_kses_post(string $html): string
    {
        return $html;
    }

    function wp_check_invalid_utf8(string $text): string
    {
        return $text;
    }

    function wp_pre_kses_less_than(string $text): string
    {
        return $text;
    }

    function wp_strip_all_tags(string $text): string
    {
        return trim(strip_tags($text));
    }

    /** @return array{baseurl: string} */
    function wp_get_upload_dir(): array
    {
        return ['baseurl' => 'https://example.test/wp-content/uploads'];
    }

    function wp_parse_url(string $url, int $component = -1): mixed
    {
        return parse_url($url, $component);
    }

    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }

    /** @param array<string, mixed> $args */
    function wp_die(string $message, string $title = '', array $args = []): never
    {
        throw new RuntimeException($message, $args['response']);
    }

    function wp_slash(string $value): string
    {
        return addslashes($value);
    }

    function wp_unslash(string $value): string
    {
        return stripslashes($value);
    }

    /** A client: the capability, and nothing of the theme. */
    function current_user_can(string $capability): bool
    {
        return $capability === 'yoolab_client_mode';
    }

    /** The language of the person who asks; a test may change it. */
    function determine_locale(): string
    {
        return $GLOBALS['cm_locale'] ?? 'en_US';
    }

    function get_current_user_id(): int
    {
        return 2;
    }

    function get_post_field(string $field, int $post, string $context = 'display'): string
    {
        return $GLOBALS['cm_posts'][$post] ?? '';
    }

    /** A stored revision. */
    final class WP_Post
    {
        public function __construct(public int $post_parent, public string $post_content) {}
    }

    /** As in WordPress. */
    function absint(mixed $maybeint): int
    {
        return abs((int) $maybeint);
    }

    /** By reference, as in WordPress. Keeps which revision was asked for. */
    function wp_get_post_revision(mixed &$post): ?WP_Post
    {
        $GLOBALS['cm_revisions_asked'][] = $post;

        return $GLOBALS['cm_revisions'][$post] ?? null;
    }
}
