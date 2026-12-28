<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;
use YOOtheme\Theme\Joomla\CustomizerSession;

/** YOOtheme's signed preview token, which a client may hold too. What it opens is PreviewGuard's job. */
final class ClientSession extends CustomizerSession
{
    protected function isAuthorized(int $userId): bool
    {
        return parent::isAuthorized($userId)
            || JoomlaAudience::is(Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId));
    }
}
