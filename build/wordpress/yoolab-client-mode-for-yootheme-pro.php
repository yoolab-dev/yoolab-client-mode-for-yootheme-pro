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
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit;

use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, tell administrators why.
    if (!class_exists(Application::class, false)) {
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

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
