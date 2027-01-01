<?php

declare(strict_types=1);

use ClientMode\LayoutMerger;
use ClientMode\Markup;
use ClientMode\StructureChanged;

function node(string $type, array $props = [], array $children = [], array $extra = []): stdClass
{
    return json_decode((string) json_encode(['type' => $type, 'props' => (object) $props, 'children' => $children] + $extra));
}

function merger(): LayoutMerger
{
    return new LayoutMerger(
        static fn(string $type): array => match ($type) {
            'headline' => ['content' => 'html', 'link' => 'link'],
            'grid_item' => ['title' => 'text'],
            default => [],
        },
        static fn(string $kind, string $value): string => "[{$kind}]" . strip_tags($value),
    );
}

it('takes a released value and cleans it by kind', function () {
    $merger = merger();
    $out = $merger->merge(node('headline', ['content' => 'a', 'yoolab_client' => true]), node('headline', ['content' => '<b>b</b>']));
    expect($out->props->content)->toBe('[html]b')->and($merger->changed)->toBe(1)->and($merger->refused)->toBe([]);
});

it('keeps an unreleased value and reports its path only', function () {
    $merger = merger();
    $out = $merger->merge(node('headline', ['content' => 'a']), node('headline', ['content' => 'b', 'yoolab_client' => true]));
    expect($out->props->content)->toBe('a')->and($merger->refused)->toBe(['0.content']);
});

it('never takes anything but content fields from the browser', function () {
    $submitted = node('headline', ['content' => 'a', 'css' => 'x', 'class' => 'y'], [], ['source' => ['query' => 'users'], 'name' => 'z']);
    $out = merger()->merge(node('headline', ['content' => 'a', 'class' => 'k', 'yoolab_client' => true]), $submitted);
    expect((array) $out->props)->toBe(['content' => 'a', 'class' => 'k', 'yoolab_client' => true])
        ->and(isset($out->source, $out->name))->toBeFalse();
});

it('releases everything inside a released element, and nothing beside it', function () {
    $tree = static fn(string $a, string $b): stdClass => node('column', [], [
        node('grid', ['yoolab_client' => true], [node('grid_item', ['title' => $a])]),
        node('grid', [], [node('grid_item', ['title' => $b])]),
    ]);
    $out = merger()->merge($tree('1', '2'), $tree('x', 'y'));
    expect($out->children[0]->children[0]->props->title)->toBe('[text]x')
        ->and($out->children[1]->children[0]->props->title)->toBe('2');
});

it('keeps a locked element and everything inside it out of a release', function (array $grid, array $item) {
    $tree = static fn(string $value): stdClass => node('section', ['yoolab_client' => true], [
        node('headline', ['content' => $value]),
        node('grid', $grid, [node('grid_item', ['title' => $value] + $item)]),
    ]);
    $merger = merger();
    $out = $merger->merge($tree('a'), $tree('b'));
    expect($out->children[0]->props->content)->toBe('[html]b')
        ->and($out->children[1]->children[0]->props->title)->toBe('a')
        ->and($merger->refused)->toBe(['0-1-0.title']);

    $seen = LayoutMerger::annotate($tree('a'));
    expect($seen->children[0]->props->yoolab_client_open)->toBeTrue()
        ->and($seen->children[1]->children[0]->props->yoolab_client_open)->toBeFalse();
})->with([
    'its own lock' => [[], ['yoolab_client_lock' => true]],
    'lock and mark on the same element' => [[], ['yoolab_client_lock' => true, 'yoolab_client' => true]],
    'the lock around it' => [['yoolab_client_lock' => true], []],
    'a mark inside a lock' => [['yoolab_client_lock' => true], ['yoolab_client' => true]],
]);

it('ignores a lock the browser takes away or adds', function () {
    $stored = node('headline', ['content' => 'a', 'yoolab_client' => true, 'yoolab_client_lock' => true]);
    expect(merger()->merge($stored, node('headline', ['content' => 'b', 'yoolab_client' => true]))->props)
        ->toEqual((object) ['content' => 'a', 'yoolab_client' => true, 'yoolab_client_lock' => true]);
    $out = merger()->merge(node('headline', ['content' => 'a', 'yoolab_client' => true]), node('headline', ['content' => 'b', 'yoolab_client_lock' => true]));
    expect((array) $out->props)->toBe(['content' => '[html]b', 'yoolab_client' => true]);
});

it('keeps values filled by dynamic content', function () {
    $stored = node('headline', ['content' => 'a', 'yoolab_client' => true], [], ['source' => ['props' => ['content' => ['name' => 'title']]]]);
    $merger = merger();
    expect($merger->merge($stored, node('headline', ['content' => 'b']))->props->content)->toBe('a')
        ->and($merger->refused)->toBe(['0.content']);
});

it('keeps the stored value when the new one is refused, and remembers why', function (string $kind, string $value, string $message) {
    $merger = new LayoutMerger(static fn(): array => ['image' => $kind], static fn(): string => '');
    $out = $merger->merge(node('image', ['image' => 'images/a.jpg', 'yoolab_client' => true]), node('image', ['image' => $value]));
    expect($out->props->image)->toBe('images/a.jpg')
        ->and($merger->changed)->toBe(0)
        ->and($merger->refused)->toBe(['0.image'])
        ->and($merger->rejected?->getMessage())->toStartWith('Not saved.')->toContain($message);
})->with([
    ['image', 'https://example.test/x.jpg', "media library"],
    ['link', 'ftp://example.test', 'ftp://example.test'],
    ['html', '<script></script>', 'code that is not allowed'],
]);

