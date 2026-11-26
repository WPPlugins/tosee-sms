<?php
defined('ABSPATH') || exit;

/** Read-only admin panels; actions and editable settings keep their own forms. */
class Tosee_SMS_Admin_Loading {
    const PANELS = [
        'sales-overview' => ['overview', 'فروش امروز', 'ta-sales-today'],
        'sms-summary' => ['stats', 'پیامک‌های امروز', ''],
        'reports' => ['reports', 'گزارش ارسال', ''],
        'worker-health' => ['health', 'وضعیت اجرای صف', 'ta-worker-health'],
    ];

    static function direct() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
        return isset($_GET['tosee_static']) && is_scalar($_GET['tosee_static']) && (string)$_GET['tosee_static'] === '1';
    }

    static function fallback_url() {
        $args = ['tosee_static' => 1];
        foreach (['sms_status', 'sms_event', 'sms_days', 'sms_page'] as $key) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET only selects a view, filter or presentation; writes verify their own nonce.
            if (isset($_GET[$key]) && is_scalar($_GET[$key])) $args[$key] = Tosee_SMS_Admin::str(wp_unslash($_GET), $key);
        }
        return Tosee_SMS_Admin::url(Tosee_SMS_Admin::current_tab(), $args);
    }

    static function region($name) {
        if (!isset(self::PANELS[$name])) return;
        if (self::direct()) { self::render($name); return; }
        [$layout, $label, $anchor] = self::PANELS[$name];
        echo '<div class="ta-async-region" data-ta-async="'.esc_attr($name).'" data-ta-label="'.esc_attr($label).'" data-ta-fallback="'.esc_url(self::fallback_url()).'" role="region" aria-label="'.esc_attr($label).'" aria-busy="true">';
        self::skeleton($layout, $label, $anchor);
        self::noscript();
        echo '</div>';
    }

    static function noscript() {
        echo '<noscript><p class="ta-load-fallback">برای نمایش اطلاعات بدون جاوااسکریپت، <a href="'.esc_url(self::fallback_url()).'">نمایش مستقیم اطلاعات</a> را باز کنید.</p></noscript>';
    }

    static function skeleton($layout, $label, $anchor = '') {
        echo '<div class="ta-skeleton ta-skeleton--'.esc_attr($layout).'"'.($anchor ? ' id="'.esc_attr($anchor).'"' : '').'>';
        echo '<p class="screen-reader-text" role="status">'.esc_html('در حال دریافت '.$label.'…').'</p><div aria-hidden="true">';
        if ($layout === 'overview') echo '<div class="ta-skeleton-heading"><span class="ta-skeleton-line ta-skeleton-line--short"></span><span class="ta-skeleton-line ta-skeleton-line--title"></span><span class="ta-skeleton-line"></span></div>';
        if (in_array($layout, ['overview', 'stats', 'reports'], true)) {
            echo '<div class="ta-stats ta-skeleton-stats">';
            for ($i = 0; $i < 4; $i++) echo '<div><span class="ta-skeleton-line"></span><span class="ta-skeleton-line ta-skeleton-line--number"></span></div>';
            echo '</div>';
        }
        if ($layout === 'health') {
            echo '<div class="ta-card"><span class="ta-skeleton-line ta-skeleton-line--title"></span><div class="ta-health-grid">';
            for ($i = 0; $i < 8; $i++) echo '<div><span class="ta-skeleton-line ta-skeleton-line--short"></span><span class="ta-skeleton-line"></span></div>';
            echo '</div><span class="ta-skeleton-line ta-skeleton-line--button"></span></div>';
        } elseif (in_array($layout, ['overview', 'reports', 'table'], true)) {
            echo '<div class="ta-card ta-skeleton-list"><span class="ta-skeleton-line ta-skeleton-line--title"></span>';
            for ($i = 0; $i < ($layout === 'overview' ? 3 : 5); $i++) {
                echo '<div class="ta-skeleton-row">';
                for ($j = 0; $j < ($layout === 'overview' ? 2 : 4); $j++) echo '<span class="ta-skeleton-line"></span>';
                echo '</div>';
            }
            echo '</div>';
        }
        echo '</div></div>';
    }

    static function render($name) {
        switch ($name) {
            case 'sales-overview': Tosee_SMS_Sales_Admin::overview(); break;
            case 'sms-summary':
                global $wpdb;
                $table = Tosee_SMS_Core::table('outbox');
                $today = gmdate('Y-m-d H:i:s', current_datetime()->setTime(0, 0)->getTimestamp());
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the current SMS outbox counts for the dashboard; use the database directly to preserve current state and SQL semantics.
                $counts = $wpdb->get_results($wpdb->prepare("SELECT status,COUNT(*) AS n FROM %i WHERE created_at>=%s GROUP BY status",$table, $today), OBJECT_K);
                echo '<div class="ta-stats">';
                foreach (['accepted' => 'پذیرفته‌شده', 'pending' => 'در صف', 'failed' => 'خطا', 'uncertain' => 'نامشخص'] as $key => $label) echo '<div><small>'.esc_html($label).'</small><strong>'.(int)($counts[$key]->n ?? 0).'</strong></div>';
                echo '</div>';
                break;
            case 'reports': Tosee_SMS_Growth_Admin::reports(); Tosee_SMS_Reports::panel(); break;
            case 'worker-health': Tosee_SMS_Reports::health(); break;
        }
    }

    static function endpoint() {
        if (((is_string($_SERVER['REQUEST_METHOD']??null)?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'')) !== 'POST') Tosee_SMS_Diagnostics::json_error(['message' => 'روش درخواست معتبر نیست.'], 405);
        if (!current_user_can('manage_options')) Tosee_SMS_Diagnostics::json_error(['message' => 'دسترسی مجاز نیست.'], 403);
        if (!check_ajax_referer('tosee_sms_admin_panels', 'nonce', false)) Tosee_SMS_Diagnostics::json_error(['message' => 'اعتبار این صفحه تمام شده است؛ صفحه را تازه کنید.'], 403);
        $name = Tosee_SMS_Admin::str(wp_unslash($_POST), 'panel');
        if (!isset(self::PANELS[$name])) Tosee_SMS_Diagnostics::json_error(['message' => 'بخش درخواستی معتبر نیست.'], 400);
        ob_start();
        try {
            self::render($name);
            $html = ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            Tosee_SMS_Diagnostics::json_error(['message' => 'دریافت اطلاعات انجام نشد. دوباره تلاش کنید.'], 500);
        }
        nocache_headers();
        wp_send_json_success(['html' => $html]);
    }
}
