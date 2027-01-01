<?php

// Install guard only: the plugin keeps no data of its own. The marks inside the layouts (`yoolab_client`) are inert
// without the plugin and stay, so reinstalling brings the setup back.

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(InstallerScriptInterface::class, new class () implements InstallerScriptInterface {
            public function install(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function update(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function uninstall(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                if ($type === 'uninstall') {
                    return true;
                }

                $problems = [];
                // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
                // code targets PHP 8.4 and would break every request on older PHP with a parse error.
                if (PHP_VERSION_ID < 80400) {
                    $problems[] = $this->requirement('PHP', '8.4', PHP_VERSION);
                }
                // The oldest supported branch and the current one, at the releases that fixed the critical
                // 2026 core advisories (CVE-2026-123214, CVE-2026-133347).
                $minimum = version_compare(JVERSION, '6.0', '>=') ? '6.2.2' : '5.4.12';
                if (version_compare(JVERSION, $minimum, '<')) {
                    $problems[] = $this->requirement('Joomla', $minimum, JVERSION);
                }
                if ($problems === []) {
                    return true;
                }

                $needed = isset($problems[1]) ? $this->text('AND', '%first% and %second%', ['%first%' => $problems[0], '%second%' => $problems[1]]) : $problems[0];
                Factory::getApplication()->enqueueMessage(
                    htmlspecialchars($this->text('NEEDS', 'Yoolab Client Mode for YOOtheme Pro needs %needed%. Nothing was installed.', ['%needed%' => $needed]), ENT_QUOTES, 'UTF-8'),
                    'error',
                );

                return false;
            }

            private function requirement(string $product, string $minimum, string $version): string
            {
                return $this->text('REQUIREMENT', '%product% %minimum% or newer (this site runs %version%)', ['%product%' => $product, '%minimum%' => $minimum, '%version%' => $version]);
            }

            /**
             * A message in the administrator's language. Joomla loads the package's .sys.ini files before it runs this
             * script; without them it would show the bare key, so the English text stands in.
             *
             * @param array<string, string> $values
             */
            private function text(string $key, string $english, array $values): string
            {
                $key = 'PLG_SYSTEM_CLIENTMODE_' . $key;
                $text = Text::_($key);

                return strtr($text === $key ? $english : $text, $values);
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }
        });
    }
};
