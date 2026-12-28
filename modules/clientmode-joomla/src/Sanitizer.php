<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Link;
use Joomla\Filter\InputFilter;

final class Sanitizer
{
    /** Allow-lists: Joomla's own default filter is a block-list and keeps data-uk-* attributes. */
    private const array TAGS = [
        'p', 'br', 'hr', 'span', 'div', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'mark', 'small', 'sub', 'sup',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'cite', 'q', 'code', 'pre',
        'a', 'img', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'abbr', 'time',
    ];

    private const array ATTRIBUTES = [
        'href', 'target', 'rel', 'title', 'class', 'id', 'lang', 'dir', 'src', 'alt', 'width', 'height', 'loading',
        'colspan', 'rowspan', 'scope', 'cite', 'datetime', 'start', 'aria-label',
    ];

    public static function sanitize(string $kind, string $value): string
    {
        return match ($kind) {
            'html' => str_replace('-->', '--&gt;', (string) self::filter()->clean($value, 'html')),
            'image' => self::image($value),
            'link' => Link::clean($value),
            default => trim(strip_tags($value)),
        };
    }

    private static function filter(): InputFilter
    {
        return new InputFilter(
            self::TAGS,
            self::ATTRIBUTES,
            InputFilter::ONLY_ALLOW_DEFINED_TAGS,
            InputFilter::ONLY_ALLOW_DEFINED_ATTRIBUTES,
        );
    }

    /** `images/photo.jpg`, with or without the media field's `#joomlaImage://…` suffix. */
    private static function image(string $value): string
    {
        $path = explode('#', $value, 2)[0];

        return $value === '' || (
            preg_match('#^/?images/[^"\'<>\\\\]+\.(jpe?g|png|gif|webp|avif|svg)$#i', $path) === 1
            && !str_contains($path, '..')
            && preg_match('/["\'<>\\\\]/', $value) !== 1
        ) ? $value : '';
    }
}
