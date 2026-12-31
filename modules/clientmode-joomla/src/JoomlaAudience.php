<?php

declare(strict_types=1);

namespace ClientMode\Joomla;

defined('_JEXEC') or exit;

use ClientMode\Audience;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;

/**
 * A client belongs to a group chosen in the plugin options and may not administer the templates.
 *
 * The group wins over `core.edit` on com_templates on purpose: Joomla's default Manager group inherits that right, which
 * opens YOOtheme's whole customizer, and a client group normally sits below Manager.
 */
final class JoomlaAudience implements Audience
{
    /** @var list<int> set by the plugin from its options */
    public static array $groups = [];

    /** The client behind a front-end preview, where Joomla's own user is still a guest. */
    public static ?User $previewer = null;

    public function isClient(): bool
    {
        return self::$previewer !== null || self::current();
    }

    public static function current(): bool
    {
        return self::is(Factory::getApplication()->getIdentity());
    }

    public static function is(?User $user): bool
    {
        return self::$groups !== []
            && $user !== null
            && $user->id > 0
            && !$user->block
            && array_intersect(self::$groups, self::groupsOf($user)) !== []
            && !$user->authorise('core.admin', 'com_templates');
    }

    /**
     * Joomla declares a plain "array": each group is read as PHP's (int) reads it.
     *
     * @return list<int>
     */
    private static function groupsOf(User $user): array
    {
        return array_values(array_map(static fn(mixed $group): int => is_scalar($group) ? (int) $group : 0, $user->getAuthorisedGroups()));
    }

    /** The user with that id. Joomla's container promises nothing about what it returns: checked here. */
    public static function user(int $id): User
    {
        $users = Factory::getContainer()->get(UserFactoryInterface::class);

        return $users instanceof UserFactoryInterface ? $users->loadUserById($id) : throw new \UnexpectedValueException('Joomla has no user factory');
    }

    public static function mayEdit(User $user, int $articleId, int $author): bool
    {
        $asset = "com_content.article.{$articleId}";

        return $user->authorise('core.edit', $asset)
            || ($user->authorise('core.edit.own', $asset) && $author === (int) $user->id);
    }
}
