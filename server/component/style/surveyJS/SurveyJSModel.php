<?php
/* This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/. */
?>
<?php
require_once __DIR__ . "/../../../../../../component/style/StyleModel.php";

/**
 * This class is used to prepare all data related to the form style
 * components such that the data can easily be displayed in the view of the
 * component.
 */
class SurveyJSModel extends StyleModel
{
    /* Private Properties *****************************************************/

    /**
     * If checked the survey can be done once per schedule
     */
    private $once_per_schedule;

    /**
     * If checked the survey can be done only once by an user. The checkbox `once_per_schedule` is ignore if this is checked
     */
    private $once_per_user;

    /**
     * Start time when the survey should be available
     */
    private $start_time;

    /**
     * End time when the survey should be not available anymore
     */
    private $end_time;

    /**
     * Start time converted to date
     */
    private $start_time_calced;

    /**
     * End time converted to date and adjusted if smaller than start time
     */
    private $end_time_calced;

    /**
     * If checked a person can edit only their own responses
     */
    private $own_entries_only;

    /** Column that identifies a response row; '' keys on `response_id` as before. */
    private $update_based_on;

    /**
     * When set, mint a unique `sid` on first open (URL + `extra_param_sid`) so
     * guests on a shared invite link do not resume each other's rows.
     */
    private $auto_session_key;

    /**
     * JSON object where can be defined global translation keys and use the key to load the proper translation based on the selected language. A key is accessed by {{key_name}}, and this will be replaced with the value for the selected language
     */
    private $dynamic_replacement;

    /* Constructors ***********************************************************/

    /**
     * The constructor fetches all session related fields from the database.
     *
     * @param array $services
     *  An associative array holding the different available services. See the
     *  class definition base page for a list of all services.
     * @param int $id
     *  The section id of the navigation wrapper.
     * @param array $params
     *  The list of get parameters to propagate.
     * @param number $id_page
     *  The id of the parent page
     * @param array $entry_record
     *  An array that contains the entry record information.
     */
    public function __construct($services, $id, $params, $id_page = -1, $entry_record = array())
    {
        parent::__construct($services, $id, $params, $id_page, $entry_record);
        $this->once_per_schedule = $this->get_db_field('once_per_schedule', 0);
        $this->once_per_user = $this->get_db_field('once_per_user', 0);
        $this->own_entries_only = $this->get_db_field('own_entries_only', 1);
        $this->update_based_on = $this->get_db_field('update_based_on', '');
        $this->auto_session_key = $this->get_db_field('auto_session_key', 0);
        // Shared invite link: key on sid unless the section already names a column.
        if ($this->auto_session_key && trim((string) $this->update_based_on) === '') {
            $this->update_based_on = 'extra_param_sid';
        }
        $this->start_time = $this->get_db_field('start_time', '00:00');
        $this->end_time = $this->get_db_field('end_time', '00:00');
        $this->dynamic_replacement = $this->get_db_field('dynamic_replacement', '');
        $this->calc_times();
    }

    /**
     * Column used to identify a response row (may be forced to extra_param_sid).
     *
     * @return string
     */
    public function get_update_based_on()
    {
        return (string) $this->update_based_on;
    }

    /**
     * Whether the client should mint a unique sid into the URL on first open.
     *
     * @return bool
     */
    public function get_auto_session_key()
    {
        return (bool) $this->auto_session_key;
    }

    /* Private Methods ********************************************************/

    /* Private Methods *********************************************************/

    private function calc_times()
    {
        $d = new DateTime();
        $now = $d->setTimestamp(strtotime("now"));
        $at_start_time = explode(':', $this->start_time);
        $at_end_time = explode(':', $this->end_time);
        $start_time = $now->setTime($at_start_time[0], $at_start_time[1]);
        $start_time = date('Y-m-d H:i:s', $start_time->getTimestamp());
        $end_time = $now->setTime($at_end_time[0], $at_end_time[1]);
        $end_time = date('Y-m-d H:i:s', $end_time->getTimestamp());
        if (strtotime($start_time) > strtotime($end_time)) {
            if (strtotime($end_time) > strtotime("now")) {
                //move start time to previous day
                $start_time = date('Y-m-d H:i:s', strtotime($start_time . ' -1 day'));
            } else {
                // move end time to next day
                $end_time = date('Y-m-d H:i:s', strtotime($end_time . ' +1 day'));
            }
        }
        $this->start_time_calced = $start_time;
        $this->end_time_calced = $end_time;
    }

