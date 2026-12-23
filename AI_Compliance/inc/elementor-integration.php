<?php
/**
 * Elementor Integration & Shortcodes for Brand Compliance AI
 *
 * Bridges the existing WordPress CPT backend (Project Core + AI_Compliance/backend.php)
 * with Elementor's drag-and-drop page builder via:
 *   1. Four native WordPress shortcodes ([pcs_kpi_bar], [pcs_review_queue],
 *      [pcs_audit_log], [pcs_workspace]) usable in any page or Elementor Shortcode widget.
 *   2. A dedicated "Brand Compliance AI" category in Elementor containing four
 *      custom Elementor widgets (\Elementor\Widget_Base) with live data and controls.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('pcs_el_allowed_screens')) {
    function pcs_el_allowed_screens() {
        return [
            'checker-dashboard.php'    => 'Checker Dashboard & Review Queue',
            'checker-review.php'       => 'Checker Review Detail',
            'approval-queue-admin.php' => 'Admin Final Approval Queue',
            'final-review-admin.php'   => 'Admin Final Review & Release',
            'release-detail.php'       => 'Release Detail (Locked Master)',
            'audit-log.php'            => 'Immutable Audit Log',
            'compare-version.php'      => 'Compare Versions',
            'maker-dashboard.php'      => 'Maker Dashboard',
            'smart-maker-upload.php'   => 'Smart Maker Upload',
            'admin-dashboard.php'      => 'Admin Campaign Dashboard',
            'ai-scoring-result.php'    => 'AI Scoring Result',
        ];
    }
}

if (!function_exists('pcs_el_is_edit_or_preview')) {
    function pcs_el_is_edit_or_preview() {
        if (!class_exists('\Elementor\Plugin')) {
            return false;
        }
        $plugin = \Elementor\Plugin::$instance;
        if (isset($plugin->editor) && $plugin->editor->is_edit_mode()) {
            return true;
        }
        if (isset($plugin->preview) && $plugin->preview->is_preview_mode()) {
            return true;
        }
        return false;
    }
}

if (!function_exists('pcs_el_check_access')) {
    /**
     * Checks viewer role without calling exit(), so Elementor rendering never breaks.
     * Returns ['ok' => bool, 'role' => string, 'user' => array|null, 'html' => string].
     */
    function pcs_el_check_access($allowed_roles = ['CHECKER', 'ADMIN']) {
        $allowed_roles = array_map('strtoupper', (array) $allowed_roles);
        $user = function_exists('get_current_user_profile') ? get_current_user_profile() : null;
        $raw_role = strtoupper((string) ($user['role'] ?? ''));

        if ($raw_role === 'ADMINISTRATOR') {
            $role = 'ADMIN';
        } elseif ($raw_role === 'EDITOR') {
            $role = 'CHECKER';
        } elseif (in_array($raw_role, ['AUTHOR', 'CONTRIBUTOR'], true)) {
            $role = 'MAKER';
        } else {
            $role = $raw_role;
        }

        if (!$user || empty($user['id'])) {
            $login_url = function_exists('pcs_url') ? pcs_url('page-login.php') : wp_login_url();
            $html = '<div class="pcs-el-notice pcs-el-notice-warn">'
                . '<strong>Authentication Required.</strong> '
                . 'Please <a href="' . esc_url($login_url) . '">sign in</a> to view this compliance module.'
                . '</div>';
            return ['ok' => false, 'role' => '', 'user' => null, 'html' => $html];
        }

        if (!in_array($role, $allowed_roles, true)) {
            $html = '<div class="pcs-el-notice pcs-el-notice-deny">'
                . '<strong>403 Access Restricted.</strong> '
                . 'This widget requires role <code>' . esc_html(implode(' / ', $allowed_roles)) . '</code>. '
                . 'Your current role is <code>' . esc_html($role ?: 'GUEST') . '</code>.'
                . '</div>';
            return ['ok' => false, 'role' => $role, 'user' => $user, 'html' => $html];
        }

        return ['ok' => true, 'role' => $role, 'user' => $user, 'html' => ''];
    }
}

