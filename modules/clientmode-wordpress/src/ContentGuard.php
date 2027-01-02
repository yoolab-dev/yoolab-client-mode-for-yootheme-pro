<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Typed;
use ClientMode\Log;
use ClientMode\Refusal;
use ClientMode\Texts;
use YOOtheme\Builder\Wordpress\PostHelper;

/**
 * `wp_insert_post_data` and `wp_insert_attachment_data`: the block editor, the media library, REST, XML-RPC and Quick
 * Edit all write post_content directly, and YOOtheme turns kses off for anything that carries a layout. A client
 * changes layouts through RouteGuard only.
 */
final class ContentGuard
{
    private const string NOTICE = 'yoolab-client-mode-refused';

    /** The page whose rebuilt layout is being saved in this request. */
    public static int $saving = 0;

    /**
     * @param array<string, mixed> $data slashed
     * @param array<string, mixed> $postarr
     * @return array<string, mixed>
     */
    public static function handle(array $data, array $postarr): array
    {
        if (!WordpressAudience::current()) {
            return $data;
        }
        $id = ($data['post_type'] ?? '') === 'revision' ? Typed::int($data['post_parent'] ?? 0) : Typed::int($postarr['ID'] ?? 0);
        $content = wp_unslash(Typed::string($data['post_content'] ?? ''));
        if ($id > 0 && $id === self::$saving) {
            if (self::onlyRebuilt($content)) {
                return $data;
            }
            Log::write('WARN', 'layout_refused', ['page' => $id, 'user' => get_current_user_id()]);
            // Stop here too: keeping the stored page would look like a save.
            wp_die(esc_html(self::text(Refusal::CONTENT)), '', ['response' => 403]);
        }

        $stored = $id > 0 ? Typed::string(get_post_field('post_content', $id, 'raw')) : '';
        if (PostHelper::matchContent($stored) !== null) {
            if ($content !== $stored) {
                Log::write('WARN', 'content_refused', ['page' => $id, 'user' => get_current_user_id()]);
                if (!Refusal::sameLayout(PostHelper::matchContent($content), PostHelper::matchContent($stored))) {
                    self::explain();
                }
            }
            $data['post_content'] = wp_slash($stored);
        } elseif (PostHelper::matchContent($content) !== null) {
            Log::write('WARN', 'layout_refused', ['page' => $id, 'user' => get_current_user_id()]);
            // Stop here: storing the page without its layout would look like a successful copy.
            wp_die(esc_html(self::text(Refusal::COPY)), '', ['response' => 403, 'back_link' => true]);
        }

        return $data;
    }

