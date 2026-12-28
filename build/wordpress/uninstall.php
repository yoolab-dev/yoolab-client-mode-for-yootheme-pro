<?php
// Removes the plugin's only data outside the layouts: the client capability, from users and roles. The marks inside
// the layouts are inert without the plugin and stay, so reinstalling brings the setup back.

defined('WP_UNINSTALL_PLUGIN') || exit;

$capability = 'yoolab_client_mode';
foreach (get_users(['capability' => $capability]) as $user) {
    $user->remove_cap($capability);
}
foreach (array_keys(wp_roles()->roles) as $name) {
    get_role((string) $name)?->remove_cap($capability);
}
