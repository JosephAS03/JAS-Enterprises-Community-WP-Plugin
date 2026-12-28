<?php

if (!defined('ABSPATH')) {
    exit;
}

class JAS_SP_Points
{
    public static function apply_recovery($award, $actor_discord_id)
    {
        global $wpdb;
        $key = hash('sha256', $award['key']);
        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('recovery_storage', 'Could not start a points transaction.');
        }
        $result = self::apply_transaction($award['userId'], $award['amount'], 'earned', 'Recovery: ' . $award['reason'], $actor_discord_id, 'recovery', $key);
        if (is_wp_error($result) || $wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return is_wp_error($result) ? $result : new WP_Error('recovery_storage', 'Could not commit a points transaction.');
        }
        return $result;
    }

    public static function apply_transaction($discord_user_id, $amount, $transaction_type, $reason = '', $actor_discord_id = '', $source = 'manual', $recovery_key = null)
    {
        global $wpdb;

        $discord_user_id = sanitize_text_field($discord_user_id);
        $amount = abs(intval($amount));
        $transaction_type = sanitize_key($transaction_type ?: 'earned');
        $reason = sanitize_text_field($reason);
        $actor_discord_id = sanitize_text_field($actor_discord_id);
        $source = sanitize_key($source ?: 'manual');
        $now = current_time('mysql');

        if (!$discord_user_id || $amount <= 0) {
            return new WP_Error('invalid_points_transaction', 'Discord user ID and a positive amount are required.');
        }

        if (!in_array($transaction_type, array('earned', 'redeemed', 'deduction'), true)) {
            $transaction_type = 'earned';
        }

        $profile_select = "SELECT * FROM {$wpdb->prefix}jas_sp_profiles WHERE discord_user_id = %s" . ($recovery_key ? ' FOR UPDATE' : '');
        $profile = $wpdb->get_row($wpdb->prepare($profile_select, $discord_user_id), ARRAY_A);

        if (!$profile) {
            $wpdb->insert($wpdb->prefix . 'jas_sp_profiles', array(
                'discord_user_id' => $discord_user_id,
                'points' => 0,
                'lifetime_points' => 0,
                'points_redeemed' => 0,
                'total_points' => 0,
                'deductions' => 0,
                'updated_at' => $now,
                'created_at' => $now,
            ));
            $profile = $wpdb->get_row($wpdb->prepare($profile_select, $discord_user_id), ARRAY_A);
        }
        if ($recovery_key) {
            if (!$profile) {
                return new WP_Error('recovery_profile', 'Could not lock the member profile.');
            }
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}jas_sp_points_log WHERE recovery_key = %s", $recovery_key))) {
                return array('ok' => true, 'duplicate' => true);
            }
        }

        $legacy_points = intval($profile['points'] ?? 0);
        $stored_total = intval($profile['total_points'] ?? 0);
        $before_total = $stored_total !== 0 || $legacy_points === 0 ? $stored_total : $legacy_points;
        $lifetime = intval($profile['lifetime_points'] ?? max(0, $before_total));
        if ($lifetime === 0 && $before_total > 0) {
            $lifetime = $before_total;
        }
        $redeemed = intval($profile['points_redeemed'] ?? 0);
        $deductions = intval($profile['deductions'] ?? 0);
        $delta = $amount;

        if ($transaction_type === 'earned') {
            $lifetime += $amount;
            $before_total += $amount;
        } elseif ($transaction_type === 'redeemed') {
            $redeemed += $amount;
            $before_total -= $amount;
            $delta = -$amount;
        } else {
            $deductions += $amount;
            $lifetime -= $amount;
            $before_total -= $amount;
            $delta = -$amount;
        }

        $after_total = $before_total;

        $updated = $wpdb->update($wpdb->prefix . 'jas_sp_profiles', array(
            'points' => $after_total,
            'lifetime_points' => $lifetime,
            'points_redeemed' => $redeemed,
            'total_points' => $after_total,
            'deductions' => $deductions,
            'updated_at' => $now,
        ), array('discord_user_id' => $discord_user_id));

        $logged = $wpdb->insert($wpdb->prefix . 'jas_sp_points_log', array(
            'discord_user_id' => $discord_user_id,
            'delta' => $delta,
            'transaction_type' => $transaction_type,
            'reason' => $reason,
            'actor_discord_id' => $actor_discord_id,
            'total_before' => $stored_total !== 0 || $legacy_points === 0 ? $stored_total : $legacy_points,
            'total_after' => $after_total,
            'lifetime_after' => $lifetime,
            'redeemed_after' => $redeemed,
            'deductions_after' => $deductions,
            'source' => $source,
            'recovery_key' => $recovery_key,
            'created_at' => $now,
        ));

        if ($updated === false || $logged === false) {
            return new WP_Error('points_storage', 'Could not save the point transaction.');
        }
        return array(
            'ok' => true,
            'points' => $after_total,
            'total_points' => $after_total,
            'lifetime_points' => $lifetime,
            'points_redeemed' => $redeemed,
            'deductions' => $deductions,
            'delta' => $delta,
            'transaction_type' => $transaction_type,
        );
    }
}
