<?php

declare(strict_types=1);

use ClientMode\Joomla\ContentGuard;
use ClientMode\Joomla\JoomlaAudience;
use ClientMode\Refusal;
use ClientMode\Tests\FakeApplication;
use ClientMode\Tests\FakeDatabase;
use ClientMode\Tests\FakeInput;
use ClientMode\Tests\FakeLanguage;
use ClientMode\Tests\FakeSite;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';

const STORED_LAYOUT = '<!-- {"type":"layout","children":[]} -->';

/** A client (user 5) stores an article; the database holds the given texts for it. */
function clientStores(?object $stored, FakeApplication $app = new FakeSite()): FakeDatabase
{
    $app->identity = new User(5);
    Factory::$application = $app;

    return Factory::$services[DatabaseInterface::class] = new FakeDatabase($stored);
}

function storedArticle(string $fulltext = STORED_LAYOUT): object
{
    return (object) ['id' => '12', 'created_by' => '5', 'introtext' => 'stored intro', 'fulltext' => $fulltext];
}

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'clientmode');
    ini_set('error_log', $this->log);
    Factory::$services = [];
    JoomlaAudience::$groups = [10];
    JoomlaAudience::$previewer = null;
    ContentGuard::$saving = 0;
});
afterEach(function () {
    unlink($this->log);
    Factory::$services = [];
    JoomlaAudience::$groups = [];
    ContentGuard::$saving = 0;
});

it('leaves alone what is no article, and the save of everybody who is no client', function () {
    $db = clientStores(storedArticle());
    ContentGuard::handle(new stdClass());
    expect($db->asked)->toBe([]);

    JoomlaAudience::$groups = [];
    $table = new Content(12, 'new intro', 'new text');
    ContentGuard::handle($table);
    expect($db->asked)->toBe([])
        ->and($table->fulltext)->toBe('new text');
});

it('lets the rebuilt layout of the page route through', function () {
    $db = clientStores(storedArticle());
    ContentGuard::$saving = 12;
    $table = new Content('12', 'intro', '<!-- {"type":"layout","rebuilt":true} -->');
    ContentGuard::handle($table);

    expect($db->asked)->toBe([])
        ->and($table->fulltext)->toBe('<!-- {"type":"layout","rebuilt":true} -->');
});

it('puts the stored texts back when a client saves an article that has a layout', function (string $sent) {
    clientStores(storedArticle());
    $table = new Content(12, 'reformatted by the editor', $sent);
    ContentGuard::handle($table);

    expect($table->introtext)->toBe('stored intro')
        ->and($table->fulltext)->toBe(STORED_LAYOUT);
})->with([
    'the same text' => [STORED_LAYOUT],
    'the same layout with other spaces' => ['<p>x</p><!--   {"type": "layout", "children": []}   -->'],
]);

it('refuses a client who changes or removes the layout, and logs who and where', function (mixed $sent) {
    clientStores(storedArticle());
    $table = new Content(12, 'intro', $sent);

    expect(fn() => ContentGuard::handle($table))->toThrow(RuntimeException::class, Refusal::CONTENT);
    expect((string) file_get_contents($this->log))->toContain('{"plugin":"clientmode","level":"WARN","event":"content_refused","page":12,"user":5}');
    expect($table->fulltext)->toBe($sent);
})->with([
    'changed' => ['<!-- {"type":"layout","children":[{"type":"section"}]} -->'],
    'removed' => ['<p>plain text</p>'],
    'no text at all' => [null],
]);

it('refuses in every language, and also when Joomla has no language at all', function (?string $tag, string $message) {
    $site = new FakeSite();
    $site->language = $tag === null ? null : new FakeLanguage($tag);
    clientStores(storedArticle(), $site);

    expect(fn() => ContentGuard::handle(new Content(12, 'intro', '<p>plain text</p>')))->toThrow(Throwable::class, $message);
})->with([
    ['pt-BR', 'Não salvo. O conteúdo desta página'],
    ['es-ES', 'No se ha guardado. El contenido de esta página'],
    ['de-DE', 'Nicht gespeichert. Der Inhalt dieser Seite'],
    ['fr-FR', Refusal::CONTENT],
    'no language: an error, which stops the save too' => [null, 'getTag() on null'],
]);

it('keeps clients out of layouts while the plugin is damaged, in every language', function (?string $tag, string $message) {
    $site = new FakeSite();
    $site->language = $tag === null ? null : new FakeLanguage($tag);
    clientStores(null, $site);
    $guard = new ReflectionMethod(require __DIR__ . '/../../build/joomla/services/provider.php', 'guard');
    $config = ['params' => '{"groups":["10"]}'];

    expect(fn() => $guard->invoke(null, new Content(12, 'intro', STORED_LAYOUT), $config))->toThrow(RuntimeException::class, $message);
    $guard->invoke(null, new Content(12, 'intro', '<p>plain text</p>'), $config); // no layout: saved
})->with([
    ['pt-BR', 'No momento não é possível editar.'],
    ['es-ES', 'En este momento no es posible editar.'],
    ['de-DE', 'Die Bearbeitung ist derzeit nicht möglich.'],
    'a language we do not have' => ['fr-FR', 'Editing is not possible at the moment.'],
    'no language at all' => [null, 'Editing is not possible at the moment.'],
]);

