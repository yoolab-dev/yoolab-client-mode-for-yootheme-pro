<?php

declare(strict_types=1);

namespace ClientMode\Listener;

use ClientMode\Audience;
use ClientMode\Guard;
use ClientMode\Texts;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Path;
use YOOtheme\Translator;

/** `customizer.init`: the pencil icon for everybody; for a client also the styles that hide what the server refuses. Comfort only. */
final class EditorAssets
{
    public function __construct(
        private readonly Audience $audience,
        private readonly Config $config,
        private readonly Metadata $metadata,
        private readonly Translator $translator,
    ) {}

    public function handle(): void
    {
        Guard::run('editor', $this->editor(...));
    }

    private function editor(): void
    {
        $client = $this->audience->isClient();
        $this->config->set('customizer.clientmode', ['client' => $client]);
        if ($client) {
            // On a page without a layout YOOtheme explains how to create one, which a client cannot do. These files replace
            // YOOtheme's own texts, so they stay apart from ours (languages/<locale>.json), which everybody gets.
            $english = Path::get('../../languages/client.json', __DIR__);
            $this->translator->addResource(Texts::file($this->translator->getLocale(), dirname($english) . '/client') ?? $english);
        }
        $css = Path::get('../../assets/editor.css', __DIR__);
        $js = Path::get('../../assets/editor.js', __DIR__);
        $this->metadata->set('style:clientmode', ['href' => $css, 'version' => self::version($css)]);
        $this->metadata->set('script:clientmode', ['src' => $js, 'type' => 'module', 'version' => self::version($js)]);
    }

    /** `theme.head`: YOOtheme draws the buttons of an element in the preview, a page of its own, inside that page. */
    public function preview(): void
    {
        Guard::run('preview', $this->previewStyle(...));
    }

    private function previewStyle(): void
    {
        if ($this->config->get('app.isCustomizer') && $this->audience->isClient()) {
            $css = Path::get('../../assets/preview.css', __DIR__);
            $this->metadata->set('style:clientmode-preview', ['href' => $css, 'version' => self::version($css)]);
        }
    }

    /** From the file content: YOOtheme's own version stays the same when only this plugin is updated. */
    private static function version(string $file): string
    {
        return is_readable($file) ? (string) hash_file('crc32b', $file) : '0';
    }
}
