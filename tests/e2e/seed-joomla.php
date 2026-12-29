<?php

/**
 * Joomla twin of seed-wordpress.php: users, groups, plugin settings and the test article, stored straight in the tables.
 * Lab only: php /tests/seed-joomla.php [state | style | find <title> | version <id>]. Prints the id of an article
 * without a layout, then the article id; resets the article.
 */

const _JEXEC = 1;
const JPATH_BASE = '/var/www/html';
$_SERVER += ['HTTP_HOST' => 'localhost'];
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Application\ConsoleApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;
use Joomla\CMS\Table\Usergroup;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

$container = Factory::getContainer();
foreach (['session', 'JSession', Joomla\CMS\Session\Session::class, Joomla\Session\Session::class, Joomla\Session\SessionInterface::class] as $key) {
    $container->alias($key, 'session.cli');
}
Factory::$application = $container->get(ConsoleApplication::class);
Factory::$application->createExtensionNamespaceMap();
$db = $container->get(DatabaseInterface::class);
$one = static fn(string $sql): mixed => $db->setQuery($sql)->loadResult();
$run = static fn(string $sql): bool => (bool) $db->setQuery($sql)->execute();

if (($argv[1] ?? '') === 'state') {
    $row = $db->setQuery("SELECT id, title, introtext, `fulltext` FROM #__content WHERE alias = 'client-page'")->loadAssoc();
    echo json_encode($row, JSON_THROW_ON_ERROR);
    exit;
}
if (($argv[1] ?? '') === 'style') {
    echo $one("SELECT id FROM #__template_styles WHERE template = 'yootheme' AND client_id = 0 ORDER BY home DESC, id");
    exit;
}
if (($argv[1] ?? '') === 'find') {
    echo json_encode($db->setQuery('SELECT id, introtext, `fulltext` FROM #__content WHERE title = ' . $db->quote($argv[2]))->loadAssoc());
    exit;
}
if (($argv[1] ?? '') === 'version') { // the oldest version of an article
    echo $one("SELECT version_id FROM #__history WHERE item_id = 'com_content.article." . (int) $argv[2] . "' ORDER BY version_id LIMIT 1");
    exit;
}

// What earlier test runs created through the form and the API.
$run("DELETE FROM #__content WHERE title LIKE 'Form copy %' OR title LIKE 'API article %'");

$group = static function (string $title, int $parent) use ($db, $one): int {
    $id = (int) $one('SELECT id FROM #__usergroups WHERE title = ' . $db->quote($title));
    if ($id === 0) {
        $table = new Usergroup($db);
        $table->save(['title' => $title, 'parent_id' => $parent]) || throw new RuntimeException($table->getError());
        $id = (int) $table->id;
    }

    return $id;
};
$manager = (int) $one("SELECT id FROM #__usergroups WHERE title = 'Manager'");
$client = $group('Client', $manager);
// A client who may not edit the seeded article: the per-article check must still refuse.
$limited = $group('Client limited', $client);

// Joomla's Administrator group, added to the client group too: must stay agency.
$administrator = (int) $one("SELECT id FROM #__usergroups WHERE title = 'Administrator'");

foreach (['client' => [$client], 'client_author' => [$limited], 'plain' => [$manager], 'siteadmin' => [$administrator, $client]] as $name => $groups) {
    if (!$one('SELECT id FROM #__users WHERE username = ' . $db->quote($name))) {
        $user = new User();
        $data = ['name' => $name, 'username' => $name, 'email' => "{$name}@example.test", 'groups' => $groups,
            'password' => 'yootheme-local-123', 'password2' => 'yootheme-local-123'];
        $user->bind($data) && $user->save() || throw new RuntimeException($user->getError());
    }
}

$run("UPDATE #__extensions SET enabled = 1, params = '{\"groups\":[\"{$client}\"]}' WHERE type = 'plugin' AND folder = 'system' AND element = 'clientmode'");
$run("UPDATE #__template_styles SET home = IF(template = 'yootheme', '1', '0') WHERE client_id = 0");

// Worst case: the client may also use the Web Services API (Joomla's default is Super Users only).
$run("UPDATE #__extensions SET enabled = 1 WHERE folder = 'api-authentication' AND element = 'basic'");
$rules = json_decode((string) $one('SELECT rules FROM #__assets WHERE id = 1'), true);
foreach (['core.login.api', 'core.api'] as $action) {
    $rules[$action][$client] = 1;
}
$run('UPDATE #__assets SET rules = ' . $db->quote(json_encode($rules)) . ' WHERE id = 1');

// Worst case: this plugin turns a script link it does not recognise into a relative address, which would hide a hole of ours.
$run("UPDATE #__extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'system' AND element = 'sef'");

// A fresh Joomla starts a tour on the first admin login, which would cover the editor.
$run('UPDATE #__guidedtours SET autostart = 0');

