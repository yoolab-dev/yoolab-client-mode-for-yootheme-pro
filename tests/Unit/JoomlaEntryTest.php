<?php

declare(strict_types=1);

use ClientMode\Joomla\Entry;
use ClientMode\Joomla\JoomlaAudience;
use ClientMode\Tests\FakeDatabase;
use ClientMode\Tests\FakeLanguage;
use ClientMode\Tests\FakeSite;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';

/** The dashboard of a client (user 5), with these template styles in the database. */
function dashboardWith(mixed $styles): FakeDatabase
{
    $site = Factory::$application = new FakeSite();
    $site->identity = new User(5);

    return Factory::$services[DatabaseInterface::class] = new FakeDatabase($styles);
}

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'clientmode');
    ini_set('error_log', $this->log);
    Factory::$services = [];
    JoomlaAudience::$groups = [10];
    JoomlaAudience::$previewer = null;
});
afterEach(function () {
    unlink($this->log);
    Factory::$services = [];
    JoomlaAudience::$groups = [];
});

it('gives a client the way into the builder with the first YOOtheme style', function (mixed $styles) {
    $db = dashboardWith($styles);

    expect(Entry::quickIcon('mod_quickicon'))->toBe([[
        'link' => 'index.php?option=com_ajax&p=customizer&templateStyle=11&format=html&section=builder-pages',
        'image' => 'icon-pencil-alt',
        'text' => 'Edit content',
        'id' => 'plg_quickicon_clientmode',
    ]])
        ->and($db->queries[0]->parts)->toBe([
            ['select', ['`id`', '`params`']],
            ['from', '`#__template_styles`'],
            ['where', '`client_id` = 0'],
            ['order', '`home` DESC'],
        ]);
    expect(file_get_contents($this->log))->toBe('');
})->with([
    'rows as objects' => [[(object) ['id' => '9', 'params' => '{"config":"other"}'], (object) ['id' => '11', 'params' => '{"yootheme":true}'], (object) ['id' => '12', 'params' => '{"yootheme":true}']]],
    'rows as lists' => [[['id' => 11, 'params' => '{"yootheme":true}']]],
]);

it('names the way into the builder in the language of the client', function (string $tag, string $text) {
    dashboardWith([(object) ['id' => 11, 'params' => '{"yootheme":true}']]);
    Factory::$application->language = new FakeLanguage($tag);

    expect(Entry::quickIcon('mod_quickicon')[0]['text'])->toBe($text);
})->with([['pt-BR', 'Editar conteúdo'], ['es-ES', 'Editar contenido'], ['de-DE', 'Inhalt bearbeiten'], ['fr-FR', 'Edit content']]);

it('gives no icon without a YOOtheme style, whatever the database answers', function (mixed $styles) {
    dashboardWith($styles);

    expect(Entry::quickIcon('mod_quickicon'))->toBe([]);
    expect(file_get_contents($this->log))->toBe('');
})->with([
    'no rows' => [[]],
    'no list' => [null],
    'false' => [false],
    'other styles only' => [[(object) ['id' => 9, 'params' => '{}'], (object) ['id' => 10]]],
    'rows that are no rows' => [['text', 5, null]],
]);

it('gives no icon elsewhere, or to somebody who is no client', function () {
    $db = dashboardWith([(object) ['id' => 11, 'params' => '{"yootheme":true}']]);
    expect(Entry::quickIcon('mod_other'))->toBe([]);

    JoomlaAudience::$groups = [];
    expect(Entry::quickIcon('mod_quickicon'))->toBe([])
        ->and($db->asked)->toBe([]);
});

it('gives no icon and logs one line when Joomla has no database', function () {
    dashboardWith(null);
    Factory::$services = [];

    expect(Entry::quickIcon('mod_quickicon'))->toBe([]);
    expect((string) file_get_contents($this->log))->toContain('"where":"quick icon","error":"UnexpectedValueException","message":"Joomla has no database"');
});
