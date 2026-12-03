<?php
/**
 * @package local_moodle_lrs_plugin
 * @copyright 2025 Mohammed Hassan <betalamoud@gmail.com>
 * @license MIT (declared upstream)
 */

defined('MOODLE_INTERNAL') || die();

$component = 'local_moodle_lrs_plugin';
$ADMIN->add('localplugins', new admin_externalpage(
    'local_nelc_dashboard',
    get_string('dashboard', $component),
    new moodle_url('/local/moodle_lrs_plugin/admin/index.php'),
    'local/moodle_lrs_plugin:view'
));
if ($hassiteconfig) {
    $settings = new admin_settingpage('local_nelc_settings', get_string('settings', $component));
    $ADMIN->add('localplugins', $settings);
    $settings->add(new admin_setting_configcheckbox("$component/enabled", get_string('enableintegration', $component), '', 0));
    $settings->add(new admin_setting_configselect(
        "$component/environment",
        get_string('environment', $component),
        '',
        'sandbox',
        ['sandbox' => get_string('sandbox', $component), 'production' => get_string('production', $component)]
    ));
    $settings->add(new admin_setting_configcheckbox("$component/videoenabled", get_string('videoenabled', $component), '', 0));
    foreach (['sandbox', 'production'] as $environment) {
        $settings->add(new admin_setting_heading(
            $component . '/' . $environment,
            get_string($environment, $component),
            get_string('serverconfig', $component)
        ));
        foreach (['platform', 'namear', 'nameen', 'identity', 'mobile', 'nationality', 'dob'] as $name) {
            $settings->add(new admin_setting_configtext(
                $component . '/' . $environment . '_' . $name,
                get_string($name, $component),
                get_string($name . '_desc', $component),
                '',
                PARAM_TEXT
            ));
        }
    }
    foreach (['batchsize' => 25, 'maxattempts' => 8, 'maxdelay' => 3600, 'retention' => 30] as $name => $default) {
        $settings->add(new admin_setting_configtext("$component/$name", get_string($name, $component), '', $default, PARAM_INT));
    }
}
