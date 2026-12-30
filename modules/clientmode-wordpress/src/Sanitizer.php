<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Typed;
use ClientMode\Link;
use ClientMode\Markup;
use ClientMode\Value;
use WP_HTML_Tag_Processor;

final class Sanitizer
{
    public static function sanitize(string $kind, string $value): string
    {
        return match ($kind) {
            'html' => self::html($value),
            'image' => self::file($value, 'jpe?g|png|gif|webp|avif|svg'),
            'video' => Value::embed($value) ?: self::file($value, 'mp4|m4v|ogv|webm'),
            'date' => Value::date($value),
            'location' => Value::location($value),
            'link' => Link::clean($value),
            'attribute' => Markup::attribute(self::plain($value)),
            default => Markup::title($value, self::plain(...)),
        };
    }

    /** sanitize_text_field() without its last step, which cuts "%ca" out of "70%cacau". */
    private static function plain(string $value): string
    {
        $text = wp_strip_all_tags(wp_pre_kses_less_than(wp_check_invalid_utf8($value)));

        return trim((string) preg_replace('/[\r\n\t ]+/', ' ', $text));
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
    private static function file(string $value, string $extensions): string
    {
        if ($value === '') {
            return '';
        }
        $uploads = trim(Typed::string(wp_parse_url(wp_get_upload_dir()['baseurl'], PHP_URL_PATH)), '/');
        $path = ltrim($value, '/');

        return str_starts_with($path, "{$uploads}/")
            && !str_contains($path, '..')
            && preg_match('/["\'<>\\\\{}\x00-\x1F\x7F]/', $path) !== 1
            && preg_match("/\.({$extensions})$/iD", $path) === 1
                ? $value
                : '';
    }
}
