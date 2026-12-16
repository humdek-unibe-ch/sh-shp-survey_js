<?php
/* This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/. */
?>
<?php
require_once __DIR__ . "/../service/globals.php";

/**
 * Files uploaded through SurveyJS file / gpx questions.
 *
 * A file answer is stored as the relative link `?file_path=upload/<survey>/
 * <response_id>/<user_code>/<question>/<file>`. The browser resolves that link
 * against whatever page shows it, so the file is served on every page by the
 * `survey-js-serve-uploaded-file` hook (see SurveyJSHooks::serveUploadedFile)
 * and by the dashboard. Both use this class: one path check, one access rule.
 *
 * Access rule: logged in AND (the user owns the response the file belongs to,
 * OR the user may open the SurveyJS dashboard, i.e. may see all responses).
 */
class SurveyJSFiles
{
    /** Prefix of a stored file answer. */
    const MARKER = '?file_path=';

    /**
     * Extensions accepted on upload and served back, with their MIME type and
     * whether the browser may show them inline. No svg/html/php/js: those
     * would run in the site's origin.
     */
    const TYPES = array(
        'jpg' => array('image/jpeg', true),
        'jpeg' => array('image/jpeg', true),
        'png' => array('image/png', true),
        'gif' => array('image/gif', true),
        'webp' => array('image/webp', true),
        'heic' => array('image/heic', false),
        'heif' => array('image/heif', false),
        'pdf' => array('application/pdf', true),
        'gpx' => array('application/gpx+xml', false),
        'txt' => array('text/plain', false),
        'csv' => array('text/csv', false),
        'doc' => array('application/msword', false),
        'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', false),
        'xls' => array('application/vnd.ms-excel', false),
        'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', false),
        'ppt' => array('application/vnd.ms-powerpoint', false),
        'pptx' => array('application/vnd.openxmlformats-officedocument.presentationml.presentation', false),
        'odt' => array('application/vnd.oasis.opendocument.text', false),
        'ods' => array('application/vnd.oasis.opendocument.spreadsheet', false),
        'zip' => array('application/zip', false),
        'mp3' => array('audio/mpeg', true),
        'wav' => array('audio/wav', true),
        'm4a' => array('audio/mp4', true),
        'ogg' => array('audio/ogg', true),
        'webm' => array('audio/webm', true),
        'mp4' => array('video/mp4', true),
        'mov' => array('video/quicktime', true),
    );

    /** @var object */
    private $services;

    /**
     * @param object $services
     *  The service handler instance which holds all services
     */
    public function __construct($services)
    {
        $this->services = $services;
    }

    /* Private Methods ********************************************************/

    /**
     * Absolute path of the upload root (`<plugin>/upload`), or false if it
     * does not exist yet.
     *
     * @return string|false
     */
    private static function upload_root()
    {
        return realpath(__DIR__ . '/../../' . SURVEYJS_UPLOAD_FOLDER);
    }

    /**
     * True if `$abs` is the root itself or lies below it.
     *
     * @param string $abs
     * @param string $root
     * @return bool
     */
    private static function is_inside($abs, $root)
    {
        return $abs === $root || strpos($abs, $root . DIRECTORY_SEPARATOR) === 0;
    }

    /**
     * Send one HTTP status and stop.
     *
     * @param int $code
     */
    private static function stop($code)
    {
        http_response_code($code);
        uopz_allow_exit(true);
        exit();
    }

    /* Public Methods *********************************************************/

    /**
     * Check one path segment built from request or session values (response
     * id, user code, question name, file name). Question names may contain
     * spaces and umlauts, so only what can leave the folder is refused.
     *
     * @param string $segment
     * @return bool
     */
    public static function is_safe_segment($segment)
    {
        return is_string($segment)
            && $segment !== ''
            && $segment !== '.'
            && $segment !== '..'
            && strlen($segment) <= 200
            && !preg_match('/[\/\\\\:\x00-\x1F\x7F]/', $segment);
    }

    /**
     * Lower-case extension of a file name if it is an allowed type.
     *
     * @param string $file_name
     * @return string|false
     */
    public static function allowed_extension($file_name)
    {
        $ext = strtolower(pathinfo((string)$file_name, PATHINFO_EXTENSION));
        return isset(self::TYPES[$ext]) ? $ext : false;
    }

    /**
     * Build where an uploaded file is stored. Same layout as before v1.9.0:
     * upload/<survey>/<response>/<user_code>/<question>/[<survey>][<response>][<user_code>][<question>]<name>
     *
     * @param string $survey_id
     * @param string $response_id
     * @param string $user_code
     * @param string $question_name
     * @param string $file_name
     *  Original file name from the browser
     * @param array|null $extensions
     *  Allowed extensions; null = all of TYPES
     * @return array|false
     *  array('dir' => absolute dir, 'file' => absolute file, 'value' => '?file_path=...')
     *  or false if a value is unsafe, the type is not allowed or the folder
     *  cannot be created inside the upload root.
     */
    public static function upload_target($survey_id, $response_id, $user_code, $question_name, $file_name, $extensions = null)
    {
        $file_name = basename(str_replace('\\', '/', (string)$file_name));
        foreach (array($survey_id, $response_id, $user_code, $question_name, $file_name) as $segment) {
            if (!self::is_safe_segment($segment)) {
                return false;
            }
        }
        $ext = self::allowed_extension($file_name);
        if ($ext === false || ($extensions !== null && !in_array($ext, $extensions, true))) {
            return false;
        }
        $rel_dir = SURVEYJS_UPLOAD_FOLDER . '/' . $survey_id . '/' . $response_id . '/' . $user_code . '/' . $question_name;
        $dir = __DIR__ . '/../../' . $rel_dir;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return false;
        }
        $root = self::upload_root();
        $real_dir = realpath($dir);
        if ($root === false || $real_dir === false || !self::is_inside($real_dir, $root)) {
            return false;
        }
        $stored_name = '[' . $survey_id . '][' . $response_id . '][' . $user_code . '][' . $question_name . ']' . $file_name;
        return array(
            'dir' => $real_dir,
            'file' => $real_dir . DIRECTORY_SEPARATOR . $stored_name,
            'value' => self::MARKER . $rel_dir . '/' . $stored_name,
        );
    }

    /**
     * Resolve a stored file answer to a file on disk.
     *
     * @param string $file_path
     *  `upload/...` with or without the leading `?file_path=`
     * @return array|false
     *  array('abs', 'survey_id', 'response_id', 'ext') or false when the value
     *  is not an existing, allowed file inside the upload root
     */
    public static function resolve($file_path)
    {
        if (!is_string($file_path) || $file_path === '') {
            return false;
        }
        if (strpos($file_path, self::MARKER) === 0) {
            $file_path = substr($file_path, strlen(self::MARKER));
        }
        $parts = explode('/', $file_path);
        // upload / survey / response / user_code / question / file
        if (count($parts) !== 6 || $parts[0] !== SURVEYJS_UPLOAD_FOLDER) {
            return false;
        }
        foreach ($parts as $segment) {
            if (!self::is_safe_segment($segment)) {
                return false;
            }
        }
        $ext = self::allowed_extension($parts[5]);
        $root = self::upload_root();
        if ($ext === false || $root === false) {
            return false;
        }
        $abs = realpath($root . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, array_slice($parts, 1)));
        if ($abs === false || !is_file($abs) || !self::is_inside($abs, $root)) {
            return false;
        }
        return array('abs' => $abs, 'survey_id' => $parts[1], 'response_id' => $parts[2], 'user_code' => $parts[3], 'ext' => $ext);
    }

    /**
     * Is the session user the one who uploaded this file? The path holds the
     * uploader's user code (save_uploaded_files() takes it from the session)
     * and the response id; both must be the user's: the code of the session,
     * and a response row of that id in the survey's table that belongs to the
     * user. The code alone is not enough (users without a code share
     * "no_code"), the row alone neither (a response id is chosen by the
     * browser, so a second user could save a row with someone else's id).
     *
     * @param array $file
     *  A result of resolve()
     * @return bool
     */
    public function is_owner($file)
    {
        if (!$this->services->get_login()->is_logged_in() || !isset($_SESSION['id_user'])) {
            return false;
        }
        if (empty($_SESSION['user_code']) || $file['user_code'] !== (string)$_SESSION['user_code']) {
            return false;
        }
        // response_id is a safe segment, but it goes into the legacy filter string,
        // so only the characters SurveyJS response ids use are let through.
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $file['response_id'])) {
            return false;
        }
        $user_input = $this->services->get_user_input();
        $id_table = $user_input->get_dataTable_id($file['survey_id']);
        if (!$id_table) {
            return false;
        }
        $rows = $user_input->get_data($id_table, "AND response_id = '" . $file['response_id'] . "'", true, $_SESSION['id_user']);
        return !empty($rows);
    }

    /**
     * May the session user read this file? The uploader (is_owner()), or a
     * user with select access on the SurveyJS dashboard (who may see every
     * response there anyway).
     *
     * @param array $file
     *  A result of resolve()
     * @return bool
     */
    public function can_read($file)
    {
        if (!$this->services->get_login()->is_logged_in() || !isset($_SESSION['id_user'])) {
            return false;
        }
        $db = $this->services->get_db();
        $id_dashboard = $db->fetch_page_id_by_keyword(PAGE_SURVEY_JS_DASHBOARD);
        if ($id_dashboard && $this->services->get_acl()->has_access_select($_SESSION['id_user'], $id_dashboard)) {
            return true;
        }
        return $this->is_owner($file);
    }

    /**
     * Delete an uploaded file of the session user (the file was removed from
     * an answer before the survey was sent). Only the uploader may delete;
     * dashboard users may read files but not delete them.
     *
     * @param string $file_path
     *  `upload/...` with or without the leading `?file_path=`
     * @param array|null $extensions
     *  Allowed extensions; null = all of TYPES
     * @return bool
     *  true if the file was deleted
     */
    public function delete($file_path, $extensions = null)
    {
        $file = self::resolve($file_path);
        if ($file === false || ($extensions !== null && !in_array($file['ext'], $extensions, true))) {
            return false;
        }
        return $this->is_owner($file) && @unlink($file['abs']);
    }

    /**
     * Answer a request for a stored file and stop. Does nothing (returns
     * false) when the value is not a SurveyJS upload, so the caller can let
     * the request continue.
     *
     * @param string $file_path
     * @param bool $not_found_stops
     *  true: answer 404 instead of returning false (dashboard)
     * @return bool
     */
    public function output($file_path, $not_found_stops = false)
    {
        $file = self::resolve($file_path);
        if ($file === false) {
            if ($not_found_stops) {
                self::stop(404);
            }
            return false;
        }
        if (!$this->can_read($file)) {
            self::stop(403);
        }
        // Several images on one page load in parallel; without this they queue
        // behind the PHP session lock one by one.
        session_write_close();
        list($mime, $inline) = self::TYPES[$file['ext']];
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(array('"', "\r", "\n"), '', basename($file['abs'])) . '"');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . filesize($file['abs']));
        readfile($file['abs']);
        uopz_allow_exit(true);
        exit();
    }
}
?>
