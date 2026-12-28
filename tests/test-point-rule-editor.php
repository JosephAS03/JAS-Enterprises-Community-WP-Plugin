<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../includes/class-jas-sp-shortcodes.php';

function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function wp_generate_uuid4() { return 'new-test-id'; }

function expect_value($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

expect_value(array(), JAS_SP_Shortcodes::get_point_rules_for_display(), 'No sample rules on a fresh install.');
$GLOBALS['options']['jas_sp_point_rules'] = '[{"id":"retained-id","label":"Old rule name","amount":10}]';

$_POST = array(
    'point_rules_complete' => '1',
    'point_rule_id' => array(3 => 'retained-id', 4 => 'retained-id'),
    'point_rule_label' => array(3 => 'Renamed rule', 4 => 'New rule'),
    'point_rule_amount' => array(3 => 20, 4 => 5),
    'point_rule_event_type' => array(3 => 'weekly_post_days', 4 => 'post'),
    'point_rule_threshold_days' => array(3 => 3),
    'point_rule_channel_ids' => array(3 => '123, 456'),
    'point_rule_enabled' => array(3 => 'on'),
);
$rules = JAS_SP_Shortcodes::build_point_rules_from_post();
expect_value('retained-id', $rules[0]['id'], 'An edited rule keeps its ID.');
expect_value('new-test-id', $rules[1]['id'], 'A new rule cannot reuse an existing ID.');
expect_value('weekly_post_days', $rules[0]['event_type'], 'Weekly post-days event is retained.');
expect_value(3, $rules[0]['threshold_days'], 'Distinct day count is retained.');
expect_value(array('123', '456'), $rules[0]['channel_ids'], 'Channel exclusions are preserved.');
expect_value(false, $rules[1]['enabled'], 'An unchecked rule stays disabled.');

$_POST['point_rule_amount'][4] = 0;
expect_value(null, JAS_SP_Shortcodes::build_point_rules_from_post(), 'Incomplete rows reject the save.');
$_POST = array();
expect_value(null, JAS_SP_Shortcodes::build_point_rules_from_post(), 'A truncated submission is rejected.');
$_POST = array('point_rules_complete' => '1');
expect_value(array(), JAS_SP_Shortcodes::build_point_rules_from_post(), 'Removing the last rule is accepted.');

echo "Point rule editor tests passed.\n";
