<?php

/**
 * Define all the restore steps that will be used by the restore_iassign_activity_task
 *
 * @author Patricia Alves Rodrigues
 * @author Leônidas O. Brandão
 * @version v 1.0 2012
 * @package mod_iassign_backup
 * @since 2012
 * @copyright iMatica (<a href="http://www.matematica.br">iMath</a>) - Computer Science Dep. of IME-USP (Brazil)
 * 
 * <b>License</b> 
 *  - http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *  
 * @see restore_activity_structure_step
 */
/**
 * Moodle core defines constant MOODLE_INTERNAL which shall be used to make sure that the script is included and not called directly.
 */
defined('MOODLE_INTERNAL') || die();

/**
 * Define the complete assignment structure for restore, with file and id annotations.
 * @see restore_activity_structure_step
 */
class restore_iassign_activity_structure_step extends restore_activity_structure_step {

  /**
   * Define the structure of the restore workflow
   * @return void Adds support for the 'exercise' path that is common to all the activities.
   */
  protected function define_structure () {

    $paths = array();
    // To know if we are including userinfo
    $userinfo = $this->get_setting_value('userinfo');


    // Define each element separated
    $paths[] = new restore_path_element('iassign', '/activity/iassign');
    $paths[] = new restore_path_element('iassign_statement', '/activity/iassign/statements/statement');



    if($userinfo) {
      $iassign_submissions = new restore_path_element('iassign_submission', '/activity/iassign/statements/statement/iassign_submissions/iassign_submission');
      $paths[] = $iassign_submissions;
      $iassign_submission_comments = new restore_path_element('iassign_submission_comment', '/activity/iassign/statements/statement/iassign_submissions/iassign_submission/iassign_submission_comments/iassign_submission_comment');
      $paths[] = $iassign_submission_comments;
    }
    return $this->prepare_activity_structure($paths);
  }

  /**
   * Process an ia restore
   * @param object $data The data in object form
   */
  protected function process_iassign ($data) {
    global $DB;

    $data = (object) $data;
    $oldid = $data->id;
    $data->course = $this->get_courseid();
    $data->timeavailable = $this->apply_date_offset($data->timeavailable);
    $data->timedue = $this->apply_date_offset($data->timedue);
    $newitemid = $DB->insert_record('iassign', $data);
    $this->apply_activity_instance($newitemid);
  }

  /**
   * Process a iassign_statement restore.
   * @param object $data The data in object form
   */
  protected function process_iassign_statement ($data) {
    global $DB, $CFG;

    require_once($CFG->dirroot . '/mod/iassign/locallib.php');
    $data = (object) $data;
    $oldid = $data->id;
    $data->iassignid = $this->get_new_parentid('iassign');
    $data->timeavailable = $this->apply_date_offset($data->timeavailable);
    $data->timedue = $this->apply_date_offset($data->timedue);

    // In another Moodle the iLM has a different id: find it by its name and version (when the backup has them)
    if (!empty($data->ilm_name)) {
      $ilmid = $this->find_ilm($data);
      if (!$ilmid)
        $this->log('iassign: iLM ' . $data->ilm_name . ' ' . $data->version . ' is not installed, exercise "' . $data->name . '"', backup::LOG_WARNING);
      $data->iassign_ilmid = $ilmid;
    }

    $newitemid = $DB->insert_record('iassign_statement', $data);
    $this->set_mapping('iassign_statement', $oldid, $newitemid, true); // Has related fileareas

    // The events in the backup are restored by Moodle itself (calendar.xml): do not duplicate them
    if (!$this->task->get_setting_value('calendarevents'))
      activity::add_calendar($newitemid);
  }

  /**
   * Find the installed iLM that corresponds to the one used by the exercise in the original Moodle.
   * Preference: same version; the oldest one newer than the original; the newest one.
   * @param object $data The exercise data, with the iLM fields: ilm_name, version, type, extension
   * @return int The id of the iLM, 0 if there is none
   */
  protected function find_ilm ($data) {
    global $DB;

    $newer = null;
    $newest = null;
    foreach ($DB->get_records('iassign_ilm') as $ilm) {
      if (strcasecmp($ilm->name, $data->ilm_name) != 0)
        continue;
      if ($ilm->version == $data->version)
        return $ilm->id;
      if (!$ilm->enable || strcasecmp($ilm->type, $data->type) != 0)
        continue;
      if (version_compare($ilm->version, $data->version, '>') && (!$newer || version_compare($ilm->version, $newer->version, '<')))
        $newer = $ilm;
      if (!$newest || version_compare($ilm->version, $newest->version, '>'))
        $newest = $ilm;
    }
    $ilm = $newer ?: $newest;
    return $ilm ? $ilm->id : 0;
  }