    /**
     * Get the survey
     * @return object
     * Return the row for the survey
     */
    private function get_raw_survey()
    {
        $sid = $this->get_db_field('survey-js', '');
        return $this->db->query_db_first("SELECT * FROM view_surveys WHERE id = :id", array(':id' => $sid));
    }

    /**
     * Check if the survey is already done by the user
     * @retval boolean
     * true if it is already done, false if not
     */
    private function is_survey_done_by_user()
    {
        $form_name = $this->get_raw_survey()['survey_generated_id'];
        $form_id = $this->user_input->get_dataTable_id($form_name);
        $filter = ' AND triggerType = "' . actionTriggerTypes_finished . '"'; // the survey should be completed
        if (!$form_id) {
            // if no form, the survey was never filled, so it is not done
            return false;
        }
        $res = $this->user_input->get_data($form_id, $filter, true, $_SESSION['id_user'], true);
        return $res;
    }

    /**
     * Check if the survey is already done by the user for the selected period
     * @retval boolean
     * true if it is already done, false if not
     */
    private function is_survey_done_by_user_for_schedule()
    {
        $form_name = $this->get_raw_survey()['survey_generated_id'];
        $form_id = $this->user_input->get_dataTable_id($form_name);
        $filter = ' AND triggerType = "' . actionTriggerTypes_finished . '"'; // the survey should be completed
        $filter = $filter  . ' AND (entry_date BETWEEN "' . $this->start_time_calced . '" AND "' . $this->end_time_calced . '")'; // the survey should be completed between the time
        $res = $this->user_input->get_data($form_id, $filter, true, $_SESSION['id_user'], true);
        return $res;
    }

