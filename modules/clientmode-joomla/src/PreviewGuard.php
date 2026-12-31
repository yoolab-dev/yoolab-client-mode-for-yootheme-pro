<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Typed;
use ClientMode\Guard;
use ClientMode\LayoutGuard;
use ClientMode\LayoutMerger;
use Joomla\Application\SessionAwareWebApplicationInterface;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Event\Content\ContentPrepareEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use YOOtheme\Builder;
use YOOtheme\Builder\Joomla\ArticleHelper;
use YOOtheme\Config;
use YOOtheme\Theme\Joomla\CustomizerSession;

use function YOOtheme\app;

/** The live preview renders whatever the browser sends: a client's preview shows the rebuilt page and nothing else. */
final class PreviewGuard
{
    /**
     * `theme.init`, before YOOtheme's LoadCustomizerSession applies what the browser sent: keep the page only. The
     * front-end session may still hold settings of an agency user in the same browser, so it is replaced too.
     */
    public static function dropSettings(): void
    {
        $app = Factory::getApplication();
        if (!$app->isClient('site')) {
            return;
        }
        try {
            self::keepClientPage();
        } catch (\Throwable $e) {
            // Runs for every visitor, so the page must appear. Nobody knows whose preview this is: it shows what is stored.
            Guard::log('preview session', $e);
            $app->getInput()->post->set('customizer', '');
            if ($app instanceof SessionAwareWebApplicationInterface) {
                $app->getSession()->set('yootheme_session', null);
            }
        }
    }

    /** The session of a web request, which the front end always is. The interface the plugin is given declares none. */
    private static function remember(CMSApplicationInterface $app, mixed $session): void
    {
        $app instanceof SessionAwareWebApplicationInterface || throw new \UnexpectedValueException('Joomla has no session');
        $app->getSession()->set('yootheme_session', $session);
    }

    private static function keepClientPage(): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();
        $session = app(CustomizerSession::class);
        $userId = $session->verify($input->post->get('customizer_session') ?? '')
            ?? $session->verify($input->cookie->get('yootheme_session') ?? '');
        $user = $userId === null ? null : JoomlaAudience::user($userId);
        if (!JoomlaAudience::is($user)) {
            return;
        }
        JoomlaAudience::$previewer = $user;

        // Always replaced, also when it cannot be read here: YOOtheme could still read it.
        $data = json_decode((string) base64_decode((string) $input->post->getBase64('customizer', '')), true);
        $page = is_array($data) && is_array($data['page'] ?? null) ? ['page' => $data['page']] : [];
        $keep = ['config' => [], 'admin' => true, 'user_id' => $userId];
        $input->post->set('customizer', base64_encode((string) json_encode($keep + $page)));
        self::remember($app, $keep);
    }

    /** `theme.init`, after LoadCustomizerSession: whatever it read, no template or module reaches a client's preview. */
    public static function keepPage(): void
    {
        $config = app(Config::class);
        $sent = JoomlaAudience::$previewer === null ? null : $config->get('req.customizer');
        if (is_array($sent)) {
            $config->set('req.customizer', array_intersect_key($sent, ['page' => 1, 'admin' => 1, 'user_id' => 1]));
        }
    }

    /**
     * `onContentPrepare`, before YOOtheme renders the previewed article.
     *
     * @param ContentPrepareEvent $event
     */
    public static function rebuild($event): void
    {
        // Runs for every visitor too. A fault below stops a client's preview only: rather no page than an unchecked one.
        if (JoomlaAudience::$previewer !== null) {
            self::rebuildFor(JoomlaAudience::$previewer, $event);
        }
    }

    /** @param ContentPrepareEvent $event */
    private static function rebuildFor(User $client, $event): void
    {
        $config = app(Config::class);
        $page = $config->get('req.customizer.page');
        if (!$page) {
            return;
        }
        $config->del('req.customizer.page');

        // getItem() declares "object": the article is read value by value.
        $article = $event->getContext() === 'com_content.article' && ArticleHelper::isArticleView() ? Typed::map($event->getItem()) : [];
        $id = Typed::int($article['id'] ?? 0);
        if ($article === [] || !is_array($page) || empty($page['content'])
            || !JoomlaAudience::mayEdit($client, $id, Typed::int($article['created_by'] ?? 0))) {
            return;
        }
        $layout = LayoutGuard::rebuild(
            app(Builder::class),
            ArticleHelper::matchContent(Typed::string($article['fulltext'] ?? '')),
            // Objects again: the merger tells {} from [].
            json_decode((string) json_encode($page['content'])),
            Sanitizer::sanitize(...),
            'preview',
            $id,
            (int) $client->id,
        );
        if ($layout !== null) {
            $config->set('req.customizer.page', ['id' => $id, 'content' => $layout]);
        }
    }

    /** `onContentPrepare` after YOOtheme: tell the editor what is released. */
    public static function annotate(): void
    {
        $config = app(Config::class);
        $content = JoomlaAudience::$previewer === null ? null : $config->get('customizer.page.content');
        if ($content instanceof \stdClass && !isset(Typed::map($content->props ?? null)[LayoutMerger::OPEN])) {
            $config->set('customizer.page.content', LayoutMerger::annotate($content));
        }
    }
}
