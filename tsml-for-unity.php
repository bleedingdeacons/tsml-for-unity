<?php

/**
 * Plugin Name: TSML for Unity
 * Plugin URI: https://github.com/bleedingdeacons/tsml-for-unity
 * Description: Integrates 12 Step Meeting List (TSML) with the Unity plugin, providing meeting, group & location support.
 * Version: 2.507.0
 * Requires at least: 6.0
 * Requires PHP: 8.5
 * Requires Plugins: unity
 * GitHub Plugin URI: https://github.com/bleedingdeacons/tsml-for-unity
 * Author: The Bleeding Deacons
 * Author URI: https://github.com/bleedingdeacons/tsml-for-unity
 * Contact: thebleedingdeacons@gmail.com
 * License: MIT (Modified)
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
if (!function_exists('get_plugin_data')) {
    require_once(ABSPATH . 'wp-admin/includes/plugin.php');
}
$tsml_for_unity_plugin_data = get_plugin_data(__FILE__, false, false);
define('TSML_FOR_UNITY_VERSION', $tsml_for_unity_plugin_data['Version']);
define('TSML_FOR_UNITY_PATH', plugin_dir_path(__FILE__));
define('TSML_FOR_UNITY_URL', plugin_dir_url(__FILE__));

// Composer's autoloader, which the production build ships in vendor/. It
// supplies Scribe, the library TSML for Unity logs through.
$tsml_for_unity_autoloader = TSML_FOR_UNITY_PATH . 'vendor/autoload.php';
if (file_exists($tsml_for_unity_autoloader)) {
    require_once $tsml_for_unity_autoloader;
}

// Autoloader for TsmlForUnity namespace
spl_autoload_register(function ($class) {
    try {
        $prefix = 'TsmlForUnity\\';
        $base_dir = TSML_FOR_UNITY_PATH . 'src/';

        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }

        $relative_class = substr($class, $len);
        $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

        if (file_exists($file)) {
            require $file;
        }
    } catch (\Exception $e) {
        class_exists(\Scribe\LoggerRegistry::class)
            ? \Scribe\LoggerRegistry::channel('tsml-for-unity')->error('TSML for Unity Autoloader Error: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()])
            : error_log('TSML for Unity Autoloader Error: ' . $e->getMessage());
    } catch (\Throwable $e) {
        class_exists(\Scribe\LoggerRegistry::class)
            ? \Scribe\LoggerRegistry::channel('tsml-for-unity')->critical('TSML for Unity Autoloader Fatal Error: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()])
            : error_log('TSML for Unity Autoloader Fatal Error: ' . $e->getMessage());
    }
});

// Initialize the plugin after Unity is fully loaded
add_action('unity/loaded', function ($container) {
    try {
        if (!\TsmlForUnity\Plugin::unityIsAvailable()) {
            return;
        }

        // Clear the member and meeting caches whenever one of those posts
        // changes, however it changed. A no-op for either unless the
        // container handed back Unity's caching repository, which it only
        // does when an object cache is present.
        \TsmlForUnity\Plugin::registerCacheInvalidators($container);

        /**
         * Fires after TSML for Unity is fully loaded.
         */
        do_action('tsml_for_unity/loaded');
    } catch (\Exception $e) {
        class_exists(\Scribe\LoggerRegistry::class)
            ? \Scribe\LoggerRegistry::channel('tsml-for-unity')->error('TSML for Unity Plugin Initialization Error: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()])
            : error_log('TSML for Unity Plugin Initialization Error: ' . $e->getMessage());

        if (is_admin()) {
            add_action('admin_notices', function () use ($e) {
                $message = sprintf(
                    '<strong>TSML for Unity Plugin Error:</strong> %s',
                    esc_html($e->getMessage())
                );
                echo '<div class="notice notice-error is-dismissible"><p>' . $message . '</p></div>';
            });
        }

        return;
    } catch (\Throwable $e) {
        class_exists(\Scribe\LoggerRegistry::class)
            ? \Scribe\LoggerRegistry::channel('tsml-for-unity')->critical('TSML for Unity Plugin Fatal Error: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()])
            : error_log('TSML for Unity Plugin Fatal Error: ' . $e->getMessage());

        if (is_admin()) {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible"><p><strong>TSML for Unity Plugin Fatal Error:</strong> Plugin failed to load. Check error logs.</p></div>';
            });
        }

        return;
    }
});

