<?php

declare(strict_types=1);

namespace ClientMode;

/** What a client gets from one of YOOtheme's routes. Allow-list: an unknown route is refused. */
enum Access
{
    case Allow;
    /** The page save: allowed after the submitted layout was rebuilt. */
    case Save;
    /** The page list: allowed, then reduced to the pages this client may edit. */
    case Pages;
    /** The editor asks for these lists on start, and a 403 makes it say "session expired": answer an empty list. */
    case EmptyList;
    case Refuse;

    /** @param list<string> $extra more allowed routes, as "GET /path" */
    public static function forRoute(string $method, string $path, array $extra = []): self
    {
        $name = strtoupper($method) . ' /' . trim($path, '/');

        return match (true) {
            $name === 'POST /page' => self::Save,
            $name === 'GET /builder/pages' => self::Pages,
            $name === 'GET /customizer', in_array($name, $extra, true) => self::Allow,
            in_array($name, ['GET /theme/styles', 'GET /builder/library', 'GET /builder/schema'], true) => self::EmptyList,
            default => self::Refuse,
        };
    }
}
