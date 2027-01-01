<?php

declare(strict_types=1);

// The packages have no third-party code, so this replaces Composer's vendor/ folder.
spl_autoload_register(static function (string $class): void {
    foreach (['ClientMode\\Wordpress\\' => 'clientmode-wordpress', 'ClientMode\\Joomla\\' => 'clientmode-joomla', 'ClientMode\\' => 'clientmode'] as $prefix => $module) {
        if (str_starts_with($class, $prefix)) {
            $file = dirname(__DIR__) . "/{$module}/src/" . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

// All of it or nothing: an update that stopped halfway leaves files out or cuts them short, and a guard that is missing
// must not be found out when a client saves. The entry files catch this and lock clients out of the builder.
(static function (): void {
    $joomla = defined('_JEXEC');
    $yootheme = class_exists(YOOtheme\Application::class, false);
    $classes = [
        'ClientMode\\' => ['Access', 'Audience', 'Content', 'EditorData', 'ElementType', 'Guard', 'LayoutGuard', 'LayoutMerger', 'Link', 'Listener\\EditorAssets',
            'Listener\\ElementTypes', 'Log', 'Markup', 'PageRequest', 'Refusal', 'StructureChanged', 'Svg', 'Texts', 'ThemeVersion', 'Translations', 'Typed', 'Value', 'ValueRefused'],
        ...($joomla
            ? ['ClientMode\\Joomla\\' => ['Articles', 'ContentGuard', 'Db', 'EditorSession', 'Entry', 'JoomlaAudience', 'PreviewGuard', 'RouteGuard', 'Sanitizer',
                ...($yootheme ? ['ClientSession'] : [])]] // extends a class of YOOtheme
            : ['ClientMode\\Wordpress\\' => ['ContentGuard', 'EditorSession', 'Entry', 'PreviewGuard', 'RouteGuard', 'Sanitizer', 'UploadGuard', 'UserField', 'WordpressAudience']]),
    ];
    foreach ($classes as $namespace => $names) {
        foreach ($names as $name) {
            class_exists($namespace . $name) || interface_exists($namespace . $name) || throw new RuntimeException("Missing file: {$name}.php");
        }
    }
    foreach (['clientmode', $joomla ? 'clientmode-joomla' : 'clientmode-wordpress'] as $module) {
        $file = dirname(__DIR__) . "/{$module}/bootstrap.php";
        // Requiring a missing file ends the request; no catch would see it.
        is_file($file) && is_array(require $file) || throw new RuntimeException("Missing file: {$module}/bootstrap.php");
    }
})();
