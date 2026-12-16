var autoSaveTimers = {};
var surveyJSIsSaving = false;
// Set once the session-expired dialog is shown, so concurrent saves don't stack dialogs.
var surveyJSSessionExpiredHandled = false;

// --- Quill Rich Text Editor Widget Registration ---
(function registerQuillWidget() {
    const componentName = "quill";
    const widget = {
        name: componentName,
        title: "Rich Text Editor",
        widgetIsLoaded: function () {
            return typeof Quill !== "undefined";
        },
        isFit: function (question) {
            return question.getType() === componentName;
        },
        activatedByChanged: function (activatedBy) {
            Survey.Serializer.addClass(componentName, [], null, "empty");
            let registerQuestion = Survey.ElementFactory.Instance.registerCustomQuestion;
            if (!!registerQuestion) registerQuestion(componentName);
            Survey.Serializer.addProperty(componentName, {
                name: "height",
                default: "200px",
                category: "layout"
            });
        },
        htmlTemplate: "<div></div>",
        afterRender: function (question, el) {
            el.style.height = question.height;
            // afterRender can fire again for the same element; a second `new Quill(el)` would
            // take the first editor's markup as its content (losing lists) and add a toolbar
            if (el.__quillEditor) {
                el.__quillEditor.enable(!question.isReadOnly);
                return;
            }
            var editor = new Quill(el, {
                theme: "snow"
            });
            el.__quillEditor = editor;
            editor.enable(!question.isReadOnly);
            var isValueChanging = false;
            editor.on("text-change", function () {
                isValueChanging = true;
                // Quill 2 keeps lists as <ol><li data-list="bullet">; store real <ul>/<ol>
                // instead (e-mails and other pages have no Quill CSS). getSemanticHTML()
                // writes every space as &nbsp;, which stops lines from wrapping.
                // An editor without text or embeds still holds "<p></p>": store no value,
                // so a required question stays unanswered.
                var isEmpty = editor.getText().trim() === "" &&
                    !editor.getContents().ops.some(function (op) { return typeof op.insert !== "string"; });
                question.value = isEmpty ? undefined : editor.getSemanticHTML().replace(/&nbsp;/g, " ");
                isValueChanging = false;
            });
            var updateValueHandler = function () {
                if (isValueChanging) return;
                const text = question.value || "";
                // Through Quill's HTML conversion: <ul>/<li> set as raw HTML are dropped.
                // "silent": loading is not an edit, the value stays as stored.
                editor.setContents(editor.clipboard.convert({ html: text }), "silent");
            };
            question.valueChangedCallback = updateValueHandler;
            question.readOnlyChangedCallback = function () {
                editor.enable(!question.isReadOnly);
            };
            updateValueHandler();
        },
        willUnmount: function (question, el) { }
    };
    if (!Survey.Serializer.findClass(componentName)) {
        Survey.CustomWidgetCollection.Instance.addCustomWidget(widget, "customtype");
    }
})();

// Function to render HTML content correctly
function applyHtml(survey) {
    survey.onTextMarkdown.add(function (survey, options) {
        // Convert the markdown text to html
        if (options.text.indexOf('<') > -1) {
            // If the text contains HTML tags, don't process it as markdown
            options.html = options.text;
        }
    });
}

$(document).ready(function () {
    initSurveyJS();
    // A survey can also arrive after page load: core's refresh events (page
    // field enable_event_listener) replace a section's HTML with a fresh
    // render. Start every survey holder that shows up that way.
    if (window.MutationObserver) {
        new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                if (mutations[i].addedNodes.length > 0) {
                    initSurveyJS();
                    return;
                }
            }
        }).observe(document.body, { childList: true, subtree: true });
    }
});

// counts the surveys of the page over its whole life, so a survey started
// later never reuses the element ids of an earlier one
var surveyJsCount = 0;

