<?php

declare(strict_types=1);

use ClientMode\Audience;
use ClientMode\Listener\EditorAssets;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Translator;

require_once __DIR__ . '/../doubles/yootheme.php';

/** What the editor's page and the preview load for this person: the config, the files by name, the translations. */
function editorAssets(bool $client, bool $customizer = true, string $locale = 'en_US'): array
{
    $audience = new class ($client) implements Audience {
        public function __construct(private readonly bool $client) {}

        public function isClient(): bool
        {
            return $this->client;
        }
    };
    $config = new Config();
    $config->values = ['app.isCustomizer' => $customizer];
    $metadata = new Metadata();
    $translator = new Translator($locale);
    $assets = new EditorAssets($audience, $config, $metadata, $translator);
    $assets->handle();
    $assets->preview();
    $root = dirname(__DIR__, 2) . '/modules/clientmode/';
    $short = static fn(string $path): string => str_replace($root, '', $path);

    return [
        $config->get('customizer.clientmode'),
        array_map(static fn(array $asset): array => array_map($short, $asset), $metadata->values),
        array_map($short, $translator->resources),
    ];
}

/** An asset's version comes from its content, so that a browser takes the new file after an update of this plugin alone. */
function assetVersion(string $file): string
{
    return hash('crc32b', (string) file_get_contents(dirname(__DIR__, 2) . "/modules/clientmode/assets/{$file}"));
}

it('tells the editor that this is the agency, and gives it the pencil only', function () {
    expect(editorAssets(false))->toBe([
        ['client' => false],
        [
            'style:clientmode' => ['href' => 'assets/editor.css', 'version' => assetVersion('editor.css')],
            'script:clientmode' => ['src' => 'assets/editor.js', 'type' => 'module', 'version' => assetVersion('editor.js')],
        ],
        [],
    ]);
});

it('tells the editor that this is a client, with the texts for a client and the style of the preview', function () {
    expect(editorAssets(true))->toBe([
        ['client' => true],
        [
            'style:clientmode' => ['href' => 'assets/editor.css', 'version' => assetVersion('editor.css')],
            'script:clientmode' => ['src' => 'assets/editor.js', 'type' => 'module', 'version' => assetVersion('editor.js')],
            'style:clientmode-preview' => ['href' => 'assets/preview.css', 'version' => assetVersion('preview.css')],
        ],
        ['languages/client.json'],
    ]);
});

it('has the texts for a client in the language of the editor, in English where there is no translation', function (string $locale, string $file) {
    expect(editorAssets(true, true, $locale)[2])->toBe(["languages/{$file}"])
        ->and(editorAssets(false, true, $locale)[2])->toBe([]);
})->with([['pt_BR', 'client/pt_BR.json'], ['es_MX', 'client/es_ES.json'], ['de_DE', 'client/de_DE.json'], ['fr_FR', 'client.json']]);

it('puts nothing into a page outside the customizer, also for a client', function () {
    expect(array_keys(editorAssets(true, false)[1]))->toBe(['style:clientmode', 'script:clientmode']);
});

it('leaves the editor and the preview alone on a fault, and says so in the log', function () {
    $audience = new class implements Audience {
        public function isClient(): bool
        {
            throw new RuntimeException('no session');
        }
    };
    $config = new Config();
    $config->values = ['app.isCustomizer' => true];
    $metadata = new Metadata();
    $assets = new EditorAssets($audience, $config, $metadata, new Translator());
    $file = (string) tempnam(sys_get_temp_dir(), 'cm');
    $log = ini_set('error_log', $file);
    try {
        $assets->handle();
        $assets->preview();
        $lines = (string) file_get_contents($file);
    } finally {
        ini_set('error_log', (string) $log);
        unlink($file);
    }

    expect($metadata->values)->toBe([])
        ->and($lines)->toContain('"event":"failed","level":"error","where":"editor","error":"RuntimeException","message":"no session"')
        ->and($lines)->toContain('"where":"preview"');
});
