<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_REST
{
    public static function init()
    {
        add_action('rest_api_init', array(__CLASS__, 'routes'));
    }

    public static function routes()
    {
        register_rest_route('jas/v1', '/profiles/(?P<discord_user_id>[0-9]+)', array(
            array('methods' => 'GET', 'callback' => array(__CLASS__, 'get_profile'), 'permission_callback' => array(__CLASS__, 'auth')),
            array('methods' => 'POST', 'callback' => array(__CLASS__, 'upsert_profile'), 'permission_callback' => array(__CLASS__, 'auth')),
        ));

        register_rest_route('jas/v1', '/points', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'points'),
            'permission_callback' => array(__CLASS__, 'auth'),
        ));

        register_rest_route('jas/v1', '/role-groups', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'role_groups'),
            'permission_callback' => array(__CLASS__, 'auth'),
        ));

        register_rest_route('jas/v1', '/auto-rules', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'auto_rules'),
            'permission_callback' => array(__CLASS__, 'auth'),
        ));

        register_rest_route('jas/v1', '/join-defaults', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'join_defaults'),
            'permission_callback' => array(__CLASS__, 'auth'),
        ));

        register_rest_route('jas/v1', '/point-rules', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'point_rules'),
            'permission_callback' => array(__CLASS__, 'auth'),
        ));

        register_rest_route('jas/v1', '/bulk-actions', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'bulk_action'),
            'permission_callback' => array(__CLASS__, 'auth'),
        ));

    }

    public static function auth(WP_REST_Request $request)
    {
        $expected = (string) get_option('jas_sp_bot_token', '');
        $header = (string) $request->get_header('x-jas-bot-token');
        return $expected && hash_equals($expected, $header);
    }

    public static function get_profile(WP_REST_Request $request)
    {
        global $wpdb;
        $profile = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s",
            $request['discord_user_id']
        ), ARRAY_A);

        if ($profile) {
            $effective_total = self::effective_total_points($profile);
            $profile['points'] = $effective_total;
            $profile['total_points'] = $effective_total;
            if (intval($profile['lifetime_points'] ?? 0) === 0 && $effective_total > 0) {
                $profile['lifetime_points'] = $effective_total;
            }
            return rest_ensure_response($profile);
        }

        return rest_ensure_response(array(
            'discord_user_id' => $request['discord_user_id'],
            'points' => 0,
            'lifetime_points' => 0,
            'points_redeemed' => 0,
            'total_points' => 0,
            'deductions' => 0,
        ));
    }

    private static function effective_total_points($profile)
    {
        $total = intval($profile['total_points'] ?? 0);
        $legacy = intval($profile['points'] ?? 0);
        return $total !== 0 || $legacy === 0 ? $total : $legacy;
    }

    public static function upsert_profile(WP_REST_Request $request)
    {
        global $wpdb;
        $body = $request->get_json_params();
        $discord_user_id = sanitize_text_field($request['discord_user_id']);
        $now = current_time('mysql');

        $data = array(
            'discord_user_id' => $discord_user_id,
            'discord_username' => sanitize_text_field($body['discord_username'] ?? ''),
            'display_name' => sanitize_text_field($body['display_name'] ?? ''),
            'selected_roles' => wp_json_encode($body['selected_roles'] ?? array()),
            'inherited_roles' => wp_json_encode($body['inherited_roles'] ?? array()),
            'meta' => wp_json_encode($body['meta'] ?? array()),
            'updated_at' => $now,
        );

        $existing_profile = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s", $discord_user_id), ARRAY_A);
        $existing = $existing_profile ? intval($existing_profile['id']) : 0;
        if ($existing) {
            $incoming_points = intval($body['points'] ?? 0);
            if (self::effective_total_points($existing_profile) === 0 && $incoming_points !== 0) {
                $data['points'] = $incoming_points;
                $data['total_points'] = $incoming_points;
                $data['lifetime_points'] = max(0, $incoming_points);
                $data['points_redeemed'] = 0;
                $data['deductions'] = 0;
            }
            $wpdb->update($wpdb->prefix . 'jas_sp_profiles', $data, array('discord_user_id' => $discord_user_id));
        } else {
            $points = intval($body['points'] ?? 0);
            $data['points'] = $points;
            $data['total_points'] = $points;
            $data['lifetime_points'] = max(0, $points);
            $data['points_redeemed'] = 0;
            $data['deductions'] = 0;
            $data['created_at'] = $now;
            $wpdb->insert($wpdb->prefix . 'jas_sp_profiles', $data);
        }
        return rest_ensure_response(array('ok' => true));
    }

    public static function points(WP_REST_Request $request)
    {
        global $wpdb;
        $body = $request->get_json_params();
        $discord_user_id = sanitize_text_field($body['discord_user_id'] ?? '');
        $delta = intval($body['delta'] ?? 0);
        $reason = sanitize_text_field($body['reason'] ?? '');
        $actor = sanitize_text_field($body['actor_discord_id'] ?? '');
        $transaction_type = sanitize_key($body['transaction_type'] ?? ($delta < 0 ? 'deduction' : 'earned'));

        if (!$discord_user_id || $delta === 0) {
            return new WP_Error('invalid_points', 'discord_user_id and non-zero delta are required.', array('status' => 400));
        }

        $result = JAS_SP_Points::apply_transaction($discord_user_id, abs($delta), $transaction_type, $reason, $actor, 'bot');
        if (is_wp_error($result)) {
            return $result;
        }

        return rest_ensure_response($result);
    }

    public static function role_groups()
    {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT slug, label, mode, is_community_selectable, options_json FROM {$wpdb->prefix}jas_sp_role_groups ORDER BY label ASC", ARRAY_A);
        foreach ($rows as &$row) {
            $row['is_community_selectable'] = (bool) $row['is_community_selectable'];
            $row['options'] = json_decode($row['options_json'], true) ?: array();
            unset($row['options_json']);
        }
        return rest_ensure_response($rows);
    }

    public static function auto_rules()
    {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT trigger_role_id, role_group_slug, option_value, remove_trigger_role, enabled FROM {$wpdb->prefix}jas_sp_auto_rules WHERE enabled = 1", ARRAY_A);
        foreach ($rows as &$row) {
            $row['remove_trigger_role'] = (bool) $row['remove_trigger_role'];
            $row['enabled'] = (bool) $row['enabled'];
        }
        return rest_ensure_response($rows);
    }

    public static function join_defaults()
    {
        $rows = json_decode(get_option('jas_sp_join_defaults', '[]'), true);
        if (!is_array($rows)) {
            $rows = array();
        }

        return rest_ensure_response(array_values(array_filter(array_map(function ($row) {
            return array(
                'group_slug' => sanitize_title($row['group_slug'] ?? ''),
                'option_value' => sanitize_text_field($row['option_value'] ?? ''),
                'enabled' => !empty($row['enabled']),
            );
        }, $rows), function ($row) {
            return $row['group_slug'] && $row['option_value'];
        })));
    }

    public static function point_rules()
    {
        return rest_ensure_response(self::sanitize_point_rules(json_decode(get_option('jas_sp_point_rules', '[]'), true)));
    }

    private static function sanitize_point_rules($rules)
    {
        if (!is_array($rules)) {
            return array();
        }

        $allowed_types = array('post', 'forum_thread_author', 'forum_thread_reply', 'weekly_threshold', 'weekly_post_days');
        $allowed_sources = array('post', 'forum_thread_author', 'forum_thread_reply');

        return array_values(array_filter(array_map(function ($rule) use ($allowed_types, $allowed_sources) {
            $event_type = sanitize_key($rule['event_type'] ?? 'post');
            if (!in_array($event_type, $allowed_types, true)) {
                $event_type = 'post';
            }

            $source_event_types = $rule['source_event_types'] ?? array('post');
            $source_event_types = is_array($source_event_types) ? $source_event_types : array($source_event_types);
            $source_event_types = array_values(array_intersect(array_map('sanitize_key', $source_event_types), $allowed_sources));

            return array(
                'id' => sanitize_key($rule['id'] ?? ('rule-' . md5(wp_json_encode($rule)))),
                'label' => sanitize_text_field($rule['label'] ?? ''),
                'event_type' => $event_type,
                'amount' => intval($rule['amount'] ?? 0),
                'channel_ids' => array_values(array_filter(array_map('sanitize_text_field', is_array($rule['channel_ids'] ?? array()) ? $rule['channel_ids'] : array($rule['channel_ids'])))),
                'category_ids' => array_values(array_filter(array_map('sanitize_text_field', is_array($rule['category_ids'] ?? array()) ? $rule['category_ids'] : array($rule['category_ids'])))),
                'cooldown_seconds' => max(0, intval($rule['cooldown_seconds'] ?? 0)),
                'threshold_count' => max(1, intval($rule['threshold_count'] ?? 5)),
                'threshold_days' => max(1, min(7, intval($rule['threshold_days'] ?? 1))),
                'source_event_types' => $source_event_types ?: array('post'),
                'enabled' => !array_key_exists('enabled', $rule) || !empty($rule['enabled']),
            );
        }, $rules), function ($rule) {
            return $rule['id'] && $rule['amount'] !== 0;
        }));
    }

    public static function bulk_action(WP_REST_Request $request)
    {
        global $wpdb;
        $body = $request->get_json_params();
        $wpdb->insert($wpdb->prefix . 'jas_sp_bulk_actions', array(
            'action_type' => sanitize_text_field($body['action_type'] ?? 'unknown'),
            'actor' => sanitize_text_field($body['actor'] ?? ''),
            'payload' => wp_json_encode($body['payload'] ?? array()),
            'result' => wp_json_encode($body['result'] ?? array()),
            'created_at' => current_time('mysql'),
        ));

        return rest_ensure_response(array('ok' => true));
    }

}
