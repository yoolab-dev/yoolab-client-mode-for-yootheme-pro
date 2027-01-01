<?php

declare(strict_types=1);

use ClientMode\Joomla\JoomlaAudience;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';

beforeEach(function () {
    Factory::$services = [];
    JoomlaAudience::$groups = [10];
    JoomlaAudience::$previewer = null;
});
afterEach(function () {
    Factory::$services = [];
    JoomlaAudience::$groups = [];
});

/** A user whose groups Joomla hands out in this form. */
function memberOf(array $groups, int $id = 5): User
{
    $user = new User($id);
    $user->groups = $groups;

    return $user;
}

it('loads a user through Joomla', function () {
    expect(JoomlaAudience::user(7))->toBeInstanceOf(User::class)
        ->and(JoomlaAudience::user(7)->id)->toBe(7);
});

it('stops, instead of going on without a user, when Joomla has no user factory', function (mixed $registered) {
    Factory::$services[UserFactoryInterface::class] = $registered;

    expect(fn() => JoomlaAudience::user(7))->toThrow(UnexpectedValueException::class, 'Joomla has no user factory');
})->with([null, 'a string', new stdClass()]);

it('finds the client group however Joomla hands out the groups', function (array $groups) {
    expect(JoomlaAudience::is(memberOf($groups)))->toBeTrue();
})->with([
    'numbers' => [[1, 10]],
    'numbers as text' => [['1', '10']],
    'keys of any kind' => [['a' => 2, 'b' => 10]],
    'a number followed by text, read as PHP reads it' => [['10 clients']],
]);

it('finds no client where the group is not among them', function (array $groups) {
    expect(JoomlaAudience::is(memberOf($groups)))->toBeFalse();
})->with([
    'other groups' => [[1, 2]],
    'no groups' => [[]],
    'a list inside the list' => [[[10]]],
    'nothing readable' => [[null, new stdClass()]],
]);

it('counts nobody as a client without a chosen group, without a user, or when the user is blocked', function () {
    $blocked = memberOf([10]);
    $blocked->block = 1;

    expect(JoomlaAudience::is(null))->toBeFalse()
        ->and(JoomlaAudience::is(memberOf([10], 0)))->toBeFalse()
        ->and(JoomlaAudience::is($blocked))->toBeFalse();

    JoomlaAudience::$groups = [];
    expect(JoomlaAudience::is(memberOf([10])))->toBeFalse();
});
