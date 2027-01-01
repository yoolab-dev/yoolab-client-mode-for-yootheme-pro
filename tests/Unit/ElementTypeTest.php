<?php

declare(strict_types=1);

use ClientMode\Audience;
use ClientMode\ElementType;
use ClientMode\Listener\ElementTypes;

const CLIENT_BOXES = [
    'yoolab_client' => [
        'label' => 'Client Mode',
        'description' => 'Clients can change the texts, images, videos and links of this element and everything inside it.',
        'type' => 'checkbox',
        'text' => 'Client can edit',
    ],
    'yoolab_client_lock' => [
        'description' => 'Clients cannot change this element or anything inside it, whatever else is ticked.',
        'type' => 'checkbox',
        'text' => 'Keep locked',
    ],
];

const BOUND_TEXT = 'Filled in automatically from your site. To change it, ask your agency.';

/** An element as YOOtheme sends it to the editor: a headline with a content field and an id. */
function headlineType(array $panel): array
{
    return [
        'name' => 'headline',
        'fields' => ['content' => ['type' => 'editor', 'label' => 'Content'], 'id' => ['label' => 'ID']],
        'fieldset' => ['default' => $panel, 'other' => 1],
        'title' => 'Headline',
    ];
}

it('gives the agency both checkboxes on top of the Advanced tab, and nothing else changes', function () {
    $tabs = [['title' => 'Content', 'fields' => ['content']], ['title' => 'Advanced', 'fields' => ['id']]];

    expect(ElementType::filter(headlineType(['type' => 'tabs', 'fields' => $tabs]), false))->toBe([
        'fields' => ['content' => ['type' => 'editor', 'label' => 'Content'], 'id' => ['label' => 'ID']] + CLIENT_BOXES,
        'fieldset' => [
            'default' => [
                'fields' => [['title' => 'Content', 'fields' => ['content']], ['title' => 'Advanced', 'fields' => ['yoolab_client', 'yoolab_client_lock', 'id']]],
                'type' => 'tabs',
            ],
            'other' => 1,
        ],
        'name' => 'headline',
        'title' => 'Headline',
        'yoolab_client_fields' => ['content'],
        'yoolab_client_items' => false,
    ]);
});

