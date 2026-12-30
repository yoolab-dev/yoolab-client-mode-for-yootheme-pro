<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Typed;
use ClientMode\Log;
use ClientMode\Refusal;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;
use Joomla\CMS\Uri\Uri;

/**
 * `onTableBeforeStore`, the last door before the database: article form, front-end form, Web Services API and version
 * restore all store the content table. YOOtheme lets a layout skip Joomla's text filters (SaveBuilderData), so a client
 * changes layouts through YOOtheme's page route only, where RouteGuard has rebuilt them.
 */
final class ContentGuard
{
    /** The article whose rebuilt layout is being saved in this request. */
    public static int $saving = 0;

    public static function handle(mixed $table): void
    {
        if (!$table instanceof Content || !JoomlaAudience::current()) {
            return;
        }
        $id = (int) $table->id;
        if ($id > 0 && $id === self::$saving) {
            return;
        }

        $stored = Articles::stored($id);
        if ($stored !== null && Articles::hasLayout($stored->fulltext)) {
            // The layouts, not the whole text: the form reformats what is around them, and a new title must still save.
            if (self::sendsText() && !Refusal::sameLayout(Articles::layout((string) $table->fulltext), Articles::layout($stored->fulltext))) {
                self::refuse('content_refused', $id, Refusal::CONTENT);
            }
            $table->introtext = $stored->introtext;
            $table->fulltext = $stored->fulltext;
        } elseif (Articles::hasLayout((string) $table->introtext . $table->fulltext)) {
            self::refuse('layout_refused', $id, Refusal::COPY);
        }
    }

    /** The Web Services API fills in what the request left out, after Joomla's text filter has removed the layout. */
    private static function sendsText(): bool
    {
        $app = Factory::getApplication();

        return !$app->isClient('api')
            || array_intersect(['articletext', 'introtext', 'fulltext'], array_keys($app->getInput()->json->getArray())) !== [];
    }

    /** Stops the save, and says so: storing the article without its layout would look like a success. */
    private static function refuse(string $event, int $id, string $message): never
    {
        $app = Factory::getApplication();
        Log::write('WARN', $event, ['page' => $id, 'user' => (int) $app->getIdentity()?->id]);

        // Joomla's form and API turn an exception into their own error message; these two tasks do not catch it.
        if (preg_match('/(^|\.)(loadhistory|batch)$/', Typed::string($app->getInput()->get('task'))) === 1) {
            $app->enqueueMessage($message, 'error');
            $referer = Typed::string($app->getInput()->server->get('HTTP_REFERER', '', 'string'));
            $app->redirect($referer !== '' && Uri::isInternal($referer) ? $referer : 'index.php');
        }

        throw new \RuntimeException($message, 403);
    }
}
