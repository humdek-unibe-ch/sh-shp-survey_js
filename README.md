# SelfHelp Plugin - SurveyJS Integration

A comprehensive SelfHelp plugin that integrates [SurveyJS](https://surveyjs.io) functionality into your SelfHelp platform, providing advanced survey creation, management, and data collection capabilities.

## Overview

This plugin enables you to create, customize, and manage interactive surveys using the powerful SurveyJS library. It includes features for survey creation, versioning, response collection, and data visualization through a dashboard interface.

## Requirements

- SelfHelp v7.3.1+ (for full functionality)
- MySQL database with adequate `max_allowed_packet` size (recommended >1MB for file uploads)
- A valid [SurveyJS Creator license](https://surveyjs.io/pricing) for teams using the survey builder in production, as this plugin integrates and depends on the SurveyJS Creator library

## Licensing Note

This plugin is built on top of the [SurveyJS Creator](https://surveyjs.io/survey-creator) library. If you plan to create, edit, or manage surveys with the integrated creator interface, please make sure you have the appropriate SurveyJS Creator license for your project and usage model.

For current licensing details and plan options, refer to the official SurveyJS pricing page:
- [SurveyJS Pricing and Licensing](https://surveyjs.io/pricing)

## Installation

1. Download the code into the `server/plugins` folder
2. Checkout the latest version
3. Execute all `.sql` scripts in the DB folder in their version order
4. If using file uploads in surveys, adjust the `max_allowed_packet` size in your MySQL .ini file (default is 1MB)

## Key Features

### Survey Creation and Management
- Built-in SurveyJS Creator interface
- Survey versioning system
- Survey activation scheduling with start/end times
- Auto-save functionality with configurable intervals
- File upload support (including voice recordings)
- PDF export capability

### Custom Question Types
- **Rich Text Editor** (`quill`): Markdown/HTML rich text input.
- **GPX Route** (`gpx`, since v1.4.11): standalone custom question that
  accepts a single `.gpx` track file, parses it client-side, renders a
  Leaflet + OpenStreetMap route preview with start / end markers, and
  saves both the parsed payload and the uploaded raw file. The main
  answer field stores a structured payload (`totalDistanceKm`,
  `elevationGainM`/`elevationLossM`, hiking / biking duration
  estimates, `start` / `end`, `sampledPoints`); an auto-generated
  sibling `<answer>_file` field stores upload metadata so the
  dashboard renders a clickable GPX link. Configurable
  `sampledPointCount` (default 100, min 2) controls the downsampled
  point set used for both storage and preview. `allowDownload`
  (default false) shows a download button for the original `.gpx`
  when the sibling `_file` metadata is present, including on
  read-only / display surveys. Leaflet is vendored locally, no CDN.
  See [`docs/GPX_QUESTION.md`](docs/GPX_QUESTION.md).
- **Video** (`video`, since v1.4.8): standalone custom question that
  plays an HTML5 video. The URL is in the `videoUrl` property —
  root-relative paths such as `/assets/video.mp4` are resolved against
  the PHP `BASE_PATH` constant, both at runtime and in the Survey
  Creator preview. Drag-and-drop and direct file upload are disabled
  by design — only URLs are accepted.

  `startTimestamp` and `endTimestamp` (seconds) are **optional**, with
  no defaults — leaving them blank in the property panel means "play
  the whole file". Set them to enforce a sub-segment: with both set
  the segment is seek-clamped at both ends, hard-paused at
  `endTimestamp`, and replays snap back to `startTimestamp`. Either
  side can be set on its own to skip an intro or cap a trailer.
  `endTimestamp === 0` is treated the same as "not set" so the
  property-panel's number editor displaying a blank field as `0`
  doesn't surface a spurious validation error. The widget
  continuously persists a structured snapshot of playback state to
  the question's value (last position, watched seconds, percent
  watched, start / last-update / completion timestamps, last event).
  Optional `videoFit` / `videoHeight` / `videoWidth` properties are
  applied directly to the `<video>` element. Useful both for plain
  "watch this video" prompts and for "watch this excerpt and answer"
  workflows. See [`docs/VIDEO_SEGMENT.md`](docs/VIDEO_SEGMENT.md).

### Standalone SelfHelp styles
- **`gpxMap`** (since v1.5.0): renders a Leaflet / OpenStreetMap
  preview from a list of GPX sample points, **outside** the
  SurveyJS runtime. Drop the style onto any page or section to
  display a saved route — on a profile page, a dashboard card, a
  PDF preview, anywhere the SelfHelp CMS renders sections. Default
  internal fields (`debug`, `data_config`, `condition`, `css`,
  `css_mobile`) come standard; a new `sample_points` JSON field
  drives the polyline + start / end markers. The field accepts a
  bare `[[lat, lon], …]` array, a full `gpx` question answer
  object (auto-extracts `sampledPoints`), or a
  `data_config`-driven `{{var}}` interpolation that resolves to
  either. Reuses the vendored Leaflet 1.9.4 bundle that already
  ships with the plugin — no new CDN or external dependency.

### Response Collection
- Comprehensive metadata collection (start/end times, duration, user agent, etc.)
- Timeout settings for survey sessions
- Configurable access controls (own_entries_only mode)
- Edit mode for existing responses
- `update_based_on`: names the column that identifies a response row. Empty (the default) keys rows on the generated `response_id`, one row per submission. Set to a column name and the survey updates the row already holding that value, so several components sharing a `survey_generated_id` build one row together. A key matching no row falls back to the default rather than inserting.

  Which row is *loaded* follows the same key:

  | `update_based_on` | key in the url | row restored |
  | --- | --- | --- |
  | empty | — | the newest row for the session |
  | set | present | the row holding that value |
  | set | absent | none; the survey starts empty |

  The last case matters because the key is itself a survey field: restoring
  another participant's row would hand over their key, and the save would then
  join it. Guests share one user id, so `own_entries_only` isolates nobody and
  "newest row for the session" means whoever answered last — which is why a
  study with guest participants should key on something the url carries.

  A row already marked `finished` is never joined. Revisiting a completed
  survey opens a row of its own instead of turning the original back to
  `updated` and replacing its answers. An export can therefore hold more than
  one row per key, so analysis should select on `trigger_type = 'finished'`
  rather than assume one row per participant.
- `url_params`: passes the URL's parameters to the survey, each stored as `extra_param_<name>`. Both route parameters and the query string are read; a query parameter wins on a name clash.
- `auto_session_key`: for guest studies with one shared invite link. On first open the client appends a unique `?sid=…` (the `response_id`), stores `extra_param_sid`, and keys the row on that value so guests do not resume each other. Leave `update_based_on` empty when using this; refresh with `?sid=` continues the same draft.

### Page Navigation Control
- Reset answers when returning to previous pages (resetOnBack property)
- Redirect options after survey completion

### Dynamic Content

#### Dynamic Dropdown Values from RESTful Service

To load dropdown values dynamically from a RESTful service:

1. **Page Configuration**
   - Create a survey page using the advanced format: `/survey-js/[v:data]`
   - Replace `data` with your variable name for data retrieval
   - The service must return data in JSON format
   - Important: Do not use scope in the data configuration

2. **SurveyJS Configuration**
   - In your dropdown question settings, find "Choices from RESTful service"
   - Set the URL pattern: `your-domain.com/survey-js/TableName`
     - Example: `test.com/survey-js/Task` (where `Task` is your table name)
   - Configure the dropdown fields:
     - "values": Select the column to use as option values
     - "display text": Select the column to show as readable text

#### Dynamic Survey JSON Replacement

The `dynamic_replacement` feature allows complex dynamic content in your surveys:

1. **How it Works**
   - Copy your survey JSON into the `dynamic_replacement` field
   - Use the mapper to define dynamic replacements
   - If this field contains content, it takes priority over the dropdown-selected survey

2. **Usage**
   - When empty: System uses the survey selected in the dropdown
   - When filled: System uses this JSON with mapped replacements
   - Useful for surveys needing complex dynamic content or customization

### Response Limitations
- Configure surveys to be completed once per user
- Configure surveys to be completed once per schedule

## Dashboard

The plugin includes a comprehensive dashboard for viewing and analyzing survey responses, including:
- Response filtering and sorting
- Data visualization
- Export capabilities

## Uploaded files

A `file` question added in the Creator uploads its files (`storeDataAsText: false`, since v1.9.0).
The files are stored under `upload/<survey>/<response_id>/<user_code>/<question>/` in the plugin
folder, and the answer holds `{"name", "type", "content": "?file_path=upload/..."}`.

`?file_path=…` is a relative link and works on any page: the dashboard, the survey itself and any CMS
page that shows the answer, e.g. `<img src="{{content}}">` inside a `loop` over the answer.
A file is served only to a logged-in user who owns the response or has select access on the
`moduleSurveyJSDashboard` page. Give a researcher group that page access to let it see all files.
The web server must deny direct access to `server/` (see `server/apache.default.conf` in SelfHelp).

## Documentation

- [Survey usage guide](docs/SURVEY_USAGE.md) — how to create/configure/test surveys in SelfHelp.
- [Video question type](docs/VIDEO_SEGMENT.md) — properties, playback rules, validation and examples.
- [GPX question type](docs/GPX_QUESTION.md) — properties, value contract, upload / delete flow, map preview.
- [`docs/examples/video-segment-example.json`](docs/examples/video-segment-example.json) — minimal SurveyJS JSON using the video question.