function initSurveyJS() {
    // a holder is started once; its data attributes are removed when it starts
    $('.selfHelp-survey-js-holder[data-survey-js]').each(function () {
        const surveyIndex = surveyJsCount++;
        const surveyContent = $(this).data('survey-js');
        const surveyFields = $(this).data('survey-js-fields');
        const lastResponse = $(this).data('survey-js-last-response');
        $(this).removeAttr('data-survey-js');
        $(this).removeAttr('data-survey-js-fields');
        $(this).removeAttr('data-survey-js-last-response');
        // Expose SelfHelp's BASE_PATH globally so custom widgets such as
        // the `video` question can resolve root-relative URLs like
        // "/assets/video.mp4" against the actual SelfHelp install path.
        // Only set once; if the page hosts multiple surveys the same value
        // applies.
        if (typeof window.SELFHELP_BASE_PATH === "undefined" && surveyFields && typeof surveyFields.base_path !== "undefined") {
            window.SELFHELP_BASE_PATH = surveyFields.base_path || "";
        }
        window['surveyjs-widgets'].microphone(Survey);
        expandSurveyJsForSelfhelp();
        // The Creator keeps its theme inside the survey config. Pull it out before
        // building the model so SurveyJS never sees a property it does not define.
        var surveyTheme = null;
        if (surveyContent && typeof surveyContent === "object" && surveyContent.theme) {
            surveyTheme = surveyContent.theme;
            delete surveyContent.theme;
        }
        var survey = new Survey.Model(surveyContent);
        // survey-core does not read a `theme` off the model, so apply it here.
        if (surveyTheme && typeof survey.applyTheme === "function") {
            try {
                survey.applyTheme(surveyTheme);
            } catch (e) {
                // A malformed theme must not stop the survey from rendering.
                console.warn("SurveyJS: could not apply theme", e);
            }
        }
        // Each survey instance keeps its own element id counter, so two surveys
        // on one page would otherwise emit identical input ids.
        survey.elementIdPrefix = "sjs" + surveyIndex + "_";
        var currentLocale = $(this).attr("class").split(" ").filter(function (className) {
            return className.startsWith("selfHelp-locale-");
        });
        survey.locale = currentLocale[0].replace('selfHelp-locale-', '');
        
        // Apply HTML rendering for rich text content
        applyHtml(survey);
        if (surveyFields && surveyFields['auto_save_interval'] > 0) {
            // set autosave functionality
            autoSaveTimers[surveyFields['survey_generated_id']] = window.setInterval(() => {
                survey.setValue('trigger_type', 'updated'); // change the trigger type to updated
                saveSurveyJS(survey);
            }, surveyFields['auto_save_interval'] * 1000);
        }

        if (surveyFields && !surveyFields['restart_on_refresh']) {
            // Restore survey results
            const notCompletedSurvey = lastResponse && (typeof lastResponse === 'object') && !Array.isArray(lastResponse) ? lastResponse : null;
            if (notCompletedSurvey) {
                var timeoutExpired = checkTimeout(surveyFields['timeout'], notCompletedSurvey);
                if (!timeoutExpired) {
                    // load the survey if not expired based on the configuration
                    survey.mergeData(notCompletedSurvey);
                    survey.setValue('trigger_type', 'updated');
                    if (survey.data.pageNo !== undefined && survey.data.pageNo !== null && survey.data.pageNo !== '') {
                        // pageNo may arrive as a string (e.g. '0') from the server; coerce to number
                        var restoredPageNo = parseInt(survey.data.pageNo, 10);
                        if (!isNaN(restoredPageNo)) {
                            survey.currentPageNo = restoredPageNo;
                        }
                    }
                }
            }
            saveSurveyJS(survey);
        }
        if (!survey.data['response_id'] && surveyFields['survey_generated_id']) {
            var dateNow = Date.now();
            const uniqueId = dateNow.toString(36) + Math.random().toString(36).substring(2, 7);
            survey.setValue('response_id', "RJS_" + uniqueId.substring(uniqueId.length - 16));
            survey.setValue('trigger_type', 'started');
            survey.setValue('survey_generated_id', surveyFields['survey_generated_id']);
            var metaData = {};
            metaData['user_agent'] = navigator.userAgent;
            // The language the survey was answered in, beside the other session facts.
            metaData['language'] = survey.locale;
            metaData['screen_width'] = window.screen.width;
            metaData['screen_height'] = window.screen.height;
            metaData['pixel_ratio'] = window.devicePixelRatio;
            metaData['viewport_width'] = window.innerWidth;
            metaData['viewport_height'] = window.innerHeight;
            metaData['start_time'] = new Date(dateNow);
            metaData['pages'] = [];
            metaData['pages'].push({
                'pageNo': survey.currentPageNo,
                'start_time': new Date(dateNow)
            });
            survey.setValue('_meta', metaData);
            if (surveyFields['extra_params']) {
                for (let prop in surveyFields['extra_params']) {
                    survey.setValue("extra_param_" + prop, surveyFields['extra_params'][prop]);
                }
            }
            // Shared invite URL: mint sid into the query string so refresh restores
            // this visitor's row instead of another guest's under the same user.
            ensureAutoSessionKey(survey, surveyFields);
            saveSurveyJS(survey);
        } else if (surveyFields && surveyFields['auto_session_key']) {
            // Restored draft: keep the URL in sync so a later refresh still has sid.
            ensureAutoSessionKey(survey, surveyFields);
        }
        $(this).children(".selfHelp-survey-js").first().Survey({ model: survey });

        // No onCurrentPageChanging handler is registered. In SurveyJS
        // v1.9.x, the currentPage setter steps through pages one at a time
        // for forward navigation whenever onCurrentPageChanging has any
        // handler. Without it, TOC jumps work directly to any page.
        // All page-change logic (metadata, save, resetOnBack) is handled
        // in onCurrentPageChanged which fires after the page has changed.

        // After the page has actually changed, update metadata and save.
        // IMPORTANT: All setValue calls are deferred via setTimeout to avoid
        // interrupting SurveyJS v1.9.x's internal page-stepping loop for
        // forward TOC navigation. The currentPage setter steps through pages
        // one at a time, and any synchronous setValue during that loop breaks it.
        survey.onCurrentPageChanged.add(function (sender, options) {
            var newPageIndex = survey.visiblePages.indexOf(options.newCurrentPage);
            var oldPageIndex = survey.visiblePages.indexOf(options.oldCurrentPage);
            var isGoingBack = options.isGoingBack || newPageIndex < oldPageIndex;
            var newPage = options.newCurrentPage;

            setTimeout(function () {
                // Reset answers on back-navigation for pages with resetOnBack
                if (isGoingBack && newPage && newPage.getPropertyValue("resetOnBack")) {
                    newPage.questions.forEach(function (q) {
                        var defaultVal = q.defaultValue;
                        if (defaultVal !== undefined) {
                            sender.setValue(q.name, defaultVal);
                        } else {
                            sender.clearValue(q.name);
                        }
                    });
                }

                // Update page timing metadata
                var dateNow = Date.now();
                var meta = survey.getValue('_meta');
                if (meta && meta['pages'] && meta['pages'].length > 0) {
                    meta['pages'][meta['pages'].length - 1]['end_time'] = new Date(dateNow);
                    meta['pages'][meta['pages'].length - 1]['duration'] = ((dateNow - new Date(meta['pages'][meta['pages'].length - 1]['start_time'])) / 1000);
                }
                if (!meta) { meta = { pages: [] }; }
                if (!meta['pages']) { meta['pages'] = []; }
                meta['pages'].push({
                    'pageNo': newPageIndex,
                    'start_time': new Date(dateNow)
                });
                sender.setValue('trigger_type', 'updated');
                survey.setValue('_meta', meta);

                // Save data in the background
                if (!surveyJSIsSaving) {
                    surveyJSIsSaving = true;
                    saveSurveyJS(sender, newPageIndex).then(function (res) {
                        surveyJSIsSaving = false;
                    });
                }
            }, 0);
        });

        survey.onComplete.add(function (sender, options) {
            options.showSaveInProgress();
            if (surveyFields && surveyFields['auto_save_interval'] > 0) {
                // clear the timer when the survey is finished
                clearInterval(autoSaveTimers[surveyFields['survey_generated_id']]);
            }
            sender.setValue('trigger_type', 'finished');
            var dateNow = Date.now();
            var meta = survey.getValue('_meta');
            meta['duration'] = (dateNow - new Date(meta['start_time'])) / 1000; // save duration in seconds
            meta['end_time'] = new Date(dateNow);
            meta['pages'][meta['pages'].length - 1]['end_time'] = new Date(dateNow);
            meta['pages'][meta['pages'].length - 1]['duration'] = ((dateNow - new Date(meta['pages'][meta['pages'].length - 1]['start_time'])) / 1000);
            survey.setValue('_meta', meta);
            // files are uploaded when they are chosen (onUploadFiles), nothing is pending here
            Promise.resolve()
                .then(() => {
                    saveSurveyJS(sender).then((res) => {
                        if (res) {
                            options.showSaveSuccess();
                            if (survey.data['trigger_type'] == 'finished') {
                                if (surveyFields['redirect_at_end']) {
                                    var redirectUrl = resolveRedirectAtEnd(
                                        surveyFields['redirect_at_end'],
                                        survey.data,
                                        surveyFields['base_path'] || ''
                                    );
                                    if (redirectUrl) {
                                        window.location.href = redirectUrl;
                                    }
                                }
                            }
                        } else {
                            options.showSaveError();
                        }
                    });
                })
                .catch(error => {
                    // Handle any errors that occurred during uploads
                    console.error("Upload error:", error);
                    options.showSaveError();
                });
        });


        // Files of questions with storeDataAsText false: each file is uploaded as soon as it is
        // chosen, one request per file, and the answer only keeps the returned ?file_path= link.
        // Before, the files waited in memory until "Complete": autosaves wrote the base64
        // preview into the answer, a reload lost them, a second selection replaced the first
        // (concat result dropped) and all files went in one request (post_max_size).
        survey.onUploadFiles.add((_, options) => {
            const responseId = survey.data['response_id'];
            const uploaded = [];
            const errors = [];
            options.files.reduce((chain, file) => chain.then(() =>
                uploadSurveyFile(file, responseId, options.name).then(content => {
                    uploaded.push({ file: file, content: content });
                }).catch(() => {
                    errors.push(uploadErrorText(survey, file.name));
                })
            ), Promise.resolve()).then(() => {
                options.callback(uploaded, errors);
            });
        });

        // A file removed from the answer is also deleted on the server (only the uploader
        // may delete it there). fileName null = "Clear all".
        survey.onClearFiles.add((_, options) => {
            const files = Array.isArray(options.value) ? options.value : [];
            files.filter(file => options.fileName === null || file.name === options.fileName)
                .forEach(file => deleteSurveyFile(file.content));
            options.callback("success");
        });

        if (surveyFields && surveyFields['save_pdf'] == 1) {

            const exportToPdfOptions = {};
            Survey.setLicenseKey(
                "ZWUzYjk4NjctYmYzMi00ZmFiLWFlODQtMGE4OTBjMTNiYTRkOzE9MjAyNy0wNi0xNCwyPTIwMjctMDYtMTQsND0yMDI3LTA2LTE0"
            );
            const savePdf = function (surveyData) {
                const surveyPdf = new SurveyPDF.SurveyPDF(surveyContent, exportToPdfOptions);
                surveyPdf.data = surveyData;
                surveyPdf.save(surveyContent.title.default || surveyContent.title);
            };

            survey.addNavigationItem({
                id: "pdf-export",
                title: "Save as PDF",
                action: () => savePdf(survey.data)
            });
        }

    });
}