// Sentinel secrets, to prove the client never receives theme settings.
$style = $db->setQuery("SELECT id, params FROM #__template_styles WHERE template = 'yootheme' AND client_id = 0 ORDER BY id")->loadObject();
$params = json_decode($style->params, true) ?: [];
$config = json_decode($params['config'] ?? '{}', true) ?: [];
// For ui-agency.js: a builder where clients never get to.
$config['footer']['content'] = json_decode('{"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"text","props":{"content":"Lab footer"}}]}]}]}]}', true);
$params['config'] = json_encode(['page_category' => 2, 'yootheme_apikey' => 'SENTINEL-API-KEY', 'google_maps' => 'SENTINEL-MAPS'] + $config);
$run('UPDATE #__template_styles SET params = ' . $db->quote(json_encode($params)) . ' WHERE id = ' . (int) $style->id);

$el = static fn(string $type, array $props = [], array $children = [], array $extra = []): array => array_filter(
    ['type' => $type, 'props' => $props, 'children' => $children] + $extra,
    static fn($v) => $v !== [],
);
$layout = $el('layout', [], [
    $el('section', ['style' => 'default'], [
        $el('row', [], [
            $el('column', [], [
                $el('headline', ['content' => 'Marked headline', 'title_element' => 'h1', 'yoolab_client' => true]),
                $el('text', ['content' => '<p>Unmarked text</p>']),
                $el('html', ['content' => '<div class="agency-html" onclick="void 0">Agency HTML</div>', 'yoolab_client' => true]),
                $el('headline', ['content' => 'Bound headline', 'title_element' => 'h2', 'yoolab_client' => true], [], [
                    'source' => (object) ['query' => (object) ['name' => 'site'], 'props' => (object) ['content' => (object) ['name' => 'title']]],
                ]),
            ]),
        ]),
    ]),
    // A whole section released at once: everything below inherits the mark.
    $el('section', ['style' => 'muted', 'yoolab_client' => true], [
        $el('row', [], [
            $el('column', [], [
                $el('text', ['content' => '<p>Inherited text</p>']),
                $el('grid', [], [
                    $el('grid_item', ['title' => 'Item one', 'content' => '<p>First</p>', 'link' => '/']),
                    $el('grid_item', ['title' => 'Item two', 'content' => '<p>Second</p>']),
                ]),
                // Taken out of the release again. The lock wins over a mark inside it.
                $el('text', ['content' => '<p>Kept text</p>', 'yoolab_client_lock' => true]),
                $el('grid', ['yoolab_client_lock' => true], [
                    $el('grid_item', ['title' => 'Kept item', 'yoolab_client' => true]),
                ]),
            ]),
        ]),
    ]),
    // Content with a form of its own: videos, dates, places, and a layout inside an element.
    $el('section', ['style' => 'default', 'yoolab_client' => true], [
        $el('row', [], [
            $el('column', [], [
                $el('video', ['video' => 'images/old.mp4', 'video_controls' => true]),
                $el('table', ['show_title' => true, 'show_content' => true, 'table_head_title' => 'Old head'], [
                    $el('table_item', ['title' => 'Cell', 'content' => '<p>Value</p>']),
                ]),
                $el('countdown', ['date' => '2030-01-31T10:00:00.000Z', 'show_label' => true, 'label_days' => 'Old days']),
                $el('newsletter', ['label_email' => 'Old address', 'label_button' => 'Old button', 'button_mode' => 'button', 'provider' => ['name' => 'mailchimp', 'after_submit' => 'message', 'message' => 'Old thanks']]),
                $el('map', ['show_title' => true], [
                    $el('map_item', ['location' => '53.5502, 9.992', 'title' => 'Old place']),
                ]),
                $el('fragment', [], [
                    $el('row', [], [
                        $el('column', [], [
                            $el('headline', ['content' => 'Old inner', 'title_element' => 'h3']),
                            $el('text', ['content' => '<p>Kept inner</p>', 'yoolab_client_lock' => true]),
                        ]),
                    ]),
                ]),
                $el('fragment'),
            ]),
        ]),
    ]),
]);
$layout['version'] = '5.0.60';
$json = json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

$admin = (int) $one("SELECT id FROM #__users WHERE username = 'admin'");
$store = static function (string $title, string $alias, string $introtext, string $fulltext) use ($db, $admin, $limited, $one, $run): int {
    $article = new Content($db);
    $article->load(['alias' => $alias]);
    $article->bind([
        'title' => $title, 'alias' => $alias, 'catid' => 2, 'state' => 1, 'access' => 1, 'language' => '*',
        'created_by' => $admin, 'modified_by' => $admin, 'introtext' => $introtext, 'fulltext' => $fulltext,
        'images' => '{}', 'urls' => '{}', 'attribs' => '{}', 'metadata' => '{}', 'metakey' => '', 'metadesc' => '',
        'checked_out' => null, 'checked_out_time' => null,
        'rules' => ['core.edit' => [$limited => 0]],
    ]);
    $article->check() && $article->store() || throw new RuntimeException($article->getError());
    $id = (int) $article->id;
    if (!$one("SELECT item_id FROM #__workflow_associations WHERE item_id = {$id} AND extension = 'com_content.article'")) {
        $run("INSERT INTO #__workflow_associations (item_id, stage_id, extension) VALUES ({$id}, 1, 'com_content.article')");
    }

    return $id;
};
echo $store('Plain page', 'plain-page', '<p>Plain text</p>', ''), "\n";
echo $store('Client page', 'client-page', '<h1>Marked headline</h1>', "<!-- {$json} -->"), "\n";
