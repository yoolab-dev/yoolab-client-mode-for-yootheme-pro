<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class Articles
{
    /** @return (object{id: int|string, created_by: int|string, introtext: string, fulltext: string}&\stdClass)|null */
    public static function stored(int $id): ?object
    {
        if ($id < 1) {
            return null;
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'created_by', 'introtext', 'fulltext']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObject();
    }

    /** From the opening of the layout comment to its end. */
    public static function layout(string $fulltext): ?string
    {
        return preg_match('/<!--\s*(\{.*\})\s*-->/s', $fulltext, $match) === 1 ? $match[1] : null;
    }

    /** Looser than YOOtheme's own pattern on purpose: anything it might read as a layout counts. */
    public static function hasLayout(string $fulltext): bool
    {
        return preg_match('/<!--\s*\{/', $fulltext) === 1;
    }
}