  /**
   * Process a iassign_submission restore.
   * @param object $data The data in object form
   */
  protected function process_iassign_submission ($data) {
    global $DB;

    $data = (object) $data;
    $oldid = $data->id;
    $data->iassign_statementid = $this->get_new_parentid('iassign_statement');
    $data->userid = $this->get_mappingid('user', $data->userid);
    $data->teacher = $this->get_mappingid('user', $data->teacher);
    $newitemid = $DB->insert_record('iassign_submission', $data);
    $this->set_mapping('iassign_submission', $oldid, $newitemid, true); // Has related fileareas
  }

  /**
   * Process a iassign_submission_comment restore.
   * @param object $data The data in object form
   */
  protected function process_iassign_submission_comment ($data) {
    global $DB;

    $data = (object) $data;
    $oldid = $data->id;
    $data->iassign_submissionid = $this->get_new_parentid('iassign_submission');
    $data->comment_authorid = $this->get_mappingid('user', $data->comment_authorid);
    $newitemid = $DB->insert_record('iassign_submission_comment', $data);
    $this->set_mapping('iassign_submission_comment', $oldid, $newitemid, true); // Has related fileareas
  }

  /**
   * Once the database tables have been fully restored, restore the files.
   */
  protected function after_execute () {
    global $CFG, $DB;

    $this->add_related_files('mod_iassign', 'intro', null);

    // The 'itemid' of the exercise file is the id of its 'iassign_statement'
    $this->add_related_files('mod_iassign', 'exercise', 'iassign_statement');

    $fs = get_file_storage();
    $contextid = $this->task->get_contextid();
    $iassign_ilms = $DB->get_records('iassign_ilm', array('parent' => 0, 'enable' => 1));

    $iassign_statements = $DB->get_records('iassign_statement', array('iassignid' => $this->task->get_activityid()));
    foreach ($iassign_statements as $iassign_statement) {
      $iassign_statement->filesid = $iassign_statement->id;

      // The exercises this one depends on have new ids
      $dependency = '';
      foreach (explode(';', (string) $iassign_statement->dependency) as $oldid) {
        if (!empty($oldid) && ($newid = $this->get_mappingid('iassign_statement', $oldid)))
          $dependency .= $newid . ';';
      }
      $iassign_statement->dependency = ($dependency == '') ? 0 : $dependency;

      // Old backups do not have the iLM name: verify it by the file extension
      $files = $fs->get_area_files($contextid, 'mod_iassign', 'exercise', $iassign_statement->id, 'id', false);

      // Before 2020120500 the 'itemid' of the exercise file was the field 'file', not the id of its 'iassign_statement'.
      // Only if there is no file yet; if 'file' is the id of another exercise of this activity, the file belongs to that one.
      $olditemid = (int) $iassign_statement->file;
      if (!$files && $olditemid && !$this->get_mappingid('iassign_statement', $olditemid)) {
        $this->set_mapping('iassign_statement_file', $olditemid, $iassign_statement->id, true);
        $this->add_related_files('mod_iassign', 'exercise', 'iassign_statement_file', null, $olditemid);
        $files = $fs->get_area_files($contextid, 'mod_iassign', 'exercise', $iassign_statement->id, 'id', false);
      }

      if ($files) {
        $extension = strtolower(pathinfo(reset($files)->get_filename(), PATHINFO_EXTENSION));
        $current = $DB->get_record('iassign_ilm', array('id' => $iassign_statement->iassign_ilmid));
        if (!$current || !in_array($extension, explode(',', $current->extension))) {
          foreach ($iassign_ilms as $iassign_ilm) {
            if (in_array($extension, explode(',', $iassign_ilm->extension)))
              $iassign_statement->iassign_ilmid = $iassign_ilm->id;
          }
        }
      }
      else
        $this->log('iassign: the backup has no file for the exercise "' . $iassign_statement->name . '"', backup::LOG_WARNING);
      $DB->update_record('iassign_statement', $iassign_statement);
    }
  }

}
