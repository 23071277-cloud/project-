<?php
/**
 * Template Name: Admin - AI Override & Model Governance Analytics
 * Description: Human-in-the-Loop (HITL) AI Override Analytics, Confusion Matrix, Recurring AI Blindspots,
 *              Time-Series Disagreement Trend, and 6-Field AI Model Traceability & Reproducibility Ledger.
 * Role-Based Access Control (RBAC): Strictly ADMIN role only.
 */

if (!defined('ABSPATH') && session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}
if (function_exists('nocache_headers') && !headers_sent()) {
    nocache_headers();
}

// 1. Auto-load Backend Data Engine
if (!defined('PCS_BACKEND_LOADED')) {
    if (file_exists(__DIR__ . '/backend.php')) {
        require_once __DIR__ . '/backend.php';
    } elseif (file_exists(__DIR__ . '/inc/backend.php')) {
        require_once __DIR__ . '/inc/backend.php';
    } elseif (function_exists('get_template_directory') && file_exists(get_template_directory() . '/backend.php')) {
        require_once get_template_directory() . '/backend.php';
    } elseif (function_exists('get_template_directory') && file_exists(get_template_directory() . '/inc/backend.php')) {
        require_once get_template_directory() . '/inc/backend.php';
    }
}

// 2. Enforce Strict Admin RBAC
$currentUser = function_exists('pcs_enforce_rbac')
    ? pcs_enforce_rbac(['ADMIN'])
    : (function_exists('get_current_user_profile') ? get_current_user_profile('ADMIN') : null);

// 3. Ensure v2 Override & Traceability Benchmark Cases exist if Demo Mode is active
if (function_exists('pcs_ensure_override_analytics_demo_cases')) {
    pcs_ensure_override_analytics_demo_cases();
}

// 4. Read Filter Query Parameters
$daysFilter   = isset($_GET['days']) ? sanitize_text_field((string) $_GET['days']) : 'all';
$campFilter   = isset($_GET['campaign_id']) ? (int) $_GET['campaign_id'] : 0;
$pillarFilter = isset($_GET['pillar']) ? sanitize_text_field((string) $_GET['pillar']) : 'all';

$analytics = function_exists('get_ai_override_analytics_data')
    ? get_ai_override_analytics_data([
        'days'        => $daysFilter,
        'campaign_id' => $campFilter,
        'pillar'      => $pillarFilter,
        'scope'       => 'all',
    ])
    : [];

$kpis              = $analytics['kpis'] ?? [];
$matrix            = $analytics['matrix'] ?? ['PASS' => ['APPROVED' => 0, 'REJECTED' => 0], 'NEEDS_LOOK' => ['APPROVED' => 0, 'REJECTED' => 0], 'FAIL' => ['APPROVED' => 0, 'REJECTED' => 0]];
$rulesBreakdown    = $analytics['rules_breakdown'] ?? [];
$recurringPatterns = $analytics['recurring_patterns'] ?? [];
$timeline          = $analytics['timeline'] ?? [];
$cases             = $analytics['cases'] ?? [];
$traceRuns         = $analytics['traceability_runs'] ?? [];
$campaignsList     = $analytics['campaigns_list'] ?? [];

// 5. Server-Side CSV Export (?export=csv)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ai-override-traceability-report-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, [
        'Asset Name',
        'Version',
        'Campaign',
        'Disagreement Type',
        'Rule(s)',
        'AI Original Verdict',
        'AI Original Avg Score',
        'Checker Final Decision',
        'Reviewer',
        'Reviewer Rationale',
        'Timestamp',
        'Execution ID',
        'AI Response ID',
        'Model Name',
        'Model Version',
        'Prompt Template Version',
        'Guideline Document Version',
        'Retry Count'
    ]);
    foreach ($cases as $cs) {
        $tr = $cs['traceability'] ?? [];
        fputcsv($out, [
            $cs['asset_name'] ?? '',
            $cs['version_label'] ?? '',
            $cs['campaign_name'] ?? '',
            $cs['case_badge'] ?? '',
            $cs['rules_str'] ?? '',
            $cs['ai_verdict'] ?? '',
            $cs['ai_avg_score'] ?? 0,
            $cs['checker_decision'] ?? '',
            $cs['checker_name'] ?? '',
            $cs['rationale'] ?? '',
            $cs['timestamp'] ?? '',
            $tr['execution_id'] ?? '',
            $tr['response_id'] ?? '',
            $tr['model_name'] ?? '',
            $tr['model_version'] ?? '',
            $tr['prompt_version'] ?? '',
            $tr['guideline_version'] ?? '',
            $tr['retry_count'] ?? 0
        ]);
    }
    fclose($out);
    exit;
}

$adminDashUrl = function_exists('pcs_url') ? pcs_url('admin-dashboard.php') : 'admin-dashboard.php';
$auditLogUrl  = function_exists('pcs_url') ? pcs_url('audit-log.php') : 'audit-log.php';
$selfBaseUrl  = function_exists('pcs_url') ? pcs_url('ai-override-analytics.php') : 'ai-override-analytics.php';
$exportCsvUrl = $selfBaseUrl . (strpos($selfBaseUrl, '?') !== false ? '&' : '?') . http_build_query([
    'days'        => $daysFilter,
    'campaign_id' => $campFilter,
    'pillar'      => $pillarFilter,
    'export'      => 'csv',
]);

