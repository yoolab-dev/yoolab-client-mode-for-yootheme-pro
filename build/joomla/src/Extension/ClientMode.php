<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\ClientMode\Extension;

defined('_JEXEC') or exit;

use ClientMode\Joomla\ContentGuard;
use ClientMode\Joomla\Entry;
use ClientMode\Joomla\JoomlaAudience;
use Joomla\CMS\Event\Table\BeforeStoreEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Module\Quickicon\Administrator\Event\QuickIconsEvent;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class ClientMode extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots on this event at Priority::HIGH.
            'onAfterInitialise' => ['onAfterInitialise', Priority::LOW],
            // Here and not in the module: it must hold in the Web Services API too, and without YOOtheme. Last, so no
            // other listener changes the article after it.
            'onTableBeforeStore' => ['onTableBeforeStore', Priority::MIN],
            'onGetIcons' => 'onGetIcons',
        ];
    }

    public function onAfterInitialise(): void
    {
        JoomlaAudience::$groups = array_values(array_filter(array_map(intval(...), (array) $this->params->get('groups', []))));

        // YOOtheme Pro is not installed: only the article guard stays on.
        if (class_exists(Application::class, false)) {
            Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
        }
    }

    public function onTableBeforeStore(BeforeStoreEvent $event): void
    {
        ContentGuard::handle($event->getArgument('subject'));
    }

    public function onGetIcons(QuickIconsEvent $event): void
    {
        $icons = Entry::quickIcon((string) $event->getContext());
        if ($icons !== []) {
            $event->setArgument('result', [...$event->getArgument('result', []), $icons]);
        }
    }
}
