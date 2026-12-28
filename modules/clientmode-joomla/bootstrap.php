<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Audience;
use YOOtheme\Theme\Joomla\CustomizerSession;

// On Joomla both `events` and `actions` run the higher priority first.
return [
    'services' => [
        Audience::class => JoomlaAudience::class,
        CustomizerSession::class => ClientSession::class,
    ],
    'events' => [
        // Before YOOtheme's CheckUserPermission (0).
        'app.request' => [RouteGuard::class => ['@handle', 10]],
        // Around LoadCustomizerSession (-20).
        'theme.init' => [PreviewGuard::class => [['dropSettings', -10], ['keepPage', -30]]],
    ],
    'actions' => [
        // Around RenderBuilderPage (10).
        'onContentPrepare' => [PreviewGuard::class => [['rebuild', 20], ['annotate', 5]]],
        // Before LoadCustomizerData (0).
        'onBeforeCompileHead' => [EditorSession::class => ['@scrub', 5]],
        // After LoadArticleForm (0).
        'onContentPrepareData' => [Entry::class => ['articleForm', -10]],
    ],
];
