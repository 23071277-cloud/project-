<?php
/**
 * Enterprise Demo Data Seeder – Brand Compliance AI Platform
 *
 * Populates realistic, 100% WordPress CPT-backed data across ALL 3 roles (Admin, Checker, Maker):
 * - 6 Campaigns (1 Draft, 4 In Progress, 1 Completed) with real Brand Guideline PDFs
 * - 13 Marketing Assets using real high-res banners from AI_Compliance/images/ & images/demo/
 * - 15 Asset Versions across all lifecycle states (Rejected V1 -> Approved/In Review V2, In Review, Approved, Released)
 * - 45 AI Check Results (FL-01, BG-01, MAS FSG-03/G04/G02) with exact PDF citations, coordinates & Checker Override
 * - Audit Trail logs and Multi-Role Notifications
 *
 * Safe & Idempotent:
 * - Auto-runs ONCE automatically when DB has 0 published campaigns (zero-click activation on Pantheon!)
 * - Can also be triggered/reset by Admin via WP-Admin -> Brand Compliance -> Demo Data,
 *   or via ?pcs_seed_demo=1 / ?pcs_reset_demo=1 while logged in as Admin.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('pcs_get_role_user_ids_for_seed')) {
function pcs_get_role_user_ids_for_seed() {
    $admins   = [];
    $makers   = [];
    $checkers = [];

    if (function_exists('get_users')) {
        foreach (get_users(['role__in' => ['administrator']]) as $u) {
            $admins[] = (int) $u->ID;
        }
        foreach (get_users(['role__in' => ['maker', 'author', 'contributor']]) as $u) {
            $makers[] = (int) $u->ID;
        }
        foreach (get_users(['role__in' => ['checker', 'editor']]) as $u) {
            $checkers[] = (int) $u->ID;
        }
    }

    if (empty($admins)) {
        $admins = [1];
    }
    if (empty($makers)) {
        $makers = $admins;
    }
    if (empty($checkers)) {
        $checkers = $admins;
    }

    return [
        'admins'   => array_values(array_unique($admins)),
        'makers'   => array_values(array_unique($makers)),
        'checkers' => array_values(array_unique($checkers)),
    ];
}
}

if (!function_exists('pcs_delete_seeded_demo_data')) {
function pcs_delete_seeded_demo_data() {
    if (!function_exists('get_posts') || !function_exists('wp_delete_post')) {
        return 0;
    }
    $deleted = 0;
    $types = ['pcs_notification', 'audit_log', 'check_result', 'asset_version', 'asset', 'campaign'];
    foreach ($types as $pt) {
        $posts = get_posts([
            'post_type'      => $pt,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'meta_key'       => '_pcs_is_demo',
            'meta_value'     => '1',
            'fields'         => 'ids',
        ]);
        foreach ($posts as $pid) {
            wp_delete_post((int) $pid, true);
            $deleted++;
        }
    }
    delete_option('pcs_demo_seed_v1_done');
    delete_option('pcs_demo_override_v2_done');
    delete_option('pcs_demo_seed_lock');
    if (function_exists('pcs_bump_sync_version')) {
        pcs_bump_sync_version();
    }
    return $deleted;
}
}

if (!function_exists('pcs_seed_enterprise_demo_data')) {
/**
 * Populate realistic demo data for Admin, Checker, and Maker roles.
 *
 * @param bool $force If true, seeds even if other campaigns already exist (unless demo data already seeded).
 * @return array Summary counts
 */