it('gives the agency a tab of its own where the panel has tabs and none is called Advanced', function () {
    $out = ElementType::filter(headlineType(['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => ['content']], ['title' => 'Advanced']]]), false);

    expect($out['fieldset']['default'])->toBe([
        'fields' => [['title' => 'Content', 'fields' => ['content']], ['title' => 'Advanced'], ['title' => 'Client', 'fields' => ['yoolab_client', 'yoolab_client_lock']]],
        'type' => 'tabs',
    ]);
});

it('puts both checkboxes after the fields of a panel without tabs', function () {
    $out = ElementType::filter(headlineType(['fields' => ['content', 'id']]), false);

    expect($out['fieldset']['default'])->toBe(['fields' => ['content', 'id', 'yoolab_client', 'yoolab_client_lock']]);
});

it('leaves a type without a panel as it is, for the agency and for a client', function (bool $client) {
    $type = ['name' => 'row', 'fields' => ['content' => ['type' => 'editor']], 'fieldset' => ['default' => ['type' => 'tabs']]];

    expect(ElementType::filter($type, $client))->toBe($type);
})->with([[false], [true]]);

it('gives a client the content fields only, each with its reason when it is filled in automatically', function () {
    $type = [
        'name' => 'panel',
        'title' => 'Panel',
        'fields' => [
            'broken' => 'not a field',
            'title' => ['label' => 'Title', 'source' => true, 'buttons' => ['dynamic']],
            'label_hours' => ['attrs' => ['placeholder' => 'Hours']],
            'meta' => ['label' => 'Meta', 'show' => 'title'],
            'image' => ['type' => 'image'],
            'icon' => ['type' => 'icon', 'label' => 'Icon'],
            'items' => ['type' => 'content-items', 'label' => 'Items', 'source' => true],
        ],
        'fieldset' => ['default' => ['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => ['title']], ['title' => 'Advanced', 'fields' => ['id']]]]],
    ];
    $open = 'yoolab_client_open && ';
    $bound = static fn(string $name, array $label, string $show = ''): array => $label + ['type' => 'description', 'description' => BOUND_TEXT, 'show' => "{$open}yoolab_client_bound_{$name}{$show}"];

    expect(ElementType::filter($type, true))->toBe([
        'name' => 'panel',
        'title' => 'Panel',
        'fields' => [
            '_yoolab_client_bound_title' => $bound('title', ['label' => 'Title']),
            'title' => ['label' => 'Title', 'show' => "{$open}!yoolab_client_bound_title"],
            '_yoolab_client_bound_label_hours' => $bound('label_hours', ['label' => 'Hours']),
            'label_hours' => ['attrs' => ['placeholder' => 'Hours'], 'label' => 'Hours', 'show' => "{$open}!yoolab_client_bound_label_hours"],
            '_yoolab_client_bound_meta' => $bound('meta', ['label' => 'Meta'], ' && (title)'),
            'meta' => ['label' => 'Meta', 'show' => "{$open}!yoolab_client_bound_meta && (title)"],
            '_yoolab_client_bound_image' => $bound('image', []),
            'image' => ['type' => 'image', 'show' => "{$open}!yoolab_client_bound_image"],
            'items' => ['type' => 'content-items', 'label' => 'Items'],
            '_yoolab_client_locked' => ['type' => 'description', 'description' => 'This element is managed by your agency.', 'show' => '!yoolab_client_open'],
        ],
        'fieldset' => ['default' => ['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => [
            '_yoolab_client_bound_title', 'title', '_yoolab_client_bound_label_hours', 'label_hours', '_yoolab_client_bound_meta', 'meta',
            '_yoolab_client_bound_image', 'image', 'items', '_yoolab_client_locked',
        ]]]]],
        'yoolab_client_fields' => ['title', 'label_hours', 'meta', 'image'],
        'yoolab_client_items' => true,
    ]);
});

it('gives a client no field of an element that holds code, only the word that the agency manages it', function () {
    $type = ['name' => 'html', 'fields' => ['content' => ['type' => 'editor', 'label' => 'Content']], 'fieldset' => ['default' => ['fields' => ['content']]]];

    expect(ElementType::filter($type, true))->toBe([
        'name' => 'html',
        'fields' => ['_yoolab_client_locked' => ['type' => 'description', 'description' => 'This element is managed by your agency.']],
        'fieldset' => ['default' => ['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => ['_yoolab_client_locked']]]]],
        'yoolab_client_fields' => [],
        'yoolab_client_items' => false,
    ]);
});

it('filters the element types by who is asking', function (bool $client) {
    $audience = new class ($client) implements Audience {
        public function __construct(private readonly bool $client) {}

        public function isClient(): bool
        {
            return $this->client;
        }
    };
    $type = headlineType(['fields' => ['content', 'id']]);

    expect((new ElementTypes($audience))->handle($type))->toBe(ElementType::filter($type, $client))
        ->and(isset((new ElementTypes($audience))->handle($type)['fields']['yoolab_client']))->toBe(!$client)
        ->and(isset((new ElementTypes($audience))->handle($type)['fields']['_yoolab_client_locked']))->toBe($client);
})->with(['the agency' => [false], 'a client' => [true]]);

it('stops a client\'s editor on a fault in the filter, and leaves the agency the type as YOOtheme sent it', function () {
    $who = static fn(bool $client): Audience => new class ($client) implements Audience {
        public function __construct(private readonly bool $client) {}

        public function isClient(): bool
        {
            return $this->client;
        }
    };
    // Fields as a list: nothing YOOtheme sends. A field then has a number for its name, which the filter does not take.
    $type = ['name' => 'headline', 'fields' => [['type' => 'editor']], 'fieldset' => ['default' => ['fields' => ['content']]]];
    $file = (string) tempnam(sys_get_temp_dir(), 'cm');
    $log = ini_set('error_log', $file);
    try {
        expect(fn() => (new ElementTypes($who(true)))->handle($type))->toThrow(TypeError::class)
            ->and((string) file_get_contents($file))->toBe('')
            ->and((new ElementTypes($who(false)))->handle($type))->toBe($type)
            ->and((string) file_get_contents($file))->toContain('clientmode {"event":"failed","level":"error","where":"element types","error":"TypeError"');
    } finally {
        ini_set('error_log', (string) $log);
        unlink($file);
    }
});