/**
 * Checks if a timeout has occurred based on the elapsed time since a survey started.
 *
 * @param {number} timeout - The timeout duration in minutes. Set to 0 if not configured.
 * @param {Object} localSurvey - The survey object containing survey data and metadata.
 * @returns {boolean} True if a timeout has occurred, false otherwise.
 */
function checkTimeout(timeout, localSurvey) {
    if (timeout == 0) {
        // not configured
        return false;
    } else {
        var time_passed = (Date.now() - new Date(localSurvey['_meta']['start_time'])) / (1000 * 60); // in minutes
        if (time_passed > timeout) {
            return true;
        } else {
            return false;
        }
    }
}

/**
 * Saves survey data to the server and handles local storage.
 *
 * @param {Object} survey - The survey object containing survey data and information.
 * @param {Number | null} newPageNo - The new page that will be loaded after the save
 */
function saveSurveyJS(survey, newPageNo) {
    // A survey shown in display mode (survey JSON "mode": "display") only presents data,
    // e.g. answers of another survey filled in through data_config: it never stores a response.
    if (survey.mode === 'display') {
        return false;
    }
    // Deep-sanitize survey.data via JSON round-trip before handing it to jQuery's $.ajax.
    // Rationale: jQuery's $.param / buildParams recursively iterates object values. If any
    // nested value is a function or a String-wrapper object (whose inherited enumerable
    // String.prototype.format added by SurveyJS gets picked up by for..in), jQuery invokes
    // it with `this === undefined`, which throws
    //   "Cannot read properties of undefined (reading 'replace')"
    // inside SurveyJS's String.prototype.format implementation. JSON.stringify normalizes
    // String/Number wrappers to primitives, converts Dates to ISO strings, and drops
    // undefined/function values, producing a payload that $.param can safely serialize.
    //
    // SAFETY: if serialization fails we ABORT the save entirely. We never want to POST an
    // empty payload to the backend, because that could overwrite valid existing data with
    // an empty record. Returning false here ensures no AJAX request is issued.
    var safeData;
    try {
        safeData = JSON.parse(JSON.stringify(survey.data || {}));
    } catch (e) {
        console.error('SurveyJS: failed to serialize survey.data for save; aborting save to avoid overwriting backend data', e, survey.data);
        return false;
    }
    if (!safeData || typeof safeData !== 'object' || Array.isArray(safeData) || Object.keys(safeData).length === 0) {
        // Nothing meaningful to save. Abort rather than risk clobbering the stored record.
        return false;
    }
    var data = { ...safeData };
    data.pageNo = newPageNo != undefined ? newPageNo : survey.currentPageNo;
    data['_json'] = JSON.stringify(data);
    if (!data['trigger_type'] || !data['response_id']) {
        // not initialized yet
        return false;
    }
    return new Promise((resolve, reject) => {
        $.ajax({
            type: 'post',
            url: window.location,
            data: data,
            success: function (r) {
                if (r.result) {
                    resolve(true);
                } else {
                    // An expired session fails the ACL check before the controller
                    // runs, so the body is the no_access_guest page (HTML, 200).
                    if (typeof r === 'string' && /<html|<!doctype|no_access_guest/i.test(r)) {
                        sessionExpired();
                    } else {
                        dataNotSaved();
                    }
                    resolve(false);
                }

            },
            error: function (xhr, status, error) {
                console.error('Save survey data failed:', error);
                // 401/403: deployments that answer with a status code instead of a page.
                if (xhr && (xhr.status === 401 || xhr.status === 403)) {
                    sessionExpired();
                } else {
                    dataNotSaved();
                }
                resolve(false);
            }
        });
    });
}

