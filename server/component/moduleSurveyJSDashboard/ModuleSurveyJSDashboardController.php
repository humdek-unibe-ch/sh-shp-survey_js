<?php
/* This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/. */
?>
<?php
require_once __DIR__ . "/../../../../../component/BaseController.php";
/**
 * The controller class of the group insert component.
 */
class ModuleSurveyJSDashboardController extends BaseController
{
    /* Private Properties *****************************************************/


    /* Constructors ***********************************************************/

    /**
     * The constructor.
     *
     * @param object $model
     *  The model instance of the component.
     */
    public function __construct($model, $sid)
    {
        parent::__construct($model);
        if (isset($_GET['file_path'])) {
            $this->output_file();
        }
    }

    /**
     * Outputs a stored file answer (`?file_path=upload/...`). Path checks and
     * the access rule live in SurveyJSFiles; the request hook normally answers
     * first, this keeps the dashboard safe without it.
     */
    private function output_file()
    {
        require_once __DIR__ . "/../SurveyJSFiles.php";
        $files = new SurveyJSFiles($this->model->get_services());
        $files->output($_GET['file_path'], true);
    }

    /* Public Methods *********************************************************/
}
?>
