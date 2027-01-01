<?php

declare(strict_types=1);

use ClientMode\Joomla\JoomlaAudience;
use ClientMode\Joomla\PreviewGuard;
use ClientMode\Tests\FakeApplication;
use ClientMode\Tests\FakeInput;
use ClientMode\Tests\FakeSite;
use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
use YOOtheme\Config;

use function YOOtheme\app;

defined('_JEXEC') || define('_JEXEC', 1);
require_once __DIR__ . '/../doubles/joomla.php';
require_once __DIR__ . '/../doubles/yootheme.php';

/** What YOOtheme reads from the request after the guard, decoded as it does: malformed base64 included. */
function previewed(string $customizer, string $token = 'client'): mixed
{
    $site = Factory::$application = new FakeSite(new FakeInput(['customizer_session' => $token, 'customizer' => $customizer]));
    PreviewGuard::dropSettings();

    return json_decode((string) base64_decode($site->post->getBase64('customizer')), true);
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
    JoomlaAudience::$previewer = null;
});

$settings = '{"config":[{"type":"CHANGE","path":["custom_js"],"value":"x"}],"template":{"id":"x"},"module":{"id":1}}';
$clean = ['config' => [], 'admin' => true, 'user_id' => 5];

it('drops the settings a client sends, however the request is encoded', function (string $customizer) use ($clean) {
    expect(previewed($customizer))->toBe($clean);
})->with([
    'plain' => [base64_encode($settings)],
    'stray padding' => [substr(base64_encode($settings), 0, 8) . '=' . substr(base64_encode($settings), 8)],
    'other characters' => ['*' . base64_encode($settings)],
    'cut short' => [rtrim(base64_encode($settings), '=') . 'A'],
    'not base64' => ['===='],
    'nothing' => [''],
]);

it('keeps the previewed page', function () use ($clean) {
    $page = ['id' => 3, 'content' => ['type' => 'layout']];

    expect(previewed(base64_encode((string) json_encode(['page' => $page, 'template' => 1]))))->toBe($clean + ['page' => $page]);
});

it('leaves the request of everybody else alone', function () use ($settings) {
    expect(previewed(base64_encode($settings), 'agency'))->toBe(json_decode($settings, true));
});

it('keeps only the page after YOOtheme has read the request', function () {
    $events = (require __DIR__ . '/../../modules/clientmode-joomla/bootstrap.php')['events']['theme.init'][PreviewGuard::class];
    // YOOtheme's LoadCustomizerSession runs at -20, higher first.
    expect($events)->toBe([['dropSettings', -10], ['keepPage', -30]]);

    $config = app(Config::class);
    $sent = ['page' => ['id' => 3], 'admin' => true, 'user_id' => 5, 'template' => ['id' => 'x'], 'module' => ['id' => 1]];
    $config->set('req.customizer', $sent);
    PreviewGuard::keepPage();
    expect($config->get('req.customizer'))->toBe($sent);

    previewed('');
    PreviewGuard::keepPage();
    expect($config->get('req.customizer'))->toBe(['page' => ['id' => 3], 'admin' => true, 'user_id' => 5]);
});

it('remembers the client and replaces the session of the browser', function () {
    $site = Factory::$application = new FakeSite(new FakeInput(['customizer_session' => 'client', 'customizer' => '']));
    $site->session = ['yootheme_session' => ['config' => ['custom_js' => 'of the agency'], 'admin' => true, 'user_id' => 1]];
    PreviewGuard::dropSettings();

    expect(JoomlaAudience::$previewer?->id)->toBe(5)
        ->and($site->session)->toBe(['yootheme_session' => ['config' => [], 'admin' => true, 'user_id' => 5]]);
    expect(file_get_contents($this->log))->toBe('');
});

it('shows what is stored, and still shows the page, when Joomla cannot say who previews', function () use ($settings) {
    Factory::$services[UserFactoryInterface::class] = new stdClass();
    $site = Factory::$application = new FakeSite(new FakeInput(['customizer_session' => 'client', 'customizer' => base64_encode($settings)]));
    $site->session = ['yootheme_session' => ['config' => ['custom_js' => 'x']]];
    PreviewGuard::dropSettings();

    expect($site->post->get('customizer'))->toBe('')
        ->and($site->session)->toBe(['yootheme_session' => null])
        ->and(JoomlaAudience::$previewer)->toBeNull();
    expect((string) file_get_contents($this->log))->toContain('"where":"preview session","error":"UnexpectedValueException","message":"Joomla has no user factory"');
});

it('shows what is stored when the application Joomla hands out has no session to replace', function () use ($settings) {
    $app = Factory::$application = new FakeApplication(new FakeInput(['customizer_session' => 'client', 'customizer' => base64_encode($settings)]));
    PreviewGuard::dropSettings();

    expect($app->post->get('customizer'))->toBe('');
    expect((string) file_get_contents($this->log))->toContain('"where":"preview session","error":"UnexpectedValueException","message":"Joomla has no session"');
});

it('does nothing outside the front end', function () use ($settings) {
    $admin = Factory::$application = new FakeSite(new FakeInput(['customizer_session' => 'client', 'customizer' => base64_encode($settings)]));
    $admin->client = 'administrator';
    PreviewGuard::dropSettings();

    expect($admin->post->get('customizer'))->toBe(base64_encode($settings))
        ->and($admin->session)->toBe([])
        ->and(JoomlaAudience::$previewer)->toBeNull();
});