/**
 * Upload one file of a file question; resolves with the stored link (?file_path=...).
 * One file per request keeps every request within the server's upload limits.
 */
function uploadSurveyFile(file, responseId, questionName) {
    const formData = new FormData();
    formData.append("upload_file", file);
    formData.append("upload_files", true);
    formData.append("response_id", responseId);
    formData.append("question_name", questionName);
    return fetch(window.location.href, { method: "POST", body: formData })
        .then(response => response.ok ? response.json() : Promise.reject(response.status))
        .then(data => {
            const content = data && data[file.name];
            return content ? content : Promise.reject("not saved");
        });
}

/**
 * Delete an uploaded file that was removed from an answer. Best effort: the answer
 * no longer links the file either way.
 */
function deleteSurveyFile(content) {
    if (typeof content !== "string" || content.indexOf("?file_path=") !== 0) {
        return;
    }
    const formData = new FormData();
    formData.append("delete_file", "1");
    formData.append("file_path", content);
    fetch(window.location.href, { method: "POST", body: formData }).catch(() => { });
}

function uploadErrorText(survey, fileName) {
    const german = String(survey.locale || document.documentElement.lang || '').indexOf('de') === 0;
    return german
        ? '"' + fileName + '" konnte nicht hochgeladen werden (zu gross, Dateityp oder Verbindung). Bitte nochmals versuchen.'
        : '"' + fileName + '" could not be uploaded (too large, file type or connection). Please try again.';
}

