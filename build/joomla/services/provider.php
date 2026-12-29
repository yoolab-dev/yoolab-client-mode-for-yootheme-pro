<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

use Joomla\CMS\Event\Table\BeforeStoreEvent;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Content;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\ClientMode\Extension\ClientMode;
use Joomla\Registry\Registry;
use YOOtheme\Application;
use YOOtheme\Event;

return new class () implements ServiceProviderInterface {
    private const string MESSAGE = 'Editing is not possible at the moment. Please tell your agency.';

    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container): PluginInterface {
            $dispatcher = $container->get(DispatcherInterface::class);
            $config = [];
            foreach ((array) PluginHelper::getPlugin('system', 'clientmode') as $name => $value) {
                $config[(string) $name] = $value;
            }
            // Only read after a fault, so not worth a class of their own.
            $lock = static fn(\Throwable $e) => self::lock($e, $config);
            $guard = static fn(mixed $table) => self::guard($table, $config);
            try {
                $plugin = new ClientMode($dispatcher, $config, $lock, $guard);
            } catch (\Throwable $e) { // its file is missing or cut short
                $plugin = self::locked($dispatcher, $config, $lock, $guard, $e);
            }
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }

    /**
     * A damaged installation, an interrupted update for example: the site and the agency go on without the plugin. Nobody
     * can check what a client sends then, so clients get no builder: a client below Manager would pass YOOtheme's own
     * check and get all of it. No other file of ours can be relied on here.
     *
     * @param array<string, mixed> $config
     */
    private static function lock(\Throwable $e, array $config): void
    {
        error_log('clientmode ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

        if (class_exists(Application::class, false)) {
            // No class-typed parameter: YOOtheme would resolve it from its container instead of passing the request.
            $refuse = static function ($request, callable $next) use ($config) {
                /** @var \YOOtheme\Http\Request $request */
                $request->abortIf($request->getAttribute('route') !== null && !$request->getAttribute('allowed') && self::client($config), 403, self::MESSAGE);

                return $next($request);
            };
            Event::on('app.request', $refuse, 10);
        }
    }

    /**
     * A client stores no article that has, or had, a layout.
     *
     * @param array<string, mixed> $config
     */
    private static function guard(mixed $table, array $config): void
    {
        if (!$table instanceof Content || !self::client($config)) {
            return;
        }
        $id = (int) $table->id;
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('fulltext'))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $stored = $db->setQuery($query)->loadResult();
        if (preg_match('/<!--\s*\{/', $table->introtext . $table->fulltext . (is_string($stored) ? $stored : '')) === 1) {
            throw new \RuntimeException(self::MESSAGE, 403);
        }
    }

    /**
     * As in JoomlaAudience.
     *
     * @param array<string, mixed> $config
     */
    private static function client(array $config): bool
    {
        $params = $config['params'] ?? null;
        $groups = array_filter((array) (new Registry(is_string($params) ? $params : ''))->get('groups', []), is_numeric(...));
        $user = Factory::getApplication()->getIdentity();

        return $user !== null
            && $user->id > 0
            && array_intersect(array_map(intval(...), $groups), array_map(intval(...), $user->getAuthorisedGroups())) !== []
            && !$user->authorise('core.admin', 'com_templates');
    }

    /**
     * Stands in for the plugin when its class cannot be loaded.
     *
     * @param array<string, mixed> $config
     * @param \Closure(\Throwable): void $lock
     * @param \Closure(mixed): void $guard
     */
    private static function locked(DispatcherInterface $dispatcher, array $config, \Closure $lock, \Closure $guard, \Throwable $e): CMSPlugin
    {
        $plugin = new class ($dispatcher, $config) extends CMSPlugin implements SubscriberInterface {
            public ?\Closure $lock = null;
            public ?\Closure $guard = null;

            public static function getSubscribedEvents(): array
            {
                return [
                    'onAfterInitialise' => ['onAfterInitialise', Priority::LOW],
                    'onTableBeforeStore' => ['onTableBeforeStore', Priority::MIN],
                ];
            }

            public function onAfterInitialise(): void
            {
                $this->lock === null || ($this->lock)();
            }

            public function onTableBeforeStore(BeforeStoreEvent $event): void
            {
                $this->guard === null || ($this->guard)($event->getArgument('subject'));
            }
        };
        $plugin->lock = static fn() => $lock($e);
        $plugin->guard = $guard;

        return $plugin;
    }
};
