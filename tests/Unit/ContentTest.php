<?php

declare(strict_types=1);

use ClientMode\Content;
use ClientMode\ElementType;

it('knows what is content', function (string $type, string $name, array $field, ?string $kind) {
    expect(Content::kind($type, $name, $field))->toBe($kind);
})->with([
    ['headline', 'content', ['type' => 'editor'], 'html'],
    ['headline', 'link', ['type' => 'link'], 'link'],
    ['image', 'image', ['type' => 'image'], 'image'],
    ['image', 'image_alt', [], 'attribute'],
    ['image', 'title', [], 'text'],
    ['headline', 'id', [], null],
    ['headline', 'class', [], null],
    ['headline', 'attributes', ['type' => 'textarea'], null],
    ['headline', 'css', ['type' => 'editor', 'editor' => 'code'], null],
    ['headline', 'content', ['type' => 'editor', 'editor' => 'code'], null],
    ['html', 'content', ['type' => 'editor'], null],
    ['code', 'content', ['type' => 'editor'], null],
]);

$type = fn(): array => [
    'name' => 'headline',
    'fields' => [
        'content' => ['type' => 'editor', 'source' => true, 'show' => 'x'],
        'title_element' => ['type' => 'select'],
        'items' => ['type' => 'content-items'],
    ],
    'fieldset' => ['default' => ['type' => 'tabs', 'fields' => [
        ['title' => 'Content', 'fields' => ['content']],
        ['title' => 'Advanced', 'fields' => ['title_element']],
    ]]],
];

it('gives the agency its checkboxes, first in the Advanced tab', function () use ($type) {
    $out = ElementType::filter($type(), false);
    expect($out['fieldset']['default']['fields'][1]['fields'])->toBe(['yoolab_client', 'yoolab_client_lock', 'title_element'])
        ->and($out['fields']['yoolab_client']['type'])->toBe('checkbox')
        ->and($out['fields']['yoolab_client_lock']['type'])->toBe('checkbox');
});

it('gives the agency a tab of its own where there is no Advanced tab', function () use ($type) {
    $in = $type();
    unset($in['fieldset']['default']['fields'][1]);
    expect(ElementType::filter($in, false)['fieldset']['default']['fields'])->toHaveCount(2);
});

it('adds both checkboxes to a panel without tabs', function () use ($type) {
    $in = $type();
    $in['fieldset']['default'] = ['fields' => ['content']];
    expect(ElementType::filter($in, false)['fieldset']['default']['fields'])->toBe(['content', 'yoolab_client', 'yoolab_client_lock']);
});

it('gives a client the content fields only, without dynamic content', function () use ($type) {
    $out = ElementType::filter($type(), true);
    expect(array_keys($out['fields']))->toBe(['_yoolab_client_bound_content', 'content', 'items', '_yoolab_client_locked'])
        ->and($out['fieldset']['default'])->toBe(['type' => 'tabs', 'fields' => [['title' => 'Content', 'fields' => array_keys($out['fields'])]]])
        ->and($out['fields']['content'])->not->toHaveKey('source')
        ->and($out['fields']['content']['show'])->toBe('yoolab_client_open && !yoolab_client_bound_content && (x)')
        ->and($out['fields']['_yoolab_client_bound_content'])->toMatchArray(['type' => 'description', 'show' => 'yoolab_client_open && yoolab_client_bound_content && (x)']);
});

it('tells the builder list what can be edited', function () use ($type) {
    $video = ['name' => 'video', 'fields' => ['video' => ['type' => 'video'], 'video_title' => [], 'link_aria_label' => []]] + $type();
    foreach ([true, false] as $client) {
        $out = ElementType::filter($type(), $client);
        expect($out[ElementType::FIELDS])->toBe(['content'])->and($out[ElementType::ITEMS])->toBeTrue()
            ->and(ElementType::filter($video, $client)[ElementType::FIELDS])->toBe([]);
    }
});

it('leaves types without fields alone', function () {
    expect(ElementType::filter(['name' => 'x'], true))->toBe(['name' => 'x']);
});
