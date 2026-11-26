<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Diagnostics {
    static function boot() {}
    static function record($severity = 'error', $component = 'core', $code = '', $message = '', $context = []) {
        return '';
    }
    static function exception(Throwable $e, $component = 'core', $code = 'exception', $context = []) {
        return '';
    }
    static function json_error($data = null, $status = null, $flags = 0) {
        wp_send_json_error($data, $status, $flags);
    }
}
