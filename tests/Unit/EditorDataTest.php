<?php

declare(strict_types=1);

use ClientMode\EditorData;
use YOOtheme\Config;

require_once __DIR__ . '/../doubles/yootheme.php';

it('sends a client\'s editor the builder only: no theme settings, no other section or panel, no template', function () {
    $config = new Config();
    $config->values = [
        'customizer.config' => ['google_maps' => 'api key', 'logo' => ['image' => 'logo.svg']],
        'customizer.sections' => ['settings' => ['title' => 'Settings'], 'builder-pages' => ['title' => 'Pages'], 'styler' => ['title' => 'Style']],
        'customizer.panels' => ['builder' => ['title' => 'Builder'], 'system.api' => ['title' => 'API Keys'], 'advanced' => ['title' => 'Advanced']],
        'customizer.template' => ['id' => 'footer'],
        'customizer.other' => 'stays',
    ];
    EditorData::scrub($config);

    expect($config->values)->toBe([
        'customizer.config' => [],
        'customizer.sections' => ['builder-pages' => ['title' => 'Pages']],
        'customizer.panels' => ['builder' => ['title' => 'Builder']],
        'customizer.other' => 'stays',
    ]);
});

it('adds nothing to a config that has no settings, sections or panels', function () {
    $config = new Config();
    $config->values = ['customizer.sections' => [], 'customizer.other' => 'stays'];
    EditorData::scrub($config);

    expect($config->values)->toBe(['customizer.sections' => [], 'customizer.other' => 'stays']);
});

it('leaves no section or panel when the builder is not among them', function () {
    $config = new Config();
    $config->values = ['customizer.sections' => ['settings' => []], 'customizer.panels' => ['system.api' => []]];
    EditorData::scrub($config);

    expect($config->values)->toBe(['customizer.sections' => [], 'customizer.panels' => []]);
});
