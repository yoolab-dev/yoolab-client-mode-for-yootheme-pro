<?php

declare(strict_types=1);

use ClientMode\Joomla\Articles;
use ClientMode\Tests\FakeDatabase;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';

beforeEach(function () {
    Factory::$services = [];
});
afterEach(function () {
    Factory::$services = [];
});

it('asks the database for nothing without an article id', function (int $id) {
    $db = Factory::$services[DatabaseInterface::class] = new FakeDatabase((object) ['id' => 1]);

    expect(Articles::stored($id))->toBeNull()
        ->and($db->asked)->toBe([]);
})->with([0, -1]);

it('reads the stored article value by value, whatever type the database hands out', function (mixed $row) {
    $db = Factory::$services[DatabaseInterface::class] = new FakeDatabase($row);

    expect(Articles::stored(12))->toEqual((object) ['id' => 12, 'created_by' => 5, 'introtext' => 'intro', 'fulltext' => 'full'])
        ->and($db->asked)->toBe(['createQuery'])
        ->and($db->queries[0]->parts)->toBe([
            ['select', ['`id`', '`created_by`', '`introtext`', '`fulltext`']],
            ['from', '`#__content`'],
            ['where', '`id` = :id'],
            ['bind', [':id', 12, 'int']],
        ]);
})->with([
    'numbers as text, as MySQL gives them' => [(object) ['id' => '12', 'created_by' => '5', 'introtext' => 'intro', 'fulltext' => 'full']],
    'numbers as numbers' => [(object) ['id' => 12, 'created_by' => 5, 'introtext' => 'intro', 'fulltext' => 'full']],
    'a list of values instead of an object' => [['id' => '12', 'created_by' => 5, 'introtext' => 'intro', 'fulltext' => 'full']],
]);

it('reads values the row leaves out as empty', function () {
    Factory::$services[DatabaseInterface::class] = new FakeDatabase((object) ['id' => '3', 'fulltext' => null]);

    expect(Articles::stored(3))->toEqual((object) ['id' => 3, 'created_by' => 0, 'introtext' => '', 'fulltext' => '']);
});

it('finds no article when the database answers with no row', function (mixed $answer) {
    Factory::$services[DatabaseInterface::class] = new FakeDatabase($answer);

    expect(Articles::stored(12))->toBeNull();
})->with([null, false, 'a string', [[]], (object) ['title' => 'no id']]);

it('stops when Joomla has no database', function () {
    expect(fn() => Articles::stored(12))->toThrow(UnexpectedValueException::class, 'Joomla has no database');
});

it('counts anything YOOtheme might read as a layout', function (string $text, bool $has) {
    expect(Articles::hasLayout($text))->toBe($has);
})->with([
    ['<!-- {"type":"layout"} -->', true],
    ['<!--{', true],
    ["text <!--\n\t{\"a\":1}", true],
    ['<!-- a comment -->', false],
    ['{"type":"layout"}', false],
    ['', false],
]);

it('takes the layout out of its comment, up to the last closing brace', function (string $text, ?string $layout) {
    expect(Articles::layout($text))->toBe($layout);
})->with([
    ['<!-- {"type":"layout"} -->', '{"type":"layout"}'],
    ["before <!--{\"a\":{\"b\":1}}\n--> after", '{"a":{"b":1}}'],
    ['<!-- {"a":1} --> text <!-- {"b":2} -->', '{"a":1} --> text <!-- {"b":2}'],
    ['<!-- {"a":1 -->', null],
    ['no layout', null],
]);
