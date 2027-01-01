<?php

declare(strict_types=1);

namespace ClientMode\Wordpress;

defined('ABSPATH') || exit;

use ClientMode\Typed;
use ClientMode\Access;
use ClientMode\LayoutGuard;
use ClientMode\PageRequest;
use ClientMode\Texts;
use ClientMode\ThemeVersion;
use ClientMode\ValueRefused;
use YOOtheme\Builder;
use YOOtheme\Builder\Wordpress\PostHelper;
use YOOtheme\Config;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/** `app.request`, before YOOtheme's capability check: the few routes a client reaches. */
final class RouteGuard
{
    public function __construct(
        private readonly Builder $builder,
        private readonly Config $config,
        private readonly Response $response,
    ) {}

    /**
     * No class-typed parameter: YOOtheme would resolve it from its container instead of passing the request.
     *
     * @param Request $request
     * @param callable(Request): Response $next
     */
    public function handle($request, callable $next): Response
    {
        $route = $request->getAttribute('route');
        // Already allowed: YOOtheme's public routes, such as signed image URLs.
        if ($route === null || $request->getAttribute('allowed') || !WordpressAudience::current()) {
            return $next($request);
        }

        $access = Access::forRoute($request->getMethod(), $route->getPath());
        $request->abortIf($access === Access::Refuse, 403, self::text('Insufficient User Rights.'));
        $request->abortIf(
            !ThemeVersion::supported($this->config->get('theme.version')),
            403,
            self::text('Client Mode needs YOOtheme Pro %s or newer.', ThemeVersion::MINIMUM),
        );
        if ($access === Access::EmptyList) {
            return $this->response->withJson([]);
        }
        if ($access === Access::Save) {
            $request = $this->guardSave($request);
        }
        $response = $next($request->withAttribute('allowed', true));
        if ($access === Access::Save) {
            LayoutGuard::logSave((string) $response->getBody());
        }

        return $access === Access::Pages ? $this->editablePages($response) : $response;
    }

    /** YOOtheme lists every page of the site, drafts included: keep the builder pages this client may edit. */
    private function editablePages(Response $response): Response
    {
        $pages = json_decode((string) $response->getBody(), true);
        $pages = array_filter(
            is_array($pages) ? $pages : [],
            static fn(mixed $page): bool => is_array($page) && Entry::editable(Typed::int($page['id'] ?? 0)),
        );

        return $this->response->withJson(array_values($pages));
    }

    /** In the client's language. Only what is refused already is put into words: nothing is decided by a translation. */
    private static function text(string $english, string ...$values): string
    {
        return (new Texts(determine_locale()))->get($english, ...$values);
    }

    private function guardSave(Request $request): Request
    {
        $page = PageRequest::decode($request->getParam('page'), $request->getParam('overwrite'));
        $post = $page === null ? null : get_post($page->id);
        if ($page === null || !$post instanceof \WP_Post) {
            $request->abort(400, self::text('Invalid page.'));
        }
        $request->abortIf(!current_user_can('edit_post', $page->id), 403, self::text('Insufficient User Rights.'));
        // YOOtheme publishes whatever it saves; a client without publishing rights must not get around that.
        $request->abortIf(
            $post->post_status === 'publish' && !current_user_can(Typed::string(get_post_type_object($post->post_type)->cap->publish_posts ?? '') ?: 'do_not_allow'),
            403,
            self::text('Insufficient User Rights.'),
        );

        try {
            $layout = LayoutGuard::rebuild(
                $this->builder,
                PostHelper::matchContent($post->post_content),
                $page->content,
                Sanitizer::sanitize(...),
                'save',
                $page->id,
                get_current_user_id(),
            );
        } catch (ValueRefused $e) {
            $request->abort(422, self::text($e->text, $e->value));
        }
        if ($layout === null) {
            $request->abort(422, self::text('Not saved. This page was changed while you had it open. Copy your new texts, reload the page and enter them again.'));
        }

        ContentGuard::$saving = $page->id;

        return $request->withParsedBody($page->body($layout));
    }
}