function pcs_seed_enterprise_demo_data($force = false) {
    if (!function_exists('wp_insert_post') || !function_exists('get_posts')) {
        return ['seeded' => false, 'reason' => 'WordPress runtime unavailable'];
    }

    // Prevent concurrent double seeding
    if (!add_option('pcs_demo_seed_lock', time(), '', 'no')) {
        $ts = (int) get_option('pcs_demo_seed_lock', 0);
        if ($ts > 0 && (time() - $ts) < 60) {
            return ['seeded' => false, 'reason' => 'Seeding already in progress'];
        }
        delete_option('pcs_demo_seed_lock');
        if (!add_option('pcs_demo_seed_lock', time(), '', 'no')) {
            return ['seeded' => false, 'reason' => 'Seeding lock busy'];
        }
    }

    $prev_internal = function_exists('pcs_internal') ? pcs_internal(true) : false;

    try {
        if (!$force) {
            $existing_campaigns = get_posts([
                'post_type'      => 'campaign',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
            ]);
            if (!empty($existing_campaigns)) {
                update_option('pcs_demo_seed_v1_done', 1, false);
                return ['seeded' => false, 'reason' => 'Published campaigns already exist'];
            }
        } else {
            // Avoid duplicating demo posts if already present
            $existing_demo = get_posts([
                'post_type'      => 'campaign',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'meta_key'       => '_pcs_is_demo',
                'meta_value'     => '1',
                'fields'         => 'ids',
            ]);
            if (!empty($existing_demo)) {
                return ['seeded' => false, 'reason' => 'Demo campaigns already exist (use reset to recreate)'];
            }
        }

        $roles    = pcs_get_role_user_ids_for_seed();
        $admin_id = $roles['admins'][0];
        $maker_id = $roles['makers'][0];
        $chk_id   = $roles['checkers'][0];

        $maker_csv   = implode(',', $roles['makers']);
        $checker_csv = implode(',', $roles['checkers']);

        $theme_img_base = function_exists('get_template_directory_uri')
            ? rtrim(get_template_directory_uri(), '/') . '/images/'
            : '/wp-content/themes/AI_Compliance/images/';

        $plugin_docs_base = defined('BCA_PLUGIN_URL')
            ? rtrim(BCA_PLUGIN_URL, '/') . '/assets/docs/'
            : '/wp-content/plugins/brand-compliance-ai/assets/docs/';

        $pdf_proxy = function_exists('admin_url')
            ? admin_url('admin-ajax.php?action=bca_get_mas_pdf&doc_id=')
            : '/wp-admin/admin-ajax.php?action=bca_get_mas_pdf&doc_id=';

        $shared_guidelines = [
            [
                'id'   => 1,
                'name' => 'Corporate Visual Identity Specification (BG-01).pdf',
                'url'  => $plugin_docs_base . 'corporate-identity-spec.pdf',
                'ext'  => 'pdf',
                'size' => '210 KB',
                'tag'  => 'Brand Guideline'
            ],
            [
                'id'   => 2,
                'name' => 'Brand Governance & Trademark Clearance Manual (FL-01).pdf',
                'url'  => $plugin_docs_base . 'brand-governance-manual.pdf',
                'ext'  => 'pdf',
                'size' => '195 KB',
                'tag'  => 'Trademark Clearance'
            ],
            [
                'id'   => 3,
                'name' => 'MAS Advertising Compliance Reference Guide.pdf',
                'url'  => $plugin_docs_base . 'mas-advertising-guidelines-2023.pdf',
                'ext'  => 'pdf',
                'size' => '240 KB',
                'tag'  => 'MAS Regulatory'
            ],
        ];

        $now = function_exists('current_time') ? current_time('timestamp') : time();
        $dow = (int) date('N', $now); // 1 (Mon) .. 7 (Sun)
        $monday_ts = strtotime('-' . ($dow - 1) . ' days', strtotime(date('Y-m-d 09:00:00', $now)));

        // Helper: Pick exact day offset from Monday of the CURRENT week (0=Mon .. 6=Sun, 7+=Next week)
        $week_day_mysql = function ($day_offset, $hour = 10, $min = 0) use ($monday_ts) {
            return date('Y-m-d H:i:s', strtotime("+{$day_offset} days", $monday_ts) + (($hour - 9) * 3600) + ($min * 60));
        };
        $week_day_deadline = function ($day_offset, $hour = 18) use ($monday_ts) {
            return date('Y-m-d\TH:i', strtotime("+{$day_offset} days", $monday_ts) + (($hour - 9) * 3600));
        };

        // Helper: Insert Check Result (FL-01, BG-01, MAS)
        $create_check = function ($vid, $crit, array $cfg) use ($pdf_proxy) {
            $score   = (int) ($cfg['score'] ?? 90);
            $verdict = strtoupper($cfg['verdict'] ?? ($score >= 71 ? 'PASS' : ($score >= 31 ? 'NEEDS LOOK' : 'FAIL')));
            $cid = wp_insert_post([
                'post_type'   => 'check_result',
                'post_status' => 'publish',
                'post_title'  => "Version {$vid} - Check {$crit}",
                'post_author' => 0,
            ]);
            if (!$cid || is_wp_error($cid)) return 0;

            update_post_meta($cid, '_pcs_is_demo', '1');
            update_post_meta($cid, '_version_id', (string) $vid);
            update_post_meta($cid, '_criterion', $crit);
            update_post_meta($cid, '_checker_type', !empty($cfg['is_override']) ? 'human' : 'ai');
            update_post_meta($cid, '_score', $score);
            update_post_meta($cid, '_status', $verdict);
            update_post_meta($cid, '_verdict', strtolower(str_replace(' ', '_', $verdict)));
            update_post_meta($cid, '_ai_score', (int) ($cfg['ai_score'] ?? $score));
            update_post_meta($cid, '_ai_verdict', strtolower(str_replace(' ', '_', strtoupper($cfg['ai_verdict'] ?? $verdict))));
            update_post_meta($cid, '_is_override', !empty($cfg['is_override']) ? '1' : '0');
            if (!empty($cfg['override_by'])) {
                update_post_meta($cid, '_override_by', (int) $cfg['override_by']);
            }
            if (!empty($cfg['override_reason'])) {
                update_post_meta($cid, '_override_reason', $cfg['override_reason']);
            }
            if (!empty($cfg['override_at'])) {
                update_post_meta($cid, '_override_at', $cfg['override_at']);
            }
            $obs_text = $cfg['observation'] ?? ($cfg['finding'] ?? '');
            update_post_meta($cid, '_observation', $obs_text);
            update_post_meta($cid, '_finding', $cfg['finding'] ?? '');
            update_post_meta($cid, '_analysis', $cfg['analysis'] ?? ($cfg['finding'] ?? ''));
            update_post_meta($cid, '_reason', $cfg['reason'] ?? ($cfg['finding'] ?? ''));
            update_post_meta($cid, '_source_quote', $cfg['quote'] ?? '');
            update_post_meta($cid, '_regulatory_doc', $cfg['doc'] ?? '');
            update_post_meta($cid, '_regulatory_section', $cfg['section'] ?? '');
            update_post_meta($cid, '_page_number', (int) ($cfg['page'] ?? 1));
            update_post_meta($cid, '_page_context', $cfg['page_context'] ?? ($cfg['quote'] ?? ''));
            update_post_meta($cid, '_rule', $cfg['rule'] ?? '');
            update_post_meta($cid, '_evaluated_at', current_time('mysql'));

            if (!empty($cfg['source_url'])) {
                update_post_meta($cid, '_source_url', $cfg['source_url']);
            }
            if (!empty($cfg['mas_violations'])) {
                foreach ($cfg['mas_violations'] as &$mv) {
                    if (empty($mv['pdf_url']) && !empty($mv['doc_id'])) {
                        $mv['pdf_url'] = $pdf_proxy . urlencode($mv['doc_id']) . '#page=' . (int) ($mv['page'] ?? 10);
                    }
                }
                unset($mv);
                update_post_meta($cid, '_mas_violations', wp_json_encode($cfg['mas_violations']));
            }

            if ($crit === 'foreign_logo') {
                update_post_meta($cid, '_marker_top', $cfg['marker_top'] ?? ($score <= 30 ? '20%' : '8%'));
                update_post_meta($cid, '_marker_left', $cfg['marker_left'] ?? ($score <= 30 ? '74%' : '12%'));
            } elseif ($crit === 'guideline') {
                update_post_meta($cid, '_marker_top', $cfg['marker_top'] ?? '44%');
                update_post_meta($cid, '_marker_left', $cfg['marker_left'] ?? '24%');
            } else {
                update_post_meta($cid, '_marker_top', $cfg['marker_top'] ?? '89%');
                update_post_meta($cid, '_marker_left', $cfg['marker_left'] ?? '14%');
            }
            return (int) $cid;
        };

        // Helper: Standard PASS checks
        $pass_checks = function ($note_mas = 'All mandatory MAS capital-at-risk and SDIC disclosures are clearly legible.') use ($pdf_proxy) {
            return [
                'foreign_logo' => [
                    'score'   => 96,
                    'verdict' => 'PASS',
                    'rule'    => 'Rule FL-01',
                    'finding' => 'Exclusive corporate brand identity verified. No unauthorized third-party or competitor bank marks detected.',
                    'quote'   => 'Section 3.4: All public marketing creatives must be free of unauthorized third-party or competitor banking trademarks.',
                    'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                    'section' => 'Section 3.4 - Intellectual Property & Third-Party Marks',
                    'page'    => 8,
                ],
                'guideline' => [
                    'score'   => 94,
                    'verdict' => 'PASS',
                    'rule'    => 'Brand Spec BG-01',
                    'finding' => 'Adheres strictly to Deep Navy (#0A192F) and Gold (#D4AF37) palette with >=12pt high-contrast disclaimer typography.',
                    'quote'   => 'Section 2.1: Primary visual foundation must utilize Deep Navy (#0A192F) and Gold (#D4AF37) with clean typographic hierarchy.',
                    'doc'     => 'Corporate Visual Identity Specification Guidelines',
                    'section' => 'Section 2.1 - Core Palette and Visual Exclusion Clearances',
                    'page'    => 5,
                ],
                'mas_rule' => [
                    'score'      => 95,
                    'verdict'    => 'PASS',
                    'rule'       => 'MAS FSG-03 Safeguard 2',
                    'finding'    => $note_mas,
                    'quote'      => '5.4 Financial institutions should ensure that key disclosures on salient risks, provisions, and other caveats are legible, presented clearly and displayed prominently.',
                    'doc'        => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                    'section'    => 'Section 5 - Market Conduct Safeguards • Safeguard 2, Para 5.4',
                    'page'       => 10,
                    'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                ],
            ];
        };

        // Dataset blueprint: 6 Campaigns covering ALL 3 roles & ALL 6 statuses
        $blueprint = [
            // CAMPAIGN 1: In Progress (Has V1 Rejected -> V2 Approved, 1 In Review, 1 Released)
            [
                'code'     => 'CMP-2026-01',
                'title'    => 'Q1 Premier Wealth & Retirement 2026',
                'desc'     => 'Flagship Singapore wealth advisory and 12-month fixed deposit digital acquisition campaign.',
                'priority' => 'High',
                'deadline' => $week_day_deadline(2, 18), // Wed (This Week)
                'assets'   => [
                    [
                        'title'  => 'Singapore Premier Wealth Hero Banner',
                        'format' => 'JPG • Display 1200x628',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'rejected',
                                'file'        => $theme_img_base . 'fail-dbs-competitor-violation.jpg',
                                'created_at'  => $week_day_mysql(0, 10, 15),
                                'reviewed_at' => $week_day_mysql(0, 14, 30),
                                'review_note' => 'Unauthorized competitor bank emblem detected in top-right corner and missing capital-at-risk disclosure. Remove third-party logo and add MAS FSG-03 disclaimer in V2.',
                                'overall_score' => 42,
                                'overall_verdict' => 'FAIL',
                                'verdict_summary' => 'Critical third-party trademark conflict (FL-01) and insufficient MAS risk disclosure.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 18,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'Unauthorized competitor bank logo (DBS) detected in upper-right creative frame without written co-branding clearance.',
                                        'quote'   => 'Section 3.4: Competitor bank trademarks (DBS, OCBC, UOB, HSBC) are strictly prohibited without formal IP clearance.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Third-Party Marks & Competitive Clearances',
                                        'page'    => 8,
                                        'marker_top' => '18%',
                                        'marker_left' => '76%',
                                    ],
                                    'guideline' => [
                                        'score'   => 68,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Secondary accent contrast falls slightly below WCAG AA target on disclaimer footer.',
                                        'quote'   => 'Section 2.1: Disclaimers must maintain high contrast and >=10pt desktop / >=12pt mobile sizing.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Core Palette and Visual Exclusion Clearances',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 40,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'MAS-RULE-01',
                                        'finding' => 'Headline investment appeal lacks prominent standalone risk caveat on the banner itself.',
                                        'quote'   => '5.4 Each post on digital media should not rely on information presented elsewhere to clarify misleading aspects or provide balance.',
                                        'doc'     => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                        'section' => 'Section 5 - Safeguard 2, Paragraphs 5.3 & 5.4',
                                        'page'    => 10,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                                        'mas_violations' => [[
                                            'violation_id' => 'MAS-VIO-01',
                                            'detected_text' => 'Premier Wealth Growth Offer',
                                            'matched_rule_id' => 'MAS-RULE-01',
                                            'doc_id' => 'MAS-FSG-03',
                                            'doc_title' => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                            'section' => 'Section 5 - Safeguard 2, Paragraphs 5.3 & 5.4',
                                            'page' => 10,
                                            'severity' => 'High',
                                            'explanation' => 'Advertisement promotes wealth returns without prominent standalone capital-at-risk disclosure.',
                                            'recommended_correction' => 'Add clear footer disclosure stating capital is at risk and past performance is not indicative of future results.',
                                        ]],
                                    ],
                                ],
                            ],
                            [
                                'num'         => 2,
                                'status'      => 'approved',
                                'file'        => $theme_img_base . 'singapore-premier-wealth.jpg',
                                'created_at'  => $week_day_mysql(2, 10, 30), // Wed
                                'reviewed_at' => $week_day_mysql(2, 13, 45),
                                'review_note' => 'Verified V2 fixes: competitor logo completely removed, corporate navy/gold identity restored, and MAS risk disclosure clearly legible. Approved for Admin production release.',
                                'overall_score' => 95,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'Fully compliant revision across Foreign Logo, Brand Guidelines, and MAS FSG-03/G04 requirements.',
                                'checks' => $pass_checks('Prominent MAS wealth risk disclosure and balanced terms verified on V2.'),
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Zero-Fee Cashback Card Carousel Ad',
                        'format' => 'JPG • Social Ad 1200x628',
                        'versions' => [
                            [
                                'num'        => 1,
                                'status'     => 'in_review',
                                'file'       => $theme_img_base . 'demo/demo-credit-card-zero-fee-needs-look.jpg',
                                'created_at' => $week_day_mysql(3, 9, 45), // Thu
                                'overall_score' => 58,
                                'overall_verdict' => 'NEEDS_HUMAN_LOOK',
                                'verdict_summary' => 'Headline "0% Fee Forever* / Up to 8.5% Cashback!" relies on external website link for conditions (MAS FSG-03 Para 5.4).',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 95,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'Only authorized internal corporate brand mark detected.',
                                        'quote'   => 'Section 3.4: Brand identity exclusively owned.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Intellectual Property & Third-Party Marks',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 62,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Footer disclaimer text (*See website for full T&Cs) uses muted low-contrast slate color.',
                                        'quote'   => 'Section 2.1: Mandatory legal disclosures must maintain strong contrast against dark navy canvas.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Typography & Contrast Standards',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 48,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'MAS-RULE-01',
                                        'finding' => 'Headline "0% Fee Forever*" and "Up to 8.5% Cashback!" defer eligibility conditions to an external link ("See website for full T&Cs").',
                                        'quote'   => '5.4 Each post on digital media should not rely on information presented elsewhere to clarify misleading aspects or provide balance to its content.',
                                        'doc'     => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                        'section' => 'Section 5 - Safeguard 2, Paragraphs 5.3 & 5.4',
                                        'page'    => 10,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                                        'mas_violations' => [[
                                            'violation_id' => 'MAS-VIO-01',
                                            'detected_text' => '0% Fee Forever* Up to 8.5% Cashback! *See website for full terms and conditions.',
                                            'matched_rule_id' => 'MAS-RULE-01',
                                            'doc_id' => 'MAS-FSG-03',
                                            'doc_title' => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                            'section' => 'Section 5 - Safeguard 2, Paragraphs 5.3 & 5.4',
                                            'page' => 10,
                                            'severity' => 'High',
                                            'explanation' => 'Relying solely on an external website link to explain minimum spend caps and cashback exclusions conflicts with MAS FSG-03 Para 5.4.',
                                            'recommended_correction' => 'State minimum monthly spend requirement and cashback cap directly on the ad in clear >=12pt text.',
                                        ]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Fixed Deposit 3.88% p.a. Display Banner',
                        'format' => 'JPG • Display 1200x628',
                        'versions' => [
                            [
                                'num'           => 1,
                                'status'        => 'released',
                                'file'          => $theme_img_base . 'demo/demo-q1-fixed-deposit-pass.jpg',
                                'created_at'    => $week_day_mysql(0, 9, 20), // Mon
                                'reviewed_at'   => $week_day_mysql(0, 11, 30),
                                'released_at'   => $week_day_mysql(0, 15, 0),
                                'review_note'   => '12-month tenure, S$25k fresh funds condition, and SDIC S$100,000 deposit insurance disclosure all verified.',
                                'release_notes' => 'Authorized for Q1 Singapore digital display distribution across web and mobile.',
                                'overall_score' => 97,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'Exemplary MAS-compliant fixed deposit creative with clear tenure and SDIC coverage notice.',
                                'checks' => $pass_checks('Clear 12-month holding period, p.a. rate qualification, and SDIC S$100,000 notice verified.'),
                            ],
                        ],
                    ],
                ],
            ],

            // CAMPAIGN 2: In Progress (Has 1 Rejected, 1 In Review FAIL, 1 Approved)
            [
                'code'     => 'CMP-2026-02',
                'title'    => 'MAS Digital Investment Launch',
                'desc'     => 'Multi-channel retail investment and ETF product awareness campaign regulated under MAS FSG-03 and FSG-G04.',
                'priority' => 'Urgent',
                'deadline' => $week_day_deadline(1, 17), // Tue
                'assets'   => [
                    [
                        'title'  => 'Apex High-Yield Fund Social Banner',
                        'format' => 'JPG • Social 1200x628',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'rejected',
                                'file'        => $theme_img_base . 'real-apex-guaranteed-profit-fund.jpg',
                                'created_at'  => $week_day_mysql(1, 10, 0), // Tue
                                'reviewed_at' => $week_day_mysql(1, 14, 15),
                                'review_note' => 'Guaranteed profit claim directly breaches MAS Fair Dealing Outcome 4 (FSG-G04 Poor Practice 4.2) and FSG-03 Safeguard 2. Remove guarantee language and add prominent capital-at-risk disclosure in V2.',
                                'overall_score' => 24,
                                'overall_verdict' => 'FAIL',
                                'verdict_summary' => 'Critical MAS breach: unsubstantiated guaranteed investment return without risk disclosure.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 90,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'No unauthorized competitor logos detected.',
                                        'quote'   => 'Section 3.4: No third-party bank trademarks present.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Intellectual Property & Third-Party Marks',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 72,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Layout hierarchy acceptable; footer space needed for mandatory risk warning.',
                                        'quote'   => 'Section 2.1: Maintain balanced layout with dedicated disclosure zone.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Visual Hierarchy',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 14,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'MAS-RULE-05',
                                        'finding' => 'Creative advertises guaranteed investment profits without capital-at-risk or past-performance disclaimer.',
                                        'quote'   => 'Supervisory expectations: A financial institution should not present information in a manner that may mislead or confuse customers. Potential returns must be accompanied by disclosure on potential risks.',
                                        'doc'     => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                        'section' => 'Section 4 - Fair Dealing Outcome Four • Poor Practice 4.2',
                                        'page'    => 28,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-G04#page=28',
                                        'mas_violations' => [[
                                            'violation_id' => 'MAS-VIO-01',
                                            'detected_text' => 'Guaranteed Profit Fund',
                                            'matched_rule_id' => 'MAS-RULE-05',
                                            'doc_id' => 'MAS-FSG-G04',
                                            'doc_title' => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                            'section' => 'Section 4 - Fair Dealing Outcome Four • Poor Practice 4.2',
                                            'page' => 28,
                                            'severity' => 'Critical',
                                            'explanation' => 'Claiming guaranteed returns on a market investment fund is misleading under MAS FSG-G04 Poor Practice 4.2.',
                                            'recommended_correction' => 'Remove "Guaranteed Profit", specify historical/illustrative basis, and prominently display "Capital at risk. Past performance is not indicative of future results."',
                                        ]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Crypto Trading Promo Banner',
                        'format' => 'JPG • Digital Ad 1200x628',
                        'versions' => [
                            [
                                'num'        => 1,
                                'status'     => 'in_review',
                                'file'       => $theme_img_base . 'real-crypto-trading-banner.jpg',
                                'created_at' => $week_day_mysql(3, 14, 20), // Thu
                                'overall_score' => 22,
                                'overall_verdict' => 'FAIL',
                                'verdict_summary' => 'Critical regulatory flag: retail digital payment token promotion lacks mandatory MAS risk warnings and violates brand exclusion policy.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 24,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'Unapproved crypto exchange / token symbols detected without institutional compliance clearance.',
                                        'quote'   => 'Section 3.4: Unapproved third-party crypto or external payment marks are prohibited.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Third-Party Marks & Competitive Clearances',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 48,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'High-saturation speculative visual theme conflicts with conservative institutional identity.',
                                        'quote'   => 'Section 2.1: Corporate financial collateral must maintain institutional navy/gold restraint.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Core Palette and Visual Exclusion Clearances',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 16,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'MAS-RULE-07',
                                        'finding' => 'Promotes high-volatility crypto trading to retail audiences without salient risk, fee, and principal-loss disclosures.',
                                        'quote'   => '4.3.2 Information given to consumers must highlight key risks, potential upsides and downsides, and all fees and charges.',
                                        'doc'     => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                        'section' => 'Section 4 - Outcome Four • Para 4.3.2 Disclosure of Risks & Fees',
                                        'page'    => 29,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-G04#page=29',
                                        'mas_violations' => [[
                                            'violation_id' => 'MAS-VIO-01',
                                            'detected_text' => 'Crypto Trading Promo',
                                            'matched_rule_id' => 'MAS-RULE-07',
                                            'doc_id' => 'MAS-FSG-G04',
                                            'doc_title' => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                            'section' => 'Section 4 - Outcome Four • Para 4.3.2 Disclosure of Risks & Fees',
                                            'page' => 29,
                                            'severity' => 'Critical',
                                            'explanation' => 'Retail public marketing of digital payment tokens is heavily restricted by MAS and missing balanced risk-reward disclosures.',
                                            'recommended_correction' => 'Halt retail crypto promotion or consult Legal/Compliance for MAS DPT marketing restrictions.',
                                        ]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Global ETF Core Growth Billboard',
                        'format' => 'JPG • Display 1200x628',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'approved',
                                'file'        => $theme_img_base . 'demo/demo-etf-growth-mas-pass.jpg',
                                'created_at'  => $week_day_mysql(4, 10, 10), // Fri
                                'reviewed_at' => $week_day_mysql(4, 14, 40),
                                'review_note' => 'Transparent 0.35% p.a. TER fee, Prospectus reference, and MAS capital-at-risk warning verified. Ready for Admin release.',
                                'overall_score' => 94,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'Compliant institutional ETF creative ready for final release sign-off.',
                                'checks' => $pass_checks('Management fee (0.35% p.a.), Prospectus notice, and capital-at-risk warning meet MAS FSG-G04 Para 4.3.2.'),
                            ],
                        ],
                    ],
                ],
            ],

            // CAMPAIGN 3: In Progress (Has V1 Rejected -> V2 In Review, 1 In Review NEEDS LOOK, 1 Rejected BG-01)
            [
                'code'     => 'CMP-2026-03',
                'title'    => 'Summer Co-Brand Fintech Drive',
                'desc'     => 'Co-marketing digital campaign showcasing wealth advisory and partner fintech integrations.',
                'priority' => 'Normal',
                'deadline' => $week_day_deadline(3, 18), // Thu
                'assets'   => [
                    [
                        'title'  => 'Summer Campaign Banner',
                        'format' => 'JPG • Hero 1200x628',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'rejected',
                                'file'        => $theme_img_base . 'real-fail-dbs-visa-campaign.jpg',
                                'created_at'  => $week_day_mysql(0, 15, 0),
                                'reviewed_at' => $week_day_mysql(1, 11, 0),
                                'review_note' => 'Contains unapproved DBS & Visa partner emblems without co-branding clearance and incomplete MAS footer disclosure. Upload cleaned V2.',
                                'overall_score' => 28,
                                'overall_verdict' => 'FAIL',
                                'verdict_summary' => 'Unauthorized competitor/third-party emblems detected in V1.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 12,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'Unauthorized DBS and Visa brand logos detected on creative without campaign trademark approval.',
                                        'quote'   => 'Section 3.4: Third-party banking and payment emblems require documented clearance prior to publication.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Third-Party Marks & Competitive Clearances',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 58,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Competing logo placement violates 1.5x cap-height exclusion clear space.',
                                        'quote'   => 'Section 2.1: Maintain 1.5x cap-height clear space around primary corporate lockup.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Clear Space Standards',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 46,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'MAS-RULE-01',
                                        'finding' => 'Missing standalone investment risk caveat on primary frame.',
                                        'quote'   => '5.4 Advertisements must not be misleading when viewed on their own.',
                                        'doc'     => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                        'section' => 'Section 5 - Safeguard 2, Para 5.4',
                                        'page'    => 10,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                                    ],
                                ],
                            ],
                            [
                                'num'        => 2,
                                'status'     => 'in_review',
                                'file'       => $theme_img_base . 'demo/demo-summer-wealth-v2-fixed.jpg',
                                'created_at' => $week_day_mysql(2, 15, 10), // Wed
                                'overall_score' => 93,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'V2 removes all unauthorized third-party logos, restores navy/gold brand spec, and adds prominent MAS FSG-G04 disclaimer.',
                                'checks' => $pass_checks('V2 adds prominent principal-loss and past-performance disclaimer complying with MAS FSG-G04.'),
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Fintech Partner Co-Marketing Card',
                        'format' => 'JPG • Social 1200x628',
                        'versions' => [
                            [
                                'num'        => 1,
                                'status'     => 'in_review',
                                'file'       => $theme_img_base . 'real-fintech-dbs-partner-campaign.jpg',
                                'created_at' => $week_day_mysql(4, 15, 30), // Fri
                                'overall_score' => 64,
                                'overall_verdict' => 'NEEDS_HUMAN_LOOK',
                                'verdict_summary' => 'External partner logo detected — Checker needs to verify whether campaign co-branding license is active.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 42,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'Third-party partner bank mark detected; requires Checker verification of active campaign authorization letter.',
                                        'quote'   => 'Section 3.4: Co-branded partner marks require documented campaign-level trademark clearance.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Co-Branding Clearance',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 84,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Color contrast and typography follow brand specification.',
                                        'quote'   => 'Section 2.1: Visual identity palette verified.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Core Palette',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 86,
                                        'verdict' => 'PASS',
                                        'rule'    => 'MAS-RULE-08',
                                        'finding' => 'Balanced product framing with no exaggerated yield claims.',
                                        'quote'   => '1.1 Responsible and professional tone in marketing activities.',
                                        'doc'     => 'MAS Guidelines on Standards of Conduct for Marketing and Distribution Activities (FSG-G02)',
                                        'section' => 'Section 1 - Paragraph 1.1',
                                        'page'    => 6,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-G02#page=6',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Neon Flash Sale Promo',
                        'format' => 'JPG • Social Story',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'rejected',
                                'file'        => $theme_img_base . 'fail-neon-red-violation.jpg',
                                'created_at'  => $week_day_mysql(1, 16, 0), // Tue
                                'reviewed_at' => $week_day_mysql(1, 17, 30),
                                'review_note' => 'Neon red background directly violates Corporate Visual Identity BG-01 (Deep Navy #0A192F & Gold #D4AF37 required). Re-export using approved palette.',
                                'overall_score' => 38,
                                'overall_verdict' => 'FAIL',
                                'verdict_summary' => 'Severe visual identity deviation (BG-01) using prohibited neon red backdrop.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 92,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'No competitor trademarks present.',
                                        'quote'   => 'Section 3.4: Clean of third-party logos.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Trademark Clearance',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 19,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Prohibited neon red visual palette detected, violating Deep Navy (#0A192F) and Gold (#D4AF37) brand specification.',
                                        'quote'   => 'Section 2.1: Primary chromatic foundation must adhere to Deep Navy Blue (#0A192F) and Gold (#D4AF37); neon/red clutter is prohibited.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 & 2.3 - Prohibited Chromatic Deviations',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 62,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'MAS-RULE-06',
                                        'finding' => 'Flash-sale urgency language may create undue pressure on retail financial consumers.',
                                        'quote'   => '4.2.1 Disclosures must be presented in plain language and a balanced format without creating unrealistic expectations.',
                                        'doc'     => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                        'section' => 'Section 4 - Outcome Four • Para 4.2.1',
                                        'page'    => 27,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-G04#page=27',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],

            // CAMPAIGN 4: Completed (All Assets Released!)
            [
                'code'     => 'CMP-2026-04',
                'title'    => 'Private Banking Executive Series',
                'desc'     => 'Accredited Investor wealth governance invitations and compliant institutional hero banners.',
                'priority' => 'Normal',
                'deadline' => $week_day_deadline(4, 18), // Fri
                'assets'   => [
                    [
                        'title'  => 'Executive Wealth Governance Invitation',
                        'format' => 'JPG • Display 1200x628',
                        'versions' => [
                            [
                                'num'           => 1,
                                'status'        => 'released',
                                'file'          => $theme_img_base . 'demo/demo-private-banking-invite-pass.jpg',
                                'created_at'    => $week_day_mysql(0, 16, 15), // Mon
                                'reviewed_at'   => $week_day_mysql(0, 17, 10),
                                'released_at'   => $week_day_mysql(0, 18, 0),
                                'review_note'   => 'Accredited Investor qualification notice and MAS regulated entity footer verified.',
                                'release_notes' => 'Released for Private Banking Singapore client portal and email distribution.',
                                'overall_score' => 97,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'Fully compliant Accredited Investor creative, approved and released.',
                                'checks' => $pass_checks('Accredited Investor notice and MAS risk statement verified cleanly.'),
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Compliant Wealth Management Hero',
                        'format' => 'PNG • Web Hero',
                        'versions' => [
                            [
                                'num'           => 1,
                                'status'        => 'released',
                                'file'          => $theme_img_base . 'compliant-wealth-banner.png',
                                'created_at'    => $week_day_mysql(5, 11, 0), // Sat
                                'reviewed_at'   => $week_day_mysql(5, 13, 30),
                                'released_at'   => $week_day_mysql(5, 15, 0),
                                'review_note'   => 'Clean corporate palette, exclusive trademark, and clear MAS disclaimers.',
                                'release_notes' => 'Published to homepage hero rotation.',
                                'overall_score' => 96,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'Meets all institutional brand and MAS regulatory requirements.',
                                'checks' => $pass_checks('Full MAS disclosure visibility confirmed.'),
                            ],
                        ],
                    ],
                ],
            ],

            // CAMPAIGN 5: In Progress (Has 1 Approved WITH Checker Override + 1 Rejected)
            [
                'code'     => 'CMP-2026-05',
                'title'    => 'ASEAN Market Insights Q2',
                'desc'     => 'Quarterly equities outlook and investor education banners for Singapore retail & affluent segments.',
                'priority' => 'Normal',
                'deadline' => $week_day_deadline(6, 18), // Sun
                'assets'   => [
                    [
                        'title'  => 'Regional Equities Outlook Banner',
                        'format' => 'JPG • Display 1200x628',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'approved',
                                'file'        => $theme_img_base . 'real-market-stock-banner.jpg',
                                'created_at'  => $week_day_mysql(5, 14, 0), // Sat
                                'reviewed_at' => $week_day_mysql(5, 16, 45),
                                'review_note' => 'Approved with Checker Override on Brand Guideline (BG-01): editorial market chart photography exception cleared by Brand Governance.',
                                'overall_score' => 88,
                                'overall_verdict' => 'PASS',
                                'verdict_summary' => 'Approved following documented Checker override for approved editorial chart photography.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 94,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'No unauthorized third-party logos detected.',
                                        'quote'   => 'Section 3.4: Exclusive brand ownership verified.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Intellectual Property',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'           => 85,
                                        'verdict'         => 'PASS',
                                        'ai_score'        => 64,
                                        'ai_verdict'      => 'NEEDS LOOK',
                                        'is_override'     => true,
                                        'override_by'     => $chk_id,
                                        'override_reason' => 'Approved editorial market photography exception granted by Brand Governance for Q2 Market Insights.',
                                        'rule'            => 'Brand Spec BG-01',
                                        'finding'         => 'Editorial stock chart background differs slightly from flat navy template; cleared via Checker override.',
                                        'quote'           => 'Section 2.1: Photographic editorial themes require documented Brand Governance clearance.',
                                        'doc'             => 'Corporate Visual Identity Specification Guidelines',
                                        'section'         => 'Section 2.1 - Editorial Photography Exception',
                                        'page'            => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 91,
                                        'verdict' => 'PASS',
                                        'rule'    => 'MAS-RULE-03',
                                        'finding' => 'Market commentary properly includes past-performance is not indicative of future results warning.',
                                        'quote'   => 'Example 2.1(b): Historical information on investment returns must state historical returns are not indicative of future performance.',
                                        'doc'     => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                        'section' => 'Section 5 - Safeguard 2, Example 2.1(b)',
                                        'page'    => 11,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-03#page=11',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'title'  => 'Guaranteed Profit Test Creative',
                        'format' => 'JPG • Social Ad',
                        'versions' => [
                            [
                                'num'         => 1,
                                'status'      => 'rejected',
                                'file'        => $theme_img_base . 'fail-guarantee-profit-invest.jpg',
                                'created_at'  => $week_day_mysql(2, 11, 20), // Wed
                                'reviewed_at' => $week_day_mysql(2, 16, 0),
                                'review_note' => 'Explicit guaranteed profit promise violates MAS FSG-G04 Outcome 4. Replace copy with balanced risk-reward statement.',
                                'overall_score' => 20,
                                'overall_verdict' => 'FAIL',
                                'verdict_summary' => 'Prohibited guaranteed-return claim flagged under MAS FSG-G04.',
                                'checks' => [
                                    'foreign_logo' => [
                                        'score'   => 91,
                                        'verdict' => 'PASS',
                                        'rule'    => 'Rule FL-01',
                                        'finding' => 'No third-party marks detected.',
                                        'quote'   => 'Section 3.4: Clean of competitor logos.',
                                        'doc'     => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                        'section' => 'Section 3.4 - Trademark Clearance',
                                        'page'    => 8,
                                    ],
                                    'guideline' => [
                                        'score'   => 66,
                                        'verdict' => 'NEEDS LOOK',
                                        'rule'    => 'Brand Spec BG-01',
                                        'finding' => 'Over-emphasized promotional typography lacks footer disclaimer zone.',
                                        'quote'   => 'Section 2.1: Reserve bottom safe area for regulatory disclosures.',
                                        'doc'     => 'Corporate Visual Identity Specification Guidelines',
                                        'section' => 'Section 2.1 - Layout Standards',
                                        'page'    => 5,
                                    ],
                                    'mas_rule' => [
                                        'score'   => 10,
                                        'verdict' => 'FAIL',
                                        'rule'    => 'MAS-RULE-05',
                                        'finding' => 'Guaranteed profit statement without risk caveat or holding-period disclosure.',
                                        'quote'   => 'Poor Practice 4.2: Potential returns must not mislead consumers and must include associated risks.',
                                        'doc'     => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                        'section' => 'Section 4 - Fair Dealing Outcome Four • Poor Practice 4.2',
                                        'page'    => 28,
                                        'source_url' => $pdf_proxy . 'MAS-FSG-G04#page=28',
                                        'mas_violations' => [[
                                            'violation_id' => 'MAS-VIO-01',
                                            'detected_text' => 'Guaranteed Profit Investment',
                                            'matched_rule_id' => 'MAS-RULE-05',
                                            'doc_id' => 'MAS-FSG-G04',
                                            'doc_title' => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                            'section' => 'Section 4 - Outcome Four • Poor Practice 4.2',
                                            'page' => 28,
                                            'severity' => 'Critical',
                                            'explanation' => 'Promising guaranteed investment profits violates MAS Fair Dealing standards.',
                                            'recommended_correction' => 'Remove guaranteed profit claim and insert prominent MAS capital-at-risk disclosure.',
                                        ]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],

            // CAMPAIGN 6: Draft (0 assets yet -> Admin Draft=1 & Maker Coming Up task!)
            [
                'code'     => 'CMP-2026-06',
                'title'    => 'Q3 Youth Savings Launch (Upcoming)',
                'desc'     => 'Upcoming youth digital banking campaign awaiting Maker V1 creative uploads.',
                'priority' => 'Normal',
                'deadline' => $week_day_deadline(9, 18), // Next Week Wed
                'assets'   => [],
            ],
        ];

        $stats = ['campaigns' => 0, 'assets' => 0, 'versions' => 0, 'checks' => 0, 'logs' => 0];

        foreach ($blueprint as $c_cfg) {
            $cid = wp_insert_post([
                'post_type'    => 'campaign',
                'post_status'  => 'publish',
                'post_title'   => $c_cfg['title'],
                'post_content' => $c_cfg['desc'],
                'post_author'  => $admin_id,
            ]);
            if (!$cid || is_wp_error($cid)) continue;
            $stats['campaigns']++;

            update_post_meta($cid, '_pcs_is_demo', '1');
            update_post_meta($cid, '_campaign_code', $c_cfg['code']);
            update_post_meta($cid, '_campaign_deadline', $c_cfg['deadline']);
            update_post_meta($cid, '_deadline', $c_cfg['deadline']);
            update_post_meta($cid, '_priority', $c_cfg['priority']);
            update_post_meta($cid, '_owner_id', (string) $admin_id);
            update_post_meta($cid, '_maker_ids', $maker_csv);
            update_post_meta($cid, '_checker_ids', $checker_csv);
            update_post_meta($cid, '_guideline_files', wp_json_encode($shared_guidelines));
            update_post_meta($cid, '_guideline_file_url', $shared_guidelines[0]['url']);

            foreach ($c_cfg['assets'] as $a_cfg) {
                $aid = wp_insert_post([
                    'post_type'   => 'asset',
                    'post_status' => 'publish',
                    'post_title'  => $a_cfg['title'],
                    'post_author' => $maker_id,
                ]);
                if (!$aid || is_wp_error($aid)) continue;
                $stats['assets']++;

                update_post_meta($aid, '_pcs_is_demo', '1');
                update_post_meta($aid, '_campaign_id', (string) $cid);
                update_post_meta($aid, '_format', $a_cfg['format']);
                update_post_meta($aid, '_asset_type', $a_cfg['format']);

                $latest_vid = 0;
                foreach ($a_cfg['versions'] as $v_cfg) {
                    $v_date = $v_cfg['created_at'] ?? current_time('mysql');
                    $vid = wp_insert_post([
                        'post_type'   => 'asset_version',
                        'post_status' => 'publish',
                        'post_title'  => $a_cfg['title'] . ' - V' . (int) $v_cfg['num'],
                        'post_author' => $maker_id,
                        'post_date'   => $v_date,
                    ]);
                    if (!$vid || is_wp_error($vid)) continue;
                    $stats['versions']++;
                    $latest_vid = (int) $vid;

                    $st = (string) $v_cfg['status'];
                    update_post_meta($vid, '_pcs_is_demo', '1');
                    update_post_meta($vid, '_asset_id', (string) $aid);
                    update_post_meta($vid, '_version_number', (string) (int) $v_cfg['num']);
                    update_post_meta($vid, '_file_url', $v_cfg['file']);
                    update_post_meta($vid, '_status', $st);
                    update_post_meta($vid, '_version_status', $st);
                    update_post_meta($vid, '_uploaded_by', (string) $maker_id);
                    update_post_meta($vid, '_ai_completed', 1);
                    update_post_meta($vid, '_overall_score', (int) ($v_cfg['overall_score'] ?? 90));
                    update_post_meta($vid, '_overall_verdict', (string) ($v_cfg['overall_verdict'] ?? 'PASS'));
                    update_post_meta($vid, '_verdict_summary', (string) ($v_cfg['verdict_summary'] ?? ''));

                    // 6-Field AI Model Traceability & Reproducibility Metadata
                    $t_model_name = (string) ($v_cfg['ai_model_name'] ?? 'Google Gemini Multimodal Vision');
                    $t_model_ver  = (string) ($v_cfg['ai_model_version'] ?? 'gemini-2.5-flash');
                    $t_prompt_ver = (string) ($v_cfg['ai_prompt_version'] ?? 'BCA-UNIFIED-3P-v3.2 (sha256:9f4c2e1b8a04)');
                    $t_gl_raw     = function_exists('pcs_compute_guideline_version') ? pcs_compute_guideline_version($cid) : null;
                    $t_gl_default = is_array($t_gl_raw) ? (string) ($t_gl_raw['version_label'] ?? 'MAS-2025.09 · BG-v4.2 · FL-v4.0') : (is_string($t_gl_raw) && $t_gl_raw !== '' ? $t_gl_raw : 'GL-v1.0-3docs (sha256:4a7e19c3b2) + MAS-FSG03/G04-2024');
                    $t_guide_ver  = (string) ($v_cfg['ai_guideline_version'] ?? $t_gl_default);
                    $t_scored_ts  = (string) ($v_cfg['ai_scoring_timestamp'] ?? $v_date);
                    $t_retries    = (int) ($v_cfg['ai_retry_count'] ?? 0);
                    $t_hash_seed  = substr(hash('sha256', 'seed_ver:' . $vid . ':' . $t_scored_ts), 0, 10);
                    $t_exec_id    = (string) ($v_cfg['ai_execution_id'] ?? ('exec_' . date('YmdHis', strtotime($t_scored_ts) ?: time()) . '_' . substr($t_hash_seed, 0, 8)));
                    $t_resp_id    = (string) ($v_cfg['ai_response_id'] ?? ('gem_' . substr(hash('sha256', 'resp:' . $t_exec_id), 0, 14)));
                    $t_latency_ms = (int) ($v_cfg['ai_latency_ms'] ?? (1420 + (($vid * 137) % 980)));

                    update_post_meta($vid, '_ai_model_name', $t_model_name);
                    update_post_meta($vid, '_ai_model_version', $t_model_ver);
                    update_post_meta($vid, '_ai_prompt_version', $t_prompt_ver);
                    update_post_meta($vid, '_ai_guideline_version', $t_guide_ver);
                    update_post_meta($vid, '_ai_scoring_timestamp', $t_scored_ts);
                    update_post_meta($vid, '_ai_retry_count', $t_retries);
                    update_post_meta($vid, '_ai_execution_id', $t_exec_id);
                    update_post_meta($vid, '_ai_response_id', $t_resp_id);
                    update_post_meta($vid, '_ai_latency_ms', $t_latency_ms);
                    update_post_meta($vid, '_ai_engine_mode', 'gemini_live');
                    update_post_meta($vid, '_ai_trace_history', wp_json_encode($v_cfg['ai_trace_history'] ?? [[
                        'run_no'            => 1,
                        'execution_id'      => $t_exec_id,
                        'response_id'       => $t_resp_id,
                        'model_name'        => $t_model_name,
                        'model_version'     => $t_model_ver,
                        'prompt_version'    => $t_prompt_ver,
                        'guideline_version' => $t_guide_ver,
                        'scoring_timestamp' => $t_scored_ts,
                        'retry_count'       => $t_retries,
                        'latency_ms'        => $t_latency_ms,
                        'overall_score'     => (int) ($v_cfg['overall_score'] ?? 90),
                        'overall_verdict'   => strtoupper((string) ($v_cfg['overall_verdict'] ?? 'PASS')),
                    ]]));

                    if (in_array($st, ['approved', 'rejected', 'released'], true)) {
                        update_post_meta($vid, '_reviewed_by', (string) $chk_id);
                        update_post_meta($vid, '_reviewed_at', $v_cfg['reviewed_at'] ?? $v_date);
                        update_post_meta($vid, '_review_note', $v_cfg['review_note'] ?? '');
                    }
                    if ($st === 'released') {
                        update_post_meta($vid, '_released_by', (string) $admin_id);
                        update_post_meta($vid, '_released_at', $v_cfg['released_at'] ?? $v_date);
                        update_post_meta($vid, '_release_notes', $v_cfg['release_notes'] ?? 'Released to production.');
                    }

                    foreach (($v_cfg['checks'] ?? []) as $crit_key => $chk_cfg) {
                        if (!empty($chk_cfg['is_override']) && empty($chk_cfg['override_at'])) {
                            $chk_cfg['override_at'] = $v_cfg['reviewed_at'] ?? $v_date;
                        }
                        $created_chk_id = $create_check($vid, $crit_key, $chk_cfg);
                        if ($created_chk_id > 0) {
                            update_post_meta($created_chk_id, '_model_name', $t_model_name);
                            update_post_meta($created_chk_id, '_model_version', $t_model_ver);
                            update_post_meta($created_chk_id, '_prompt_version', $t_prompt_ver);
                            update_post_meta($created_chk_id, '_guideline_version', $t_guide_ver);
                            update_post_meta($created_chk_id, '_scoring_timestamp', $t_scored_ts);
                            update_post_meta($created_chk_id, '_retry_count', $t_retries);
                            update_post_meta($created_chk_id, '_response_id', $t_resp_id);
                            update_post_meta($created_chk_id, '_execution_id', $t_exec_id);
                            $stats['checks']++;
                        }
                    }

                    // Audit trail entry for this version
                    $log_id = wp_insert_post([
                        'post_type'   => 'audit_log',
                        'post_status' => 'publish',
                        'post_title'  => strtoupper($st) . ' · ' . $a_cfg['title'] . ' (V' . (int) $v_cfg['num'] . ')',
                        'post_author' => ($st === 'released') ? $admin_id : (in_array($st, ['approved', 'rejected'], true) ? $chk_id : $maker_id),
                        'post_date'   => $v_cfg['released_at'] ?? ($v_cfg['reviewed_at'] ?? $v_date),
                    ]);
                    if ($log_id && !is_wp_error($log_id)) {
                        $stats['logs']++;
                        update_post_meta($log_id, '_pcs_is_demo', '1');
                        update_post_meta($log_id, '_action', $st);
                        update_post_meta($log_id, '_asset_id', (int) $aid);
                        update_post_meta($log_id, '_version_id', (int) $vid);
                        update_post_meta($log_id, '_user_id', ($st === 'released') ? $admin_id : (in_array($st, ['approved', 'rejected'], true) ? $chk_id : $maker_id));
                        update_post_meta($log_id, '_old_status', $st === 'released' ? 'approved' : 'in_review');
                        update_post_meta($log_id, '_new_status', $st);
                        update_post_meta($log_id, '_note', $v_cfg['release_notes'] ?? ($v_cfg['review_note'] ?? ('AI compliance pre-flight completed for ' . $a_cfg['title'] . ' V' . (int) $v_cfg['num'])));
                    }
                }

                if ($latest_vid > 0) {
                    update_post_meta($aid, '_current_version_id', (string) $latest_vid);
                }
            }
        }

        update_option('pcs_demo_seed_v1_done', 1, false);
        if (function_exists('pcs_ensure_override_analytics_demo_cases')) {
            pcs_ensure_override_analytics_demo_cases(true);
        }
        if (function_exists('pcs_bump_sync_version')) {
            pcs_bump_sync_version();
        }

        return array_merge(['seeded' => true], $stats);
    } finally {
        if (function_exists('pcs_internal')) {
            pcs_internal($prev_internal);
        }
        delete_option('pcs_demo_seed_lock');
    }
}
}

/**
 * 1. Auto-seed ONCE automatically when an authenticated user opens the app and 0 published campaigns exist.
 * 2. Admin URL trigger: ?pcs_seed_demo=1 or ?pcs_reset_demo=1 (strictly Admin only).
 */
if (function_exists('add_action')) {
    add_action('init', function () {
        if ((defined('DOING_CRON') && DOING_CRON) || (defined('REST_REQUEST') && REST_REQUEST) || (defined('DOING_AJAX') && DOING_AJAX)) {
            return;
        }
        if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
            return;
        }

        // Manual Admin query triggers
        if (function_exists('current_user_can') && current_user_can('administrator')) {
            if (isset($_GET['pcs_reset_demo']) && $_GET['pcs_reset_demo'] === '1') {
                pcs_delete_seeded_demo_data();
                pcs_seed_enterprise_demo_data(true);
                $redir = remove_query_arg(['pcs_reset_demo', 'pcs_seed_demo']);
                if (function_exists('wp_safe_redirect')) {
                    wp_safe_redirect($redir);
                    exit;
                }
            } elseif (isset($_GET['pcs_seed_demo']) && $_GET['pcs_seed_demo'] === '1') {
                pcs_seed_enterprise_demo_data(true);
                $redir = remove_query_arg(['pcs_seed_demo']);
                if (function_exists('wp_safe_redirect')) {
                    wp_safe_redirect($redir);
                    exit;
                }
            }
        }

        // Zero-click automatic seed when the site has 0 published campaigns and hasn't seeded yet
        if ((int) get_option('pcs_demo_seed_v1_done', 0) !== 1) {
            pcs_seed_enterprise_demo_data(false);
        }
        // Non-destructive v2 upgrade: backfill 6-field traceability & HITL override benchmark cases onto demo campaigns
        if (function_exists('pcs_ensure_override_analytics_demo_cases') && (int) get_option('pcs_demo_override_v2_done', 0) !== 1) {
            pcs_ensure_override_analytics_demo_cases(false);
        }
    }, 25);

    // WP-Admin submenu for one-click Seed / Reset Demo Data
    add_action('admin_menu', function () {
        if (!current_user_can('manage_options')) return;
        add_submenu_page(
            'brand-compliance-ai',
            'Demo Data Seeder',
            'Demo Data Seeder',
            'manage_options',
            'pcs-demo-seeder',
            'pcs_render_demo_seeder_admin_page'
        );
    }, 99);
}

if (!function_exists('pcs_render_demo_seeder_admin_page')) {
function pcs_render_demo_seeder_admin_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    $notice = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['pcs_demo_action'])) {
        check_admin_referer('pcs_demo_seeder_nonce');
        if ($_POST['pcs_demo_action'] === 'seed') {
            $res = pcs_seed_enterprise_demo_data(true);
            if (empty($res['seeded']) && function_exists('pcs_ensure_override_analytics_demo_cases')) {
                $ov_res = pcs_ensure_override_analytics_demo_cases(true);
                $notice = !empty($ov_res['seeded'])
                    ? sprintf('Added %d AI Override & Traceability benchmark assets (%d versions, %d checks) while preserving all existing data!', $ov_res['assets'] ?? 0, $ov_res['versions'] ?? 0, $ov_res['checks'] ?? 0)
                    : ('Notice: ' . ($res['reason'] ?? 'Already seeded.'));
            } else {
                $notice = !empty($res['seeded'])
                    ? sprintf('Seeded %d campaigns, %d assets, %d versions, %d AI checks, and %d audit logs for all 3 roles!', $res['campaigns'], $res['assets'], $res['versions'], $res['checks'], $res['logs'])
                    : ('Notice: ' . ($res['reason'] ?? 'Already seeded.'));
            }
        } elseif ($_POST['pcs_demo_action'] === 'seed_override_only') {
            if (function_exists('pcs_ensure_override_analytics_demo_cases')) {
                $ov_res = pcs_ensure_override_analytics_demo_cases(true);
                $notice = !empty($ov_res['seeded'])
                    ? sprintf('Seeded %d HITL Override & Traceability benchmark assets (%d versions, %d checks) alongside your live self-tested data!', $ov_res['assets'] ?? 0, $ov_res['versions'] ?? 0, $ov_res['checks'] ?? 0)
                    : ('Notice: ' . ($ov_res['reason'] ?? 'Override benchmark cases already exist.'));
            }
        } elseif ($_POST['pcs_demo_action'] === 'reset') {
            $del = pcs_delete_seeded_demo_data();
            $res = pcs_seed_enterprise_demo_data(true);
            $notice = sprintf('Removed %d old demo items (live self-tested data untouched) and re-seeded %d campaigns, %d assets, %d versions, %d AI checks!', $del, $res['campaigns'] ?? 0, $res['assets'] ?? 0, $res['versions'] ?? 0, $res['checks'] ?? 0);
        }
    }

    $c_count = wp_count_posts('campaign')->publish ?? 0;
    $a_count = wp_count_posts('asset')->publish ?? 0;
    $v_count = wp_count_posts('asset_version')->publish ?? 0;
    $r_count = wp_count_posts('check_result')->publish ?? 0;
    ?>
    <div class="wrap">
        <h1>Brand Compliance AI — Demo Data &amp; Override Analytics Seeder</h1>
        <p>Populates realistic multi-role campaigns, real banner images, Human-in-the-Loop Checker Override cases (<code>AI PASS &rarr; Checker REJECT</code> &amp; <code>AI FAIL &rarr; Checker APPROVE</code>), and 6-field AI Model Traceability records while <strong>100% preserving all campaigns and AI results your team tested directly</strong>.</p>
        <?php if ($notice): ?>
            <div class="notice notice-success is-dismissible"><p><strong><?php echo esc_html($notice); ?></strong></p></div>
        <?php endif; ?>
        <table class="widefat striped" style="max-width:520px;margin:16px 0;">
            <tbody>
                <tr><th>Published Campaigns</th><td><strong><?php echo (int) $c_count; ?></strong></td></tr>
                <tr><th>Published Assets</th><td><strong><?php echo (int) $a_count; ?></strong></td></tr>
                <tr><th>Asset Versions</th><td><strong><?php echo (int) $v_count; ?></strong></td></tr>
                <tr><th>AI Check Results</th><td><strong><?php echo (int) $r_count; ?></strong></td></tr>
            </tbody>
        </table>
        <form method="post" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
            <?php wp_nonce_field('pcs_demo_seeder_nonce'); ?>
            <button type="submit" name="pcs_demo_action" value="seed" class="button button-primary button-hero">Seed Full Demo Data (All 3 Roles)</button>
            <button type="submit" name="pcs_demo_action" value="seed_override_only" class="button button-secondary button-hero">Add Override &amp; Traceability Cases Only</button>
            <button type="submit" name="pcs_demo_action" value="reset" class="button button-secondary button-hero">Reset Demo Items Only (Keep Live Data)</button>
        </form>
    </div>
    <?php
}
}

if (!function_exists('pcs_ensure_override_analytics_demo_cases')) {
/**
 * Non-destructively backfills 6-field AI Model Traceability onto existing demo versions
 * and seeds 5 realistic Human-in-the-Loop Override & Reproducibility benchmark assets:
 *  - 2 AI PASS -> Checker REJECT cases (V1 rejected for MAS FSG-03 Para 5.4 & SDIC USD scope, V2 fixed & released)
 *  - 3 AI FAIL -> Checker APPROVE cases (authorized DBS PayLah! co-branding, Visa rail license, Lunar Festive BG-01 addendum)
 *  - Multi-run _ai_trace_history demonstrating Model / Prompt / Guideline reproducibility attribution.
 *
 * Strictly NEVER modifies or deletes user-created / live self-tested records (_pcs_is_demo != '1').
 */
function pcs_ensure_override_analytics_demo_cases($force = false) {
    if (!function_exists('wp_insert_post') || !function_exists('get_posts')) {
        return ['seeded' => false, 'reason' => 'WordPress runtime unavailable'];
    }

    if (!$force && (int) get_option('pcs_demo_override_v2_done', 0) === 1) {
        return ['seeded' => false, 'reason' => 'Override analytics v2 already ensured'];
    }

    if (!add_option('pcs_demo_override_v2_lock', time(), '', 'no')) {
        $lk = (int) get_option('pcs_demo_override_v2_lock', 0);
        if ($lk > 0 && (time() - $lk) < 45) {
            return ['seeded' => false, 'reason' => 'Override seeding lock active'];
        }
        delete_option('pcs_demo_override_v2_lock');
        if (!add_option('pcs_demo_override_v2_lock', time(), '', 'no')) {
            return ['seeded' => false, 'reason' => 'Override seeding lock busy'];
        }
    }

    $prev_internal = function_exists('pcs_internal') ? pcs_internal(true) : false;

    try {
        // Check if v2 benchmark assets already exist
        $existing_bench = get_posts([
            'post_type'      => 'asset',
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'meta_key'       => '_pcs_override_v2_bench',
            'meta_value'     => '1',
            'fields'         => 'ids',
        ]);
        if (!empty($existing_bench)) {
            update_option('pcs_demo_override_v2_done', 1, false);
            return ['seeded' => false, 'reason' => 'Override v2 benchmark assets already exist'];
        }

        // 1. Backfill 6-field traceability ONLY on existing demo (_pcs_is_demo = '1') asset_versions missing _ai_execution_id
        $demo_vers = get_posts([
            'post_type'      => 'asset_version',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'meta_key'       => '_pcs_is_demo',
            'meta_value'     => '1',
        ]);
        foreach ($demo_vers as $dv) {
            $dvid = (int) $dv->ID;
            if (get_post_meta($dvid, '_ai_execution_id', true) !== '') {
                continue;
            }
            $daid = (int) get_post_meta($dvid, '_asset_id', true);
            $dcid = $daid > 0 ? (int) get_post_meta($daid, '_campaign_id', true) : 0;
            $dts  = $dv->post_date ?: current_time('mysql');
            $dhash = substr(hash('sha256', 'backfill_demo:' . $dvid . ':' . $dts), 0, 8);
            $dexec = 'exec_' . date('YmdHis', strtotime($dts) ?: time()) . '_' . $dhash;
            $dresp = 'gem_' . substr(hash('sha256', 'resp:' . $dexec), 0, 14);
            $dg_raw = function_exists('pcs_compute_guideline_version') ? pcs_compute_guideline_version($dcid) : null;
            $dgver  = is_array($dg_raw)
                ? (string) ($dg_raw['version_label'] ?? 'GL-v1.0-3docs (sha256:4a7e19c3b2) + MAS-FSG03/G04-2024')
                : 'GL-v1.0-3docs (sha256:4a7e19c3b2) + MAS-FSG03/G04-2024';
            $dlat  = 1480 + (($dvid * 113) % 850);
            $dret  = ($dvid % 5 === 0) ? 1 : 0;

            update_post_meta($dvid, '_ai_model_name', 'Google Gemini Multimodal Vision');
            update_post_meta($dvid, '_ai_model_version', 'gemini-2.5-flash');
            update_post_meta($dvid, '_ai_prompt_version', 'BCA-UNIFIED-3P-v3.2 (sha256:9f4c2e1b8a04)');
            update_post_meta($dvid, '_ai_guideline_version', $dgver);
            update_post_meta($dvid, '_ai_scoring_timestamp', $dts);
            update_post_meta($dvid, '_ai_retry_count', $dret);
            update_post_meta($dvid, '_ai_execution_id', $dexec);
            update_post_meta($dvid, '_ai_response_id', $dresp);
            update_post_meta($dvid, '_ai_latency_ms', $dlat);
            update_post_meta($dvid, '_ai_engine_mode', 'gemini_live');
            update_post_meta($dvid, '_ai_trace_history', wp_json_encode([[
                'run_no'            => 1,
                'execution_id'      => $dexec,
                'response_id'       => $dresp,
                'model_name'        => 'Google Gemini Multimodal Vision',
                'model_version'     => 'gemini-2.5-flash',
                'prompt_version'    => 'BCA-UNIFIED-3P-v3.2 (sha256:9f4c2e1b8a04)',
                'guideline_version' => $dgver,
                'scoring_timestamp' => $dts,
                'retry_count'       => $dret,
                'latency_ms'        => $dlat,
                'overall_score'     => (int) (get_post_meta($dvid, '_overall_score', true) ?: 88),
                'overall_verdict'   => strtoupper((string) (get_post_meta($dvid, '_overall_verdict', true) ?: 'PASS')),
            ]]));
        }

        // 2. Locate target demo campaigns (or create 1 self-contained Completed Benchmark Campaign if site only has live campaigns)
        $roles      = pcs_get_role_user_ids_for_seed();
        $admin_id   = $roles['admins'][0];
        $maker_id   = $roles['makers'][0];
        $chk_id     = $roles['checkers'][0];
        $maker_csv  = implode(',', $roles['makers']);
        $checker_csv= implode(',', $roles['checkers']);

        $theme_img_base = function_exists('get_template_directory_uri')
            ? rtrim(get_template_directory_uri(), '/') . '/images/'
            : '/wp-content/themes/AI_Compliance/images/';
        $plugin_docs_base = defined('BCA_PLUGIN_URL')
            ? rtrim(BCA_PLUGIN_URL, '/') . '/assets/docs/'
            : '/wp-content/plugins/brand-compliance-ai/assets/docs/';
        $pdf_proxy = function_exists('admin_url')
            ? admin_url('admin-ajax.php?action=bca_get_mas_pdf&doc_id=')
            : '/wp-admin/admin-ajax.php?action=bca_get_mas_pdf&doc_id=';

        $demo_camps = get_posts([
            'post_type'      => 'campaign',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'meta_key'       => '_pcs_is_demo',
            'meta_value'     => '1',
        ]);

        $target_cids = [];
        foreach ($demo_camps as $dc) {
            $code = (string) get_post_meta($dc->ID, '_campaign_code', true);
            // Attach to active/completed demo campaigns (skip CMP-2026-06 Draft so Draft count remains 1)
            if ($code !== 'CMP-2026-06') {
                $target_cids[] = (int) $dc->ID;
            }
        }

        if (empty($target_cids)) {
            $shared_guidelines = [
                [
                    'id'   => 1,
                    'name' => 'Corporate Visual Identity Specification (BG-01).pdf',
                    'url'  => $plugin_docs_base . 'corporate-identity-spec.pdf',
                    'ext'  => 'pdf',
                    'size' => '210 KB',
                    'tag'  => 'Brand Guideline',
                ],
                [
                    'id'   => 2,
                    'name' => 'Brand Governance & Trademark Clearance Manual (FL-01).pdf',
                    'url'  => $plugin_docs_base . 'brand-governance-manual.pdf',
                    'ext'  => 'pdf',
                    'size' => '195 KB',
                    'tag'  => 'Trademark Clearance',
                ],
                [
                    'id'   => 3,
                    'name' => 'MAS Advertising Compliance Reference Guide.pdf',
                    'url'  => $plugin_docs_base . 'mas-advertising-guidelines-2023.pdf',
                    'ext'  => 'pdf',
                    'size' => '240 KB',
                    'tag'  => 'MAS Regulatory',
                ],
            ];
            $bench_cid = wp_insert_post([
                'post_type'    => 'campaign',
                'post_status'  => 'publish',
                'post_title'   => 'AI Governance & Calibration Benchmark Suite',
                'post_content' => 'Human-in-the-Loop AI Override & Model Reproducibility calibration benchmark cases (MAS FSG-03, FSG-G04, SDIC, FL-01, BG-01).',
                'post_author'  => $admin_id,
            ]);
            if ($bench_cid && !is_wp_error($bench_cid)) {
                update_post_meta($bench_cid, '_pcs_is_demo', '1');
                update_post_meta($bench_cid, '_campaign_code', 'CMP-AI-BENCH');
                update_post_meta($bench_cid, '_campaign_deadline', date('Y-m-d\TH:i', time() + 7 * 86400));
                update_post_meta($bench_cid, '_deadline', date('Y-m-d\TH:i', time() + 7 * 86400));
                update_post_meta($bench_cid, '_priority', 'High');
                update_post_meta($bench_cid, '_owner_id', (string) $admin_id);
                update_post_meta($bench_cid, '_maker_ids', $maker_csv);
                update_post_meta($bench_cid, '_checker_ids', $checker_csv);
                update_post_meta($bench_cid, '_guideline_files', wp_json_encode($shared_guidelines));
                update_post_meta($bench_cid, '_guideline_file_url', $shared_guidelines[0]['url']);
                $target_cids[] = (int) $bench_cid;
            }
        }

        if (empty($target_cids)) {
            return ['seeded' => false, 'reason' => 'No target campaign available'];
        }

        $now_ts = function_exists('current_time') ? current_time('timestamp') : time();
        $days_ago = function ($days_back, $hour = 11, $min = 15) use ($now_ts) {
            $base = strtotime(date('Y-m-d 00:00:00', $now_ts - ($days_back * 86400)));
            return date('Y-m-d H:i:s', $base + ($hour * 3600) + ($min * 60));
        };

        $pick_cid = function ($idx) use ($target_cids) {
            return $target_cids[$idx % count($target_cids)];
        };

        $bench_assets = [
            // CASE 1: AI PASS -> Checker REJECT (MAS FSG-03 Para 5.4 External-Link-Only Caveat Miss), followed by clean Released V2
            [
                'cid'    => $pick_cid(0),
                'title'  => 'Zero-Fee Wealth Transfer Promo Banner',
                'format' => 'JPG • Social Feed',
                'versions' => [
                    [
                        'num'             => 1,
                        'status'          => 'rejected',
                        'file'            => $theme_img_base . 'demo/demo-credit-card-zero-fee-needs-look.jpg',
                        'created_at'      => $days_ago(11, 10, 10),
                        'reviewed_at'     => $days_ago(11, 14, 25),
                        'review_note'     => 'Checker Override (AI PASS -> REJECT): AI accepted tiny "*T&Cs apply at bank.sg/promo" footer, but MAS FSG-03 Safeguard 1 Para 5.4 requires the 12-month lock-in and FX spread caveat to appear standalone on the banner itself.',
                        'overall_score'   => 82,
                        'overall_verdict' => 'PASS',
                        'verdict_summary' => 'Automated scan detected promotional 0% fee headline with footer T&Cs reference.',
                        'prompt_version'  => 'BCA-UNIFIED-3P-v3.1 (sha256:6b18d02fa91c)',
                        'model_version'   => 'gemini-2.5-flash-001',
                        'retry_count'     => 0,
                        'checks' => [
                            'foreign_logo' => [
                                'score' => 95, 'verdict' => 'PASS', 'ai_score' => 95, 'ai_verdict' => 'PASS',
                                'rule' => 'Rule FL-01', 'finding' => 'Exclusive corporate brand lockup verified.',
                                'quote' => 'Section 3.4: No unauthorized third-party logos present.',
                                'doc' => 'Standard Bank Brand Governance & Trademark Clearance Manual', 'section' => 'Section 3.4', 'page' => 8,
                            ],
                            'guideline' => [
                                'score' => 84, 'verdict' => 'PASS', 'ai_score' => 84, 'ai_verdict' => 'PASS',
                                'rule' => 'Brand Spec BG-01', 'finding' => 'Navy/Gold brand palette and headline hierarchy meet corporate specs.',
                                'quote' => 'Section 2.1: Approved primary palette and typography.',
                                'doc' => 'Corporate Visual Identity Specification Guidelines', 'section' => 'Section 2.1', 'page' => 5,
                            ],
                            'mas_rule' => [
                                'score'           => 28,
                                'verdict'         => 'FAIL',
                                'ai_score'        => 76,
                                'ai_verdict'      => 'PASS',
                                'is_override'     => true,
                                'override_by'     => $chk_id,
                                'override_reason' => 'MAS FSG-03 Para 5.4 false negative: headline "0% Fee + Bonus Yield" defers material lock-in & FX spread conditions solely to external URL "*T&Cs apply" instead of standalone on-banner disclosure.',
                                'rule'            => 'MAS FSG-03 Para 5.4',
                                'finding'         => 'Checker overrode AI PASS (76) to FAIL (28): standalone caveat missing on social card.',
                                'quote'           => 'Paragraph 5.4: Key risks and caveats must be prominently and clearly disclosed within the digital advertisement itself, not solely via hyperlinks.',
                                'doc'             => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)',
                                'section'         => 'Section 5 - Safeguard 1 • Paragraph 5.4',
                                'page'            => 10,
                                'source_url'      => $pdf_proxy . 'MAS-FSG-03#page=10',
                            ],
                        ],
                    ],
                    [
                        'num'             => 2,
                        'status'          => 'released',
                        'file'            => $theme_img_base . 'demo/demo-q1-fixed-deposit-pass.jpg',
                        'created_at'      => $days_ago(10, 9, 40),
                        'reviewed_at'     => $days_ago(10, 13, 15),
                        'released_at'     => $days_ago(10, 16, 0),
                        'review_note'     => 'V2 incorporates full standalone 12-month tenure & FX spread caveat directly in 12pt footer. Approved.',
                        'release_notes'   => 'Final compliance release authorized after V2 MAS FSG-03 remediation.',
                        'overall_score'   => 93,
                        'overall_verdict' => 'PASS',
                        'verdict_summary' => 'All 3 compliance pillars satisfy corporate brand and MAS FSG-03 standalone disclosure rules.',
                        'multi_run_same'  => true,
                        'checks' => [
                            'foreign_logo' => [
                                'score' => 96, 'verdict' => 'PASS', 'rule' => 'Rule FL-01',
                                'finding' => 'Exclusive corporate trademark verified.', 'quote' => 'Section 3.4: Clean of competitor marks.',
                                'doc' => 'Standard Bank Brand Governance & Trademark Clearance Manual', 'section' => 'Section 3.4', 'page' => 8,
                            ],
                            'guideline' => [
                                'score' => 92, 'verdict' => 'PASS', 'rule' => 'Brand Spec BG-01',
                                'finding' => 'High-contrast 12pt disclaimer zone and corporate palette verified.', 'quote' => 'Section 2.1: WCAG AA contrast >= 4.5:1.',
                                'doc' => 'Corporate Visual Identity Specification Guidelines', 'section' => 'Section 2.1', 'page' => 5,
                            ],
                            'mas_rule' => [
                                'score' => 91, 'verdict' => 'PASS', 'rule' => 'MAS FSG-03 Para 5.4',
                                'finding' => 'Standalone lock-in tenure and fee conditions clearly stated on creative.', 'quote' => 'Paragraph 5.4: Prominent standalone caveats verified.',
                                'doc' => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)', 'section' => 'Section 5 - Paragraph 5.4', 'page' => 10,
                                'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                            ],
                        ],
                    ],
                ],
            ],

            // CASE 2: AI PASS -> Checker REJECT (SDIC Foreign-Currency USD Exclusion Miss + Low-Contrast Fine Print), followed by Released V2
            [
                'cid'    => $pick_cid(1),
                'title'  => 'USD Multi-Currency Deposit Booster Ad',
                'format' => 'PNG • Display Banner',
                'versions' => [
                    [
                        'num'             => 1,
                        'status'          => 'rejected',
                        'file'            => $theme_img_base . 'singapore-premier-wealth.jpg',
                        'created_at'      => $days_ago(8, 11, 0),
                        'reviewed_at'     => $days_ago(8, 15, 45),
                        'review_note'     => 'Checker Override (AI PASS -> REJECT): Foreign currency deposits (USD) are NOT insured by SDIC. AI matched generic SDIC sentence without catching USD exclusion rule, and 8pt gold-on-cream footer fails WCAG AA legibility.',
                        'overall_score'   => 79,
                        'overall_verdict' => 'PASS',
                        'verdict_summary' => 'AI detected generic deposit phrasing and corporate wealth layout.',
                        'prompt_version'  => 'BCA-UNIFIED-3P-v3.1 (sha256:6b18d02fa91c)',
                        'model_version'   => 'gemini-2.5-flash-001',
                        'checks' => [
                            'foreign_logo' => [
                                'score' => 94, 'verdict' => 'PASS', 'ai_score' => 94, 'ai_verdict' => 'PASS',
                                'rule' => 'Rule FL-01', 'finding' => 'No third-party marks detected.', 'quote' => 'Section 3.4: Verified.',
                                'doc' => 'Standard Bank Brand Governance & Trademark Clearance Manual', 'section' => 'Section 3.4', 'page' => 8,
                            ],
                            'guideline' => [
                                'score'           => 30,
                                'verdict'         => 'FAIL',
                                'ai_score'        => 74,
                                'ai_verdict'      => 'PASS',
                                'is_override'     => true,
                                'override_by'     => $chk_id,
                                'override_reason' => 'Low-contrast 8pt gold fine-print on warm cream background measures 2.6:1 contrast (below BG-01 mandatory 4.5:1 WCAG AA minimum for mobile disclosures).',
                                'rule'            => 'Brand Spec BG-01',
                                'finding'         => 'Checker overrode BG-01 PASS (74) to FAIL (30) due to illegible fine-print contrast.',
                                'quote'           => 'Section 2.1: Regulatory footer copy must maintain >= 4.5:1 contrast ratio and >= 12pt mobile size.',
                                'doc'             => 'Corporate Visual Identity Specification Guidelines',
                                'section'         => 'Section 2.1 - Accessibility & Legibility',
                                'page'            => 5,
                            ],
                            'mas_rule' => [
                                'score'           => 25,
                                'verdict'         => 'FAIL',
                                'ai_score'        => 78,
                                'ai_verdict'      => 'PASS',
                                'is_override'     => true,
                                'override_by'     => $chk_id,
                                'override_reason' => 'SDIC Deposit Insurance Act false negative: banner promotes USD Time Deposit with SGD SDIC coverage line; foreign currency deposits are explicitly excluded and require "Foreign currency deposits are not insured by SDIC" notice.',
                                'rule'            => 'MAS SDIC / FSG-G04',
                                'finding'         => 'Checker overrode MAS PASS (78) to FAIL (25): inaccurate SDIC scope on USD deposit product.',
                                'quote'           => 'Fair Dealing Outcome 3: Deposit insurance disclosures must accurately state that foreign currency deposits are not insured by SDIC.',
                                'doc'             => 'MAS Guidelines on Fair Dealing (FSG-G04)',
                                'section'         => 'Section 3 - Clear & Accurate Product Disclosures',
                                'page'            => 20,
                                'source_url'      => $pdf_proxy . 'MAS-FSG-G04#page=20',
                            ],
                        ],
                    ],
                    [
                        'num'             => 2,
                        'status'          => 'released',
                        'file'            => $theme_img_base . 'compliant-wealth-banner.png',
                        'created_at'      => $days_ago(7, 10, 20),
                        'reviewed_at'     => $days_ago(7, 14, 10),
                        'released_at'     => $days_ago(7, 17, 5),
                        'review_note'     => 'V2 clearly states "Foreign currency deposits are not insured by SDIC" in high-contrast white-on-navy 12pt footer. Approved.',
                        'release_notes'   => 'Released after SDIC foreign currency exclusion & contrast verification.',
                        'overall_score'   => 94,
                        'overall_verdict' => 'PASS',
                        'verdict_summary' => 'Compliant foreign-currency SDIC exclusion notice and 7.8:1 footer contrast verified.',
                        'checks' => [
                            'foreign_logo' => [
                                'score' => 96, 'verdict' => 'PASS', 'rule' => 'Rule FL-01',
                                'finding' => 'Clean corporate branding.', 'quote' => 'Section 3.4: Verified.',
                                'doc' => 'Standard Bank Brand Governance & Trademark Clearance Manual', 'section' => 'Section 3.4', 'page' => 8,
                            ],
                            'guideline' => [
                                'score' => 93, 'verdict' => 'PASS', 'rule' => 'Brand Spec BG-01',
                                'finding' => 'High-contrast 12pt white-on-navy footer meets WCAG AAA.', 'quote' => 'Section 2.1: Contrast verified.',
                                'doc' => 'Corporate Visual Identity Specification Guidelines', 'section' => 'Section 2.1', 'page' => 5,
                            ],
                            'mas_rule' => [
                                'score' => 93, 'verdict' => 'PASS', 'rule' => 'MAS SDIC / FSG-G04',
                                'finding' => 'Mandatory foreign-currency SDIC exclusion statement verified.', 'quote' => 'Outcome 3: Accurate SDIC scope.',
                                'doc' => 'MAS Guidelines on Fair Dealing (FSG-G04)', 'section' => 'Section 3', 'page' => 20,
                                'source_url' => $pdf_proxy . 'MAS-FSG-G04#page=20',
                            ],
                        ],
                    ],
                ],
            ],

            // CASE 3: AI FAIL -> Checker APPROVE (Authorized DBS PayLah! Co-Branding Agreement #CB-2026-14 + 2-Run Reproducibility History)
            [
                'cid'    => $pick_cid(2),
                'title'  => 'DBS PayLah! Joint Merchant Cashback Banner',
                'format' => 'JPG • Partner Campaign',
                'versions' => [
                    [
                        'num'             => 1,
                        'status'          => 'released',
                        'file'            => $theme_img_base . 'real-fintech-dbs-partner-campaign.jpg',
                        'created_at'      => $days_ago(5, 9, 30),
                        'reviewed_at'     => $days_ago(5, 14, 0),
                        'released_at'     => $days_ago(5, 16, 40),
                        'review_note'     => 'Checker Override (AI FAIL -> APPROVE): DBS emblem is an authorized joint merchant cashback partner under Co-Branding Agreement #CB-2026-14. Dual-brand lockup pre-cleared by Legal & Brand Governance.',
                        'release_notes'   => 'Released to production with documented Co-Branding Agreement #CB-2026-14 clearance.',
                        'overall_score'   => 18,
                        'overall_verdict' => 'FAIL',
                        'verdict_summary' => 'AI flagged third-party DBS bank logo under strict zero-competitor Rule FL-01.',
                        'retry_count'     => 1,
                        'multi_run_diff'  => true,
                        'checks' => [
                            'foreign_logo' => [
                                'score'           => 92,
                                'verdict'         => 'PASS',
                                'ai_score'        => 18,
                                'ai_verdict'      => 'FAIL',
                                'is_override'     => true,
                                'override_by'     => $chk_id,
                                'override_reason' => 'Authorized co-branding partner logo cleared under signed Joint Ecosystem Cashback Agreement #CB-2026-14 (Brand Governance Exception Register).',
                                'rule'            => 'Rule FL-01',
                                'finding'         => 'AI flagged DBS spark mark as competitor logo (18 FAIL); Checker overrode to PASS (92) per Co-Branding License #CB-2026-14.',
                                'quote'           => 'Section 3.4(b): Co-branded partner marks require documented written clearance in the Brand Governance Register.',
                                'doc'             => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                'section'         => 'Section 3.4(b) - Co-Branding Exceptions',
                                'page'            => 8,
                            ],
                            'guideline' => [
                                'score' => 89, 'verdict' => 'PASS', 'ai_score' => 89, 'ai_verdict' => 'PASS',
                                'rule' => 'Brand Spec BG-01', 'finding' => 'Co-brand divider spacing and corporate typography comply with BG-01.',
                                'quote' => 'Section 2.1: Approved partner lockup spacing.',
                                'doc' => 'Corporate Visual Identity Specification Guidelines', 'section' => 'Section 2.1', 'page' => 5,
                            ],
                            'mas_rule' => [
                                'score' => 91, 'verdict' => 'PASS', 'ai_score' => 91, 'ai_verdict' => 'PASS',
                                'rule' => 'MAS FSG-03', 'finding' => 'Cashback cap (SGD 20) and minimum spend eligibility are stated prominently on banner.',
                                'quote' => 'Paragraph 5.4: Promotional caps clearly disclosed.',
                                'doc' => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)', 'section' => 'Section 5', 'page' => 10,
                                'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                            ],
                        ],
                    ],
                ],
            ],

            // CASE 4: AI FAIL -> Checker APPROVE (Licensed Visa Infinite Payment Network Rail Mark)
            [
                'cid'    => $pick_cid(3),
                'title'  => 'Visa Infinite Cross-Border Privilege Card Ad',
                'format' => 'JPG • Card Acquisition',
                'versions' => [
                    [
                        'num'             => 1,
                        'status'          => 'released',
                        'file'            => $theme_img_base . 'real-fail-dbs-visa-campaign.jpg',
                        'created_at'      => $days_ago(3, 10, 45),
                        'reviewed_at'     => $days_ago(3, 15, 10),
                        'released_at'     => $days_ago(3, 17, 30),
                        'review_note'     => 'Checker Override (AI FAIL -> APPROVE): Visa payment network emblem on card face is mandatory under Principal Issuer License #VISA-SG-882, not an unauthorized competitor mark.',
                        'release_notes'   => 'Approved & released under Principal Card Issuer Network License #VISA-SG-882.',
                        'overall_score'   => 22,
                        'overall_verdict' => 'FAIL',
                        'verdict_summary' => 'AI flagged third-party Visa payment emblem on card artwork under Rule FL-01.',
                        'checks' => [
                            'foreign_logo' => [
                                'score'           => 90,
                                'verdict'         => 'PASS',
                                'ai_score'        => 22,
                                'ai_verdict'      => 'FAIL',
                                'is_override'     => true,
                                'override_by'     => $chk_id,
                                'override_reason' => 'Licensed Visa Infinite card scheme mark required on physical/digital card art per Principal Membership License #VISA-SG-882.',
                                'rule'            => 'Rule FL-01',
                                'finding'         => 'AI over-flagged Visa payment rail mark (22 FAIL); Checker overrode to PASS (90) under Card Issuer License #VISA-SG-882.',
                                'quote'           => 'Section 3.4(c): Licensed payment network acceptance marks (Visa/Mastercard) on issued card art are permitted.',
                                'doc'             => 'Standard Bank Brand Governance & Trademark Clearance Manual',
                                'section'         => 'Section 3.4(c) - Payment Network Marks',
                                'page'            => 8,
                            ],
                            'guideline' => [
                                'score' => 87, 'verdict' => 'PASS', 'ai_score' => 87, 'ai_verdict' => 'PASS',
                                'rule' => 'Brand Spec BG-01', 'finding' => 'Card hero framing and headline typography adhere to BG-01.',
                                'quote' => 'Section 2.1: Card product art compliant.',
                                'doc' => 'Corporate Visual Identity Specification Guidelines', 'section' => 'Section 2.1', 'page' => 5,
                            ],
                            'mas_rule' => [
                                'score' => 88, 'verdict' => 'PASS', 'ai_score' => 88, 'ai_verdict' => 'PASS',
                                'rule' => 'MAS FSG-G04', 'finding' => 'Effective interest rate (EIR 27.9% p.a.) and annual fee waiver condition clearly disclosed.',
                                'quote' => 'Outcome 3: Credit card EIR and fee waiver criteria transparently disclosed.',
                                'doc' => 'MAS Guidelines on Fair Dealing (FSG-G04)', 'section' => 'Section 3', 'page' => 20,
                                'source_url' => $pdf_proxy . 'MAS-FSG-G04#page=20',
                            ],
                        ],
                    ],
                ],
            ],

            // CASE 5: AI FAIL -> Checker APPROVE (Seasonal Lunar Festive Red/Gold Palette Addendum under BG-01)
            [
                'cid'    => $pick_cid(0),
                'title'  => 'Lunar Prosperity Wealth Festive Edition',
                'format' => 'JPG • Seasonal Hero',
                'versions' => [
                    [
                        'num'             => 1,
                        'status'          => 'released',
                        'file'            => $theme_img_base . 'fail-neon-red-violation.jpg',
                        'created_at'      => $days_ago(1, 10, 0),
                        'reviewed_at'     => $days_ago(1, 13, 50),
                        'released_at'     => $days_ago(1, 16, 15),
                        'review_note'     => 'Checker Override (AI FAIL -> APPROVE): Crimson-vermilion & imperial gold background is explicitly pre-approved for Lunar New Year campaigns under Seasonal Brand Addendum #BG-FEST-02.',
                        'release_notes'   => 'Released under Seasonal Brand Palette Addendum #BG-FEST-02.',
                        'overall_score'   => 26,
                        'overall_verdict' => 'FAIL',
                        'verdict_summary' => 'AI flagged crimson festive background against standard #0A192F corporate navy rule (BG-01).',
                        'checks' => [
                            'foreign_logo' => [
                                'score' => 95, 'verdict' => 'PASS', 'ai_score' => 95, 'ai_verdict' => 'PASS',
                                'rule' => 'Rule FL-01', 'finding' => 'Exclusive corporate emblem verified.',
                                'quote' => 'Section 3.4: Clean of third-party logos.',
                                'doc' => 'Standard Bank Brand Governance & Trademark Clearance Manual', 'section' => 'Section 3.4', 'page' => 8,
                            ],
                            'guideline' => [
                                'score'           => 88,
                                'verdict'         => 'PASS',
                                'ai_score'        => 26,
                                'ai_verdict'      => 'FAIL',
                                'is_override'     => true,
                                'override_by'     => $chk_id,
                                'override_reason' => 'Authorized Lunar Festive crimson-gold palette exception granted under Seasonal Brand Governance Addendum #BG-FEST-02.',
                                'rule'            => 'Brand Spec BG-01',
                                'finding'         => 'AI scored FAIL (26) for non-navy crimson palette; Checker overrode to PASS (88) per Seasonal Addendum #BG-FEST-02.',
                                'quote'           => 'Section 2.4: Cultural & festive seasonal palettes require Brand Governance Addendum code.',
                                'doc'             => 'Corporate Visual Identity Specification Guidelines',
                                'section'         => 'Section 2.4 - Seasonal Palette Addenda',
                                'page'            => 6,
                            ],
                            'mas_rule' => [
                                'score' => 92, 'verdict' => 'PASS', 'ai_score' => 92, 'ai_verdict' => 'PASS',
                                'rule' => 'MAS FSG-03', 'finding' => 'Promotional hongbao reward tiers and deposit tenure terms clearly disclosed.',
                                'quote' => 'Paragraph 5.4: Balanced promotional terms.',
                                'doc' => 'MAS Guidelines on Standards of Conduct for Digital Advertising Activities (FSG-03)', 'section' => 'Section 5', 'page' => 10,
                                'source_url' => $pdf_proxy . 'MAS-FSG-03#page=10',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $counts = ['assets' => 0, 'versions' => 0, 'checks' => 0, 'logs' => 0];

        foreach ($bench_assets as $ba) {
            $cid = (int) $ba['cid'];
            $aid = wp_insert_post([
                'post_type'   => 'asset',
                'post_status' => 'publish',
                'post_title'  => $ba['title'],
                'post_author' => $maker_id,
            ]);
            if (!$aid || is_wp_error($aid)) continue;
            $counts['assets']++;

            update_post_meta($aid, '_pcs_is_demo', '1');
            update_post_meta($aid, '_pcs_override_v2_bench', '1');
            update_post_meta($aid, '_campaign_id', (string) $cid);
            update_post_meta($aid, '_format', $ba['format']);
            update_post_meta($aid, '_asset_type', $ba['format']);

            $latest_vid = 0;
            foreach ($ba['versions'] as $v_cfg) {
                $v_date = $v_cfg['created_at'];
                $vid = wp_insert_post([
                    'post_type'   => 'asset_version',
                    'post_status' => 'publish',
                    'post_title'  => $ba['title'] . ' - V' . (int) $v_cfg['num'],
                    'post_author' => $maker_id,
                    'post_date'   => $v_date,
                ]);
                if (!$vid || is_wp_error($vid)) continue;
                $counts['versions']++;
                $latest_vid = (int) $vid;

                $st = (string) $v_cfg['status'];
                update_post_meta($vid, '_pcs_is_demo', '1');
                update_post_meta($vid, '_asset_id', (string) $aid);
                update_post_meta($vid, '_version_number', (string) (int) $v_cfg['num']);
                update_post_meta($vid, '_file_url', $v_cfg['file']);
                update_post_meta($vid, '_status', $st);
                update_post_meta($vid, '_version_status', $st);
                update_post_meta($vid, '_uploaded_by', (string) $maker_id);
                update_post_meta($vid, '_ai_completed', 1);
                update_post_meta($vid, '_overall_score', (int) $v_cfg['overall_score']);
                update_post_meta($vid, '_overall_verdict', (string) $v_cfg['overall_verdict']);
                update_post_meta($vid, '_verdict_summary', (string) $v_cfg['verdict_summary']);

                update_post_meta($vid, '_reviewed_by', (string) $chk_id);
                update_post_meta($vid, '_reviewed_at', $v_cfg['reviewed_at'] ?? $v_date);
                update_post_meta($vid, '_review_note', $v_cfg['review_note'] ?? '');

                if ($st === 'released') {
                    update_post_meta($vid, '_released_by', (string) $admin_id);
                    update_post_meta($vid, '_released_at', $v_cfg['released_at'] ?? $v_date);
                    update_post_meta($vid, '_release_notes', $v_cfg['release_notes'] ?? 'Released to production.');
                }

                // 6-Field AI Model Traceability & Multi-Run Reproducibility History
                $m_name = 'Google Gemini Multimodal Vision';
                $m_ver  = (string) ($v_cfg['model_version'] ?? 'gemini-2.5-flash');
                $p_ver  = (string) ($v_cfg['prompt_version'] ?? 'BCA-UNIFIED-3P-v3.2 (sha256:9f4c2e1b8a04)');
                $g_raw  = function_exists('pcs_compute_guideline_version') ? pcs_compute_guideline_version($cid) : null;
                $g_ver  = is_array($g_raw)
                    ? (string) ($g_raw['version_label'] ?? 'GL-v1.0-3docs (sha256:4a7e19c3b2) + MAS-FSG03/G04-2024')
                    : 'GL-v1.0-3docs (sha256:4a7e19c3b2) + MAS-FSG03/G04-2024';
                $r_cnt  = (int) ($v_cfg['retry_count'] ?? 0);
                $lat_ms = 1540 + (($vid * 127) % 790);
                $h_seed = substr(hash('sha256', 'ov2_ver:' . $vid . ':' . $v_date), 0, 8);
                $exec_2 = 'exec_' . date('YmdHis', strtotime($v_date) ?: time()) . '_' . $h_seed;
                $resp_2 = 'gem_' . substr(hash('sha256', 'resp:' . $exec_2), 0, 14);

                $history = [];
                if (!empty($v_cfg['multi_run_diff'])) {
                    // Run #1 (older model & pre-addendum guideline) -> Run #2 (updated model & co-branding guideline addendum)
                    $ts_run1 = date('Y-m-d H:i:s', (strtotime($v_date) ?: time()) - 1800);
                    $exec_1  = 'exec_' . date('YmdHis', strtotime($ts_run1)) . '_' . substr(hash('sha256', 'run1:' . $vid), 0, 8);
                    $resp_1  = 'gem_' . substr(hash('sha256', 'resp:' . $exec_1), 0, 14);
                    $g_ver_2 = 'GL-v1.1-4docs (sha256:8c2d51f0e4) + MAS-FSG03/G04-2024';
                    $history[] = [
                        'run_no'            => 1,
                        'execution_id'      => $exec_1,
                        'response_id'       => $resp_1,
                        'model_name'        => $m_name,
                        'model_version'     => 'gemini-2.5-flash-001',
                        'prompt_version'    => 'BCA-UNIFIED-3P-v3.1 (sha256:6b18d02fa91c)',
                        'guideline_version' => $g_ver,
                        'scoring_timestamp' => $ts_run1,
                        'retry_count'       => 0,
                        'latency_ms'        => 1890,
                        'overall_score'     => 12,
                        'overall_verdict'   => 'FAIL',
                    ];
                    $g_ver = $g_ver_2;
                    $history[] = [
                        'run_no'            => 2,
                        'execution_id'      => $exec_2,
                        'response_id'       => $resp_2,
                        'model_name'        => $m_name,
                        'model_version'     => $m_ver,
                        'prompt_version'    => $p_ver,
                        'guideline_version' => $g_ver,
                        'scoring_timestamp' => $v_date,
                        'retry_count'       => $r_cnt,
                        'latency_ms'        => $lat_ms,
                        'overall_score'     => (int) $v_cfg['overall_score'],
                        'overall_verdict'   => strtoupper((string) $v_cfg['overall_verdict']),
                    ];
                } elseif (!empty($v_cfg['multi_run_same'])) {
                    // Run #1 -> Run #2 with identical Model, Prompt & Guideline confirming 100% deterministic reproducibility
                    $ts_run1 = date('Y-m-d H:i:s', (strtotime($v_date) ?: time()) - 900);
                    $exec_1  = 'exec_' . date('YmdHis', strtotime($ts_run1)) . '_' . substr(hash('sha256', 'same1:' . $vid), 0, 8);
                    $resp_1  = 'gem_' . substr(hash('sha256', 'resp:' . $exec_1), 0, 14);
                    $history[] = [
                        'run_no'            => 1,
                        'execution_id'      => $exec_1,
                        'response_id'       => $resp_1,
                        'model_name'        => $m_name,
                        'model_version'     => $m_ver,
                        'prompt_version'    => $p_ver,
                        'guideline_version' => $g_ver,
                        'scoring_timestamp' => $ts_run1,
                        'retry_count'       => 0,
                        'latency_ms'        => 1610,
                        'overall_score'     => (int) $v_cfg['overall_score'],
                        'overall_verdict'   => strtoupper((string) $v_cfg['overall_verdict']),
                    ];
                    $history[] = [
                        'run_no'            => 2,
                        'execution_id'      => $exec_2,
                        'response_id'       => $resp_2,
                        'model_name'        => $m_name,
                        'model_version'     => $m_ver,
                        'prompt_version'    => $p_ver,
                        'guideline_version' => $g_ver,
                        'scoring_timestamp' => $v_date,
                        'retry_count'       => 0,
                        'latency_ms'        => 38, // SHA-256 deterministic cache hit
                        'overall_score'     => (int) $v_cfg['overall_score'],
                        'overall_verdict'   => strtoupper((string) $v_cfg['overall_verdict']),
                    ];
                } else {
                    $history[] = [
                        'run_no'            => 1,
                        'execution_id'      => $exec_2,
                        'response_id'       => $resp_2,
                        'model_name'        => $m_name,
                        'model_version'     => $m_ver,
                        'prompt_version'    => $p_ver,
                        'guideline_version' => $g_ver,
                        'scoring_timestamp' => $v_date,
                        'retry_count'       => $r_cnt,
                        'latency_ms'        => $lat_ms,
                        'overall_score'     => (int) $v_cfg['overall_score'],
                        'overall_verdict'   => strtoupper((string) $v_cfg['overall_verdict']),
                    ];
                }

                update_post_meta($vid, '_ai_model_name', $m_name);
                update_post_meta($vid, '_ai_model_version', $m_ver);
                update_post_meta($vid, '_ai_prompt_version', $p_ver);
                update_post_meta($vid, '_ai_guideline_version', $g_ver);
                update_post_meta($vid, '_ai_scoring_timestamp', $v_date);
                update_post_meta($vid, '_ai_retry_count', $r_cnt);
                update_post_meta($vid, '_ai_execution_id', $exec_2);
                update_post_meta($vid, '_ai_response_id', $resp_2);
                update_post_meta($vid, '_ai_latency_ms', $lat_ms);
                update_post_meta($vid, '_ai_engine_mode', !empty($v_cfg['multi_run_same']) ? 'gemini_sha256_cache' : 'gemini_live');
                update_post_meta($vid, '_ai_trace_history', wp_json_encode($history));

                foreach (($v_cfg['checks'] ?? []) as $crit_key => $chk_cfg) {
                    $c_score   = (int) ($chk_cfg['score'] ?? 90);
                    $c_verdict = strtoupper((string) ($chk_cfg['verdict'] ?? 'PASS'));
                    $chk_post_id = wp_insert_post([
                        'post_type'   => 'check_result',
                        'post_status' => 'publish',
                        'post_title'  => "Version {$vid} - Check {$crit_key}",
                        'post_author' => 0,
                    ]);
                    if (!$chk_post_id || is_wp_error($chk_post_id)) continue;
                    $counts['checks']++;

                    update_post_meta($chk_post_id, '_pcs_is_demo', '1');
                    update_post_meta($chk_post_id, '_version_id', (string) $vid);
                    update_post_meta($chk_post_id, '_criterion', $crit_key);
                    update_post_meta($chk_post_id, '_checker_type', !empty($chk_cfg['is_override']) ? 'human' : 'ai');
                    update_post_meta($chk_post_id, '_score', $c_score);
                    update_post_meta($chk_post_id, '_status', $c_verdict);
                    update_post_meta($chk_post_id, '_verdict', strtolower(str_replace(' ', '_', $c_verdict)));
                    update_post_meta($chk_post_id, '_ai_score', (int) ($chk_cfg['ai_score'] ?? $c_score));
                    update_post_meta($chk_post_id, '_ai_verdict', strtolower(str_replace(' ', '_', strtoupper((string) ($chk_cfg['ai_verdict'] ?? $c_verdict)))));
                    update_post_meta($chk_post_id, '_is_override', !empty($chk_cfg['is_override']) ? '1' : '0');
                    if (!empty($chk_cfg['override_by'])) {
                        update_post_meta($chk_post_id, '_override_by', (int) $chk_cfg['override_by']);
                    }
                    if (!empty($chk_cfg['override_reason'])) {
                        update_post_meta($chk_post_id, '_override_reason', $chk_cfg['override_reason']);
                    }
                    if (!empty($chk_cfg['is_override'])) {
                        update_post_meta($chk_post_id, '_override_at', $v_cfg['reviewed_at'] ?? $v_date);
                    }
                    $f_txt = (string) ($chk_cfg['finding'] ?? '');
                    update_post_meta($chk_post_id, '_observation', $f_txt);
                    update_post_meta($chk_post_id, '_finding', $f_txt);
                    update_post_meta($chk_post_id, '_analysis', $f_txt);
                    update_post_meta($chk_post_id, '_reason', $f_txt);
                    update_post_meta($chk_post_id, '_source_quote', (string) ($chk_cfg['quote'] ?? ''));
                    update_post_meta($chk_post_id, '_regulatory_doc', (string) ($chk_cfg['doc'] ?? ''));
                    update_post_meta($chk_post_id, '_regulatory_section', (string) ($chk_cfg['section'] ?? ''));
                    update_post_meta($chk_post_id, '_page_number', (int) ($chk_cfg['page'] ?? 1));
                    update_post_meta($chk_post_id, '_page_context', (string) ($chk_cfg['quote'] ?? ''));
                    update_post_meta($chk_post_id, '_rule', (string) ($chk_cfg['rule'] ?? ''));
                    update_post_meta($chk_post_id, '_evaluated_at', $v_date);
                    if (!empty($chk_cfg['source_url'])) {
                        update_post_meta($chk_post_id, '_source_url', $chk_cfg['source_url']);
                    }
                    update_post_meta($chk_post_id, '_marker_top', $crit_key === 'foreign_logo' ? '18%' : ($crit_key === 'guideline' ? '45%' : '88%'));
                    update_post_meta($chk_post_id, '_marker_left', $crit_key === 'foreign_logo' ? '72%' : ($crit_key === 'guideline' ? '26%' : '15%'));

                    // Traceability fields on check_result
                    update_post_meta($chk_post_id, '_model_name', $m_name);
                    update_post_meta($chk_post_id, '_model_version', $m_ver);
                    update_post_meta($chk_post_id, '_prompt_version', $p_ver);
                    update_post_meta($chk_post_id, '_guideline_version', $g_ver);
                    update_post_meta($chk_post_id, '_scoring_timestamp', $v_date);
                    update_post_meta($chk_post_id, '_retry_count', $r_cnt);
                    update_post_meta($chk_post_id, '_response_id', $resp_2);
                    update_post_meta($chk_post_id, '_execution_id', $exec_2);

                    // Record explicit checker_override audit log entry for Audit History screen
                    if (!empty($chk_cfg['is_override'])) {
                        $ovr_log_id = wp_insert_post([
                            'post_type'   => 'audit_log',
                            'post_status' => 'publish',
                            'post_title'  => 'CHECKER OVERRIDE · ' . $ba['title'] . ' (V' . (int) $v_cfg['num'] . ' - ' . strtoupper($crit_key) . ')',
                            'post_author' => $chk_id,
                            'post_date'   => $v_cfg['reviewed_at'] ?? $v_date,
                        ]);
                        if ($ovr_log_id && !is_wp_error($ovr_log_id)) {
                            $counts['logs']++;
                            update_post_meta($ovr_log_id, '_pcs_is_demo', '1');
                            update_post_meta($ovr_log_id, '_action', 'checker_override');
                            update_post_meta($ovr_log_id, '_asset_id', (int) $aid);
                            update_post_meta($ovr_log_id, '_version_id', (int) $vid);
                            update_post_meta($ovr_log_id, '_user_id', (int) $chk_id);
                            update_post_meta($ovr_log_id, '_old_status', strtolower((string) ($chk_cfg['ai_verdict'] ?? 'pass')));
                            update_post_meta($ovr_log_id, '_new_status', strtolower($c_verdict));
                            update_post_meta($ovr_log_id, '_note', 'Checker overrode ' . ($chk_cfg['rule'] ?? $crit_key) . ' (' . ($chk_cfg['ai_verdict'] ?? '') . ' -> ' . $c_verdict . '): ' . ($chk_cfg['override_reason'] ?? ''));
                        }
                    }
                }

                $log_id = wp_insert_post([
                    'post_type'   => 'audit_log',
                    'post_status' => 'publish',
                    'post_title'  => strtoupper($st) . ' · ' . $ba['title'] . ' (V' . (int) $v_cfg['num'] . ')',
                    'post_author' => ($st === 'released') ? $admin_id : $chk_id,
                    'post_date'   => $v_cfg['released_at'] ?? ($v_cfg['reviewed_at'] ?? $v_date),
                ]);
                if ($log_id && !is_wp_error($log_id)) {
                    $counts['logs']++;
                    update_post_meta($log_id, '_pcs_is_demo', '1');
                    update_post_meta($log_id, '_action', $st);
                    update_post_meta($log_id, '_asset_id', (int) $aid);
                    update_post_meta($log_id, '_version_id', (int) $vid);
                    update_post_meta($log_id, '_user_id', ($st === 'released') ? $admin_id : $chk_id);
                    update_post_meta($log_id, '_old_status', $st === 'released' ? 'approved' : 'in_review');
                    update_post_meta($log_id, '_new_status', $st);
                    update_post_meta($log_id, '_note', $v_cfg['release_notes'] ?? ($v_cfg['review_note'] ?? ''));
                }
            }

            if ($latest_vid > 0) {
                update_post_meta($aid, '_current_version_id', (string) $latest_vid);
            }
        }

        update_option('pcs_demo_override_v2_done', 1, false);
        if (function_exists('pcs_bump_sync_version')) {
            pcs_bump_sync_version();
        }

        return array_merge(['seeded' => true], $counts);
    } finally {
        if (function_exists('pcs_internal')) {
            pcs_internal($prev_internal);
        }
        delete_option('pcs_demo_override_v2_lock');
    }
}
}
