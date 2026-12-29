<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

use ClientMode\Audience;

defined('ABSPATH') || exit;

return [
    'services' => [
        Audience::class => WordpressAudience::class,
    ],
    // YOOtheme's events run the higher priority first, WordPress' hooks the lower one.
    'events' => [
        // Before YOOtheme's CheckUserCapability (0).
        'app.request' => [RouteGuard::class => ['@handle', 10]],
    ],
    'filters' => [
        'wp_insert_post_data' => [ContentGuard::class => ['handle', PHP_INT_MAX, 2]],
        // Media have a filter of their own.
        'wp_insert_attachment_data' => [ContentGuard::class => ['handle', PHP_INT_MAX, 2]],
        'wp_handle_upload_prefilter' => [UploadGuard::class => ['file', PHP_INT_MAX]],
        'wp_handle_sideload_prefilter' => [UploadGuard::class => ['file', PHP_INT_MAX]],
        'wp_upload_bits' => [UploadGuard::class => ['bits', PHP_INT_MAX]],
        // Around YOOtheme's own listener (-10).
        'theme_mod_config' => [PreviewGuard::class => [['rememberConfig', -11], ['dropSettings', -9]]],
        // Around YOOtheme's page renderer (10).
        'template_include' => [PreviewGuard::class => [['rebuild', 5], ['annotate', 11]]],
        'wp_refresh_nonces' => [EditorSession::class => ['refreshTokens', 11, 2]],
        'removable_query_args' => [ContentGuard::class => 'noticeArgument'],
        'page_row_actions' => [Entry::class => ['rowAction', 11, 2]],
        'post_row_actions' => [Entry::class => ['rowAction', 11, 2]],
    ],
    'actions' => [
        'admin_footer' => [EditorSession::class => ['scrub', 9], Entry::class => ['editorBox', 11]],
        'wp_footer' => [EditorSession::class => ['scrub', 4]],
        'rest_api_init' => [ContentGuard::class => 'restTypes'],
        'enqueue_block_editor_assets' => [ContentGuard::class => 'editorNotice'],
        'load-revision.php' => [ContentGuard::class => 'restore'],
        'admin_notices' => [ContentGuard::class => 'notice'],
        'admin_menu' => [Entry::class => 'menu'],
        'admin_bar_menu' => [Entry::class => ['adminBar', 81]],
        'edit_user_profile' => [UserField::class => 'render'],
        'user_new_form' => [UserField::class => 'render'],
        'edit_user_profile_update' => [UserField::class => 'save'],
        'user_register' => [UserField::class => 'save'],
    ],
];
