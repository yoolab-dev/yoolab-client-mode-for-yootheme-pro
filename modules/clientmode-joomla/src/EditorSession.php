<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Audience;
use ClientMode\EditorData;
use YOOtheme\Config;

final class EditorSession
{
    public function __construct(
        private readonly Audience $audience,
        private readonly Config $config,
    ) {}

    /** `onBeforeCompileHead`, right before YOOtheme exports the customizer data. */
    public function scrub(): void
    {
        if ($this->config->get('app.isCustomizer') && $this->audience->isClient()) {
            EditorData::scrub($this->config);
        }
    }
}