// Check for database table upgrades on every load
add_action('plugins_loaded', function () {
    if (class_exists('TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceTable')) {
        \TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceTable::maybeUpgrade();
    }
    if (class_exists('TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceTable')) {
        \TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceTable::maybeUpgrade();
    }
    // The member password store. Checked here rather than only on
    // activation because this plugin is already active everywhere it
    // matters, and WordPress does not re-run activation hooks on an
    // update -- so activation alone would never reach an existing site.
    if (class_exists('TsmlForUnity\Auth\TsmlPasswordCredentialTable')) {
        \TsmlForUnity\Auth\TsmlPasswordCredentialTable::maybeUpgrade();
    }
}, 10);

// Show admin notice if Unity is not available, or too old
add_action('plugins_loaded', function () {
    if (!\TsmlForUnity\Plugin::unityIsAvailable()) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo '<strong>' . esc_html__('TSML for Unity', 'tsml-for-unity') . ':</strong> ';
            echo esc_html(sprintf(
                /* translators: %s: version number */
                __('This plugin requires version %s or later of the Unity plugin to be installed and activated.', 'tsml-for-unity'),
                \TsmlForUnity\Plugin::MINIMUM_UNITY_VERSION
            ));
            echo '</p></div>';
        });
    }
}, 20);

// Register factories with Unity's container - must run before Unity initializes services
add_action('unity/register_services', function ($container) {
    try {
        // Unity reports the services left unregistered, and holds back the
        // plugins that depend on them.
        if (!\TsmlForUnity\Plugin::unityIsAvailable()) {
            \TsmlForUnity\Plugin::logError('Not registered: this plugin needs a newer Unity', [
                'unity' => defined('UNITY_VERSION') ? UNITY_VERSION : 'unknown',
                'minimum' => \TsmlForUnity\Plugin::MINIMUM_UNITY_VERSION,
            ]);
            return;
        }

        \TsmlForUnity\Plugin::registerWithUnity($container);
    } catch (\Exception $e) {
        class_exists(\Scribe\LoggerRegistry::class)
            ? \Scribe\LoggerRegistry::channel('tsml-for-unity')->error('TSML for Unity Registration Error: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()])
            : error_log('TSML for Unity Registration Error: ' . $e->getMessage());
    } catch (\Throwable $e) {
        class_exists(\Scribe\LoggerRegistry::class)
            ? \Scribe\LoggerRegistry::channel('tsml-for-unity')->critical('TSML for Unity Registration Fatal Error: ' . $e->getMessage(), ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()])
            : error_log('TSML for Unity Registration Fatal Error: ' . $e->getMessage());
    }
});

// Plugin activation hook
register_activation_hook(__FILE__, function () {
    if (!\TsmlForUnity\Plugin::unityIsAvailable()) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            esc_html(sprintf(
                /* translators: %s: version number */
                __('TSML for Unity requires version %s or later of the Unity plugin to be installed and activated.', 'tsml-for-unity'),
                \TsmlForUnity\Plugin::MINIMUM_UNITY_VERSION
            )),
            esc_html__('Plugin Activation Error', 'tsml-for-unity'),
            ['back_link' => true]
        );
    }

    // Create the intergroup meeting attendance custom tables
    \TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingGroupAttendanceTable::createTable();
    \TsmlForUnity\IntergroupMeetings\TsmlIntergroupMeetingOfficerAttendanceTable::createTable();

    // The member password store, which also absorbs the two
    // plugin-private credential tables it replaces. See
    // TsmlPasswordCredentialTable::absorb().
    \TsmlForUnity\Auth\TsmlPasswordCredentialTable::createTable();

    // Resolve and cache ACF field name → key mapping so repositories
    // can reliably read/write posts that lack ACF shadow meta rows
    // (e.g. posts created via the REST API).
    \TsmlForUnity\IntergroupMeetings\AcfFieldKeyResolver::resolve();
});

// Ensure ACF field keys are cached even if the plugin was activated
// before ACF was fully loaded (activation hooks run early). The acf/init
// hook fires after ACF has registered all field groups, so this is the
// reliable moment to resolve field names to keys.
add_action('acf/init', function () {
    if (!\TsmlForUnity\IntergroupMeetings\AcfFieldKeyResolver::isCached()) {
        \TsmlForUnity\IntergroupMeetings\AcfFieldKeyResolver::resolve();
    }

    // Waits for the renamed field group, which is imported by hand.
    if (\TsmlForUnity\Plugin::unityIsAvailable()) {
        \TsmlForUnity\Members\TsmlPanellistFieldRename::maybeRun();
        // After the rename, which may have just brought the old values over.
        \TsmlForUnity\Members\TsmlPanellistRadioValues::maybeRun();
    }
}, 20);

// Plugin deactivation hook
register_deactivation_hook(__FILE__, function () {
    \TsmlForUnity\IntergroupMeetings\AcfFieldKeyResolver::clear();
});