$totalReviewed      = (int) ($kpis['total_reviewed'] ?? 0);
$disagreementRate   = (float) ($kpis['disagreement_rate'] ?? 0);
$agreementRate      = (float) ($kpis['agreement_rate'] ?? 100);
$passToRejectCount  = (int) ($kpis['ai_pass_checker_reject'] ?? 0);
$failToApproveCount = (int) ($kpis['ai_fail_checker_approve'] ?? 0);
$criterionOverrides = (int) ($kpis['criterion_overrides'] ?? 0);
$relaxedOverrides   = (int) ($kpis['relaxed_overrides'] ?? 0);
$tightenedOverrides = (int) ($kpis['tightened_overrides'] ?? 0);
$topRuleName        = (string) ($kpis['top_overridden_rule'] ?? '—');
$topRuleCount       = (int) ($kpis['top_overridden_count'] ?? 0);
$multiRunCount      = (int) ($kpis['multi_run_versions'] ?? 0);
$totalScored        = (int) ($kpis['total_versions_scored'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Override &amp; Model Governance Analytics — Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <?php if (function_exists('wp_head')) wp_head(); ?>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #FAF8FF;
            color: #0F172A;
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
        }
        a { text-decoration: none; color: inherit; }
        .mono { font-family: 'JetBrains Mono', monospace; }

        .aoa-main {
            max-width: 1400px;
            margin: 0 auto;
            padding: 28px 28px 64px;
        }

        /* Hero Header */
        .aoa-hero {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .aoa-title {
            font-size: 26px;
            font-weight: 800;
            color: #161B2E;
            letter-spacing: -0.02em;
            line-height: 1.2;
        }
        .aoa-hero-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .aoa-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
            border: 1px solid #E2E8F0;
            background: #FFFFFF;
            color: #1E293B;
        }
        .aoa-btn:hover { background: #F1F5F9; border-color: #CBD5E1; }
        .aoa-btn-primary {
            background: #373E8C;
            color: #FFFFFF;
            border-color: #373E8C;
            box-shadow: 0 2px 6px rgba(55, 62, 140, 0.2);
        }
        .aoa-btn-primary:hover { background: #2B3170; color: #FFFFFF; border-color: #2B3170; }

        /* Filter Bar */
        .aoa-filter-bar {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 22px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        }
        .aoa-filter-form {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .aoa-filter-group {
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .aoa-filter-label {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748B;
        }
        .aoa-select {
            padding: 7px 12px;
            border-radius: 8px;
            border: 1px solid #CBD5E1;
            background: #F8FAFC;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            color: #1E293B;
            outline: none;
            cursor: pointer;
        }
        .aoa-select:focus { border-color: #4F56A6; background: #FFFFFF; }
        .aoa-dataset-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            padding: 6px 12px;
            border-radius: 999px;
        }
        .aoa-dot-live { width: 8px; height: 8px; border-radius: 50%; background: #10B981; display: inline-block; }

        /* 4 KPI Strip */
        .aoa-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }
        @media (max-width: 1080px) { .aoa-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .aoa-kpi-grid { grid-template-columns: 1fr; } }

        .aoa-kpi-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 18px 18px 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 8px;
            transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
            cursor: pointer;
        }
        .aoa-kpi-card:hover {
            transform: translateY(-2px);
            border-color: #C7D2FE;
            box-shadow: 0 8px 20px -6px rgba(55, 62, 140, 0.12);
        }
        .aoa-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .aoa-kpi-label {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748B;
        }
        .aoa-kpi-tag {
            font-size: 10.5px;
            font-weight: 800;
            padding: 2px 8px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .tag-indigo { background: #EEF2FF; color: #373E8C; }
        .tag-rose   { background: #FFF1F2; color: #BE123C; }
        .tag-amber  { background: #FFFBEB; color: #B45309; }
        .tag-emerald{ background: #ECFDF5; color: #047857; }
        .tag-slate  { background: #F1F5F9; color: #334155; }

        .aoa-kpi-val {
            font-size: 30px;
            font-weight: 800;
            color: #0F172A;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }
        .aoa-kpi-val.val-rose { color: #E11D48; }
        .aoa-kpi-val.val-amber { color: #D97706; }
        .aoa-kpi-val.val-indigo { color: #373E8C; }
        .aoa-kpi-sub {
            font-size: 12px;
            color: #64748B;
            line-height: 1.4;
        }

        /* Section Cards & 2-Column Grids */
        .aoa-grid-2col {
            display: grid;
            grid-template-columns: 1.65fr 1fr;
            gap: 20px;
            margin-bottom: 22px;
            align-items: stretch;
        }
        .aoa-grid-diag {
            display: grid;
            grid-template-columns: minmax(330px, 0.72fr) 1.48fr;
            gap: 20px;
            margin-bottom: 24px;
            align-items: stretch;
        }
        @media (max-width: 1060px) {
            .aoa-grid-2col, .aoa-grid-diag { grid-template-columns: 1fr; }
        }

        .aoa-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            padding: 20px 22px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.02);
            display: flex;
            flex-direction: column;
        }
        .aoa-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }
        .aoa-card-title {
            font-size: 16px;
            font-weight: 800;
            color: #161B2E;
        }

        /* Time-Series Chart */
        .aoa-chart-legend {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            font-size: 11.5px;
            font-weight: 600;
            color: #475569;
        }
        .aoa-legend-item { display: inline-flex; align-items: center; gap: 5px; }
        .aoa-legend-swatch { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }

        .aoa-timeline-wrap {
            margin-top: 4px;
            padding-top: 14px;
            border-top: 1px solid #F1F5F9;
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow-x: auto;
            overflow-y: hidden;
        }
        .aoa-bars-stage {
            margin-top: auto;
            display: grid;
            grid-auto-flow: column;
            grid-auto-columns: minmax(56px, 1fr);
            gap: 14px;
            align-items: end;
            min-height: 270px;
            height: auto;
            padding: 16px 12px 12px;
            background: linear-gradient(to bottom, #F1F5F9 1px, transparent 1px) 0 0 / 100% 25%;
        }
        .aoa-bar-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            position: relative;
        }
        .aoa-bar-rate {
            font-size: 10.5px;
            font-weight: 800;
            color: #373E8C;
            background: #EEF2FF;
            padding: 2px 6px;
            border-radius: 6px;
        }
        .aoa-bar-rate.is-zero {
            color: #059669;
            background: #ECFDF5;
        }
        .aoa-bar-stack {
            width: 34px;
            border-radius: 7px 7px 3px 3px;
            overflow: hidden;
            display: flex;
            flex-direction: column-reverse;
            background: #F1F5F9;
            min-height: 10px;
            box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
        }
        .seg-aligned   { background: #10B981; }
        .seg-rule-ovr  { background: #6366F1; }
        .seg-fail-appr { background: #F59E0B; }
        .seg-pass-rej  { background: #E11D48; }
        .aoa-bar-date {
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            white-space: nowrap;
        }
        .aoa-bar-count {
            font-size: 10px;
            color: #94A3B8;
        }

        /* Rule Breakdown Bars */
        .aoa-rule-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .aoa-rule-item {
            padding: 13px 14px;
            border-radius: 12px;
            border: 1px solid #E2E8F0;
            background: #F8FAFC;
        }
        .aoa-rule-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 6px;
        }
        .aoa-rule-code {
            font-size: 12px;
            font-weight: 800;
            color: #1E293B;
        }
        .aoa-rule-rate {
            font-size: 12.5px;
            font-weight: 800;
            color: #373E8C;
        }
        .aoa-rule-name {
            font-size: 12px;
            color: #475569;
            margin-bottom: 8px;
        }
        .aoa-progress-track {
            height: 8px;
            width: 100%;
            background: #E2E8F0;
            border-radius: 999px;
            overflow: hidden;
            display: flex;
        }
        .aoa-rule-splits {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
            color: #64748B;
            margin-top: 8px;
            flex-wrap: wrap;
            gap: 6px;
        }

        /* 3x2 Confusion Matrix (Compact Width, Full Vertical Stretch, Diagonal AI \ Checker Corner) */
        .aoa-matrix-grid {
            flex: 1;
            display: grid;
            grid-template-columns: 112px minmax(0, 1fr) minmax(0, 1fr);
            grid-template-rows: 52px repeat(3, minmax(92px, 1fr));
            gap: 10px;
        }
        .aoa-matrix-corner {
            position: relative;
            border: 1px solid #C7D2FE;
            border-radius: 10px;
            overflow: hidden;
            background: #F8FAFC;
        }
        .aoa-matrix-corner svg {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            display: block;
            pointer-events: none;
        }
        .aoa-matrix-corner .corner-checker {
            position: absolute;
            top: 8px;
            right: 9px;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            color: #373E8C;
            line-height: 1;
            z-index: 1;
        }
        .aoa-matrix-corner .corner-ai {
            position: absolute;
            bottom: 8px;
            left: 11px;
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #334155;
            line-height: 1;
            z-index: 1;
        }
        .aoa-matrix-th {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #373E8C;
            background: #EEF2FF;
            border: 1px solid #C7D2FE;
            border-radius: 10px;
            padding: 6px 8px;
            text-align: center;
        }
        .aoa-matrix-row-lbl {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 5px;
            font-size: 12px;
            font-weight: 800;
            color: #1E293B;
            padding: 10px 8px;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            text-align: center;
        }
        .aoa-matrix-cell {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 12px;
            border-radius: 12px;
            border: 1.5px solid #E2E8F0;
            text-align: center;
            cursor: pointer;
            transition: all 0.15s ease;
            position: relative;
        }
        .aoa-matrix-cell:hover, .aoa-matrix-cell.active-filter {
            transform: scale(1.02);
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.1);
            outline: 2px solid #373E8C;
        }
        .cell-aligned { background: #ECFDF5; border-color: #A7F3D0; color: #065F46; }
        .cell-fn      { background: #FFF1F2; border-color: #FECDD3; color: #9F1239; }
        .cell-fp      { background: #FFFBEB; border-color: #FDE68A; color: #92400E; }
        .cell-gray    { background: #EEF2FF; border-color: #C7D2FE; color: #3730A3; }

        .aoa-cell-num { font-size: 28px; font-weight: 800; line-height: 1; }

        /* Recurring AI Error Patterns */
        .aoa-pattern-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
            max-height: 410px;
            overflow-y: auto;
            padding-right: 4px;
        }
        .aoa-pattern-card {
            border: 1px solid #E2E8F0;
            border-left: 4px solid #4F56A6;
            border-radius: 12px;
            padding: 13px 15px;
            background: #FFFFFF;
        }
        .aoa-pattern-card.is-critical { border-left-color: #E11D48; background: #FFFDFE; }
        .aoa-pattern-card.is-warning  { border-left-color: #D97706; background: #FFFFFD; }
        .aoa-pattern-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 6px;
        }
        .aoa-pattern-title {
            font-size: 13.5px;
            font-weight: 800;
            color: #0F172A;
        }
        .aoa-pattern-quote {
            font-size: 12px;
            color: #475569;
            background: #F8FAFC;
            border-radius: 8px;
            padding: 7px 10px;
            margin: 7px 0;
            border: 1px dashed #CBD5E1;
        }
        .aoa-pattern-rec {
            font-size: 12px;
            color: #1E3A8A;
            background: #EEF2FF;
            border-radius: 8px;
            padding: 7px 10px;
            line-height: 1.45;
        }

        /* Bottom Ledger Tabs & Tables */
        .aoa-tabs-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            border-bottom: 1px solid #E2E8F0;
            padding-bottom: 14px;
            margin-bottom: 16px;
        }
        .aoa-tab-group { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .aoa-tab-btn {
            padding: 8px 16px;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
            background: #F8FAFC;
            color: #475569;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s;
        }
        .aoa-tab-btn.active {
            background: #373E8C;
            color: #FFFFFF;
            border-color: #373E8C;
        }
        .aoa-search-input {
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid #CBD5E1;
            font-family: inherit;
            font-size: 13px;
            min-width: 250px;
            outline: none;
        }
        .aoa-search-input:focus { border-color: #373E8C; }

        .aoa-table-wrap { overflow-x: auto; }
        .aoa-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }
        .aoa-table th {
            text-align: left;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748B;
            padding: 11px 12px;
            background: #F8FAFC;
            border-bottom: 1px solid #E2E8F0;
            white-space: nowrap;
        }
        .aoa-table td {
            padding: 13px 12px;
            border-bottom: 1px solid #F1F5F9;
            vertical-align: top;
            color: #1E293B;
        }
        .aoa-table tr:hover td { background: #FAF9FF; }

        .aoa-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            white-space: nowrap;
        }
        .pill-pass-rej  { background: #FFF1F2; color: #BE123C; border: 1px solid #FECDD3; }
        .pill-fail-appr { background: #FFFBEB; color: #B45309; border: 1px solid #FDE68A; }
        .pill-rule-ovr  { background: #EEF2FF; color: #373E8C; border: 1px solid #C7D2FE; }
        .pill-pass      { background: #ECFDF5; color: #047857; }
        .pill-fail      { background: #FEF2F2; color: #DC2626; }
        .pill-look      { background: #FFFBEB; color: #D97706; }

        .aoa-trace-chip {
            display: inline-block;
            background: #F1F5F9;
            border: 1px solid #E2E8F0;
            border-radius: 6px;
            padding: 2px 7px;
            font-size: 11px;
            color: #334155;
            margin: 2px 3px 2px 0;
        }
        .aoa-active-filter-banner {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            background: #EEF2FF;
            border: 1px solid #C7D2FE;
            color: #1E3A8A;
            padding: 9px 14px;
            border-radius: 10px;
            font-size: 12.5px;
            font-weight: 700;
            margin-bottom: 12px;
        }
        .aoa-link-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 5px 10px;
            border-radius: 7px;
            font-size: 11.5px;
            font-weight: 700;
            background: #EEF2FF;
            color: #373E8C;
            border: 1px solid #C7D2FE;
            white-space: nowrap;
        }
        .aoa-link-btn:hover { background: #373E8C; color: #FFFFFF; }
    </style>
</head>
<body>

    <?php
    if (function_exists('pcs_render_top_navbar')) {
        pcs_render_top_navbar([
            'user'              => $currentUser,
            'all_campaigns_url' => $adminDashUrl . '#campaigns-section',
            'btn_text'          => 'All Campaigns',
        ]);
    } else {
        @include __DIR__ . '/navbar.php';
    }
    ?>

    <main class="aoa-main">
        <!-- 1. HERO -->
        <div class="aoa-hero">
            <h1 class="aoa-title">AI Override Analytics</h1>
            <div class="aoa-hero-actions">
                <a href="<?= esc_url($adminDashUrl) ?>" class="aoa-btn">&larr; Admin Dashboard</a>
                <a href="<?= esc_url($auditLogUrl . '?mode=all') ?>" class="aoa-btn">Immutable Audit Log</a>
                <a href="<?= esc_url($exportCsvUrl) ?>" class="aoa-btn aoa-btn-primary">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span>Export Analytics CSV</span>
                </a>
            </div>
        </div>

        <!-- 2. FILTER TOOLBAR -->
        <div class="aoa-filter-bar">
            <form method="get" action="<?= esc_url($selfBaseUrl) ?>" class="aoa-filter-form">
                <div class="aoa-filter-group">
                    <select name="days" class="aoa-select" onchange="this.form.submit()">
                        <option value="all" <?= $daysFilter === 'all' ? 'selected' : '' ?>>All Time</option>
                        <option value="7" <?= $daysFilter === '7' ? 'selected' : '' ?>>Last 7 Days</option>
                        <option value="14" <?= $daysFilter === '14' ? 'selected' : '' ?>>Last 14 Days</option>
                        <option value="30" <?= $daysFilter === '30' ? 'selected' : '' ?>>Last 30 Days</option>
                    </select>
                </div>

                <div class="aoa-filter-group">
                    <span class="aoa-filter-label">Campaign:</span>
                    <select name="campaign_id" class="aoa-select" onchange="this.form.submit()">
                        <option value="0">All Campaigns (<?= count($campaignsList) ?>)</option>
                        <?php foreach ($campaignsList as $cOpt): ?>
                            <option value="<?= (int) $cOpt['id'] ?>" <?= $campFilter === (int) $cOpt['id'] ? 'selected' : '' ?>>
                                <?= esc_html($cOpt['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="aoa-filter-group">
                    <span class="aoa-filter-label">Rule Pillar:</span>
                    <select name="pillar" class="aoa-select" onchange="this.form.submit()">
                        <option value="all" <?= $pillarFilter === 'all' ? 'selected' : '' ?>>All Compliance Rules</option>
                        <option value="foreign_logo" <?= $pillarFilter === 'foreign_logo' ? 'selected' : '' ?>>Rule FL-01 · Foreign Logos</option>
                        <option value="guideline" <?= $pillarFilter === 'guideline' ? 'selected' : '' ?>>Spec BG-01 · Brand Guidelines</option>
                        <option value="mas_rule" <?= $pillarFilter === 'mas_rule' ? 'selected' : '' ?>>MAS FSG-03 / G04 / SDIC</option>
                    </select>
                </div>

                <?php if ($daysFilter !== 'all' || $campFilter > 0 || $pillarFilter !== 'all'): ?>
                    <a href="<?= esc_url($selfBaseUrl) ?>" class="aoa-btn" style="padding: 6px 12px; font-size: 12px;">Reset Filters</a>
                <?php endif; ?>
            </form>

            <div class="aoa-dataset-pill">
                <span class="aoa-dot-live"></span>
                <span><strong><?= $totalScored ?></strong> versions analyzed</span>
            </div>
        </div>

        <!-- 3. 4 EXECUTIVE KPI CARDS -->
        <section class="aoa-kpi-grid">
            <div class="aoa-kpi-card" onclick="filterCaseTable('ALL', 'All Disagreements & Overrides')">
                <div class="aoa-kpi-top">
                    <span class="aoa-kpi-label">Disagreement</span>
                    <span class="aoa-kpi-tag tag-indigo"><?= number_format($agreementRate, 1) ?>% Aligned</span>
                </div>
                <div class="aoa-kpi-val val-indigo"><?= number_format($disagreementRate, 1) ?>%</div>
                <div class="aoa-kpi-sub">
                    <strong><?= (int) ($kpis['disagreed_versions'] ?? 0) ?></strong> of <strong><?= $totalReviewed ?></strong> reviewed versions diverged from AI.
                </div>
            </div>

            <div class="aoa-kpi-card" onclick="filterCaseTable('TYPE:AI_PASS_CHECKER_REJECT', 'False Negative (AI PASS → Checker REJECT)')">
                <div class="aoa-kpi-top">
                    <span class="aoa-kpi-label">False Negative</span>
                    <span class="aoa-kpi-tag tag-rose">AI Pass &rarr; Reject</span>
                </div>
                <div class="aoa-kpi-val val-rose"><?= $passToRejectCount ?></div>
                <div class="aoa-kpi-sub">
                    Violations missed by AI (&ge;71) and rejected by Checker.
                </div>
            </div>

            <div class="aoa-kpi-card" onclick="filterCaseTable('TYPE:AI_FAIL_CHECKER_APPROVE', 'False Positive (AI FAIL → Checker APPROVE)')">
                <div class="aoa-kpi-top">
                    <span class="aoa-kpi-label">False Positive</span>
                    <span class="aoa-kpi-tag tag-amber">AI Fail &rarr; Approve</span>
                </div>
                <div class="aoa-kpi-val val-amber"><?= $failToApproveCount ?></div>
                <div class="aoa-kpi-sub">
                    Over-flagged by AI (&le;30) and cleared by Checker.
                </div>
            </div>

            <div class="aoa-kpi-card" onclick="switchLedgerTab('trace')">
                <div class="aoa-kpi-top">
                    <span class="aoa-kpi-label">Most Overridden</span>
                    <span class="aoa-kpi-tag tag-emerald"><?= $topRuleCount ?> overrides</span>
                </div>
                <div class="aoa-kpi-val" style="font-size: 22px; line-height: 1.3; color: #161B2E;"><?= esc_html($topRuleName) ?></div>
                <div class="aoa-kpi-sub">
                    <strong><?= $criterionOverrides ?></strong> total rule overrides · <strong><?= $multiRunCount ?></strong> re-scored diffs logged.
                </div>
            </div>
        </section>

        <!-- 4. CHARTS ROW: TIME-SERIES TREND + OVERRIDES BY RULE -->
        <section class="aoa-grid-2col">
            <!-- Left: Time-Series Disagreement Chart -->
            <div class="aoa-card">
                <div class="aoa-card-header">
                    <h2 class="aoa-card-title">Override Over Time</h2>
                    <div class="aoa-chart-legend">
                        <span class="aoa-legend-item"><span class="aoa-legend-swatch seg-pass-rej"></span>False Negative</span>
                        <span class="aoa-legend-item"><span class="aoa-legend-swatch seg-fail-appr"></span>False Positive</span>
                        <span class="aoa-legend-item"><span class="aoa-legend-swatch seg-rule-ovr"></span>Rule Override</span>
                        <span class="aoa-legend-item"><span class="aoa-legend-swatch seg-aligned"></span>Aligned</span>
                    </div>
                </div>

                <div class="aoa-timeline-wrap">
                    <?php if (empty($timeline)): ?>
                        <div style="padding: 48px 16px; text-align: center; color: #94A3B8; font-size: 13px;">
                            No completed Checker reviews in the selected filter window yet.
                        </div>
                    <?php else:
                        $maxBucketTotal = 1;
                        foreach ($timeline as $tb) {
                            if ((int) $tb['reviewed'] > $maxBucketTotal) {
                                $maxBucketTotal = (int) $tb['reviewed'];
                            }
                        }
                    ?>
                        <div class="aoa-bars-stage">
                            <?php foreach ($timeline as $tb):
                                $revCnt  = (int) $tb['reviewed'];
                                $totalPx = max(24, (int) round(($revCnt / $maxBucketTotal) * 180));
                                $pRej    = (int) $tb['pass_to_reject'];
                                $fApp    = (int) $tb['fail_to_approve'];
                                $rOvr    = (int) $tb['rule_overrides'];
                                $algn    = (int) $tb['aligned'];
                                $dRate   = (float) $tb['disagreement_rate'];

                                $hPassRej = $revCnt > 0 ? round(($pRej / $revCnt) * $totalPx) : 0;
                                $hFailApp = $revCnt > 0 ? round(($fApp / $revCnt) * $totalPx) : 0;
                                $hRuleOvr = $revCnt > 0 ? round(($rOvr / $revCnt) * $totalPx) : 0;
                                $hAligned = max(0, $totalPx - $hPassRej - $hFailApp - $hRuleOvr);
                                $tip = sprintf(
                                    '%s: %d reviewed (%d Aligned, %d False Negative, %d False Positive, %d Rule Override) · %.1f%% disagreement',
                                    $tb['label'], $revCnt, $algn, $pRej, $fApp, $rOvr, $dRate
                                );
                            ?>
                                <div class="aoa-bar-col" title="<?= esc_attr($tip) ?>">
                                    <span class="aoa-bar-rate <?= $dRate == 0.0 ? 'is-zero' : '' ?>"><?= number_format($dRate, 0) ?>%</span>
                                    <div class="aoa-bar-stack" style="height: <?= $totalPx ?>px;">
                                        <?php if ($hAligned > 0): ?><div class="seg-aligned" style="height: <?= $hAligned ?>px;"></div><?php endif; ?>
                                        <?php if ($hRuleOvr > 0): ?><div class="seg-rule-ovr" style="height: <?= $hRuleOvr ?>px;"></div><?php endif; ?>
                                        <?php if ($hFailApp > 0): ?><div class="seg-fail-appr" style="height: <?= $hFailApp ?>px;"></div><?php endif; ?>
                                        <?php if ($hPassRej > 0): ?><div class="seg-pass-rej" style="height: <?= $hPassRej ?>px;"></div><?php endif; ?>
                                    </div>
                                    <span class="aoa-bar-date"><?= esc_html($tb['label']) ?></span>
                                    <span class="aoa-bar-count"><?= $revCnt ?> rev</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right: Overrides by Compliance Rule -->
            <div class="aoa-card">
                <div class="aoa-card-header">
                    <h2 class="aoa-card-title">Overrides by Compliance Rule</h2>
                </div>

                <div class="aoa-rule-list">
                    <?php foreach ($rulesBreakdown as $rb):
                        $tot = max(1, (int) $rb['total']);
                        $ovr = (int) $rb['overrides'];
                        $rel = (int) $rb['relaxed'];
                        $tig = (int) $rb['tightened'];
                        $alignedCnt = max(0, (int) $rb['total'] - $ovr);
                        $relPct = round(($rel / $tot) * 100, 1);
                        $tigPct = round(($tig / $tot) * 100, 1);
                        $alignedPct = max(0, round(100 - $tigPct - $relPct, 1));
                    ?>
                        <div class="aoa-rule-item" onclick="filterCaseTable('PILLAR:<?= esc_js($rb['key']) ?>', 'Rule Pillar: <?= esc_js($rb['code']) ?>')" style="cursor:pointer;">
                            <div class="aoa-rule-top">
                                <span class="aoa-rule-code"><?= esc_html($rb['code']) ?></span>
                                <span class="aoa-rule-rate"><?= (int) $ovr ?> overrides (<?= number_format((float) $rb['override_rate'], 1) ?>%)</span>
                            </div>
                            <div class="aoa-rule-name"><?= esc_html($rb['name']) ?></div>
                            <div class="aoa-progress-track" title="AI & Checker Aligned (No Override): <?= $alignedCnt ?> checks (<?= $alignedPct ?>%)">
                                <div style="width: <?= min(100, $tigPct) ?>%; background: #E11D48;" title="Tightened (False Negative / AI Pass → Fail): <?= $tig ?>"></div>
                                <div style="width: <?= min(100 - min(100, $tigPct), $relPct) ?>%; background: #F59E0B;" title="Relaxed (False Positive / AI Fail → Pass): <?= $rel ?>"></div>
                            </div>
                            <div class="aoa-rule-splits">
                                <span>Evaluated: <strong><?= (int) $rb['total'] ?></strong> checks</span>
                                <span><strong style="color:#BE123C;"><?= $tig ?></strong> tightened · <strong style="color:#B45309;"><?= $rel ?></strong> relaxed</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <!-- 5. DIAGNOSTICS ROW: 3x2 CONFUSION MATRIX + RECURRING AI ERRORS -->
        <section class="aoa-grid-diag">
            <!-- Left: 3x2 Confusion Matrix -->
            <div class="aoa-card">
                <div class="aoa-card-header">
                    <h2 class="aoa-card-title">AI vs. Checker Matrix</h2>
                </div>

                <div class="aoa-matrix-grid" role="grid" aria-label="AI vs Checker Matrix">
                    <!-- Header Row: Diagonal AI \ Checker Corner + APPROVED + REJECTED -->
                    <div class="aoa-matrix-corner" aria-hidden="true">
                        <svg preserveAspectRatio="none" viewBox="0 0 100 100">
                            <polygon points="0,0 100,0 100,100" fill="#EEF2FF"/>
                            <polygon points="0,0 0,100 100,100" fill="#F8FAFC"/>
                            <line x1="0" y1="0" x2="100" y2="100" stroke="#C7D2FE" stroke-width="1.5" vector-effect="non-scaling-stroke"/>
                        </svg>
                        <span class="corner-checker">Checker</span>
                        <span class="corner-ai">AI</span>
                    </div>
                    <div class="aoa-matrix-th">APPROVED</div>
                    <div class="aoa-matrix-th">REJECTED</div>

                    <!-- Row 1: AI PASS -->
                    <div class="aoa-matrix-row-lbl">
                        <span class="aoa-pill pill-pass">PASS</span>
                        <span style="font-size:10.5px;color:#64748B;font-weight:600;">71–100</span>
                    </div>
                    <div class="aoa-matrix-cell cell-aligned" data-cell="PASS__APPROVED" title="True Compliant: AI PASS × Checker APPROVED" onclick="filterCaseTable('CELL:PASS__APPROVED', 'Matrix: AI PASS × Checker APPROVED')">
                        <span class="aoa-cell-num"><?= (int) ($matrix['PASS']['APPROVED'] ?? 0) ?></span>
                    </div>
                    <div class="aoa-matrix-cell cell-fn" data-cell="PASS__REJECTED" title="False Negative: AI PASS × Checker REJECTED" onclick="filterCaseTable('CELL:PASS__REJECTED', 'Matrix: AI PASS × Checker REJECTED (False Negative)')">
                        <span class="aoa-cell-num"><?= (int) ($matrix['PASS']['REJECTED'] ?? 0) ?></span>
                    </div>

                    <!-- Row 2: AI NEEDS LOOK -->
                    <div class="aoa-matrix-row-lbl">
                        <span class="aoa-pill pill-look">NEEDS LOOK</span>
                        <span style="font-size:10.5px;color:#64748B;font-weight:600;">31–70</span>
                    </div>
                    <div class="aoa-matrix-cell cell-gray" data-cell="NEEDS_LOOK__APPROVED" title="Escalated to Checker → Approved" onclick="filterCaseTable('CELL:NEEDS_LOOK__APPROVED', 'Matrix: AI NEEDS LOOK × Checker APPROVED')">
                        <span class="aoa-cell-num"><?= (int) ($matrix['NEEDS_LOOK']['APPROVED'] ?? 0) ?></span>
                    </div>
                    <div class="aoa-matrix-cell cell-gray" data-cell="NEEDS_LOOK__REJECTED" title="Escalated to Checker → Rejected" onclick="filterCaseTable('CELL:NEEDS_LOOK__REJECTED', 'Matrix: AI NEEDS LOOK × Checker REJECTED')">
                        <span class="aoa-cell-num"><?= (int) ($matrix['NEEDS_LOOK']['REJECTED'] ?? 0) ?></span>
                    </div>

                    <!-- Row 3: AI FAIL -->
                    <div class="aoa-matrix-row-lbl">
                        <span class="aoa-pill pill-fail">FAIL</span>
                        <span style="font-size:10.5px;color:#64748B;font-weight:600;">0–30</span>
                    </div>
                    <div class="aoa-matrix-cell cell-fp" data-cell="FAIL__APPROVED" title="False Positive: AI FAIL × Checker APPROVED" onclick="filterCaseTable('CELL:FAIL__APPROVED', 'Matrix: AI FAIL × Checker APPROVED (False Positive)')">
                        <span class="aoa-cell-num"><?= (int) ($matrix['FAIL']['APPROVED'] ?? 0) ?></span>
                    </div>
                    <div class="aoa-matrix-cell cell-aligned" data-cell="FAIL__REJECTED" title="True Breach: AI FAIL × Checker REJECTED" onclick="filterCaseTable('CELL:FAIL__REJECTED', 'Matrix: AI FAIL × Checker REJECTED')">
                        <span class="aoa-cell-num"><?= (int) ($matrix['FAIL']['REJECTED'] ?? 0) ?></span>
                    </div>
                </div>
            </div>

            <!-- Right: Recurring AI Errors Frequently Corrected by Checkers -->
            <div class="aoa-card">
                <div class="aoa-card-header">
                    <h2 class="aoa-card-title">Errors Frequently Corrected</h2>
                </div>

                <?php if (empty($recurringPatterns)): ?>
                    <div style="padding: 40px 16px; text-align: center; color: #94A3B8; font-size: 13px;">
                        No recurring AI disagreement patterns detected in this filter scope.
                    </div>
                <?php else: ?>
                    <div class="aoa-pattern-list">
                        <?php foreach ($recurringPatterns as $rp):
                            $isCrit = ($rp['severity_class'] ?? '') === 'critical';
                        ?>
                            <div class="aoa-pattern-card <?= $isCrit ? 'is-critical' : 'is-warning' ?>">
                                <div class="aoa-pattern-head">
                                    <span class="aoa-pattern-title"><?= esc_html($rp['title']) ?></span>
                                    <div style="display:flex;align-items:center;gap:6px;">
                                        <span class="aoa-kpi-tag <?= $isCrit ? 'tag-rose' : 'tag-amber' ?>"><?= esc_html($rp['error_type']) ?></span>
                                        <span class="aoa-kpi-tag tag-indigo"><?= (int) $rp['count'] ?> <?= (int) $rp['count'] === 1 ? 'case' : 'cases' ?> (<?= number_format((float) $rp['share_pct'], 0) ?>%)</span>
                                    </div>
                                </div>
                                <div style="font-size:11.5px;color:#64748B;font-weight:600;">
                                    Rule: <strong style="color:#1E293B;"><?= esc_html($rp['rule_code']) ?></strong> · Pillar: <?= esc_html($rp['pillar_name']) ?>
                                </div>
                                <div class="aoa-pattern-quote">
                                    <strong>Sample Checker Rationale:</strong> &ldquo;<?= esc_html($rp['sample_reason']) ?>&rdquo;
                                </div>
                                <div class="aoa-pattern-rec">
                                    <strong>AI Tuning Action:</strong> <?= esc_html($rp['recommendation']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- 6. TABBED BOTTOM LEDGER: DISAGREEMENT EXPLORER + 6-FIELD TRACEABILITY LEDGER -->
        <section class="aoa-card" id="aoa-ledger-section">
            <div class="aoa-tabs-bar">
                <div class="aoa-tab-group">
                    <button type="button" class="aoa-tab-btn active" id="tabBtnCases" onclick="switchLedgerTab('cases')">
                        Disagreement &amp; Override Explorer (<?= count($cases) ?>)
                    </button>
                    <button type="button" class="aoa-tab-btn" id="tabBtnTrace" onclick="switchLedgerTab('trace')">
                        AI Model Traceability &amp; Reproducibility Ledger (<?= count($traceRuns) ?>)
                    </button>
                </div>
                <input type="text" id="aoaSearchInput" class="aoa-search-input" placeholder="Search asset, rule, model, execution ID, reason..." oninput="applyTextSearch(this.value)">
            </div>

            <div class="aoa-active-filter-banner" id="aoaActiveFilterBanner">
                <span id="aoaActiveFilterLabel">Filtered View</span>
                <button type="button" class="aoa-btn" style="padding:4px 10px;font-size:11.5px;" onclick="filterCaseTable('ALL', '')">Clear Selection &times;</button>
            </div>

            <!-- PANEL A: DISAGREEMENT & OVERRIDE CASES -->
            <div id="ledgerPanelCases" class="aoa-table-wrap">
                <?php if (empty($cases)): ?>
                    <div style="padding: 44px 16px; text-align: center; color: #94A3B8; font-size: 13.5px;">
                        No AI–Checker disagreement or override cases recorded for the selected filters.
                    </div>
                <?php else: ?>
                    <table class="aoa-table" id="aoaCasesTable">
                        <thead>
                            <tr>
                                <th>Asset &amp; Version</th>
                                <th>Disagreement Type</th>
                                <th>Rule(s)</th>
                                <th>AI Baseline &rarr; Checker</th>
                                <th>Checker Rationale</th>
                                <th>Execution Traceability</th>
                                <th style="text-align:right;">Inspect</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cases as $cs):
                                $tr = $cs['traceability'] ?? [];
                                $cType = $cs['case_type'] ?? '';
                                $pillClass = $cType === 'AI_PASS_CHECKER_REJECT' ? 'pill-pass-rej' : ($cType === 'AI_FAIL_CHECKER_APPROVE' ? 'pill-fail-appr' : 'pill-rule-ovr');
                                $aiVdClass = ($cs['ai_verdict'] === 'PASS') ? 'pill-pass' : (($cs['ai_verdict'] === 'FAIL') ? 'pill-fail' : 'pill-look');
                                $chkClass  = ($cs['checker_decision'] === 'APPROVED') ? 'pill-pass' : (($cs['checker_decision'] === 'REJECTED') ? 'pill-fail' : 'pill-look');
                            ?>
                                <tr class="aoa-case-row"
                                    data-type="<?= esc_attr($cType) ?>"
                                    data-cell="<?= esc_attr($cs['matrix_cell'] ?? '') ?>"
                                    data-pillar="<?= esc_attr($cs['pillar_key'] ?? '') ?>">
                                    <td>
                                        <div style="font-weight:800;color:#0F172A;"><?= esc_html($cs['asset_name']) ?> <span class="mono" style="color:#373E8C;"><?= esc_html($cs['version_label']) ?></span></div>
                                        <div style="font-size:11.5px;color:#64748B;margin-top:2px;"><?= esc_html($cs['campaign_name']) ?></div>
                                        <div style="font-size:11px;color:#94A3B8;margin-top:2px;">
                                            <?= esc_html($cs['timestamp']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="aoa-pill <?= $pillClass ?>"><?= esc_html($cs['case_badge']) ?></span>
                                    </td>
                                    <td>
                                        <span class="mono" style="font-weight:700;font-size:11.5px;color:#1E293B;"><?= esc_html($cs['rules_str']) ?></span>
                                    </td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                            <span class="aoa-pill <?= $aiVdClass ?>">AI: <?= esc_html(str_replace('_', ' ', $cs['ai_verdict'])) ?> (<?= (int) $cs['ai_min_score'] ?>)</span>
                                            <span>&rarr;</span>
                                            <span class="aoa-pill <?= $chkClass ?>"><?= esc_html($cs['checker_decision']) ?></span>
                                        </div>
                                        <?php if (!empty($cs['criterion_details'])): ?>
                                            <div style="font-size:11px;color:#64748B;margin-top:4px;">
                                                <?php foreach ($cs['criterion_details'] as $cd): ?>
                                                    <div><?= esc_html($cd['rule_code']) ?>: <?= esc_html($cd['ai_verdict']) ?> (<?= (int) $cd['ai_score'] ?>) &rarr; <strong><?= esc_html($cd['final_verdict']) ?></strong></div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="max-width:310px;">
                                        <div style="line-height:1.45;color:#1E293B;"><?= esc_html($cs['rationale']) ?></div>
                                        <div style="font-size:11px;color:#64748B;margin-top:3px;">Reviewer: <strong><?= esc_html($cs['checker_name']) ?></strong></div>
                                    </td>
                                    <td>
                                        <span class="aoa-trace-chip mono" title="Execution ID"><?= esc_html($tr['execution_id'] ?? '—') ?></span><br>
                                        <span class="aoa-trace-chip" title="Model Version"><?= esc_html($tr['model_version'] ?? '—') ?></span>
                                        <span class="aoa-trace-chip" title="Prompt Template Version"><?= esc_html($tr['prompt_short'] ?? 'v2.0') ?></span>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <a href="<?= esc_url($cs['ai_result_url']) ?>" class="aoa-link-btn">AI Report &nearr;</a>
                                        <a href="<?= esc_url($cs['audit_url']) ?>" class="aoa-link-btn" style="margin-left:4px;">Audit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- PANEL B: 6-FIELD AI MODEL TRACEABILITY & REPRODUCIBILITY LEDGER -->
            <div id="ledgerPanelTrace" class="aoa-table-wrap" style="display:none;">
                <table class="aoa-table" id="aoaTraceTable">
                    <thead>
                        <tr>
                            <th>Asset &amp; Version</th>
                            <th>Model Name &amp; Version</th>
                            <th>Prompt Template Version</th>
                            <th>Guideline Document Version</th>
                            <th>Scoring Timestamp &amp; Retries</th>
                            <th>Execution ID / Response ID</th>
                            <th>Reproducibility Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($traceRuns as $run):
                            $tr   = $run['traceability'] ?? [];
                            $diff = $tr['reproducibility_diff'] ?? null;
                        ?>
                            <tr class="aoa-trace-row">
                                <td>
                                    <div style="font-weight:800;color:#0F172A;">
                                        <a href="<?= esc_url($run['ai_result_url']) ?>" style="color:#161B2E;text-decoration:underline;"><?= esc_html($run['asset_name']) ?></a>
                                        <span class="mono" style="color:#373E8C;"><?= esc_html($run['version_label']) ?></span>
                                    </div>
                                    <div style="font-size:11.5px;color:#64748B;"><?= esc_html($run['campaign_name']) ?></div>
                                </td>
                                <td>
                                    <div class="mono" style="font-weight:700;color:#0F172A;"><?= esc_html($tr['model_name'] ?? '—') ?></div>
                                    <div class="mono" style="font-size:11px;color:#64748B;">ver: <?= esc_html($tr['model_version'] ?? '—') ?></div>
                                </td>
                                <td>
                                    <span class="aoa-trace-chip mono"><?= esc_html($tr['prompt_version'] ?? '—') ?></span>
                                </td>
                                <td>
                                    <span class="aoa-trace-chip"><?= esc_html($tr['guideline_version'] ?? '—') ?></span>
                                </td>
                                <td>
                                    <div style="font-weight:600;"><?= esc_html($tr['scoring_timestamp_display'] ?? '—') ?></div>
                                    <div style="font-size:11px;color:#64748B;">
                                        Retries: <strong><?= (int) ($tr['retry_count'] ?? 0) ?></strong>
                                        <?php if (!empty($tr['latency_ms'])): ?> · Latency: <strong><?= number_format(((int) $tr['latency_ms']) / 1000, 2) ?>s</strong><?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="mono" style="font-size:11.5px;font-weight:700;color:#373E8C;"><?= esc_html($tr['execution_id'] ?? '—') ?></div>
                                    <div class="mono" style="font-size:11px;color:#64748B;">resp: <?= esc_html($tr['response_id'] ?? '—') ?></div>
                                </td>
                                <td style="max-width:270px;">
                                    <?php if (!empty($diff)): ?>
                                        <span class="aoa-pill pill-fail-appr"><?= (int) ($tr['run_count'] ?? 2) ?> Runs Logged (<?= (int) $diff['prev_score'] ?> &rarr; <?= (int) $diff['curr_score'] ?>)</span>
                                        <div style="font-size:11px;color:#475569;margin-top:4px;line-height:1.4;"><?= esc_html($diff['root_cause']) ?></div>
                                    <?php else: ?>
                                        <span class="aoa-pill pill-pass"> Baseline Snapshot (Run #1)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
    window.__aoaActiveTab = 'cases';
    window.__aoaFilterCode = 'ALL';
    window.__aoaFilterLabel = '';

    function switchLedgerTab(tab, skipScroll) {
        window.__aoaActiveTab = tab;
        var isTrace = (tab === 'trace');
        var pCases = document.getElementById('ledgerPanelCases');
        var pTrace = document.getElementById('ledgerPanelTrace');
        var bCases = document.getElementById('tabBtnCases');
        var bTrace = document.getElementById('tabBtnTrace');
        if (pCases) pCases.style.display = isTrace ? 'none' : 'block';
        if (pTrace) pTrace.style.display = isTrace ? 'block' : 'none';
        if (bCases) bCases.classList.toggle('active', !isTrace);
        if (bTrace) bTrace.classList.toggle('active', isTrace);
        if (isTrace && !skipScroll) {
            var sec = document.getElementById('aoa-ledger-section');
            if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function filterCaseTable(code, labelText, skipScroll) {
        window.__aoaFilterCode = code;
        window.__aoaFilterLabel = labelText || '';
        switchLedgerTab('cases', true);
        var rows = document.querySelectorAll('.aoa-case-row');
        var banner = document.getElementById('aoaActiveFilterBanner');
        var lbl = document.getElementById('aoaActiveFilterLabel');

        document.querySelectorAll('.aoa-matrix-cell').forEach(function(c) {
            c.classList.remove('active-filter');
            if (code.indexOf('CELL:') === 0 && c.getAttribute('data-cell') === code.substring(5)) {
                c.classList.add('active-filter');
            }
        });

        if (code === 'ALL') {
            rows.forEach(function(r) { r.style.display = ''; });
            if (banner) banner.style.display = 'none';
            return;
        }

        var shown = 0;
        rows.forEach(function(r) {
            var match = false;
            if (code.indexOf('TYPE:') === 0) {
                match = (r.getAttribute('data-type') === code.substring(5));
            } else if (code.indexOf('CELL:') === 0) {
                match = (r.getAttribute('data-cell') === code.substring(5));
            } else if (code.indexOf('PILLAR:') === 0) {
                match = (r.getAttribute('data-pillar') === code.substring(7));
            }
            r.style.display = match ? '' : 'none';
            if (match) shown++;
        });

        if (lbl) lbl.textContent = labelText + ' — Showing ' + shown + ' matching ' + (shown === 1 ? 'record' : 'records');
        if (banner) banner.style.display = 'flex';
        if (!skipScroll) {
            var sec = document.getElementById('aoa-ledger-section');
            if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function applyTextSearch(q) {
        var term = (q || '').toLowerCase().trim();
        document.querySelectorAll('.aoa-case-row, .aoa-trace-row').forEach(function(row) {
            if (!term) {
                row.style.display = '';
            } else {
                row.style.display = row.textContent.toLowerCase().indexOf(term) !== -1 ? '' : 'none';
            }
        });
    }

    // Re-apply active tab & filter state automatically whenever Realtime Cross-Role Sync updates <main> in place
    (function() {
        var mainEl = document.querySelector('main.aoa-main');
        if (!mainEl || typeof MutationObserver === 'undefined') return;
        var obs = new MutationObserver(function() {
            if (window.__aoaActiveTab === 'trace') {
                switchLedgerTab('trace', true);
            } else if (window.__aoaFilterCode && window.__aoaFilterCode !== 'ALL') {
                filterCaseTable(window.__aoaFilterCode, window.__aoaFilterLabel, true);
            }
        });
        obs.observe(mainEl, { childList: true });
    })();
    </script>
    <?php if (function_exists('wp_footer')) wp_footer(); ?>
</body>
</html>
