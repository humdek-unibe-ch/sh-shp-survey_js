-- Serve SurveyJS uploads (`?file_path=upload/...`) on any page, not only on the
-- dashboard. Access: logged in and owner of the response, or select access on
-- the SurveyJS dashboard page. Other requests continue down the chain.
-- Hooks are cached: clear the SelfHelp cache after running this script.
INSERT IGNORE INTO `hooks` (`id_hookTypes`, `name`, `description`, `class`, `function`, `exec_class`, `exec_function`, `priority`)
VALUES ((SELECT id FROM lookups WHERE lookup_code = 'hook_overwrite_return' LIMIT 0,1), 'survey-js-serve-uploaded-file',
'Serve SurveyJS uploaded files (?file_path=upload/...) on any page with an access check', 'Selfhelp', 'web_call', 'SurveyJSHooks', 'serveUploadedFile', 20);

UPDATE `plugins`
SET version = 'v1.9.0'
WHERE `name` = 'survey-js';
