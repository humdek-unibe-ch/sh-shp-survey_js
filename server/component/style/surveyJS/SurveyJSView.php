<?php
/* This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/. */
?>
<?php
require_once __DIR__ . "/../../../../../../component/style/StyleView.php";

/**
 * The view class of the formUserInput style component.
 */
class SurveyJSView extends StyleView
{
    /* Private Properties *****************************************************/

    /**
     * The survey id
     */
    private $sid;

    /**
     * The survey info
     */
    private $survey;

    /**
     * Markdown text that is shown if the survey is done and it can be filled only once per schedule.
     */
    private $label_survey_done;

    /**
     * Markdown text that is shown if the survey is not active right now.
     */
    private $label_survey_not_active;

    /**
     * If true the survey is restarted on refresh
     */
    private $restart_on_refresh;

    /**
     * If it is set it redirects to this link after the survey is completed
     */
    private $redirect_at_end;

    /**
     * If set and the value is higher than 0, it will auto save the survey on interval based on the entered value.
     */
    private $auto_save_interval;

    /**
     * If true the survey can be saved as a PDF
     */
    private $save_pdf;

    /**
     * If enabled, parameters can be passed via the url. Example: `?code=test&par1=2&par2=2`
     */
    private $url_params;

    /**
     * When a non-zero value is set for this field, it serves as a `Survey Timeout` or `Survey Expiry Time`
     */
    private $timeout;

    /* Constructors ***********************************************************/

    /**
     * The constructor.
     *
     * @param object $model
     *  The model instance of a base style component.
     * @param object $controller
     *  The controller instance of the component.
     */
    public function __construct($model, $controller)
    {
        parent::__construct($model, $controller);
        $this->sid = $this->model->get_db_field('survey-js', '');
        if ($this->sid > 0) {
            $this->survey = $this->model->get_survey();
        }
        $this->label_survey_done = $this->model->get_db_field('label_survey_done', '');
        $this->label_survey_not_active = $this->model->get_db_field('label_survey_not_active', '');
        $this->restart_on_refresh = $this->model->get_db_field('restart_on_refresh', '');
        $this->redirect_at_end = $this->model->get_db_field('redirect_at_end', '');
        $this->auto_save_interval = $this->model->get_db_field('auto_save_interval', 0);
        $this->timeout = $this->model->get_db_field('timeout', 0);
        $this->url_params = $this->model->get_db_field('url_params', '');
        $this->save_pdf = $this->model->get_db_field('save_pdf');
    }


    /* Private Methods ********************************************************/