/**
 * For shared invite links (`auto_session_key`): put a unique sid on the URL and
 * into `extra_param_sid` (or whatever `update_based_on` names). Uses response_id
 * as the value — not a bare timestamp — so two visitors cannot collide.
 */
function ensureAutoSessionKey(survey, surveyFields) {
    if (!survey || !surveyFields || !surveyFields['auto_session_key']) {
        return;
    }
    var col = (surveyFields['update_based_on'] || 'extra_param_sid').trim();
    if (!col) {
        col = 'extra_param_sid';
    }
    var short = col.indexOf('extra_param_') === 0 ? col.substring('extra_param_'.length) : col;
    var existing = survey.data[col];
    try {
        var params = new URLSearchParams(window.location.search);
        if (!existing) {
            existing = params.get(short);
        }
    } catch (e) {
        params = null;
    }
    if (existing) {
        survey.setValue(col, existing);
        // Keep the query string aligned so a refresh can restore this row.
        try {
            var urlKeep = new URL(window.location.href);
            if (urlKeep.searchParams.get(short) !== String(existing)) {
                urlKeep.searchParams.set(short, String(existing));
                window.history.replaceState({}, '', urlKeep.toString());
            }
        } catch (e2) { /* older browsers: survey field alone still saves */ }
        return;
    }
    var sid = survey.data['response_id'];
    if (!sid) {
        return;
    }
    survey.setValue(col, sid);
    try {
        var url = new URL(window.location.href);
        url.searchParams.set(short, sid);
        window.history.replaceState({}, '', url.toString());
    } catch (e3) { /* survey field alone still saves */ }
}