it('refuses a layout in an article that had none', function (?object $stored, mixed $id) {
    clientStores($stored);
    $table = new Content($id, '', STORED_LAYOUT);

    expect(fn() => ContentGuard::handle($table))->toThrow(RuntimeException::class, Refusal::COPY);
})->with([
    'stored without a layout' => [storedArticle('<p>text</p>'), 12],
    'a new article' => [null, 0],
    'the layout split over both texts is found too' => [null, null],
]);

it('lets a client store plain text in an article without a layout', function () {
    clientStores(storedArticle('<p>text</p>'));
    $table = new Content(12, 'new intro', '<p>new text</p>');
    ContentGuard::handle($table);

    expect($table->introtext)->toBe('new intro')
        ->and($table->fulltext)->toBe('<p>new text</p>');
});

it('reads the article id as PHP and the database read it', function (mixed $id, ?int $asked) {
    $db = clientStores(storedArticle());
    $table = new Content($id, 'intro', '<p>plain text</p>');
    try {
        ContentGuard::handle($table);
        $refused = false;
    } catch (RuntimeException) {
        $refused = true;
    }

    // Article 12 has a layout: whoever reaches it is refused. Without an id the database is not asked.
    expect($refused)->toBe($asked !== null)
        ->and($db->queries === [] ? null : $db->queries[0]->parts[3][1][1])->toBe($asked);
})->with([
    'a number' => [12, 12],
    'a number as text' => ['12', 12],
    'a number followed by text: MySQL reads 12 too' => ['12abc', 12],
    'a decimal' => [12.9, 12],
    'nothing' => [null, null],
    'text' => ['abc', null],
    'a list' => [[12], null],
    'an object' => [new stdClass(), null],
]);

it('compares the layout in the Web Services API only when the request sends a text', function (mixed $whole, bool $refused) {
    $api = new FakeApplication();
    $api->client = 'api';
    $api->json->whole = $whole;
    clientStores(storedArticle(), $api);
    $table = new Content(12, '', '<p>the text filter removed the layout</p>');
    try {
        ContentGuard::handle($table);
        $thrown = false;
    } catch (RuntimeException $e) {
        $thrown = $e->getMessage() === Refusal::CONTENT && $e->getCode() === 403;
    }

    expect($thrown)->toBe($refused)
        ->and($table->fulltext)->toBe($refused ? '<p>the text filter removed the layout</p>' : STORED_LAYOUT);
})->with([
    'only a title' => [['title' => 'New title'], false],
    'articletext' => [['articletext' => 'x'], true],
    'introtext' => [['introtext' => 'x'], true],
    'fulltext' => [['title' => 'x', 'fulltext' => 'x'], true],
    'a request that cannot be read counts as one with text' => ['not a list', true],
]);

it('sends the browser back with the message where Joomla shows no error itself', function (string $task, string $referer, array $redirects) {
    $site = new FakeSite(new FakeInput(['task' => $task]));
    $site->server->set('HTTP_REFERER', $referer);
    clientStores(storedArticle(), $site);

    expect(fn() => ContentGuard::handle(new Content(12, '', '<p>restored version</p>')))->toThrow(RuntimeException::class, Refusal::CONTENT);
    expect($site->redirects)->toBe($redirects)
        ->and($site->messages)->toBe($redirects === [] ? [] : ['error: ' . Refusal::CONTENT]);
})->with([
    'version restore, back to the page it came from' => ['article.loadhistory', 'https://site.test/administrator/index.php?option=com_content', ['https://site.test/administrator/index.php?option=com_content']],
    'batch' => ['article.batch', 'https://site.test/a', ['https://site.test/a']],
    'the bare task name' => ['batch', 'https://site.test/a', ['https://site.test/a']],
    'never to another site' => ['article.loadhistory', 'https://evil.test/', ['index.php']],
    'no referer' => ['article.loadhistory', '', ['index.php']],
    'a normal save: Joomla shows the error' => ['article.apply', 'https://site.test/a', []],
    'a task that only ends alike' => ['article.rebatch', 'https://site.test/a', []],
]);

it('only refuses, without sending anybody anywhere, where the request comes from no browser', function () {
    $cli = new FakeApplication(new FakeInput(['task' => 'article.loadhistory']));
    clientStores(storedArticle(), $cli);

    expect(fn() => ContentGuard::handle(new Content(12, '', '<p>restored version</p>')))->toThrow(RuntimeException::class, Refusal::CONTENT);
    expect($cli->messages)->toBe([]);
});