it('lets a client clear a value', function () {
    $merger = new LayoutMerger(static fn(): array => ['image' => 'image'], static fn(): string => '');
    $out = $merger->merge(node('image', ['image' => 'images/a.jpg', 'yoolab_client' => true]), node('image', ['image' => '']));
    expect($out->props->image)->toBe('')->and($merger->rejected)->toBeNull();
});

it('refuses values that are not text', function () {
    $out = merger()->merge(node('headline', ['content' => 'a', 'yoolab_client' => true]), node('headline', ['content' => ['x']]));
    expect($out->props->content)->toBe('a');
});

it('refuses another tree shape', function (stdClass $submitted) {
    merger()->merge(node('column', [], [node('headline')]), $submitted);
})->throws(StructureChanged::class)->with([
    'missing child' => [fn() => node('column')],
    'extra child' => [fn() => node('column', [], [node('headline'), node('headline')])],
    'other type' => [fn() => node('column', [], [node('html')])],
    'child is not an element' => [fn() => node('column', [], ['x'])],
    'children is not a list' => [fn() => (object) ['type' => 'column', 'children' => 'x']],
]);

it('tells the editor what is released without exposing the source', function () {
    $out = LayoutMerger::annotate(node('column', ['yoolab_client' => true], [
        node('headline', [], [], ['source' => ['query' => 'q', 'props' => ['content' => ['name' => 'title']]]]),
    ]));
    $child = $out->children[0];
    expect($child->props->yoolab_client_open)->toBeTrue()
        ->and($child->props->yoolab_client_bound_content)->toBeTrue()
        ->and(isset($child->source))->toBeFalse();
});

it('shows a client the quotes of an attribute text as typed, and takes them back unchanged', function () {
    $merger = new LayoutMerger(
        static fn(string $type): array => ['image_alt' => 'attribute'],
        static fn(string $kind, string $value): string => Markup::attribute($value),
    );
    $tree = static fn(): stdClass => node('grid', [], [
        node('image', ['image_alt' => 'say &quot;hi&quot;', 'yoolab_client' => true]),
        node('image', ['image_alt' => 'say &quot;hi&quot;']),
    ]);
    $seen = LayoutMerger::annotate($tree());
    expect($seen->children[0]->props->image_alt)->toBe('say "hi"')
        ->and($seen->children[1]->props->image_alt)->toBe('say &quot;hi&quot;');

    $merger->merge($tree(), $seen);
    expect($merger->changed)->toBe(0)->and($merger->refused)->toBe([]);
});

it('goes on with the next field after one that is unchanged, bound or refused', function () {
    $merger = merger();
    $out = $merger->merge(node('headline', ['content' => 'a', 'link' => '/x', 'yoolab_client' => true]), node('headline', ['content' => 'a', 'link' => '/y']));
    expect((array) $out->props)->toBe(['content' => 'a', 'link' => '[link]/y', 'yoolab_client' => true])->and($merger->changed)->toBe(1);

    $merger = merger();
    $bound = node('headline', ['content' => 'a', 'link' => '/x', 'yoolab_client' => true], [], ['source' => ['props' => ['content' => ['name' => 'title']]]]);
    $out = $merger->merge($bound, node('headline', ['content' => 'b', 'link' => '/y']));
    expect((array) $out->props)->toBe(['content' => 'a', 'link' => '[link]/y', 'yoolab_client' => true])
        ->and($merger->refused)->toBe(['0.content'])->and($merger->changed)->toBe(1);
});

it('remembers the first refused value, goes on with the next field, and takes a value of spaces as an empty one', function () {
    $fields = static fn(string $type): array => ['content' => 'html', 'link' => 'link', 'title' => 'text'];
    $sanitize = static fn(string $kind, string $value): string => str_contains($value, 'bad') ? '' : trim($value);
    $stored = static fn(): stdClass => node('headline', ['content' => 'a', 'link' => '/x', 'title' => 't', 'yoolab_client' => true]);

    $merger = new LayoutMerger($fields, $sanitize);
    $out = $merger->merge($stored(), node('headline', ['content' => 'bad one', 'link' => 'bad two', 'title' => 'new']));
    expect((array) $out->props)->toBe(['content' => 'a', 'link' => '/x', 'title' => 'new', 'yoolab_client' => true])
        ->and($merger->refused)->toBe(['0.content', '0.link'])
        ->and($merger->rejected?->getMessage())->toBe('Not saved. This text contains only code that is not allowed: bad one')
        ->and($merger->changed)->toBe(1);

    $merger = new LayoutMerger($fields, $sanitize);
    $out = $merger->merge($stored(), node('headline', ['content' => "  \n", 'link' => '/x', 'title' => 't']));
    expect((array) $out->props)->toBe(['content' => '', 'link' => '/x', 'title' => 't', 'yoolab_client' => true])
        ->and($merger->refused)->toBe([])->and($merger->rejected)->toBeNull()->and($merger->changed)->toBe(1);
});

it('gives an element without children none', function () {
    $stored = json_decode('{"type":"headline","props":{"content":"a","yoolab_client":true}}');
    $out = merger()->merge($stored, json_decode('{"type":"headline","props":{"content":"b"}}'));

    expect(json_encode($out))->toBe('{"type":"headline","props":{"content":"[html]b","yoolab_client":true}}');
});

it('goes through the children in their order, whatever numbers they have', function () {
    $stored = node('row', ['yoolab_client' => true]);
    $stored->children = [3 => node('headline', ['content' => 'a']), 7 => node('headline', ['content' => 'b'])]; // YOOtheme took others out
    $out = merger()->merge($stored, node('row', [], [node('headline', ['content' => 'A']), node('headline', ['content' => 'B'])]));

    expect(array_map(static fn(stdClass $child): string => $child->props->content, $out->children))->toBe(['[html]A', '[html]B']);
});