    /**
     * The doors that would report a success. XML-RPC gets the refusal as its error; the classic editor saves the title and
     * the other fields, and then shows it. The block editor and the revision screen were stopped before.
     */
    private static function explain(): void
    {
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
            wp_die(esc_html(self::text(Refusal::CONTENT)), '', ['response' => 403]);
        }
        // Reading only; WordPress has checked the nonce of the form.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (($_POST['action'] ?? '') === 'editpost') {
            // Without WordPress' own "Page updated."
            add_filter('redirect_post_location', static fn(string $url): string => add_query_arg(self::NOTICE, '1', remove_query_arg('message', $url)));
        }
    }

    /** `admin_notices`, after explain(). */
    public static function notice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET[self::NOTICE]) && WordpressAudience::current()) {
            wp_admin_notice(esc_html(self::text(Refusal::CONTENT)), ['type' => 'error', 'dismissible' => true]);
        }
    }

    /**
     * `removable_query_args`: the notice goes away with the next reload.
     *
     * @param list<string> $args
     * @return list<string>
     */
    public static function noticeArgument(array $args): array
    {
        return [...$args, self::NOTICE];
    }

    /** `rest_api_init`: the block editor shows the message of a REST error, so say no before handle() keeps the content. */
    public static function restTypes(): void
    {
        foreach (get_post_types(['show_in_rest' => true]) as $type) {
            add_filter("rest_pre_insert_{$type}", self::rest(...), PHP_INT_MAX, 2);
        }
    }

    /**
     * `rest_pre_insert_<type>`.
     *
     * @param \stdClass|\WP_Error $post
     * @param \WP_REST_Request<array<string, mixed>> $request
     * @return \stdClass|\WP_Error
     */
    public static function rest($post, $request)
    {
        // Autosaves cannot handle an error here; handle() keeps the stored content for them.
        if ($post instanceof \WP_Error || !isset($post->post_content) || str_ends_with($request->get_route(), '/autosaves') || !WordpressAudience::current()) {
            return $post;
        }
        $message = self::refusal(Typed::int($post->ID ?? 0), Typed::string($post->post_content));

        return $message === null ? $post : new \WP_Error('yoolab_client_mode', $message, ['status' => 403]);
    }

    /**
     * `enqueue_block_editor_assets`: the block editor hides the reason of a refused save behind "Show details", and after a
     * restore it asks to save again. Shows the reason instead, and takes the refused content back: the editor sends it
     * along with every later save, a new title included.
     */
    public static function editorNotice(): void
    {
        if (!WordpressAudience::current()) {
            return;
        }
        wp_add_inline_script('wp-editor', <<<'JS'
            wp.apiFetch.use((options, next) => next(options).catch((error) => {
                if (error?.code === 'yoolab_client_mode') {
                    // After the editor's own notices.
                    setTimeout(() => {
                        const { dispatch, select } = wp.data;
                        const notices = dispatch('core/notices');
                        ['editor-save', 'editor-revision-restore-failed'].forEach((id) => notices.removeNotice(id));
                        notices.createErrorNotice(error.message, { id: 'yoolab-client-mode' });
                        const { content } = select('core/editor').getCurrentPost();
                        if (/<!--\s*\{/.test(content)) {
                            dispatch('core/editor').editPost({ blocks: undefined, content });
                        }
                    }, 300);
                }
                throw error;
            }));
            JS);
    }

    /** `load-revision.php`: WordPress' own revision screen reports a restore as done whatever was stored. */
    public static function restore(): void
    {
        // Reading only; WordPress checks the nonce before it restores. The number is read as WordPress reads it
        // (revision.php): absint(), of a list too. A variable, because WordPress takes it by reference.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $sent = $_REQUEST['revision'] ?? 0;
        $id = absint(is_array($sent) || is_string($sent) ? $sent : 0);
        $revision = ($_REQUEST['action'] ?? '') === 'restore' ? wp_get_post_revision($id) : null;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if (!$revision instanceof \WP_Post || !WordpressAudience::current()) {
            return;
        }
        $message = self::refusal($revision->post_parent, $revision->post_content);
        if ($message !== null) {
            wp_die(esc_html($message), '', ['response' => 403, 'back_link' => true]);
        }
    }

    /**
     * The reason to refuse this content, also written to the log, or null.
     *
     * Compares the layouts, not the whole content: editors reformat the text around the layout, and saving a new title
     * must keep working.
     */
    private static function refusal(int $id, string $content): ?string
    {
        $stored = $id > 0 ? PostHelper::matchContent(Typed::string(get_post_field('post_content', $id, 'raw'))) : null;
        $layout = PostHelper::matchContent($content);

        if (Refusal::sameLayout($layout, $stored)) {
            return null;
        }
        Log::write('WARN', $stored === null ? 'layout_refused' : 'content_refused', ['page' => $id, 'user' => get_current_user_id()]);

        return self::text($stored === null ? Refusal::COPY : Refusal::CONTENT);
    }

    private static function text(string $english): string
    {
        return (new Texts(determine_locale()))->get($english);
    }

    /**
     * YOOtheme writes the rebuilt layout on the last line and reads the first one it finds: a layout inside the text
     * above would win.
     */
    private static function onlyRebuilt(string $content): bool
    {
        $content = rtrim($content);
        $rebuilt = PostHelper::matchContent(substr($content, (int) strrpos($content, "\n")));

        return $rebuilt !== null && $rebuilt === PostHelper::matchContent($content);
    }
}
