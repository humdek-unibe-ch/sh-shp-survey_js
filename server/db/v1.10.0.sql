-- =====================================================
-- SurveyJS plugin v1.10.0
-- GPX download, map layers, hiking Faustregel, no HEIC uploads.
-- Requires v1.9.0. Clear the SelfHelp cache afterwards.
-- =====================================================

START TRANSACTION;

INSERT IGNORE INTO `fields` (`id`, `name`, `id_type`, `display`)
VALUES (NULL, 'default_map_layer', get_field_type_id('text'), '0');

INSERT IGNORE INTO `styles_fields` (`id_styles`, `id_fields`, `default_value`, `help`)
VALUES (
    get_style_id('gpxMap'),
    get_field_id('default_map_layer'),
    'osm',
    'Basemap that loads first: osm, swisstopo or satellite. The viewer can switch layers. Display only.'
);

-- Bump the plugin version LAST so a failed statement never marks this version installed.
UPDATE `plugins`
SET version = 'v1.10.0'
WHERE `name` = 'survey-js';

COMMIT;
