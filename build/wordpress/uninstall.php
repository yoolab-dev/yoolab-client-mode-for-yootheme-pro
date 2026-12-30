<?php
// Removes the plugin's only data outside the layouts: the client capability, from users and roles, on every site of a
// network. The marks inside the layouts are inert without the plugin and stay, so reinstalling brings the setup back.

defined('WP_UNINSTALL_PLUGIN') || exit;

$clean = static function (): void {
    $capability = 'yoolab_client_mode';
    foreach (get_users(['capability' => $capability]) as $user) {
        $user->remove_cap($capability);
    }
    foreach (array_keys(wp_roles()->roles) as $name) {
        get_role((string) $name)?->remove_cap($capability);
    }
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
        switch_to_blog($site);
        $clean();
        restore_current_blog();
    }
} else {
    $clean();
}
