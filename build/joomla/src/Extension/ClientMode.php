<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\ClientMode\Extension;

defined('_JEXEC') or exit;

use ClientMode\Joomla\ContentGuard;
use ClientMode\Joomla\Entry;
use ClientMode\Joomla\JoomlaAudience;
use Joomla\CMS\Event\Table\BeforeStoreEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Module\Quickicon\Administrator\Event\QuickIconsEvent;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class ClientMode extends CMSPlugin implements SubscriberInterface
{
    /** Null until the plugin's files were looked at; false = damaged, clients are locked out (services/provider.php). */
    private ?bool $ready = null;

    /**
     * @param array<string, mixed> $config
     * @param \Closure(\Throwable): void $lock
     * @param \Closure(mixed): void $guard refuses a client's change of a layout, without any class of ours
     */
    public function __construct(DispatcherInterface $dispatcher, array $config, private readonly \Closure $lock, private readonly \Closure $guard)
    {
        parent::__construct($dispatcher, $config);
    }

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
        // YOOtheme Pro is not installed: only the article guard stays on.
        if ($this->ready() && class_exists(Application::class, false)) {
            Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
        }
    }

    public function onTableBeforeStore(BeforeStoreEvent $event): void
    {
        $table = $event->getArgument('subject');
        $this->ready() ? ContentGuard::handle($table) : ($this->guard)($table);
    }

    public function onGetIcons(QuickIconsEvent $event): void
    {
        $icons = $this->ready() ? Entry::quickIcon((string) $event->getContext()) : [];
        if ($icons !== []) {
            $event->setArgument('result', [...(array) $event->getArgument('result', []), $icons]);
        }
    }

    /** At the first event, whichever it is: the command line and the scheduler store articles without onAfterInitialise. */
    private function ready(): bool
    {
        if ($this->ready !== null) {
            return $this->ready;
        }
        try {
            $file = dirname(__DIR__, 2) . '/modules/clientmode/autoload.php';
            // Requiring a missing file ends the request; no catch would see it.
            is_file($file) || throw new \RuntimeException('Missing file: autoload.php');
            require_once $file;
            $groups = array_filter((array) $this->params->get('groups', []), is_numeric(...));
            JoomlaAudience::$groups = array_values(array_filter(array_map(intval(...), $groups)));

            return $this->ready = true;
        } catch (\Throwable $e) {
            $this->ready = false;
            ($this->lock)($e);

            return false;
        }
    }
}
