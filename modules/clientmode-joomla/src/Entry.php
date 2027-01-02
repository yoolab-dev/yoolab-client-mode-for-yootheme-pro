<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Typed;
use ClientMode\Guard;
use ClientMode\Texts;
use Joomla\CMS\Event\Model\PrepareDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use YOOtheme\Metadata;
use YOOtheme\Theme\Joomla\Listener\LoadArticleForm;
use YOOtheme\Url;

use function YOOtheme\app;

/** The client's ways into the builder. */
final class Entry
{
    /**
     * `onGetIcons` on the dashboard: the list of articles this client can edit.
     *
     * @return list<array<string, string>>
     */
    public static function quickIcon(string $context): array
    {
        return Guard::run('quick icon', static fn(): array => self::icons($context), []);
    }

    /** @return list<array<string, string>> */
    private static function icons(string $context): array
    {
        $style = $context === 'mod_quickicon' && JoomlaAudience::current() ? self::templateStyle() : null;

        return $style === null ? [] : [[
            'link' => "index.php?option=com_ajax&p=customizer&templateStyle={$style}&format=html&section=builder-pages",
            'image' => 'icon-pencil-alt',
            'text' => (new Texts(Factory::getApplication()->getLanguage()->getTag()))->get('Edit content'),
            'id' => 'plg_quickicon_clientmode',
        ]];
    }

    /**
     * `onContentPrepareData`, after YOOtheme filled the button of the article form: a client gets it only where it leads
     * somewhere, and also without rights on the templates.
     *
     * @param PrepareDataEvent $event
     */
    public static function articleForm($event): void
    {
        Guard::run('article form', static fn() => self::button($event));
    }

    /** @param PrepareDataEvent $event */
    private static function button($event): void
    {
        if ($event->getContext() !== 'com_content.article' || !JoomlaAudience::current()) {
            return;
        }
        $data = (object) $event->getData();
        $article = Articles::stored(Typed::int($data->id ?? 0));
        $user = Factory::getApplication()->getIdentity();
        $style = self::templateStyle();
        $values = [];
        if ($article !== null && $user !== null && $style !== null && Articles::hasLayout($article->fulltext)
            && JoomlaAudience::mayEdit($user, (int) $article->id, (int) $article->created_by)) {
            $values['url'] = Url::route('customizer', [
                'templateStyle' => $style,
                'format' => 'html',
                'site' => app(LoadArticleForm::class)->getRoute($data),
                'return' => Uri::getInstance()->toString(['path', 'query']),
                'section' => 'builder',
            ]);
        }
        app(Metadata::class)->set(
            'script:articles-data',
            sprintf('window.yootheme ||= {}; yootheme.articles = %s;', json_encode($values, JSON_HEX_TAG)),
        );
    }

    /** The YOOtheme style, the site's default one first. */
    private static function templateStyle(): ?int
    {
        $db = Db::get();
        $query = Db::query($db)
            ->select($db->quoteName(['id', 'params']))
            ->from(Db::name($db, '#__template_styles'))
            ->where(Db::name($db, 'client_id') . ' = 0')
            ->order(Db::name($db, 'home') . ' DESC');
        // loadObjectList() declares "mixed": a result that is no list gives no style.
        $styles = $db->setQuery($query)->loadObjectList();
        foreach (is_array($styles) ? $styles : [] as $style) {
            $style = Typed::map($style);
            if ((new Registry($style['params'] ?? ''))->get('yootheme')) {
                return Typed::int($style['id'] ?? 0);
            }
        }

        return null;
    }
}
