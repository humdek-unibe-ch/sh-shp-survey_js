# SurveyJS Plugin Changelog

## v1.10.0

**GPX questions can offer a download of the original uploaded file, switch map layers, and estimate hiking time with the Schweizer Wanderwege Faustregel. HEIC/HEIF uploads are refused.**

### New feature
- A `gpx` question has `allowDownload` (default `false`). When it is on and the sibling `<name>_file` value holds a stored `?file_path=upload/…` link, a download button is shown, including in display / read-only mode. The same file-access rule as other SurveyJS uploads applies. `downloadButtonText` is localizable and falls back to en/de/fr/it.
- File-upload answers (`[{"name","type","content"}]`) are now stored as JSON in their own data column, not only in `_json`. A CMS `data_config` can interpolate `{{scope.question_file}}` into a hidden sibling so a display survey can download the original GPX. Older rows keep the metadata in `_json` until a later save or a project backfill.
- A `gpx` question and the `gpxMap` style have `defaultMapLayer` / `default_map_layer`: `osm` (default), `swisstopo` or `satellite`. The map opens on that layer and shows a layer switch. Swisstopo tiles come from `https://wmts.geo.admin.ch`. The page security policy allows that host.
- Hiking time is the Schweizer Wanderwege Faustregel: 15 minutes per km, plus 15 minutes per 100 m ascent, plus 15 minutes per 200 m descent. The stats panel recalculates that time from the stored distance, ascent and descent. Biking stays distance / 15 km/h.

### Change
- New uploads no longer accept `.heic` or `.heif`. JPEG, PNG, GIF and WebP stay allowed.

## v1.9.0

**File questions upload by default, and uploaded files show on every page.**

