<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Typed;
use ClientMode\Access;
use ClientMode\LayoutGuard;
use ClientMode\PageRequest;
use ClientMode\ThemeVersion;
use ClientMode\ValueRefused;
use Joomla\CMS\User\User;
use YOOtheme\Builder;
use YOOtheme\Builder\Joomla\ArticleHelper;
use YOOtheme\Config;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * `app.request`, before YOOtheme's permission check: the few routes a client reaches. The rest is refused here and not
 * left to YOOtheme, whose check a client below Manager passes.
 */
final class RouteGuard
{
    public function __construct(
        private readonly Builder $builder,
        private readonly Config $config,
        private readonly Response $response,
        private readonly User $user,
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
        if ($route === null || $request->getAttribute('allowed') || !JoomlaAudience::is($this->user)) {
            return $next($request);
        }

        // The image picker is for the people who see the same files in Joomla's media manager.
        $extra = ['GET /theme/editor', ...($this->user->authorise('core.manage', 'com_media') ? ['GET /finder'] : [])];
        $access = Access::forRoute($request->getMethod(), $route->getPath(), $extra);
        $request->abortIf($access === Access::Refuse, 403, 'Insufficient User Rights.');
        $request->abortIf(
            !ThemeVersion::supported($this->config->get('theme.version')),
            403,
            'Client Mode needs YOOtheme Pro ' . ThemeVersion::MINIMUM . ' or newer.',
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

    private function editablePages(Response $response): Response
    {
        $pages = json_decode((string) $response->getBody(), true);
        $pages = array_filter(is_array($pages) ? $pages : [], function (mixed $page): bool {
            $article = is_array($page) ? Articles::stored(Typed::int($page['id'] ?? 0)) : null;

            return $article !== null
                && JoomlaAudience::mayEdit($this->user, (int) $article->id, (int) $article->created_by)
                && ArticleHelper::matchContent($article->fulltext) !== null;
        });

        return $this->response->withJson(array_values($pages));
    }

    private function guardSave(Request $request): Request
    {
        $page = PageRequest::decode($request->getParam('page'), $request->getParam('overwrite'));
        $article = $page === null ? null : Articles::stored($page->id);
        if ($page === null || $article === null) {
            $request->abort(400, 'Invalid page.');
        }
        $request->abortIf(!JoomlaAudience::mayEdit($this->user, $page->id, (int) $article->created_by), 403, 'Insufficient User Rights.');

        try {
            $layout = LayoutGuard::rebuild(
                $this->builder,
                ArticleHelper::matchContent($article->fulltext),
                $page->content,
                Sanitizer::sanitize(...),
                'save',
                $page->id,
                (int) $this->user->id,
            );
        } catch (ValueRefused $e) {
            $request->abort(422, $e->getMessage());
        }
        if ($layout === null) {
            $request->abort(422, 'Not saved. This page was changed while you had it open. Copy your new texts, reload the page and enter them again.');
        }

        // YOOtheme's SaveBuilderData takes a layout from the article form's field on every article save, this one
        // included: it would replace the rebuilt layout after this check.
        $this->config->del('req.body.jform');
        ContentGuard::$saving = $page->id;

        return $request->withParsedBody($page->body($layout));
    }
}
