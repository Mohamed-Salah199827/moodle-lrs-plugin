<?php
namespace local_moodle_lrs_plugin\form;

use local_moodle_lrs_plugin\local\activities;
use local_moodle_lrs_plugin\local\config;
use local_moodle_lrs_plugin\local\statement;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/** Course opt-in and metadata form. */
final class course_settings extends \moodleform {
    protected function definition(): void {
        $form = $this->_form;
        $course = $this->_customdata;
        $form->addElement('hidden', 'courseid', $course->id);
        $form->setType('courseid', PARAM_INT);
        foreach (
            ['duration' => PARAM_INT, 'language' => PARAM_TEXT, 'externalid' => PARAM_ALPHANUMEXT,
                'programurl' => PARAM_URL, 'instructorid' => PARAM_INT] as $name => $type
        ) {
            $form->addElement('text', $name, get_string($name, config::COMPONENT));
            $form->setType($name, $type);
        }
        foreach (['sandbox', 'production'] as $environment) {
            $form->addElement('advcheckbox', $environment, get_string($environment, config::COMPONENT));
        }
        foreach (get_fast_modinfo($course)->get_instances_of('resource') as $cm) {
            if (activities::video_file($cm)) {
                $key = 'video_' . $cm->id;
                $label = get_string('videoduration', config::COMPONENT, format_string($cm->name));
                $form->addElement('text', $key, $label);
                $form->setType($key, PARAM_INT);
            }
        }
        $this->add_action_buttons(false);
    }

    public function validation($data, $files): array {
        global $DB;
        $errors = parent::validation($data, $files);
        foreach ($data as $key => $value) {
            if (str_starts_with($key, 'video_') && ($value < 0 || $value > 86400)) {
                $errors[$key] = get_string('invalidduration', config::COMPONENT);
            }
        }
        if ($data['duration'] < 0 || $data['duration'] > 525600) {
            $errors['duration'] = get_string('invalidduration', config::COMPONENT);
        }
        if (!$data['sandbox'] && !$data['production']) {
            return $errors;
        }
        $settings = (object)$data;
        if (!statement::course_ready($this->_customdata, $settings)) {
            $errors['externalid'] = get_string('coursenotready', config::COMPONENT);
        }
        if (!statement::instructor($settings)) {
            $errors['instructorid'] = get_string('invalidinstructor', config::COMPONENT);
        }
        if (
            $DB->record_exists_select(
                'local_nelc_course',
                'externalid = ? AND courseid <> ?',
                [$data['externalid'], $data['courseid']]
            )
        ) {
            $errors['externalid'] = get_string('duplicateexternalid', config::COMPONENT);
        }
        return $errors;
    }
}