### New feature
- A `file` question added in the Creator gets `storeDataAsText: false`: files go to `upload/…` and the answer holds `?file_path=…` instead of a base64 data URL. Surveys that omit the property keep the SurveyJS default; copied questions keep their source's setting; "Store file content as text" can still be switched on by hand.
- Stored file answers (`?file_path=upload/…`) are served on any page, so `<img src="{{content}}">` in a CMS loop, the survey on resume and the dashboard all show the file. Access: logged in and the uploader (the user code in the file path is the user's, and the response is theirs), or select access on the `moduleSurveyJSDashboard` page. Images, PDF, audio and video open inline, other types download; several files on one page load in parallel.

### Fixes
- Dashboard download only serves files inside the upload root with an allowed extension. Before, a `file_path` with `..` let dashboard users download any file PHP could read. A missing file answers 404 instead of printing the server path.
- Uploads check `response_id`, question name, user code and file name (no `/`, `\`, `:` or control characters) and whitelist file types on the server (images, PDF, Office/OpenDocument, txt/csv, zip, gpx, common audio/video; no svg, html, php, js). `acceptedTypes` was only checked in the browser. A question whose name contains `/`, `\` or `:` can no longer receive uploads — rename it.
- A survey whose data_config or global values insert text with an apostrophe (e.g. `1h41'` in a defaultValue) no longer fails to load. Core interpolation writes the apostrophe as `\'`, which is not valid JSON; the survey now repairs that before it is sent to the browser.
- Rich text (`quill`) questions show bullet and numbered lists from a default or a saved answer; before, every `<ul>`/`<li>` was dropped from the editor. Edited answers are stored as plain `<ul>`/`<ol>` HTML with normal spaces, so lists also look right where Quill's CSS is missing (e.g. an e-mail body). Quill has no horizontal rule: an `<hr>` in a default is not shown.
- File questions (storeDataAsText false) upload each file as soon as it is chosen, one request per file; the answer only keeps the `?file_path=` link. Before, files waited in the browser until "Complete": autosaves stored the base64 preview in the answer, a reload or a later resume lost the files, a second selection of files replaced the first, and all files of a question went in one request (failing above `post_max_size`). A file that cannot be uploaded shows an error at the question.
- Security: deleting an uploaded GPX file (replace/clear in a `gpx` question) only works for the user who uploaded it. Before, any user who could post to a survey page could delete any `.gpx` in the upload folder by its path.
- A file removed from a file question (single file or "Clear all") is also deleted on the server, by its uploader only. Before, it stayed in the upload folder.
- Uploaded files with the same name in one answer (phones often send every photo as `image.jpg`) no longer overwrite each other: the second gets `-2`, the third `-3`, ...
- A rich text (`quill`) question whose text was typed and deleted again no longer counts as answered: an editor without text or embedded content stores no value, so `isRequired` works. Before, the empty `<p></p>` passed as an answer.
- `redirect_at_end` with a BASE_PATH-relative path (`|evaluation-list/{{plan.semester}}/all`) keeps its slashes. Core fills `{{...}}` in before the view, so the value reached the keyword branch, which removed every `/` (`/evaluation-listHS2026all`).
- A survey in display mode (`"mode": "display"` in the survey JSON or in `dynamic_replacement`) no longer stores a response. Before, opening the page saved a "started" row with every value filled in through `data_config`, e.g. a side-by-side GPX comparison wrote a copy of both routes on each visit.
- A read-only `gpx` question (survey in display mode, `readOnly` question or panel) no longer shows "Choose GPX file" and "Clear": both are disabled and hidden, the file name, map and stats stay. Before, a reader could clear the route (which also asked the server to delete the uploaded GPX) or pick another file.
- The "survey done" note (`label_survey_done`) carries the section's `css` classes, so page styles scoped to them (e.g. a project class) also apply to the note. Before, the note was rendered without them.
- A survey that appears after the page has loaded starts by itself, e.g. when core's refresh events (page field `enable_event_listener`, `refresh_sections` of an LLM script) replace the section that holds it. Before, the replaced section showed an empty survey area until the page was reloaded.
- After a plugin update, browsers load the new survey scripts at once. The plugin's own scripts (`4_surveyJS.js`, `5_videoSegmentWidget.js`, `6_leaflet.js`, `7_gpxQuestionWidget.js`) are versioned by their file date; before, they carried only the core version and browsers kept the old files until core changed.
- For developers: path checks and the access rule live in `SurveyJSFiles`, used by the upload functions, the dashboard and the new hook.
- Migration `server/db/v1.9.0.sql`: registers the hook `survey-js-serve-uploaded-file` on `Selfhelp::web_call`. Clear the SelfHelp cache afterwards.

## v1.8.0

### New feature
- `auto_session_key` on the `surveyJS` style: for guest studies that share one invite URL. On first open the client mints a unique `sid` (the survey `response_id`), appends `?sid=…` to the URL, stores `extra_param_sid`, and keys the row on that column so visitors do not resume each other. Leave `update_based_on` empty to use `extra_param_sid`. Keyed load also reads the query string, so a refresh with `?sid=` restores the same draft.

### Fixes
- Invalid Creator JSON (e.g. a failed paste) is rejected and no longer writes `config` or creates an empty response dataTable.

## v1.7.0

SurveyJS libraries upgraded to **v3.0.2**. Dashboard analytics render through Chart.js. Authors can theme surveys in the Creator. Response rows can be keyed with `update_based_on`.

### Library / runtime
- Bump `survey-core`, `survey-js-ui`, `survey-creator-core`, `survey-creator-js`, `survey-analytics` and `survey-pdf` to **3.0.2**; refresh their CSS.
- Dashboard: `survey-analytics` v3 uses **Chart.js 4.5.1** (+ `chartjs-plugin-datalabels` 2.2.0). Construct with `new SurveyAnalytics.Dashboard({ questions, data, ... })`.
- Bump jsPDF to **4.2.1** and `jspdf-autotable` to **5.0.8**.
- Set a per-instance `elementIdPrefix` so multiple surveys on one page keep unique input ids under v3.
- Construct the Survey Creator on DOM ready (v3 reads computed styles from `document.body` in the constructor).

### Theming (#13)
- Enable the Creator **Theme tab** (`showThemeTab`), vendor `4_survey-themes.min.js`, and register themes with `SurveyCreatorCore.registerSurveyTheme()`.
- Store the chosen theme on the survey config under `theme` (no new DB column). Save, publish, restore and the participant runtime / version preview all carry and apply it via `applyTheme()`.

### New features
- `update_based_on` on the `surveyJS` style: column that identifies a response row. Empty (default) keeps one row per `response_id`. Set to a column name and the survey updates the row already holding that value, so several components sharing a `survey_generated_id` build one row. A key matching no row falls back to the default rather than inserting. A keyed survey reaching `started` again updates its existing `response_id` row instead of opening a second one. The column must identify one participant on its own (guest writes share a user).
- Keyed load: when `update_based_on` is set, restore the row for the key from the URL; if the key is absent, start empty. A finished row is not rejoined — a later visit opens its own row (`trigger_type` / `response_id` distinguish them in exports; select `trigger_type = 'finished'` for completed answers).
- `url_params` also forwards route parameters (not only the query string); a query parameter wins on a name clash.
- Response `_meta` records the survey `language` (locale) used for the session.
- Participant runtime loads `survey.i18n` so navigation buttons ("Next", "Previous", "Complete") follow the SelfHelp language.

### Fixes
- Guest studies with `update_based_on`: load/save scope by the URL key instead of the newest row for the shared guest user. **Existing datasets may already contain merged rows** — check codes whose answers changed between sessions.
- Version viewer: store config base64-encoded in the table cell and decode as UTF-8 before `JSON.parse` (raw JSON with rich-text markup was mangled by the browser). Cache-bust `surveyVersions.js` with `?v=<filemtime>`. Preview applies `onTextMarkdown` so rich text renders.
- Expired session on save (#22): detect `no_access_guest` HTML / 401 / 403, show a session-expired dialog, and redirect to login (core returns via `$_SESSION['target_url']`).
- Publish is blocked while the Creator JSON tab is active (that tab does not autosave into `config`).
- Quill property-grid editor: stop stacking toolbars on re-render; clean up on unmount.
- Creator Translations tab: wrap the toolbar so the other tabs stay visible on smaller screens.
- Survey admin list: select listing columns only (omit full `config`) to cut memory use on the dashboard.

## v1.6.0

SurveyJS libraries upgraded to **v2.5.28** (Preact / survey-js-ui). Knockout is no longer loaded.

### Library / runtime
- Swap runtime and Creator bundles to SurveyJS 2.5.28; load `survey-core` + `survey-js-ui` + `survey-creator-js` (Preact). Knockout is not loaded.
- Vendor filenames match packages: `3_survey-js-ui.min.js`, `5_survey-creator-js.min.js`, `1_survey-js-ui.min.js` (replaced legacy `*-knockout*` / `survey.jquery` names).
- Replace v1 theme CSS (`modern` / `defaultV2`) with `survey-core.min.css`.
- Bump `survey-pdf` to 2.5.28; refresh license key.
- Creator: `autoSaveEnabled` (replaces deprecated `isAutoSave`); render via `creator.render()`.
- Remove CMS `survey-js-theme` (v2 theming is CSS-only; `StylesManager.applyTheme` is gone), including `fields` / `fieldType` / section translations / lookups.
- Fix Versions viewer includes to use `survey-core` CSS/JS (was still on deleted `defaultV2`).
- Drop unused `1_knockout-latest.js` from the package.
- Dashboard: bump `survey-analytics` (+ tabulator adapter) to **2.5.28**, Tabulator **6.5.2**, Plotly **2.35.3** (were still on analytics/tabulator/plotly 1.9.x / 4.x / 1.x).

### Product
- CMS survey select lists **published** surveys only; field help text updated.
- Admin survey table shows **Published** and **Pending Changes**.
- CSP `media-src` allows `https:` for external survey videos (directive rewritten cleanly so `https:` cannot glue onto the next directive).
- Video watch gate no longer unsets completion after rewind/replay.
- Fix Publish/Delete when survey title is a plain string or missing (`title.default` threw).
- `redirect_at_end` supports `{{questionName}}` templates filled client-side from submitted survey data (e.g. `test/{{code}}`); plain page keywords still use `get_link_url`.

### After update
- Run `server/db/v1.6.0.sql`.
- Clear CMS / styles / hooks cache.
- Rebuild CSS with gulp if you customize styles (`css/ext/survey-js.min.css`).

## v1.5.0

### New: `gpxMap` style

A new standalone SelfHelp style called **`gpxMap`** that renders a
Leaflet/OpenStreetMap route preview from a list of GPX sample
points — outside the SurveyJS runtime. Drop the style into any
page or section to show a saved GPX route the same way the
`gpx` SurveyJS question's preview does, with full control over
where the points come from.

#### Default fields

Every `gpxMap` section exposes the standard SelfHelp internal
configuration fields:

- `debug` — render the section's debug pane when checked.
- `data_config` (JSON) — optional. Pull data from any source the
  data-config builder supports and expose the loaded keys to
  every field on the section via `{{var}}` interpolation. Letting
  designers populate `sample_points` dynamically from a dataTable
  row, a previous GPX upload answer or any other source the
  builder knows how to query.
- `condition` (JSON) — JSON-logic condition that gates rendering.
- `css` / `css_mobile` — extra CSS classes for the wrapper.

#### `sample_points` field

The route data feeds in through one new internal field:

- `sample_points` (JSON, internal / `display = 0`) — the array of
  `[lat, lon, ele?, distanceFromStartM?]` tuples that drives the
  polyline + start/end markers. **Accepts either**:
  1. A hard-coded JSON array typed directly into the field
     (`[[47.1234, 8.5678], [47.1240, 8.5685], …]`).
  2. A `data_config`-driven interpolation that resolves to such
     an array — e.g. `{{sampled_points}}` after `data_config`
     loaded the corresponding column.
  3. A full GPX answer payload (`{ name, time, sampledPoints,
     … }`) — the renderer auto-extracts the `sampledPoints`
     array so you can interpolate a whole `gpx` question answer
     row without unwrapping it first.

#### What you get on the page

- A Leaflet container the full width of the section.
- An OpenStreetMap base layer (`https://{s}.tile.openstreetmap.org/…`).
- A blue polyline through all sample points (same colour /
  thickness as the GPX question preview).
- Start and End markers with tooltips.
- `fitBounds` framing of the route.

#### What you write in the CMS

Hardcoded points example (everything on the section, no
`data_config` needed):

```json
[[47.1234, 8.5678], [47.1240, 8.5685], [47.1255, 8.5700]]
```

Dynamic example with `data_config`:

- `data_config` queries the `route_uploads` data table and pulls
  the `gpx_route` column.
- `sample_points` is set to `{{gpx_route}}`.
- At render time the framework substitutes the full GPX answer
  object; the renderer extracts `sampledPoints` automatically.

#### Bundle / installation

- The style ships with its own JS + CSS at
  `server/component/style/gpxMap/js/gpx-map.js` and
  `server/component/style/gpxMap/css/gpx-map.css`. Both are
  picked up by `gulp/gulpfile.js` and bundled into
  `css/ext/survey-js.min.css` next to the existing GPX question
  styles.
- The map renderer reuses the **vendored Leaflet 1.9.4** assets
  already shipped with the plugin
  (`server/component/style/surveyJS/js/6_leaflet.js`,
  `server/component/style/surveyJS/css/leaflet.css`). No new CDN
  fetch or external dependency.
- The new style + its `sample_points` field are registered by
  `server/db/v1.5.0.sql`.

### GPX question — UX polish

Follow-up to the v1.4.11 GPX question release based on designer
feedback. No data-contract changes — surveys created on v1.4.11
continue to load and submit identically; only the on-screen
presentation of the question changes.

- **Map takes the full row width; stats stack underneath.** The
  preview layout switched from a two-column "map left / stats
  right" grid to a single column with the Leaflet map on top and
  the metadata table below. The map is now ~2× wider on a typical
  question card, which makes the route polyline easier to inspect,
  and the stats table no longer fights the map for horizontal
  space on narrow screens.
- **Time row displays the date only (`DD-MM-YYYY`).** The GPX
  metadata `<time>` is typically a full ISO timestamp such as
  `2024-09-29T13:42:00Z`, which truncated awkwardly in the stats
  table. The stats panel now renders just the date portion
  (`29-09-2024`). **The persisted answer is unchanged** — the
  question's `value.time` still stores the full original string so
  analysts retain the time-of-day, timezone and seconds.
- **Action buttons match the SurveyJS theme + carry inline icons.**
  "Choose GPX file" and "Clear" now render with an inline SVG icon
  alongside their label and pick up colour, font and spacing from
  the active SurveyJS DefaultV2 theme variables
  (`--sjs-primary-backcolor`, `--sjs-special-red`, `--sjs-base-unit`,
  …) instead of the previous hand-tuned palette. The buttons read
  visually as part of the surrounding question rather than a
  bolted-on custom widget.
- **Button labels are translatable per locale.** Two new
  `isLocalizable: true` properties surface on every GPX question:
    - `chooseFileButtonText` — visible label + tooltip on the
      upload button.
    - `clearButtonText` — visible label + tooltip on the clear
      button.
  Both appear in the Creator's Translation tab next to `title` /
  `description`, so designers can fill in per-locale wording
  (`{ "default": "Choose GPX file", "de": "GPX-Datei wählen", … }`)
  without touching code. When the properties are left blank a
  built-in fallback table (en, de, fr, it) supplies a translated
  default keyed off `survey.locale`; an empty locale or one with
  no built-in entry falls back to English.
- **Live locale switching.** When the host page swaps
  `survey.locale` at runtime (e.g. a language picker on a
  multilingual survey) the button labels and tooltips update in
  place — no need to re-render the question.

## v1.4.11

### New: GPX question type

A new standalone SurveyJS custom question type called **GPX Route**
(toolbox label: *GPX Route*, type: `gpx`) for collecting hike / bike
route uploads in surveys. Pick it from the Creator toolbox like any
other question type.

#### What you can configure

In the question's property panel, under the **General** category:

- **Sampled point count** (`sampledPointCount`, default 100, min 2) —
  number of evenly-spaced points kept when downsampling the route for
  storage and preview. The full original `<trkpt>` count is recorded
  separately in the answer as `pointCountOriginal` so dashboards can
  still tell how detailed the source file was.

The standard SurveyJS title / required / visibility / logic properties
all apply. `defaultValue` and `correctAnswer` are hidden because the
answer is auto-generated from the uploaded file.

#### What participants experience

- A **Choose GPX file** button accepts a single `.gpx` upload. Files
  with any other extension are rejected client-side.
- The browser parses the GPX with `DOMParser`, flattens every
  `<trkpt>` across all `<trk>`/`<trkseg>` sections, and computes the
  total distance (haversine), elevation gain/loss, and hiking / biking
  duration estimates.
- An **OpenStreetMap basemap** preview renders immediately: a polyline
  through the sampled points, plus Start / End markers, with
  `fitBounds` framing the whole route.
- A summary panel shows the computed stats next to the map.
- A **Clear** button removes the parsed answer, the uploaded-file
  reference, and deletes the previously-uploaded `.gpx` from disk via
  a new safe backend action.
- Replacing the file deletes the previously-uploaded `.gpx` and
  uploads the new one before updating the answer.

#### What gets stored as the answer

The question fills **two fields** in the survey response:

1. The **main answer field** (`name` / `valueName`) stores the parsed
   route payload:

   ```json
   {
     "name": "Route name or null",
     "time": "metadata time or null",
     "totalDistanceKm": 12.34,
     "elevationGainM": 456,
     "elevationLossM": 321,
     "estimatedHikingTimeHours": 4.1,
     "estimatedBikingTimeHours": 1.8,
     "start": { "lat": 0, "lon": 0, "ele": 0, "distanceFromStartM": 0 },
     "end":   { "lat": 0, "lon": 0, "ele": 0, "distanceFromStartM": 12345 },
     "pointCountOriginal": 987,
     "sampledPointCount": 100,
     "sampledPoints": [[47.1, 8.5, 512, 0], ...]
   }
   ```

2. The **sibling file field** `<effectiveAnswerName>_file` (where
   `effectiveAnswerName` is `valueName` when set, otherwise `name`)
   stores upload-file metadata in the same shape SurveyJS' generic
   file question uses, so existing dashboard / review code renders it
   without any special-casing:

   ```json
   [
     {
       "name": "my-route.gpx",
       "type": "application/gpx+xml",
       "content": "?file_path=upload/<survey>/<response>/<code>/<question>/<file>"
     }
   ]
   ```

The dashboard table now renders any tabulator column whose field name
ends in `_file` as a clickable link to the stored file (`?file_path=…`
served through the existing download endpoint, with a new MIME mapping
of `.gpx → application/gpx+xml`).

#### Bundle / installation

- Re-run the plugin's gulp (`server/plugins/sh-shp-survey_js/gulp/`,
  `npx gulp`) to regenerate `css/ext/survey-js.min.css`. The Leaflet
  vendor CSS is **excluded** from the bundle and loaded standalone so
  its `url(images/...)` references resolve correctly relative to its
  on-disk location.
- Hard-refresh the Creator after pulling (Ctrl+Shift+R) to drop
  cached bundles.
- **No SQL migration required** — the question is implemented entirely
  in JS / CSS / controller code and stores its configuration inside
  the survey JSON, with answers persisted via the existing
  `user_input` pipeline.
- Vendored assets (`server/component/style/surveyJS/js/6_leaflet.js`,
  `.../css/leaflet.css`, `.../css/images/*`) are committed alongside
  the plugin — no CDN or external download required at runtime.

#### Where to read more

- [`docs/GPX_QUESTION.md`](docs/GPX_QUESTION.md) — full feature
  reference for the GPX question (property surface, value contract,
  upload / delete flow, CSP, dashboard link rendering).

## v1.4.10

### Improvements

- **Video question — auto-fit layout.** When you set only one of
  `videoHeight` or `videoWidth` (the common case for portrait phone
  clips that need a fixed height), the other dimension is now
  computed automatically from the video's natural aspect ratio, so
  you no longer get black pillarbox / letterbox bars unless you
  asked for them. Set both dimensions to keep the existing
  "stretch / letterbox" behaviour (designer is in charge); set
  neither to keep the responsive defaults; set just one to get a
  perfectly fitting box.

- **Video question — clean separation between read-only and
  required.** The two flags are now fully independent levers:
    - **`readOnly: true`** (per-question, in the JSON) hides the
      native controls and auto-starts playback so the participant
      can see the video without interacting (a "watch only" UX).
      This is opt-in per question — survey-level `mode: "display"`
      review pages keep the controls visible and respect
      `autoStart` at face value, so participants reviewing past
      answers can replay any video at their own pace.
    - **`isRequired: true`** blocks Next / Complete until the video
      has been watched all the way through (or to the end of the
      configured segment). The gate applies even when the question
      is also read-only, so saved values carrying `watched: true`
      sail through review pages while a brand-new question on a
      fresh page is held until playback completes.
    - **Both** combine: no controls AND must-watch-to-advance.

### Bug fixes

- **Video question — "Video URL is required" alert no longer sticks
  after you fill in the URL.** Adding a brand-new video question to
  a survey shows a configuration banner reminding you to set
  `videoUrl`. Previously the banner stayed visible after you typed
  in the URL, until you re-opened the question; now it clears as
  soon as a valid URL is entered. The same fix also makes the
  cross-field timestamp banner (`startTimestamp >= endTimestamp`)
  clear live as you adjust either field.

See [`docs/VIDEO_SEGMENT.md`](docs/VIDEO_SEGMENT.md) for the full
sizing + read-only behaviour reference.

## v1.4.9

### Bug fixes

- **Video question — review mode (`mode: "display"`) no longer
  silently auto-plays and hides controls.** v1.4.8 keyed the
  hide-controls + force-auto-start behaviour off the question's
  `isReadOnly` flag alone, which surprised designers using
  `survey.mode = "display"` to render past answers — that mode makes
  every question read-only, so every video on every review screen
  was starting on its own with no controls. The supervised-viewing
  UX is now keyed off **`isReadOnly` AND `isRequired` together**.
  Pure read-only (review mode, or a single read-only-but-not-
  required question) keeps the native controls visible, does NOT
  auto-start, and the required-watch hooks bow out entirely when
  `survey.mode === "display"` so review pages stay free to navigate.

- **Video question — Read-only + Required no longer skippable.**
  Previously, marking a video question as both `isReadOnly: true`
  and `isRequired: true` did NOT actually block the survey's Next /
  Complete buttons — participants could click straight through
  without watching. The required-watch validator was being silently
  skipped because SurveyJS' built-in `Question.hasErrors()` returns
  early for read-only questions, bypassing our per-question hook.
  Fixed by adding two extra survey-level hooks
  (`onCurrentPageChanging` and `onCompleting`) that check video
  questions explicitly, regardless of their read-only state, and
  block forward / complete actions until the video has been watched
  to the end of the configured segment (or to the file's natural
  end if no `endTimestamp` is set). Backward navigation is still
  allowed mid-watch.

- **Video question — playback data still recorded in supervised
  viewing.** Confirmed and documented: when the player's controls
  are hidden (supervised viewing), the widget continues to record
  the full playback metadata in the question's value (`watched`,
  `currentTime`, `watchedSeconds`, `percentWatched`, `startedAt`,
  `lastUpdatedAt`, `lastEvent`, `completedAt`, etc.). The
  read-only flag affects only the player's UI, not the
  data-recording path. No designer action required — the data
  captures itself.

See [`docs/VIDEO_SEGMENT.md → Read-only and required: two independent levers`](docs/VIDEO_SEGMENT.md#read-only-and-required-two-independent-levers)
for the full description and copy-paste-ready survey JSON for each
combination.

## v1.4.8

### New: video question type

A new SurveyJS question type called **Video** (toolbox label: *Video*,
icon: video camera) for embedding video content in surveys. Pick it
from the Creator toolbox like any other question type.

#### What you can configure

In the question's property panel, under the **General** category:

- **Video URL** — the video to play. Accepts:
  - Absolute URLs (`https://example.com/clip.mp4`)
  - SelfHelp-relative paths starting with `/` (`/assets/intro.mp4`) —
    automatically resolved against your CMS base path
  - `data:` and `blob:` URLs
- **Start timestamp / End timestamp** (both optional, in seconds) —
  restrict playback to a specific segment. Leave either or both blank
  to play the whole file. Seeking outside the segment is silently
  clamped back inside.
- **Auto-start playback when the question is shown** — begins playback
  automatically when the participant arrives on the question. Useful
  for one-video-per-page surveys.
- **Required-watch alert** — translatable message shown when the
  question is required and the participant tries to advance before
  finishing the video. Open the Creator's **Translation** tab to fill
  in per-locale wording, or leave blank to inherit the built-in
  English / German / French / Italian default.

Under the **Layout** category:

- **Video fit** (`contain` / `cover` / `fill` / `none`, default
  `contain`) — how the bitmap fills the player box.
- **Video height / Video width** — any CSS-accepted value (`300px`,
  `50vh`, `100%`, etc.). Leave blank for sensible defaults.

Every property has inline help text right below the input in the
Creator, so designers can pick the right value without looking
anything up.

#### What participants experience

- The player respects the configured segment: playback starts at
  `Start timestamp`, can't be scrubbed before it, hard-stops at
  `End timestamp`, and replays restart from the start.
- When the question is set to **Required**, the participant can't
  advance the survey until they've watched the segment all the way
  through. The "you must watch the whole video" alert is shown in
  whichever language the survey is in.
- When the question is set to **Read-only** (review / forced-watch
  display): the player's controls are hidden, and the video
  auto-starts on its own so the participant can watch but not
  scrub, pause, or skip. **Read-only + Required is the canonical
  "supervised viewing" recipe** — the participant must watch to
  completion, with no way to skip ahead, before they can continue.

#### What gets stored as the answer

The question's value is a structured object that updates continuously
as the participant interacts with the player — not just when they
finish. So even a survey submitted mid-playback has a meaningful
record of where the participant got to:

- `watched` — `true` once they've reached the end of the segment.
- `currentTime`, `startedAt`, `lastUpdatedAt`, `lastEvent` — last
  observed playback position and timing.
- `watchedSeconds`, `percentWatched` — actual viewing time, ignoring
  seeks.
- `duration`, `startTimestamp`, `endTimestamp` — echoed configuration
  for audit.

#### Bundle / installation

- Re-run the plugin's gulp (`server/plugins/sh-shp-survey_js/gulp/`,
  `npx gulp`) to regenerate `js/ext/surveyjs.min.js` and
  `css/ext/survey-js.min.css`. This is a separate gulp from the root
  SelfHelp gulp.
- Hard-refresh the Creator after pulling (Ctrl+Shift+R) to drop
  cached bundles.
- No SQL migration required — the question is implemented entirely in
  JS / CSS and stores its configuration inside the survey JSON.

#### Where to read more

- [`docs/VIDEO_SEGMENT.md`](docs/VIDEO_SEGMENT.md) — full feature
  reference for the video question (every property, every behaviour,
  the read-only + required recipe, the value schema, troubleshooting).
- [`docs/SURVEY_USAGE.md`](docs/SURVEY_USAGE.md) — how the new
  question fits into a SelfHelp survey end-to-end (locale wiring,
  base-path resolution, autoplay caveats).
- [`docs/examples/video-segment-example.json`](docs/examples/video-segment-example.json)
  — copy-paste-ready survey JSON covering the common patterns.

## v1.4.7
### Bugfix
- Fixed an error that prevented opening a finished survey for editing (e.g. `/gfs-survey/<record_id>`). The page now loads without throwing an auto-save error.
- Fixed previously-saved answers not showing when re-opening a finished survey in edit mode; the form now restores the saved data and opens on the first page as expected.
- Fixed special characters in saved survey data being mangled in the page HTML, which could corrupt the restored answers.

## v1.4.6
### Bugfix
- Fixed Table of Contents (TOC) navigation so that clicking any page in the TOC jumps directly to that page instead of advancing only one page at a time for forward navigation
  - Root cause: SurveyJS v1.9.x internally steps through pages one at a time for forward navigation; any synchronous `setValue` calls during the `onCurrentPageChanged` event interrupted this stepping loop
  - Solution: Deferred all `setValue` and save operations in `onCurrentPageChanged` via `setTimeout` so the internal navigation loop completes before survey data is modified
  - Removed the `onCurrentPageChanging` handler entirely (no longer needed) to avoid triggering the page-stepping mechanism
  - Backward navigation, Next/Back button navigation, and data saving on page change all continue to work correctly

## v1.4.5
### Bugfix
- Fixed session expiration handling during survey editing
  - Users can now continue working after session expiry without losing changes
  - Added proper JSON responses for AJAX auto-save and publish operations
  - Improved error detection for authentication failures with user notification
  - Consistent modal alerts with automatic page reload on errors

## v1.4.4
### Bugfix
 - properly load special characters in SurveyJs in dynamic panel

## v1.4.3
### Bugfix
 - Fixed HTML editing for HTML questions by restricting Quill editor to text properties only

## v1.4.2
### Bugfix
- load in edit mode only if there are parameters expecting to pass the record id

## v1.4.1

### New Features
- [Issue #18](https://github.com/humdek-unibe-ch/sh-selfhelp_app/issues/18): Add `rich-text-editor` question type based on `Quill` editor

## v1.4.0 (Requires SelfHelp v7.3.1+)

### New Features
- **Edit Mode**: Load surveys in edit mode
- **Access Control**: Added `own_entries_only` to style `surveyJS`
  - When enabled, users can edit only their own responses
  - When disabled, users can edit foreign responses if they have access
- **Dynamic Dropdown Values**: Load values from RESTful service
  - Page Configuration: Use format `/survey-js/[v:data]?` where `data` is the variable name
  - Data must be in JSON format (do not use scope in data config)
  - In SurveyJS, configure under "Choices from RESTful service"
  - Set URL pattern: `your-domain.com/survey-js/TableName` (e.g., `test.com/survey-js/Task`)
  - Configure "values" and "display text" columns
- **Edit Mode Navigation**: Always start from page `0` when survey is in "finished" status
- **Dynamic Content**: Added `dynamic_replacement` field
  - Copy survey JSON into this field and use mapper for complex dynamic replacements
  - Takes priority over dropdown-selected survey when filled
- **Page Navigation**: Added `resetOnBack` property for SurveyJS Pages
  - When enabled, all answers on a page will be cleared when users navigate back to it
- **Build System**: Adjusted `gulpfile.js` to work with `gulp` v4 and removed `run-sequence`

### Bugfix
- Fixed the survey completion check for `once_per_user` and `once_per_schedule` options

## v1.3.11

### Bugfix
- [Issue #28](https://github.com/humdek-unibe-ch/sh-selfhelp_app/issues/28): Improved survey data merging
- Default values are now preserved when not explicitly set by the user

## v1.3.10

### Bugfix
- Improved UI updates after `publish` action
- Modified survey transmission format: Now sent as string instead of JSON object
- Prevents creation of multiple `input_vars` entries

## v1.3.9

### Bugfix
- Fixed dynamic values loading

## v1.3.8

### Bugfix
- Properly configured `csp` rules for voice recording functionality

## v1.3.7

### New Features
- [Issue #19] Added voice record question type
- Implemented dashboard support for voice recording questions

## v1.3.6 (Requires SelfHelp v7.0.0+)

### New Features
- Added compatibility with `user_input` refactoring from SelfHelp v7.0.0
- Automated dataTables integration:
  - New surveys are automatically added to dataTables
  - Survey `title` is used as `displayName` for dataTables
- [Issue #10] Removed `user_name` from `dashboard`

### Bugfix
- Added validation to check for selected survey in style before saving
- Prevented survey saving in CMS mode
- Fixed survey name display in dashboard

## v1.3.5

### Bugfix
- Fixed handling of `Boolean` JSON fields from SurveyJS creator to database

## v1.3.4

### Bugfix
- Prevented survey loading in CMS

## v1.3.3

### Bugfix
- Added validation for uploadTable existence before attempting to get last_response
- Improved handling of multiple surveys on the same page

## v1.3.2

### Bugfix
- [Issue #15] Removed local survey state storage - now retrieved from database
- [Issue #14] Implemented database save verification before page navigation
- Added alerts when data is not properly saved

## v1.3.1

### Bugfix
- Fixed survey active status detection when start time and end time are specified

## v1.3.0

### New Features
- Added `debug` field to style `surveyJS`

### Bugfix
- Fixed `entry_record` loading in `surveyJS`

## v1.2.6

### Bugfix
- Fixed survey completion check in CMS edit mode
- [Issue #12] Improved `once_per_scheduled` verification

## v1.2.5

### Bugfix
- Improved calculation of survey active status based on start/end times

## v1.2.4

### Bugfix
- Fixed loading path for minified files

## v1.2.3

### New Features
- Implemented plugin version loading using `BaseHook` class

## v1.2.2

### Improvements
- Added `uopz_allow_exit` when returning `json`
- Fixed relative paths for file uploads to work on both `windows` and `linux`

## v1.2.1

### Improvements
- Updated `SurveyJs` from `v1.9.85` to `v1.9.124`
- Enhanced file upload handling:
  - For questions with `storeDataAsText: false`, files are saved to server
  - Files stored in `/upload` folder with structure: `/survey_id/response_id/user_code/question_name/`
  - Files named as: `[survey_id][response_id][user_code][question_name]image_name`

## v1.2.0 (Requires SelfHelp 6.6.0)

### Changes
- Removed field `jquery_builder_json`
- [Issue #1] Added `timeout` field in style `surveyJS`
  - Starts new survey if timeout period has passed since survey start
- [Issue #4] Implemented comprehensive metadata collection:
  - `start_time`, `end_time`, `duration`, `pages`, `user_agent`, etc.

## v1.1.0

### New Features
- Added Content Security Policy (CSP) rules for pages containing SurveyJS

## v1.0.4

### New Features
- Added extra CSP rules for specific pages:
  - `moduleSurveyJSMode`
  - `moduleSurveyJSDashboard`

## v1.0.3

### Bug fix
- Added [`uopz_allow_exit(true)`](https://www.php.net/manual/en/function.uopz-allow-exit.php)

## v1.0.2

### Bug fix
- Fixed DB script v1.0.0
- Fixed capital letters for `Dashboard` and `Version` modules

## v1.0.1

### Bug fix
- Fixed PHP initialization variable checks

## v1.0.0

### New Features
- Initial release with core functionality:
  - SurveyJS related styles and components
  - Survey JS Creator
  - Survey JS Dashboard
  - Survey JS Versioning
  - Survey JS Style