    private function prepare_data($data)
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                // this is array and we have to rework it
                if ($value === array_values($value)) {
                    // The array is indexed with numerical keys
                    if (is_array($value[0]) && isset($value[0]['type'])) {
                        // File upload, for now do not store it
                        unset($data[$key]); // remove the file upload; it is saved in the whole json for now
                    } else if (is_array($value[0]) && $value[0] !== array_values($value[0])) {
                        // this questions is panel with some repetition
                        $data[$key] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES); // encode the data as json
                    } else {
                        $data[$key] = implode(',', $value);
                    }
                } else {
                    // add all children directly in the data        
                    foreach ($value as $val_key => $val_value) {
                        if (is_array($val_value)) {
                            $data[$key . "_" . $val_key] = json_encode($val_value, JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES); // the value is array, save it as json
                        } else {
                            $data[$key . "_" . $val_key] = $val_value;
                        }
                    }
                    unset($data[$key]); // remove the nested result
                }
            }
        }
        return $data;
    }

    /* Public Methods *********************************************************/

    /**
     * Get the survey and apply all dynamic variables
     * @return object | false
     * Return the info for the survey
     */
    public function get_survey()
    {
        $survey = $this->get_raw_survey();
        if (!$survey) {
            return false;
        }
        $id_dataTables = $this->user_input->get_dataTable_id($survey['survey_generated_id']);
        if ($id_dataTables) {
            // Guests share one user id, so `own_entries_only` isolates nobody:
            // the newest row is whoever answered last. Scope by the key instead.
            $key = $this->get_key_from_request();
            if ($key !== null) {
                $last_response = $this->find_row($survey['survey_generated_id'], $key);
            } else if (trim((string) $this->update_based_on) !== '') {
                // Keyed but no key in the request: restoring another row would
                // hand over its key too, and the save would then join it.
                $last_response = null;
            } else {
                $last_response = $this->user_input->get_data($id_dataTables, 'ORDER BY record_id DESC', true, $_SESSION['id_user'], true);
            }
        }
        if (isset($last_response['_json'])) {
            $last_response_json = json_decode($last_response['_json'], true);
            $survey['last_response'] = $last_response_json['trigger_type'] != 'finished' ? $last_response_json : array();
        }
        if ($this->entry_record && isset($this->params['record_id']) && count($this->params) > 0) {
            // load in edit mode only if there are parameters expecting to pass the record id
            $last_response = $this->load_response_survey_edit_mode($id_dataTables);
            if ($last_response) {
                $survey['last_response'] = $last_response;
            }
        }
        $survey['content'] = isset($survey['published']) ? $survey['published'] : '';
        $survey['name'] = 'survey-js';
        $data_config = $this->get_db_field('data_config');
        $survey['section_name'] = $this->section_name;
        $survey['content'] = $this->calc_dynamic_values($survey, $data_config);
        if (is_string($survey['content']) && json_decode($survey['content']) === null) {
            // Core interpolation runs addslashes, so a value with an apostrophe arrives as \'
            // which is not valid JSON and stops the survey from loading. Undo only an
            // unescaped \' (an even number of backslashes before it is a literal backslash).
            $survey['content'] = preg_replace("/(?<!\\\\)((?:\\\\\\\\)*)\\\\'/", "$1'", $survey['content']);
        }
        if($this->dynamic_replacement){
            $survey['content'] = json_encode($this->dynamic_replacement);
        }
        return $survey;
    }

    /**
     * The update_based_on key for the current request, or null.
     *
     * The value arrives in the url. The route names it whatever the page
     * declares (`code`), while the column is what the survey stores it as
     * (`extra_param_code`), so a bare route name is tried too.
     *
     * @return array|null
     */
    private function get_key_from_request()
    {
        $col = trim((string) $this->update_based_on);
        if ($col === '') {
            return null;
        }
        // Route / style params first; query string overlays so `?sid=` wins and
        // auto_session_key refresh restores the same row.
        $params = is_array($this->params) ? $this->params : array();
        if (!empty($_GET) && is_array($_GET)) {
            foreach ($_GET as $name => $value) {
                if (is_scalar($value)) {
                    $params[$name] = $value;
                }
            }
        }
        if (!isset($params[$col])) {
            // `extra_param_sid` is carried in the URL as `sid`.
            $short = preg_replace('/^extra_param_/', '', $col);
            if ($short !== $col && isset($params[$short])) {
                $params[$col] = $params[$short];
            }
        }
        return $this->get_update_based_on_key($params);
    }

    /**
     * The updateBasedOn key this survey identifies a row with, or null for the
     * default `response_id` behaviour.
     *
     * `get_data()` takes a filter string rather than bound parameters, so a
     * value that could break out of it is rejected instead of escaped.
     *
     * @param array $data
     *  The prepared data being saved.
     * @return array|null
     */
    private function get_update_based_on_key($data)
    {
        $col = trim((string) $this->update_based_on);
        if ($col === '' || !isset($data[$col])) {
            return null;
        }
        // A column name is an identifier; a value is compared literally.
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $col)) {
            return null;
        }
        $value = $data[$col];
        if (!is_scalar($value)) {
            return null;
        }
        $value = (string) $value;
        if ($value === '' || !preg_match('/^[A-Za-z0-9_.:@\- ]{1,190}$/', $value)) {
            return null;
        }
        return array($col => $value);
    }

    /**
     * Whether a row already answers to this key.
     *
     * @param string $table_name
     *  The data table the survey writes to.
     * @param array $key
     *  Column => value, as returned by get_update_based_on_key().
     * @return bool
     */
    private function row_exists($table_name, $key)
    {
        return $this->find_row($table_name, $key) !== null;
    }

    /**
     * The row answering to this key, or null when there is none.
     *
     * @param string $table_name
     *  The data table the survey writes to.
     * @param array $key
     *  Column => value, as returned by get_update_based_on_key().
     * @return array|null
     */
    private function find_row($table_name, $key)
    {
        $id_table = $this->user_input->get_dataTable_id($table_name);
        if (!$id_table) {
            return null;
        }
        $filter = '';
        foreach ($key as $col => $value) {
            $filter .= ' AND ' . $col . ' = "' . $value . '"';
        }
        $record = $this->user_input->get_data(
            $id_table,
            $filter,
            $this->own_entries_only,
            $this->own_entries_only && isset($_SESSION['id_user']) ? $_SESSION['id_user'] : null,
            true
        );
        return empty($record) ? null : $record;
    }

    /**
     * Whether the row answering to this key is already finished.
     *
     * A finished row is a completed submission. Writing into it would turn it
     * back to `updated` and replace real answers with whatever a returning
     * visitor typed, so a keyed save joins only rows that are still open.
     *
     * @param string $table_name
     *  The data table the survey writes to.
     * @param array $key
     *  Column => value, as returned by get_update_based_on_key().
     * @return bool
     */
    private function row_is_finished($table_name, $key)
    {
        $record = $this->find_row($table_name, $key);
        if ($record === null) {
            return false;
        }
        $trigger = null;
        if (isset($record['trigger_type'])) {
            $trigger = $record['trigger_type'];
        } else if (isset($record['_json'])) {
            $decoded = json_decode($record['_json'], true);
            $trigger = isset($decoded['trigger_type']) ? $decoded['trigger_type'] : null;
        }
        return $trigger === actionTriggerTypes_finished;
    }

    /**
     * Save survey js data as external table
     * @param object $data
     * Object with the data that should be saved
     */
    public function save_survey($data)
    {
        $data = $this->prepare_data($data);
        $survey = $this->get_raw_survey();
        if (isset($survey['survey_generated_id']) && isset($data['survey_generated_id']) && $data['survey_generated_id'] == $survey['survey_generated_id']) {
            if (isset($data['trigger_type'])) {
                $key = $this->get_update_based_on_key($data);
                // Join the shared row only if one already answers to the key. The
                // key is often answered part way through, so falling through keeps
                // this submission's own row instead of opening a second.
                // A finished row is a completed submission. Joining it would turn
                // it back to `updated` and replace real answers with whatever a
                // returning visitor typed, so the save falls through and opens a
                // row of its own instead. The two are told apart in an export by
                // `trigger_type` and `response_id`.
                if ($key !== null && $this->row_exists($data['survey_generated_id'], $key)
                    && !$this->row_is_finished($data['survey_generated_id'], $key)) {
                    return $this->user_input->save_data(transactionBy_by_user, $data['survey_generated_id'], $data, $key, $this->own_entries_only);
                }
                if ($data['trigger_type'] == actionTriggerTypes_started) {
                    // A keyed survey reaching `started` again — a reopened form,
                    // a restored response — already has a row for this
                    // response_id, and inserting would leave the earlier one
                    // behind once the key arrives and the save moves to it.
                    if ($key === null && trim((string) $this->update_based_on) !== '') {
                        $own = array("response_id" => $data['response_id']);
                        if ($this->row_exists($data['survey_generated_id'], $own)) {
                            return $this->user_input->save_data(transactionBy_by_user, $data['survey_generated_id'], $data, $own, $this->own_entries_only);
                        }
                    }
                    return $this->user_input->save_data(transactionBy_by_user, $data['survey_generated_id'], $data);
                } else {
                    return $this->user_input->save_data(transactionBy_by_user, $data['survey_generated_id'], $data, array(
                        "response_id" => $data['response_id']
                    ), $this->own_entries_only);
                }
            }
        }
        return '';
    }

    /**
     * Check if the survey is active
     * @return boolean
     * true if it is active, false if it is not active
     */
    public function is_survey_active()
    {
        if ($this->start_time == $this->end_time) {
            // survey is always active
            return true;
        } else {
            if (strtotime($this->start_time) <= strtotime("now") && strtotime("now") <= strtotime($this->end_time)) {
                // The survey is active
                return true;
            } elseif (strtotime($this->start_time) > strtotime($this->end_time)) {
                // Handle the case where the end time is on the next day
                if (strtotime($this->start_time) <= strtotime("now") || strtotime("now") <= strtotime($this->end_time)) {
                    // The survey is active
                    return true;
                }
            } else {
                // Survey is not active right now
                return false;
            }
        }
        return false;
    }

    /**
     * Check if the survey is done; if once_per_schedule is not enabled it will return always false
     * @return boolean
     * true if it is active, false if it is not active
     */
    public function is_survey_done()
    {
        if ($this->once_per_user) {
            // the survey can be filled only once per user
            return $this->is_survey_done_by_user();
        } else if ($this->once_per_schedule) {
            // the survey can be filled once per schedule
            return $this->is_survey_done_by_user_for_schedule();
        } else {
            // survey can be filled as many times per schedule
            return false;
        }
    }

    /**
     * Saves uploaded files to the server.
     *
     * This function takes care of saving uploaded files to the server while organizing them
     * into appropriate directories based on survey, response, user code, and question name.
     *
     * @return mixed If all files are successfully saved, it returns an empty array. If there are any errors,
     *               it returns an associative array where keys are file names and values are the paths
     *               where the files were supposed to be saved but couldn't due to errors. If there are no errors
     *               and no files to be saved, it returns `null`.
     */
    public function save_uploaded_files()
    {
        $survey = $this->get_raw_survey();
        $survey_id = $survey['survey_generated_id'];
        $user_code = isset($_SESSION['user_code']) ? $_SESSION['user_code'] : 'no_code';
        $return_files = array();

        foreach ($_FILES as $index => $file) {
            $question_name = $_POST['question_name'];
            $response_id = $_POST['response_id'];
            $rel_path = SURVEYJS_UPLOAD_FOLDER . '/' . $survey_id . '/' . $response_id . '/' . $user_code . '/' . $question_name;
            $new_directory = __DIR__ . '/../../../../' . $rel_path;
            $new_file_name = '[' . $survey_id . '][' . $response_id . '][' . $user_code . '][' . $question_name . ']' . $file['name'];
            $new_file_name_full_path = $new_directory . '/' . $new_file_name;
            $new_file_name_full_path = str_replace(array("\r", "\n"), '', $new_file_name_full_path);
            $new_directory = str_replace(array("\r", "\n"), '', $new_directory);
            $rel_path = str_replace(array("\r", "\n"), '', $rel_path);
            $new_file_name = str_replace(array("\r", "\n"), '', $new_file_name);


            // Create the directory if it doesn't exist
            if (!is_dir($new_directory)) {
                if (!mkdir($new_directory, 0755, true)) {
                    // Handle the error (e.g., log or display an error message)
                    return false;
                }
            }

            if (!move_uploaded_file($file['tmp_name'], $new_file_name_full_path)) {
                return false;
            } else {
                $return_files[$file['name']] = '?file_path=' . $rel_path . '/' . $new_file_name;
            }
        }
        return $return_files;
    }

    /**
     * Save a GPX file uploaded by the `gpx` custom question.
     *
     * Validates the extension (.gpx only) and reuses the same upload
     * folder layout as `save_uploaded_files()` so the dashboard's
     * generic `?file_path=…` download endpoint works unchanged. Returns
     * an associative array keyed by the original filename:
     *     array("<file>.gpx" => "?file_path=upload/.../<saved>.gpx")
     * or `false` on validation / IO failure.
     *
     * Introduced in v1.4.11.
     */
    public function save_uploaded_gpx()
    {
        $survey = $this->get_raw_survey();
        if (!$survey || !isset($survey['survey_generated_id'])) return false;
        $survey_id = $survey['survey_generated_id'];
        $user_code = isset($_SESSION['user_code']) ? $_SESSION['user_code'] : 'no_code';
        $return_files = array();

        foreach ($_FILES as $index => $file) {
            $question_name = isset($_POST['question_name']) ? $_POST['question_name'] : '';
            $response_id   = isset($_POST['response_id'])   ? $_POST['response_id']   : '';
            if ($question_name === '' || $response_id === '') return false;

            // Whitelist .gpx only.
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($ext !== 'gpx') return false;

            $rel_path     = SURVEYJS_UPLOAD_FOLDER . '/' . $survey_id . '/' . $response_id . '/' . $user_code . '/' . $question_name;
            $new_directory = __DIR__ . '/../../../../' . $rel_path;
            $new_file_name = '[' . $survey_id . '][' . $response_id . '][' . $user_code . '][' . $question_name . ']' . $file['name'];
            $new_file_name_full_path = $new_directory . '/' . $new_file_name;
            $new_file_name_full_path = str_replace(array("\r", "\n"), '', $new_file_name_full_path);
            $new_directory           = str_replace(array("\r", "\n"), '', $new_directory);
            $rel_path                = str_replace(array("\r", "\n"), '', $rel_path);
            $new_file_name           = str_replace(array("\r", "\n"), '', $new_file_name);

            if (!is_dir($new_directory)) {
                if (!mkdir($new_directory, 0755, true)) return false;
            }
            if (!move_uploaded_file($file['tmp_name'], $new_file_name_full_path)) return false;
            $return_files[$file['name']] = '?file_path=' . $rel_path . '/' . $new_file_name;
        }
        return $return_files;
    }

    /**
     * Delete a previously-uploaded GPX file. The `$file_path` argument
     * is the value stored in the `_file` sibling field's `content`
     * property — either with or without the leading `?file_path=` marker.
     *
     * Restricted to files inside the configured survey upload root so a
     * malicious client cannot traverse out of the upload folder and
     * delete arbitrary files on the server.
     *
     * Introduced in v1.4.11.
     */
    public function delete_uploaded_gpx($file_path)
    {
        if (!is_string($file_path) || $file_path === '') return false;
        $marker = '?file_path=';
        if (strpos($file_path, $marker) === 0) {
            $file_path = substr($file_path, strlen($marker));
        }
        $file_path = str_replace(array("\r", "\n"), '', $file_path);
        // Refuse path-traversal attempts.
        if (strpos($file_path, '..') !== false) return false;
        // Must start with the configured upload folder.
        if (strpos($file_path, SURVEYJS_UPLOAD_FOLDER . '/') !== 0) return false;
        // Only allow .gpx files for this controller action.
        if (strtolower(pathinfo($file_path, PATHINFO_EXTENSION)) !== 'gpx') return false;

        $upload_root_abs = realpath(__DIR__ . '/../../../../' . SURVEYJS_UPLOAD_FOLDER);
        $abs             = realpath(__DIR__ . '/../../../../' . $file_path);
        if (!$abs || !$upload_root_abs) return false;
        // Belt-and-braces: real path must live inside the upload root.
        if (strpos($abs, $upload_root_abs) !== 0) return false;
        if (!is_file($abs)) {
            // Already gone — treat as success so the client can move on.
            return true;
        }
        return @unlink($abs);
    }

    /**
     * Load the last response for the survey in edit mode.
     * 
     * @param int $id_dataTables The ID of the data table.
     * 
     * @return array|false The last response data or false if no response is found.
     */
    private function load_response_survey_edit_mode($id_dataTables)
    {
        if ($id_dataTables && isset($this->entry_record['record_id'])) {
            $last_response = $this->user_input->get_data($id_dataTables, 'AND record_id  = ' . $this->entry_record['record_id'], $this->own_entries_only, $this->own_entries_only ? $_SESSION['id_user'] : null, true);
        }
        if (isset($last_response['_json'])) {            
            $res = json_decode($last_response['_json'], true);
            if($res['trigger_type'] == actionTriggerTypes_finished) {
                $res['pageNo'] = '0';
            }
            return $res;
        }
        return false;
    }
    
    public function return_data($key)
    {
        $result = array();
        if (isset($this->interpolation_data['data_config_retrieved']) && isset($this->interpolation_data['data_config_retrieved'][$key])) {    
            $result = $this->interpolation_data['data_config_retrieved'][$key];
        }
        header('Content-Type: application/json');
        echo json_encode($result);
        exit(0);
    }
}
?>