function dataNotSaved() {
    $.alert({
        title: 'Error!',
        content: 'Data not saved!',
        type: "red",
    });
}

/**
 * Tell the user the session expired and send them to login. No return URL is
 * needed: core redirects back via $_SESSION['target_url'] (Login::get_target_url).
 */
function sessionExpired() {
    if (surveyJSSessionExpiredHandled) {
        return;
    }
    surveyJSSessionExpiredHandled = true;
    var basePath = (typeof window.SELFHELP_BASE_PATH !== 'undefined' && window.SELFHELP_BASE_PATH) || '';
    var loginUrl = basePath + '/login';
    var goToLogin = function () {
        window.location.href = loginUrl;
    };
    $.alert({
        title: 'Session expired',
        content: 'Your session has expired, so your latest answers could not be saved. You will be taken to the login page to sign in again.',
        type: "orange",
        typeAnimated: true,
        // Redirect on its own after 5s so an unattended survey does not sit on
        // a dead session; the button label shows the countdown.
        autoClose: 'ok|5000',
        buttons: {
            ok: {
                text: 'Go to login',
                btnClass: 'btn-primary',
                action: goToLogin
            }
        },
        onDestroy: function () {
            // Redirect on ESC / click-outside too.
            goToLogin();
        }
    });
}

/**
 * Resolve redirect_at_end for navigation after a finished survey save.
 * Templates containing {{questionName}} are filled from surveyData; primitive
 * values are encodeURIComponent'd. Missing / object / array values become ''.
 * Relative templated results are joined with basePath. Static (non-template)
 * values from PHP are returned unchanged — they are already get_link_url URLs.
 */
function resolveRedirectAtEnd(template, surveyData, basePath) {
    if (!template) {
        return '';
    }
    var raw = String(template);
    // PHP already resolved page-keyword redirects; do not touch them.
    if (!/\{\{[^}]+\}\}/.test(raw)) {
        return raw;
    }

    var data = surveyData || {};
    var resolved = raw.replace(/\{\{([^}]+)\}\}/g, function (_match, name) {
        var key = String(name).trim();
        var value = data[key];
        if (value === null || value === undefined) {
            return '';
        }
        var type = typeof value;
        if (type === 'string' || type === 'number' || type === 'boolean') {
            return encodeURIComponent(String(value));
        }
        return '';
    });

    // Already absolute (http/https) or protocol-relative — use as-is.
    if (/^(https?:)?\/\//i.test(resolved)) {
        return resolved;
    }

    var base = basePath == null ? '' : String(basePath);
    if (!base) {
        return resolved;
    }
    // Join base_path and relative path without duplicating slashes.
    if (resolved.charAt(0) === '/') {
        return base.replace(/\/+$/, '') + resolved;
    }
    return base.replace(/\/+$/, '') + '/' + resolved.replace(/^\/+/, '');
}

function expandSurveyJsForSelfhelp() {
    Survey.Serializer.addProperty("page", {
        name: "resetOnBack:boolean",
        category: "SelfHelp",
        default: false,
        displayName: "Reset answers when returning to page",
        description: "If enabled, all answers on this page will be cleared when the user navigates back to it."
    });
}