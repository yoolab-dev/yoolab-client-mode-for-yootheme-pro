<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Log;
use ClientMode\Svg;

/**
 * WordPress takes no SVG files, YOOtheme allows them for everybody who may upload, unchecked. Checked on upload and not when
 * a client picks one: the file could be replaced afterwards. (Joomla checks them itself.)
 */
final class UploadGuard
{
    private const string MESSAGE = 'Not uploaded. This SVG file contains more than a drawing, for example a script or a link. Save it as a plain SVG or as PNG, or ask your agency.';

    /**
     * `wp_handle_upload_prefilter` and `wp_handle_sideload_prefilter`: media library and REST.
     *
     * @param array<string, mixed> $file as in $_FILES
     * @return array<string, mixed>
     */
    public static function file(array $file): array
    {
        $path = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        if (self::isSvg($file['name'] ?? '') && WordpressAudience::current() && !Svg::harmless(is_readable($path) ? (string) file_get_contents($path) : '')) {
            $file['error'] = self::refuse();
        }

        return $file;
    }

    /**
     * `wp_upload_bits`: XML-RPC.
     *
     * @param array<string, mixed>|string $upload
     * @return array<string, mixed>|string a string is an error
     */
    public static function bits(array|string $upload): array|string
    {
        if (is_array($upload) && self::isSvg($upload['name'] ?? '') && WordpressAudience::current()) {
            $bits = $upload['bits'] ?? '';
            if (!Svg::harmless(is_string($bits) ? $bits : '')) {
                return self::refuse();
            }
        }

        return $upload;
    }

    /** By the name WordPress will store: it takes signs out of the one that was sent. Compressed files (.svgz) count too. */
    private static function isSvg(mixed $name): bool
    {
        return !is_string($name) || stripos(sanitize_file_name($name), '.svg') !== false;
    }

    private static function refuse(): string
    {
        Log::write('WARN', 'upload_refused', ['user' => get_current_user_id()]);

        return self::MESSAGE;
    }
}
