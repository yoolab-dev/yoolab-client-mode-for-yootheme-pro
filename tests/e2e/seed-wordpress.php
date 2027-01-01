<?php

/**
 * Test content for the e2e suite: one client user (role Editor), one page with marked and unmarked
 * elements. Run with `wp eval-file` (which evals the file, so no strict_types). Prints the id of a page
 * without a layout, then the page id; resets the page.
 */

defined('ABSPATH') || exit;

$client = get_user_by('login', 'client');
$clientId = $client ? $client->ID : wp_insert_user([
    'user_login' => 'client',
    'user_pass' => 'yootheme-local-123',
    'user_email' => 'client@example.test',
    'role' => 'editor',
]);
(new WP_User($clientId))->add_cap('yoolab_client_mode');
// The classic editor for a browser with this cookie (ui-client.js, attack.py), as the plugin "Classic Editor" gives it.
wp_mkdir_p(WPMU_PLUGIN_DIR);
file_put_contents(WPMU_PLUGIN_DIR . '/lab-classic.php', "<?php\nadd_filter('use_block_editor_for_post', fn(\$use) => \$use && empty(\$_COOKIE['lab_classic']));\n");
// An Editor who is NOT a client: must stay locked out exactly as without the plugin.
if (!get_user_by('login', 'plain')) {
    wp_insert_user(['user_login' => 'plain', 'user_pass' => 'yootheme-local-123', 'user_email' => 'plain@example.test', 'role' => 'editor']);
}
// A client who may only edit own posts: the per-page check must still refuse the seeded page.
$author = get_user_by('login', 'client_author');
$authorId = $author ? $author->ID : wp_insert_user(['user_login' => 'client_author', 'user_pass' => 'yootheme-local-123', 'user_email' => 'ca@example.test', 'role' => 'author']);
(new WP_User($authorId))->add_cap('yoolab_client_mode');
// A client whose role cannot edit anything.
$subscriber = get_user_by('login', 'client_subscriber');
$subscriberId = $subscriber ? $subscriber->ID : wp_insert_user(['user_login' => 'client_subscriber', 'user_pass' => 'yootheme-local-123', 'user_email' => 'cs@example.test', 'role' => 'subscriber']);
(new WP_User($subscriberId))->add_cap('yoolab_client_mode');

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
                $el('video', ['video' => 'wp-content/uploads/old.mp4', 'video_controls' => true]),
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
$data = [
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_title' => 'Client page',
    'post_name' => 'client-page',
    'post_author' => 1,
    'post_content' => wp_slash("<h1>Marked headline</h1>\n<!--more-->\n<!-- {$json} -->"),
];
// On a new lab the page gets an older version first, which a client then tries to bring back (ui-client.js).
$id = get_page_by_path('client-page')?->ID;
if (!$id) {
    $id = wp_insert_post(['post_content' => str_replace('Marked headline', 'Older headline', $data['post_content'])] + $data);
    wp_save_post_revision($id); // WordPress itself keeps a version from the first change on
}
$id = wp_update_post(['ID' => $id] + $data, true);
if (is_wp_error($id)) {
    fwrite(STDERR, $id->get_error_message() . "\n");
    exit(1);
}
// An earlier test may have left the page open in the block editor.
delete_post_meta($id, '_edit_lock');
// A sentinel secret, to prove the client never receives theme settings.
$config = json_decode((string) get_theme_mod('config', '{}'), true) ?: [];
$config['yootheme_apikey'] = 'SENTINEL-API-KEY';
// For ui-agency.js: a builder where clients never get to.
$config['footer']['content'] = json_decode('{"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"text","props":{"content":"Lab footer"}}]}]}]}]}', true);
set_theme_mod('config', json_encode($config, JSON_UNESCAPED_SLASHES));
$plain = get_page_by_path('plain-page');
echo $plain ? $plain->ID : wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Plain page', 'post_name' => 'plain-page', 'post_content' => '<p>Plain text</p>']), "\n";
echo $id, "\n";
