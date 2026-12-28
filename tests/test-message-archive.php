<?php

define('ABSPATH', __DIR__);
require __DIR__ . '/../includes/class-jas-sp-shortcodes.php';

function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = false) { $GLOBALS['options'][$key] = $value; }
function wp_remote_get($url, $args) {
    parse_str(parse_url($url, PHP_URL_QUERY), $GLOBALS['request_query']);
    expect('test-token', $args['headers']['x-jas-bot-token']);
    return $GLOBALS['response'];
}
function wp_remote_retrieve_response_code($response) { return 200; }
function wp_remote_retrieve_body($response) { return json_encode($response); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($text, $domain = '') { return $text; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return strtolower($value); }
function esc_url_raw($value) { return $value; }
function untrailingslashit($value) { return rtrim($value, '/'); }
function wp_check_invalid_utf8($value) { return $value; }
function wp_json_encode($value) { return json_encode($value); }
function current_time($type) { return '2026-05-04 00:00:00'; }
function add_query_arg($query, $url) { return $url . '?' . http_build_query($query); }

class WP_Error {
    public $code;
    public function __construct($code, $message) { $this->code = $code; }
}

class Archive_Test_DB {
    public $prefix = 'wp_';
    public $rows = array();
    public $fail = false;
    public function prepare($sql, $id) { return $id; }
    public function get_row($id) { return isset($this->rows[$id]) ? (object) $this->rows[$id] : null; }
    public function insert($table, $data) {
        if ($this->fail) { return false; }
        $this->rows[$data['discord_message_id']] = $data;
        return 1;
    }
    public function update($table, $data, $where) {
        if ($this->fail) { return false; }
        $id = $where['discord_message_id'];
        $this->rows[$id] = array_replace($this->rows[$id], $data);
        return 1;
    }
}

function expect($expected, $actual) {
    if ($expected !== $actual) {
        throw new RuntimeException(var_export(array('expected' => $expected, 'actual' => $actual), true));
    }
}

$options = array('jas_sp_bot_api_url' => 'https://example.test', 'jas_sp_bot_api_token' => 'test-token');
$wpdb = new Archive_Test_DB();
$record = array('messageId' => '123', 'channelId' => '456', 'authorId' => '789', 'postedAt' => '2026-05-01T00:00:00Z');
$response = array('records' => array($record + array('messageContent' => "Example <tag>\nline 2")), 'archiveId' => 'test-archive', 'nextCursor' => 7, 'hasMore' => true);
expect(1, JAS_SP_Shortcodes::sync_message_index_from_bot()['imported']);
expect('0', $request_query['after']);
expect(7, $options['jas_sp_message_archive_cursor']['position']);
expect("Example <tag>\nline 2", $wpdb->rows[123]['message_content']);

$response['records'] = array($record + array(
    'messageContent' => 'edited',
    'editedAt' => '2026-05-02T12:34:56Z',
    'deletedAt' => '2026-05-03T02:00:00Z',
    'revisions' => array(array('at' => '2026-05-01T00:00:00Z', 'content' => 'previous')),
));
$response['nextCursor'] = 8;
JAS_SP_Shortcodes::sync_message_index_from_bot();
expect('7', $request_query['after']);
expect('test-archive', $request_query['archive_id']);
expect('edited', $wpdb->rows[123]['message_content']);
expect('2026-05-03 02:00:00', $wpdb->rows[123]['deleted_at']);
expect('previous', json_decode($wpdb->rows[123]['message_revisions'], true)[0]['content']);

$response = array('records' => array($record + array('messageContent' => 'older')));
JAS_SP_Shortcodes::sync_message_index_from_bot(array('789'));
expect(false, isset($request_query['after']));
expect('edited', $wpdb->rows[123]['message_content']);
expect('2026-05-03 02:00:00', $wpdb->rows[123]['deleted_at']);
expect(8, $options['jas_sp_message_archive_cursor']['position']);

$wpdb->fail = true;
$response = array('records' => array($record), 'archiveId' => 'test-archive', 'nextCursor' => 9);
expect('message_index_write_failed', JAS_SP_Shortcodes::sync_message_index_from_bot()->code);
expect(8, $options['jas_sp_message_archive_cursor']['position']);
echo "WordPress message archive tests passed.\n";
