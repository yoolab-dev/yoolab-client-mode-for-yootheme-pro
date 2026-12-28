<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Markup;
use WP_HTML_Tag_Processor;

final class Sanitizer
{
    public static function sanitize(string $kind, string $value): string
    {
        return match ($kind) {
            'html' => self::html($value),
            'image' => self::image($value),
            'link' => self::link($value),
            'attribute' => Markup::attribute(sanitize_text_field($value)),
            default => Markup::text(sanitize_text_field($value)),
        };
    }

    /** esc_url_raw() leaves a scheme alone when `/?` stands before the first colon; a browser does not. */
    private static function link(string $value): string
    {
        $url = esc_url_raw($value, ['http', 'https', 'mailto', 'tel']);

        return Markup::allowedUrl($url) ? $url : '';
    }

    /** kses keeps data-*, and UIkit turns uk-* / data-uk-* values into markup, so those go too. */
    private static function html(string $value): string
    {
        $tags = new WP_HTML_Tag_Processor(wp_kses_post(Markup::prepare($value)));
        while ($tags->next_tag()) {
            $names = array_merge(
                $tags->get_attribute_names_with_prefix('uk-') ?? [],
                $tags->get_attribute_names_with_prefix('data-uk-') ?? [],
            );
            foreach ($names as $name) {
                $tags->remove_attribute($name);
            }
        }

        return Markup::html($tags->get_updated_html());
    }

    /**
     * Only files of this site's uploads folder, as the media library returns them. The address is printed as it is, in
     * front of the layout comment: with `<` and braces it could bring a layout of its own.
     */
    private static function image(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $uploads = trim((string) wp_parse_url(wp_get_upload_dir()['baseurl'], PHP_URL_PATH), '/');
        $path = ltrim($value, '/');

        return str_starts_with($path, "{$uploads}/")
            && !str_contains($path, '..')
            && preg_match('/["\'<>\\\\{}\x00-\x1F\x7F]/', $path) !== 1
            && preg_match('/\.(jpe?g|png|gif|webp|avif|svg)$/iD', $path) === 1
                ? $value
                : '';
    }
}