if (!function_exists('pcs_el_print_styles')) {
    function pcs_el_print_styles() {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;
        ?>
        <style id="pcs-elementor-widgets-css">
            .pcs-el-card {
                font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                background: #FFFFFF;
                border: 1px solid #E2E8F0;
                border-radius: 12px;
                padding: 20px;
                color: #161B2E;
                box-sizing: border-box;
                width: 100%;
            }
            .pcs-el-card *, .pcs-el-card *::before, .pcs-el-card *::after {
                box-sizing: border-box;
            }
            .pcs-el-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                flex-wrap: wrap;
                margin-bottom: 16px;
            }
            .pcs-el-title {
                margin: 0;
                font-size: 16px;
                font-weight: 700;
                color: #1F2674;
                line-height: 1.3;
            }
            .pcs-el-meta {
                font-size: 12px;
                color: #64748B;
                font-weight: 500;
            }
            .pcs-el-kpi-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
                gap: 12px;
            }
            .pcs-el-kpi-item {
                background: #F8FAFC;
                border: 1px solid #E2E8F0;
                border-radius: 10px;
                padding: 14px 16px;
                display: flex;
                flex-direction: column;
                gap: 6px;
            }
            .pcs-el-kpi-label {
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #475569;
            }
            .pcs-el-kpi-val {
                font-size: 26px;
                font-weight: 800;
                line-height: 1;
                color: var(--pcs-el-accent, #4E56A6);
            }
            .pcs-el-table-wrap {
                width: 100%;
                overflow-x: auto;
            }
            .pcs-el-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 13px;
            }
            .pcs-el-table th {
                text-align: left;
                padding: 10px 12px;
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #475569;
                background: #F8FAFC;
                border-bottom: 1px solid #E2E8F0;
                white-space: nowrap;
            }
            .pcs-el-table td {
                padding: 12px;
                border-bottom: 1px solid #F1F5F9;
                vertical-align: middle;
                color: #1E293B;
            }
            .pcs-el-table tr:last-child td {
                border-bottom: none;
            }
            .pcs-el-badge {
                display: inline-flex;
                align-items: center;
                padding: 3px 10px;
                border-radius: 9999px;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.02em;
                text-transform: uppercase;
                white-space: nowrap;
            }
            .pcs-el-badge-draft     { background: #F1F5F9; color: #475569; }
            .pcs-el-badge-scoring   { background: #EEF2FF; color: #4338CA; }
            .pcs-el-badge-in_review { background: #FEF3C7; color: #B45309; }
            .pcs-el-badge-approved  { background: #DBEAFE; color: #1D4ED8; }
            .pcs-el-badge-rejected  { background: #FEE2E2; color: #B91C1C; }
            .pcs-el-badge-released  { background: #D1FAE5; color: #047857; }
            .pcs-el-badge-pass      { background: #D1FAE5; color: #047857; }
            .pcs-el-badge-warning   { background: #FEF3C7; color: #B45309; }
            .pcs-el-badge-danger    { background: #FEE2E2; color: #B91C1C; }
            .pcs-el-btn {
                display: inline-flex;
                align-items: center;
                padding: 6px 12px;
                border-radius: 6px;
                font-size: 12px;
                font-weight: 600;
                text-decoration: none;
                background: var(--pcs-el-accent, #4E56A6);
                color: #FFFFFF !important;
                white-space: nowrap;
            }
            .pcs-el-btn:hover {
                opacity: 0.92;
            }
            .pcs-el-btn-outline {
                background: #FFFFFF;
                color: #1F2674 !important;
                border: 1px solid #CBD5E1;
            }
            .pcs-el-audit-list {
                display: flex;
                flex-direction: column;
                gap: 10px;
            }
            .pcs-el-audit-item {
                padding: 12px 14px;
                background: #F8FAFC;
                border: 1px solid #E2E8F0;
                border-radius: 8px;
                display: flex;
                flex-direction: column;
                gap: 4px;
            }
            .pcs-el-audit-top {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 8px;
                flex-wrap: wrap;
                font-size: 12px;
            }
            .pcs-el-audit-action {
                font-weight: 700;
                color: #1F2674;
                text-transform: uppercase;
                letter-spacing: 0.03em;
            }
            .pcs-el-audit-note {
                font-size: 13px;
                color: #334155;
            }
            .pcs-el-notice {
                font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                padding: 14px 18px;
                border-radius: 8px;
                font-size: 13px;
                line-height: 1.5;
            }
            .pcs-el-notice-warn {
                background: #FFFBEB;
                border: 1px solid #FDE68A;
                color: #92400E;
            }
            .pcs-el-notice-deny {
                background: #FEF2F2;
                border: 1px solid #FECACA;
                color: #991B1B;
            }
            .pcs-el-empty {
                padding: 20px;
                text-align: center;
                color: #64748B;
                font-size: 13px;
                background: #F8FAFC;
                border-radius: 8px;
                border: 1px dashed #CBD5E1;
            }
            .pcs-el-embed-wrap {
                background: #FFFFFF;
                border: 1px solid #E2E8F0;
                border-radius: 12px;
                overflow: hidden;
                width: 100%;
            }
            .pcs-el-embed-bar {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 10px 16px;
                background: #F8FAFC;
                border-bottom: 1px solid #E2E8F0;
                font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                font-size: 12px;
                color: #334155;
            }
            .pcs-el-embed-frame {
                display: block;
                width: 100%;
                border: 0;
                background: #FAF8FF;
            }
        </style>
        <?php
    }
}

if (!function_exists('pcs_el_render_kpi_bar')) {
    function pcs_el_render_kpi_bar($atts = []) {
        pcs_el_print_styles();
        $atts = shortcode_atts([
            'role'         => 'checker',
            'title'        => 'Compliance KPI Overview',
            'accent_color' => '#4E56A6',
            'show_title'   => 'yes',
        ], $atts, 'pcs_kpi_bar');

        $role = strtolower(trim((string) $atts['role']));
        $allowed = ['MAKER', 'CHECKER', 'ADMIN'];
        if ($role === 'admin') {
            $allowed = ['ADMIN'];
        } elseif ($role === 'checker') {
            $allowed = ['CHECKER', 'ADMIN'];
        }

        if (!pcs_el_is_edit_or_preview()) {
            $access = pcs_el_check_access($allowed);
            if (!$access['ok']) {
                return $access['html'];
            }
        }

        $accent = sanitize_hex_color($atts['accent_color']) ?: '#4E56A6';
        if ($role === 'admin' && function_exists('get_admin_kpis')) {
            $kpis = get_admin_kpis();
            $items = [
                'Draft'       => (int) ($kpis['draft'] ?? 0),
                'In Progress' => (int) ($kpis['progress'] ?? ($kpis['in_progress'] ?? 0)),
                'Completed'   => (int) ($kpis['completed'] ?? 0),
            ];
            $subtitle = 'Campaign Lifecycle KPIs';
        } else {
            if ($role === 'maker' && function_exists('get_maker_kpis')) {
                $uid = (int) (get_current_user_id() ?: 0);
                $kpis = get_maker_kpis($uid);
            } else {
                $kpis = function_exists('get_checker_kpis') ? get_checker_kpis() : [];
            }
            $items = [
                'Draft'     => (int) ($kpis['draft'] ?? 0),
                'Scoring'   => (int) ($kpis['scoring'] ?? 0),
                'In Review' => (int) ($kpis['in_review'] ?? 0),
                'Rejected'  => (int) ($kpis['rejected'] ?? 0),
                'Approved'  => (int) ($kpis['approved'] ?? 0),
                'Released'  => (int) ($kpis['released'] ?? 0),
            ];
            $subtitle = strtoupper($role) . ' Pipeline · Total ' . (int) ($kpis['total'] ?? 0);
        }

        ob_start();
        ?>
        <div class="pcs-el-card" style="--pcs-el-accent: <?php echo esc_attr($accent); ?>;">
            <?php if ($atts['show_title'] === 'yes' && !empty($atts['title'])): ?>
                <div class="pcs-el-header">
                    <h3 class="pcs-el-title"><?php echo esc_html($atts['title']); ?></h3>
                    <span class="pcs-el-meta"><?php echo esc_html($subtitle); ?></span>
                </div>
            <?php endif; ?>
            <div class="pcs-el-kpi-grid">
                <?php foreach ($items as $label => $value): ?>
                    <div class="pcs-el-kpi-item">
                        <span class="pcs-el-kpi-label"><?php echo esc_html($label); ?></span>
                        <span class="pcs-el-kpi-val"><?php echo (int) $value; ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('pcs_el_render_review_queue')) {
    function pcs_el_render_review_queue($atts = []) {
        pcs_el_print_styles();
        $atts = shortcode_atts([
            'mode'         => 'checker',
            'filter'       => 'all',
            'limit'        => 10,
            'title'        => '',
            'accent_color' => '#4E56A6',
            'show_score'   => 'yes',
        ], $atts, 'pcs_review_queue');

        $mode = strtolower(trim((string) $atts['mode'])) === 'admin' ? 'admin' : 'checker';
        $allowed = ($mode === 'admin') ? ['ADMIN'] : ['CHECKER', 'ADMIN'];

        if (!pcs_el_is_edit_or_preview()) {
            $access = pcs_el_check_access($allowed);
            if (!$access['ok']) {
                return $access['html'];
            }
        }

        $filter = sanitize_key($atts['filter'] ?: 'all');
        $limit = max(1, min(100, (int) $atts['limit']));
        $accent = sanitize_hex_color($atts['accent_color']) ?: '#4E56A6';
        $title = $atts['title'] ?: ($mode === 'admin' ? 'Final Approval Queue (Admin)' : 'Checker Review Queue');

        if ($mode === 'admin') {
            $rows = function_exists('get_admin_release_queue') ? get_admin_release_queue($filter) : [];
        } else {
            $rows = function_exists('get_checker_review_queue') ? get_checker_review_queue($filter) : [];
        }
        $rows = array_slice((array) $rows, 0, $limit);

        ob_start();
        ?>
        <div class="pcs-el-card" style="--pcs-el-accent: <?php echo esc_attr($accent); ?>;">
            <div class="pcs-el-header">
                <h3 class="pcs-el-title"><?php echo esc_html($title); ?></h3>
                <span class="pcs-el-meta">Showing <?php echo count($rows); ?> item(s) · Filter: <?php echo esc_html($filter); ?></span>
            </div>
            <?php if (empty($rows)): ?>
                <div class="pcs-el-empty">No asset versions match the selected filter right now.</div>
            <?php else: ?>
                <div class="pcs-el-table-wrap">
                    <table class="pcs-el-table">
                        <thead>
                            <tr>
                                <th>Asset / Campaign</th>
                                <th>Version</th>
                                <th>Maker</th>
                                <?php if ($atts['show_score'] === 'yes'): ?>
                                    <th>AI Result</th>
                                <?php endif; ?>
                                <th>Status</th>
                                <th>Deadline</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row):
                                $status_key = strtolower((string) ($row['status'] ?? 'in_review'));
                                $status_label = strtoupper(str_replace('_', ' ', $status_key));
                                $params = [
                                    'campaign_id' => (int) ($row['campaign_id'] ?? 0),
                                    'asset_id'    => (int) ($row['asset_id'] ?? 0),
                                    'version_id'  => (int) ($row['version_id'] ?? 0),
                                ];
                                if ($mode === 'admin') {
                                    $target_file = ($status_key === 'released') ? 'release-detail.php' : 'final-review-admin.php';
                                    $btn_label = ($status_key === 'released') ? 'View Release' : 'Final Review';
                                    $score_val = (int) ($row['score'] ?? 0);
                                    $score_badge = $score_val >= 71 ? 'pass' : ($score_val >= 31 ? 'warning' : 'danger');
                                    $score_text = $score_val . '/100';
                                } else {
                                    $target_file = 'checker-review.php';
                                    $btn_label = ($status_key === 'in_review') ? 'Review' : 'View';
                                    $score_val = (int) ($row['min_score'] ?? 0);
                                    $ai_badge = (string) ($row['ai_badge_type'] ?? 'warning');
                                    $score_badge = in_array($ai_badge, ['success', 'pass'], true) ? 'pass' : ($ai_badge === 'danger' ? 'danger' : 'warning');
                                    $score_text = ($row['ai_status'] ?? 'PENDING') . ' (' . $score_val . ')';
                                }
                                $base_url = function_exists('pcs_url') ? pcs_url($target_file) : $target_file;
                                $sep = strpos($base_url, '?') !== false ? '&' : '?';
                                $action_url = $base_url . $sep . http_build_query($params);
                            ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html($row['asset_name'] ?? 'Untitled Asset'); ?></strong><br>
                                        <span class="pcs-el-meta"><?php echo esc_html($row['campaign_name'] ?? '—'); ?></span>
                                    </td>
                                    <td><strong><?php echo esc_html($row['version_label'] ?? 'V1'); ?></strong></td>
                                    <td><?php echo esc_html($row['maker_name'] ?? '—'); ?></td>
                                    <?php if ($atts['show_score'] === 'yes'): ?>
                                        <td><span class="pcs-el-badge pcs-el-badge-<?php echo esc_attr($score_badge); ?>"><?php echo esc_html($score_text); ?></span></td>
                                    <?php endif; ?>
                                    <td><span class="pcs-el-badge pcs-el-badge-<?php echo esc_attr($status_key); ?>"><?php echo esc_html($status_label); ?></span></td>
                                    <td>
                                        <?php echo esc_html($row['deadline'] ?? '—'); ?>
                                        <?php if ($mode === 'admin' && !empty($row['due_soon']) && $status_key !== 'released'): ?>
                                            <br><span style="color:#B45309;font-size:11px;font-weight:700;">Due Soon</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><a class="pcs-el-btn" href="<?php echo esc_url($action_url); ?>"><?php echo esc_html($btn_label); ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('pcs_el_render_audit_log_feed')) {
    function pcs_el_render_audit_log_feed($atts = []) {
        pcs_el_print_styles();
        $atts = shortcode_atts([
            'limit'         => 15,
            'action_filter' => '',
            'title'         => 'Immutable Audit Log',
            'accent_color'  => '#4E56A6',
        ], $atts, 'pcs_audit_log');

        if (!pcs_el_is_edit_or_preview()) {
            $access = pcs_el_check_access(['CHECKER', 'ADMIN']);
            if (!$access['ok']) {
                return $access['html'];
            }
        }

        $limit = max(1, min(100, (int) $atts['limit']));
        $action_filter = strtolower(trim((string) $atts['action_filter']));
        $accent = sanitize_hex_color($atts['accent_color']) ?: '#4E56A6';
        $fetch_limit = $action_filter !== '' ? max($limit * 4, 50) : $limit;
        $logs = function_exists('get_admin_audit_logs') ? get_admin_audit_logs($fetch_limit) : [];

        if ($action_filter !== '') {
            $logs = array_values(array_filter($logs, function ($entry) use ($action_filter) {
                return strtolower((string) ($entry['action'] ?? '')) === $action_filter;
            }));
        }
        $logs = array_slice($logs, 0, $limit);
        $full_log_url = function_exists('pcs_url') ? pcs_url('audit-log.php') : 'audit-log.php';

        ob_start();
        ?>
        <div class="pcs-el-card" style="--pcs-el-accent: <?php echo esc_attr($accent); ?>;">
            <div class="pcs-el-header">
                <h3 class="pcs-el-title"><?php echo esc_html($atts['title']); ?></h3>
                <a class="pcs-el-btn pcs-el-btn-outline" href="<?php echo esc_url($full_log_url); ?>">Open Full Log &rarr;</a>
            </div>
            <?php if (empty($logs)): ?>
                <div class="pcs-el-empty">No audit events recorded yet.</div>
            <?php else: ?>
                <div class="pcs-el-audit-list">
                    <?php foreach ($logs as $entry):
                        $old_st = trim((string) ($entry['old_status'] ?? ''));
                        $new_st = trim((string) ($entry['new_status'] ?? ''));
                    ?>
                        <div class="pcs-el-audit-item">
                            <div class="pcs-el-audit-top">
                                <span>
                                    <span class="pcs-el-audit-action"><?php echo esc_html($entry['action'] ?? 'event'); ?></span>
                                    <?php if ($old_st !== '' || $new_st !== ''): ?>
                                        <span class="pcs-el-meta"> &middot; <?php echo esc_html($old_st ?: '—'); ?> &rarr; <?php echo esc_html($new_st ?: '—'); ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="pcs-el-meta">
                                    <?php echo esc_html($entry['user_name'] ?? 'System'); ?> &middot; <?php echo esc_html($entry['created_at'] ?? ''); ?>
                                </span>
                            </div>
                            <?php if (!empty($entry['note'])): ?>
                                <div class="pcs-el-audit-note"><?php echo esc_html($entry['note']); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('pcs_el_render_workspace_embed')) {
    function pcs_el_render_workspace_embed($atts = []) {
        pcs_el_print_styles();
        $atts = shortcode_atts([
            'screen'      => 'checker-dashboard.php',
            'height'      => 820,
            'title'       => '',
            'show_header' => 'yes',
            'query_args'  => '',
        ], $atts, 'pcs_workspace');

        $allowed = pcs_el_allowed_screens();
        $screen = sanitize_file_name((string) $atts['screen']);
        if (!isset($allowed[$screen])) {
            $screen = 'checker-dashboard.php';
        }

        $height = max(400, min(2000, (int) $atts['height']));
        $label = $atts['title'] ?: $allowed[$screen];
        $url = function_exists('pcs_url') ? pcs_url($screen) : $screen;

        $extra_query = trim((string) $atts['query_args']);
        if ($extra_query !== '') {
            parse_str(ltrim($extra_query, '?&'), $parsed);
            $safe_params = [];
            foreach (['campaign_id', 'asset_id', 'version_id', 'mode', 'from', 'v_prev', 'v_cur'] as $k) {
                if (isset($parsed[$k]) && $parsed[$k] !== '') {
                    $safe_params[$k] = sanitize_text_field((string) $parsed[$k]);
                }
            }
            if (!empty($safe_params)) {
                $sep = strpos($url, '?') !== false ? '&' : '?';
                $url .= $sep . http_build_query($safe_params);
            }
        }

        ob_start();
        ?>
        <div class="pcs-el-embed-wrap">
            <?php if ($atts['show_header'] === 'yes'): ?>
                <div class="pcs-el-embed-bar">
                    <strong><?php echo esc_html($label); ?></strong>
                    <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" style="color:#4E56A6;font-weight:600;text-decoration:none;">Open Full Screen &#8599;</a>
                </div>
            <?php endif; ?>
            <iframe
                class="pcs-el-embed-frame"
                src="<?php echo esc_url($url); ?>"
                title="<?php echo esc_attr($label); ?>"
                style="height: <?php echo (int) $height; ?>px;"
                loading="lazy"
            ></iframe>
        </div>
        <?php
        return ob_get_clean();
    }
}

// Register shortcodes so they work inside Elementor Shortcode widget and standard WP pages
add_shortcode('pcs_kpi_bar', 'pcs_el_render_kpi_bar');
add_shortcode('pcs_review_queue', 'pcs_el_render_review_queue');
add_shortcode('pcs_audit_log', 'pcs_el_render_audit_log_feed');
add_shortcode('pcs_workspace', 'pcs_el_render_workspace_embed');

// Register custom Elementor category
add_action('elementor/elements/categories_registered', function ($elements_manager) {
    $elements_manager->add_category('brand-compliance-ai', [
        'title' => 'Brand Compliance AI',
        'icon'  => 'eicon-shield',
    ]);
});

// Register custom Elementor widgets (Elementor 3.5+)
add_action('elementor/widgets/register', function ($widgets_manager) {
    if (!class_exists('\Elementor\Widget_Base')) {
        return;
    }
    $widget_file = __DIR__ . '/elementor-widgets.php';
    if (!file_exists($widget_file)) {
        return;
    }
    require_once $widget_file;

    $classes = [
        'PCS_Elementor_KPI_Bar_Widget',
        'PCS_Elementor_Review_Queue_Widget',
        'PCS_Elementor_Audit_Log_Widget',
        'PCS_Elementor_Workspace_Embed_Widget',
    ];
    foreach ($classes as $cls) {
        if (class_exists($cls)) {
            $widgets_manager->register(new $cls());
        }
    }
});
