<?php

define('ABSPATH', __DIR__);
define('ARRAY_A', 1);
require __DIR__ . '/../includes/class-jas-sp-points.php';

function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return strtolower($value); }
function current_time($type) { return '2026-12-28 01:00:00'; }
function is_wp_error($value) { return $value instanceof WP_Error; }

class WP_Error {
    public $code;
    public function __construct($code, $message) { $this->code = $code; }
}

class Recovery_Test_DB {
    public $prefix = 'wp_';
    public $profile = array('points' => 25, 'total_points' => 25, 'lifetime_points' => 40, 'points_redeemed' => 15);
    public $ledger = array();
    public $fail = false;
    private $snapshot;
    public function query($sql) {
        if ($sql === 'START TRANSACTION') { $this->snapshot = array($this->profile, $this->ledger); }
        if ($sql === 'ROLLBACK') { list($this->profile, $this->ledger) = $this->snapshot; }
        return 1;
    }
    public function prepare($sql, $value) { return array($sql, $value); }
    public function get_row($query, $format) {
        expect(true, strpos($query[0], 'FOR UPDATE') !== false);
        return $this->profile;
    }
    public function get_var($query) { return isset($this->ledger[$query[1]]) ? 1 : null; }
    public function update($table, $data, $where) {
        $this->profile = array_replace($this->profile, $data);
        return 1;
    }
    public function insert($table, $data) {
        if ($this->fail || isset($this->ledger[$data['recovery_key']])) { return false; }
        $this->ledger[$data['recovery_key']] = $data;
        return 1;
    }
}

function expect($expected, $actual) {
    if ($expected !== $actual) { throw new RuntimeException(var_export(array($expected, $actual), true)); }
}

$wpdb = new Recovery_Test_DB();
$award = array('key' => 'rule:post:message', 'userId' => '123', 'amount' => 10, 'reason' => 'Activity');
expect(35, JAS_SP_Points::apply_recovery($award, '456')['total_points']);
expect(50, $wpdb->profile['lifetime_points']);
expect(15, $wpdb->profile['points_redeemed']);
expect('Recovery: Activity', array_values($wpdb->ledger)[0]['reason']);
expect(true, JAS_SP_Points::apply_recovery($award, '456')['duplicate']);
expect(35, $wpdb->profile['total_points']);
expect(1, count($wpdb->ledger));
$award['key'] = 'other-rule:post:message';
$wpdb->fail = true;
expect('points_storage', JAS_SP_Points::apply_recovery($award, '456')->code);
expect(35, $wpdb->profile['total_points']);
$wpdb->fail = false;
expect(45, JAS_SP_Points::apply_recovery($award, '456')['total_points']);
echo "WordPress point recovery tests passed.\n";
