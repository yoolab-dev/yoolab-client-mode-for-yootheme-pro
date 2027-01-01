<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Typed;
use Joomla\Database\ParameterType;

final class Articles
{
    /** @return (object{id: int, created_by: int, introtext: string, fulltext: string}&\stdClass)|null */
    public static function stored(int $id): ?object
    {
        if ($id < 1) {
            return null;
        }
        $db = Db::get();
        $query = Db::query($db)
            ->select($db->quoteName(['id', 'created_by', 'introtext', 'fulltext']))
            ->from(Db::name($db, '#__content'))
            ->where(Db::name($db, 'id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        // loadObject() declares "mixed": the row is read value by value.
        $row = Typed::map($db->setQuery($query)->loadObject());

        return !isset($row['id']) ? null : (object) [
            'id' => Typed::int($row['id']),
            'created_by' => Typed::int($row['created_by'] ?? 0),
            'introtext' => Typed::string($row['introtext'] ?? ''),
            'fulltext' => Typed::string($row['fulltext'] ?? ''),
        ];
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
