<?php

declare(strict_types=1);

use ClientMode\Joomla\Db;
use ClientMode\Tests\FakeDatabase;
use ClientMode\Tests\FakeQuery;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';

// Joomla's database as the plugin reads it: the same calls on both maintained lines, and no guess when Joomla answers oddly.

beforeEach(function () {
    Factory::$services = [];
});
afterEach(function () {
    Factory::$services = [];
});

it('hands out the database Joomla registered', function () {
    $db = Factory::$services[DatabaseInterface::class] = new FakeDatabase();

    expect(Db::get())->toBe($db);
});

it('stops, instead of going on with something else, when Joomla has no database', function (mixed $registered) {
    Factory::$services[DatabaseInterface::class] = $registered;

    expect(fn() => Db::get())->toThrow(UnexpectedValueException::class, 'Joomla has no database');
})->with([null, 'a string', new stdClass()]);

it('asks a driver for a new query the way Joomla 6 keeps: createQuery()', function () {
    $db = new FakeDatabase();

    expect(Db::query($db))->toBeInstanceOf(QueryInterface::class)
        ->and($db->asked)->toBe(['createQuery']);
});

it('falls back to getQuery(true) for a database that is no driver (Joomla 5.4 declares no more)', function () {
    $db = new class implements DatabaseInterface {
        /** @var list<bool> */
        public array $asked = [];

        public function getQuery(bool $new = false): QueryInterface
        {
            $this->asked[] = $new;

            return new FakeQuery();
        }

        public function quoteName(mixed $name, mixed $as = null): array|string
        {
            return (string) $name;
        }
    };

    expect(Db::query($db))->toBeInstanceOf(QueryInterface::class)
        ->and($db->asked)->toBe([true]);
});

it('quotes one name into one string', function () {
    expect(Db::name(new FakeDatabase(), '#__content'))->toBe('`#__content`');
});

it('stops when quoteName() answers with a list: a query is never built from it', function () {
    expect(fn() => Db::name(new FakeDatabase(null, ['`a`', '`b`']), 'a'))
        ->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for a');
});
