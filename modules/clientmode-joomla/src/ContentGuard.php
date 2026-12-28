<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Log;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;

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

        $fields = ['page' => $id, 'user' => (int) Factory::getApplication()->getIdentity()?->id];
        $stored = Articles::stored($id);
        if ($stored !== null && Articles::hasLayout($stored->fulltext)) {
            if ($table->introtext !== $stored->introtext || $table->fulltext !== $stored->fulltext) {
                Log::write('WARN', 'content_refused', $fields);
            }
            $table->introtext = $stored->introtext;
            $table->fulltext = $stored->fulltext;
        } elseif (Articles::hasLayout((string) $table->fulltext)) {
            Log::write('WARN', 'layout_refused', $fields);
            $table->fulltext = '';
        }
    }
}
