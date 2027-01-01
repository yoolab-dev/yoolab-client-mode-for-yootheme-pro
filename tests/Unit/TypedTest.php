<?php

declare(strict_types=1);

use ClientMode\Typed;

it('reads a number, and anything else as none', function (mixed $value, int $number) {
    expect(Typed::int($value))->toBe($number);
})->with([['12', 12], [12, 12], ['12abc', 0], ['abc', 0], [null, 0], [[], 0], ['', 0], [true, 0], ['-3', -3], ['1.9', 1]]);

it('reads a text, and anything else as an empty one', function (mixed $value, string $text) {
    expect(Typed::string($value))->toBe($text);
})->with([
    ['a', 'a'], [5, '5'], [1.5, '1.5'], [true, '1'], [null, ''], [['a'], ''], [new stdClass(), ''],
    [new class {
        public function __toString(): string
        {
            return 'from an object';
        }
    }, 'from an object'],
]);

it('reads a list of names and values from an array or an object, and anything else as an empty one', function (mixed $value, array $map) {
    expect(Typed::map($value))->toBe($map);
})->with([
    [['a' => 1, 'b' => null], ['a' => 1, 'b' => null]],
    [(object) ['a' => 1], ['a' => 1]],
    [['x', 'y'], ['x', 'y']],
    ['text', []], [null, []], [5, []],
]);
