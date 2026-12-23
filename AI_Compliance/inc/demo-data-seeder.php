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
                        if ($create_check($vid, $crit_key, $chk_cfg) > 0) {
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
            $notice = !empty($res['seeded'])
                ? sprintf('Seeded %d campaigns, %d assets, %d versions, %d AI checks, and %d audit logs for all 3 roles!', $res['campaigns'], $res['assets'], $res['versions'], $res['checks'], $res['logs'])
                : ('Notice: ' . ($res['reason'] ?? 'Already seeded.'));
        } elseif ($_POST['pcs_demo_action'] === 'reset') {
            $del = pcs_delete_seeded_demo_data();
            $res = pcs_seed_enterprise_demo_data(true);
            $notice = sprintf('Removed %d old demo items and re-seeded %d campaigns, %d assets, %d versions, %d AI checks!', $del, $res['campaigns'] ?? 0, $res['assets'] ?? 0, $res['versions'] ?? 0, $res['checks'] ?? 0);
        }
    }

    $c_count = wp_count_posts('campaign')->publish ?? 0;
    $a_count = wp_count_posts('asset')->publish ?? 0;
    $v_count = wp_count_posts('asset_version')->publish ?? 0;
    $r_count = wp_count_posts('check_result')->publish ?? 0;
    ?>
    <div class="wrap">
        <h1>Brand Compliance AI — Demo Data Seeder (All 3 Roles)</h1>
        <p>Populates 6 realistic campaigns, 13 marketing assets with real banner images, 15 versions (including V1 Rejected → V2 Approved/In Review & Checker Override), 45 MAS/Brand AI check results, and audit trail records assigned to all Admin, Checker, and Maker accounts.</p>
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
        <form method="post" style="display:flex;gap:12px;align-items:center;">
            <?php wp_nonce_field('pcs_demo_seeder_nonce'); ?>
            <button type="submit" name="pcs_demo_action" value="seed" class="button button-primary button-hero">Seed Demo Data (All 3 Roles)</button>
            <button type="submit" name="pcs_demo_action" value="reset" class="button button-secondary button-hero">Reset &amp; Reseed Fresh Demo Data</button>
        </form>
    </div>
    <?php
}
}
