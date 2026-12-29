<?php

declare(strict_types=1);

namespace ClientMode;

/** Values with a fixed form. YOOtheme prints them into attributes and options as they are, so anything else is refused (''). */
final class Value
{
    private const string YOUTUBE = '~^https?://(?:(?:www\.|m\.)?youtube(?:-nocookie)?\.com/(?:(?:embed|shorts|v)/|watch\?(?:[\w-]+=[\w.%-]*&)*v=)|youtu\.be/)[\w-]{11}(?:[?&#][\w.%=&-]*)?$~iD';

    private const string VIMEO = '~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?\d+(?:[/?#][\w.%=&/-]*)?$~iD';

    private const string DATE = '~^\d{4}-\d\d-\d\d(?:T\d\d:\d\d(?::\d\d(?:\.\d{1,6})?)?(?:Z|[+-]\d\d:?\d\d)?)?$~D';

    private const string LOCATION = '~^-?\d{1,3}(?:\.\d{1,20})?, ?-?\d{1,3}(?:\.\d{1,20})?$~D';

    /** The two video services YOOtheme embeds. */
    public static function embed(string $value): string
    {
        $value = trim($value);

        return preg_match(self::YOUTUBE, $value) === 1 || preg_match(self::VIMEO, $value) === 1 ? $value : '';
    }

    /** As the browser's date field gives it to YOOtheme: 2027-01-31T10:00:00.000Z. */
    public static function date(string $value): string
    {
        return preg_match(self::DATE, trim($value)) === 1 ? trim($value) : '';
    }

    /** Latitude and longitude: YOOtheme's map field looks an address up by itself. */
    public static function location(string $value): string
    {
        return preg_match(self::LOCATION, trim($value)) === 1 ? trim($value) : '';
    }
}
