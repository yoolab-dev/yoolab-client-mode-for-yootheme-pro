<?php
/**
 * Plugin Name: Yoolab Client Mode for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-client-mode-for-yootheme-pro
 * Description: Lets clients change only the texts, images and links the agency released, in YOOtheme Pro's own builder. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-client-mode-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-client-mode-for-yootheme-pro
 */

defined('ABSPATH') || exit();

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-client-mode-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-client-mode-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/clientmode-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/clientmode-wordpress/src/Updates.php';
    (new \ClientMode\Wordpress\Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-client-mode-for-yootheme-pro',
        'yoolab-client-mode-for-yootheme-pro',
        'Yoolab Client Mode for YOOtheme Pro',
    ))->register();
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(\YOOtheme\Application::class, false)) {
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('Yoolab Client Mode for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'yoolab-client-mode-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    try {
        // Requiring a missing file ends the request; no catch would see it.
        is_file(__DIR__ . '/modules/clientmode/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
        require_once __DIR__ . '/modules/clientmode/autoload.php';

        \YOOtheme\Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    } catch (\Throwable $e) {
        // A damaged installation, an interrupted update for example: the site and the agency go on without the plugin.
        error_log('clientmode ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html__('Yoolab Client Mode could not start. Clients cannot open the builder until it works again. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-client-mode-for-yootheme-pro'),
                );
            }
        });

        // Nobody can check what a client sends now, so clients get no builder, change no layout and upload no SVG file.
        // Self-contained: no class of ours can be relied on here.
        $client = static fn(): bool => current_user_can('yoolab_client_mode') && !current_user_can('edit_theme_options');
        $message = static fn(): string => __('Editing is not possible at the moment. Please tell your agency.', 'yoolab-client-mode-for-yootheme-pro');
        // No class-typed parameter: YOOtheme would resolve it from its container instead of passing the request.
        $refuse = static function ($request, callable $next) use ($client, $message) {
            /** @var \YOOtheme\Http\Request $request */
            $request->abortIf($request->getAttribute('route') !== null && !$request->getAttribute('allowed') && $client(), 403, $message());

            return $next($request);
        };
        \YOOtheme\Event::on('app.request', $refuse, 10);
        $content = static function (array $data, array $post) use ($client, $message): array {
            $id = ($data['post_type'] ?? '') === 'revision' ? $data['post_parent'] ?? 0 : $post['ID'] ?? 0;
            $new = is_string($data['post_content'] ?? null) ? wp_unslash($data['post_content']) : '';
            $old = is_numeric($id) && $id > 0 ? get_post_field('post_content', (int) $id, 'raw') : '';
            if ($new !== $old && preg_match('/<!--\s*\{/', $new . $old) === 1 && $client()) {
                wp_die(esc_html($message()), '', ['response' => 403, 'back_link' => true]);
            }

            return $data;
        };
        add_filter('wp_insert_post_data', $content, PHP_INT_MAX, 2);
        add_filter('wp_insert_attachment_data', $content, PHP_INT_MAX, 2);
        $svg = static fn(mixed $file): bool => is_array($file) && $client()
            && (!is_string($file['name'] ?? null) || stripos(sanitize_file_name($file['name']), '.svg') !== false);
        $upload = static fn(array $file): array => $svg($file) ? ['error' => $message()] + $file : $file;
        add_filter('wp_handle_upload_prefilter', $upload, PHP_INT_MAX);
        add_filter('wp_handle_sideload_prefilter', $upload, PHP_INT_MAX);
        add_filter('wp_upload_bits', static fn(mixed $file): mixed => $svg($file) ? $message() : $file, PHP_INT_MAX);
    }
}, 20);