    /**
     * Prepare redirect_at_end for the client.
     *
     * Templates containing `{{questionName}}` are passed through so JS can
     * interpolate from survey.data after finish. Plain page keywords keep the
     * existing get_link_url resolution.
     *
     * @param string $raw
     *  CMS redirect_at_end value.
     * @return string
     */
    private function prepare_redirect_at_end($raw)
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }
        // Strip a leading # only; keep path structure for templates.
        $raw = preg_replace('/^#+/', '', $raw);
        if (preg_match('/\{\{[^}]+\}\}/', $raw)) {
            return $raw;
        }
        // "|path" (BASE_PATH-relative) and "%asset" are router urls with a path, often already
        // interpolated by core ({{scope.field}} filled in before the view runs): resolve them as
        // they are; the keyword branch below would remove every "/" and glue the segments together.
        if ($raw[0] === '|' || $raw[0] === '%') {
            return $this->model->get_services()->get_router()->get_url($raw);
        }
        $keyword = preg_replace('/^\/+/', '', $raw);
        return $this->model->get_link_url(str_replace("/", "", $keyword));
    }

    /* Public Methods *********************************************************/

    /**
     * Render the style view.
     */
    public function output_content()
    {
        if (
            (method_exists($this->model, 'is_cms_page') && $this->model->is_cms_page()) &&
            (method_exists($this->model, 'is_cms_page_editing') && $this->model->is_cms_page_editing())
        ) {
            // cms - do not load the survey
            return;
        }
        if ($this->model->is_survey_active()) {
            if ($this->model->is_survey_done()) {
                if ($this->label_survey_done != '') {
                    $alert = new BaseStyleComponent("alert", array(
                        "type" => "danger",
                        // the section's configured classes, so page CSS scoped to them also styles the note
                        "css" => (string) $this->model->get_db_field('css', ''),
                        "is_dismissable" => false,
                        "children" => array(new BaseStyleComponent("markdown", array(
                            "text_md" => $this->label_survey_done,
                        )))
                    ));
                    $alert->output_content();
                }
            } else {
                $redirect_at_end = $this->prepare_redirect_at_end($this->redirect_at_end);
                $survey_fields = array(
                    "restart_on_refresh" => boolval($this->restart_on_refresh),
                    "redirect_at_end" => $redirect_at_end,
                    "auto_save_interval" => $this->auto_save_interval,
                    "timeout" => $this->timeout,
                    "save_pdf" => $this->save_pdf,
                    "survey_generated_id" => isset($this->survey['survey_generated_id']) ? $this->survey['survey_generated_id'] : null,
                    // Expose SelfHelp's BASE_PATH so client-side custom widgets
                    // (e.g. the `video` question) can resolve root-relative
                    // URLs such as "/assets/video.mp4" against the SelfHelp
                    // install path.
                    "base_path" => defined('BASE_PATH') ? BASE_PATH : '',
                    "update_based_on" => method_exists($this->model, 'get_update_based_on')
                        ? $this->model->get_update_based_on() : '',
                    "auto_session_key" => method_exists($this->model, 'get_auto_session_key')
                        ? $this->model->get_auto_session_key() : false,
                );
                if (method_exists($this->model, 'is_cms_page') && $this->model->is_cms_page()) {
                    // if it is in CMS unset the survey id, we do not want to save it
                    unset($survey_fields['survey_generated_id']);
                }
                if ($this->url_params) {
                    $url_components = parse_url($this->model->get_services()->get_router()->get_url('#self')); // get the requested url
                    $extra_surveyjs_params = isset($url_components['query']) ? $url_components['query'] : ''; // check if the url contains url parameters (the same format as Qualtrics)
                    $extra_params_arr = array();
                    parse_str($extra_surveyjs_params, $extra_params_arr);
                    // Route parameters are added underneath, because only those reach
                    // a style's data_config. A query parameter of the same name wins.
                    $route = $this->model->get_services()->get_router()->route;
                    if (isset($route['params']) && is_array($route['params'])) {
                        foreach ($route['params'] as $name => $value) {
                            if (is_scalar($value) && !isset($extra_params_arr[$name])) {
                                $extra_params_arr[$name] = $value;
                            }
                        }
                    }
                    $survey_fields['extra_params'] = $extra_params_arr;
                }
                $survey_fields = json_encode($survey_fields);
                require __DIR__ . "/tpl_surveyJS.php";
            }
        } else {
            if ($this->label_survey_not_active != '') {
                $alert = new BaseStyleComponent("alert", array(
                    "type" => "danger",
                    "is_dismissable" => false,
                    "children" => array(new BaseStyleComponent("markdown", array(
                        "text_md" => $this->label_survey_not_active,
                    )))
                ));
                $alert->output_content();
            }
        }
    }

    public function output_content_mobile()
    {
        $style = parent::output_content_mobile();
        $redirect_at_end = $this->prepare_redirect_at_end($this->redirect_at_end);
        // Templates stay as-is for client interpolation; resolved URLs drop BASE_PATH.
        if ($redirect_at_end !== '' && !preg_match('/\{\{[^}]+\}\}/', $redirect_at_end)) {
            $redirect_at_end = str_replace(BASE_PATH, "", $redirect_at_end);
        }
        $style['redirect_at_end']['content'] = $redirect_at_end;
        $style['survey_json'] = isset($this->survey['content']) && $this->survey['content'] ? json_decode($this->survey['content']) : [];
        $style['alert'] = '';
        $style['show_survey'] = true;
        $style['last_response'] = $this->survey['last_response'] ?? [];
        $style['survey_generated_id'] = isset($this->survey['survey_generated_id']) ? $this->survey['survey_generated_id'] : null;
        if ($this->model->is_survey_active()) {
            if ($this->model->is_survey_done()) {
                $style['alert'] = $this->label_survey_done;
                $style['show_survey'] = false;
            }
        } else {
            $style['alert'] = $this->label_survey_not_active;
            $style['show_survey'] = false;
        }
        return $style;
    }

    /**
     * Get js include files required for this component. This overrides the
     * parent implementation.
     *
     * @return array
     *  An array of js include files the component requires.
     */
    public function get_js_includes($local = array())
    {
        if (empty($local)) {
            $local = array(
                __DIR__ . "/../../moduleSurveyJS/js/2_survey.core.min.js", // survey-core v3.0.2
                // survey-core ships English only; the navigation buttons ("Next",
                // "Complete") come from its built-in string table, not the survey
                // JSON. Without this bundle `survey.locale` has no translations to
                // switch to and the buttons stay English while the authored texts
                // still translate. Must load after survey-core, which it extends.
                __DIR__ . "/../../moduleSurveyJS/js/7_survey.i18n.min.js",
                __DIR__ . "/js/1_survey-js-ui.min.js",                     // survey-js-ui v3.0.2
                __DIR__ . "/js/2_jspdf.umd.min.js",
                __DIR__ . "/js/3_survey.pdf.min.js",
                __DIR__ . "/js/3_surveyjs-widgets.min.js",
                __DIR__ . "/../../moduleSurveyJS/js/0_quill.min.js",
                __DIR__ . "/js/4_surveyJS.js",
                __DIR__ . "/js/5_videoSegmentWidget.js", // Custom `video` question type (v1.4.8; file name kept on disk for git-history continuity)
                __DIR__ . "/js/6_leaflet.js",            // Vendored Leaflet 1.9.4 (v1.4.11) — used by the `gpx` question
                __DIR__ . "/js/7_gpxQuestionWidget.js"   // Custom `gpx` question type (v1.4.11)
            );
            // The plugin's own scripts change with the plugin, not with core: core's `?v=` is the core
            // version, so after a plugin update browsers kept the old files. Version them by file date.
            foreach ($local as $i => $file) {
                if (strpos($file, '.min.js') === false && is_file($file)) {
                    $local[$i] = $file . '?v=' . filemtime($file);
                }
            }
        }
        return parent::get_js_includes($local);
    }

    /**
     * Get css include files required for this component. This overrides the
     * parent implementation.
     *
     * @return array
     *  An array of css include files the component requires.
     */
    public function get_css_includes($local = array())
    {
        if (empty($local)) {
            if (DEBUG) {
                $local = array(
                    __DIR__ . "/css/survey-core.min.css", // survey-core v2.5.28 (replaces modern.min.css + defaultV2.min.css)
                    __DIR__ . "/css/survey.css",
                    __DIR__ . "/css/video-segment.css", // Custom `video` question styles (v1.4.8; file name kept on disk for git-history continuity)
                    __DIR__ . "/css/leaflet.css",       // Vendored Leaflet 1.9.4 (v1.4.11) — loaded standalone so its url(images/...) refs resolve correctly
                    __DIR__ . "/css/gpx-question.css",  // Custom `gpx` question styles (v1.4.11)
                    __DIR__ . "/../../moduleSurveyJS/css/quill.snow.min.css"
                );
            } else {
                $local = array(
                    __DIR__ . "/../../../../css/ext/survey-js.min.css?v=" . rtrim((string) shell_exec("git describe --tags")),
                    // leaflet.css is excluded from the bundle (see gulpfile.js) because it
                    // contains url(images/...) references that must resolve relative to
                    // its own location on disk. Load it standalone in both DEBUG and prod.
                    __DIR__ . "/css/leaflet.css",
                    __DIR__ . "/../../moduleSurveyJS/css/quill.snow.min.css"
                );
            }
        }
        return parent::get_css_includes($local);
    }
}
?>
