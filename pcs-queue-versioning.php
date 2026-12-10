<?php
/**
 * Plugin Name: Background Queue & Versioning
 * Description: Quản lý vòng đời Version (n+1) và xử lý Background Job gọi AI chấm điểm.
 * Version: 1.0.0
 * Author: hoàng anh
 */

if (!defined('ABSPATH')) exit;

// 1. TẠO VERSION MỚI VÀ KÍCH HOẠT QUEUE (CHUYỂN SANG SCORING)
function pcs_process_new_upload( $asset_id, $file_url, $maker_id ) { 
    // Bước 1: Tạo bản ghi Asset Version mới trên Database
    $version_post_id = wp_insert_post([
        'post_type'   => 'asset_version',
        'post_status' => 'publish',
        'post_title'  => 'New Version - Asset #' . $asset_id,
        'post_author' => $maker_id,
    ]);
    if ( is_wp_error( $version_post_id ) || !$version_post_id ) {
        return false;
    }

    // Bước 2: Cập nhật Meta Fields cho Version 
    update_post_meta( $version_post_id, '_asset_id', $asset_id );
    update_post_meta( $version_post_id, '_file_url', $file_url );

    // Bước 3: Chuyển vòng đời quy trình draft -> scoring
    update_post_meta( $version_post_id, '_status', 'draft' );
    update_post_meta( $version_post_id, '_status', 'scoring' );

    // Bước 4: ĐẨY TASK VÀO BACKGROUND JOB QUEUE bằng Action Scheduler
    if ( function_exists( 'as_enqueue_async_action' ) ) {
        as_enqueue_async_action( 'pcs_background_ai_scoring_job', array(
            'version_id'     => $version_post_id,
            'asset_id'       => $asset_id
        ));
    } elseif ( function_exists( 'wp_schedule_single_event' ) ) {
        wp_schedule_single_event( time(), 'pcs_background_ai_scoring_job', array( $version_post_id, $asset_id ) );
    }

    return $version_post_id;
}

// Kiểm tra và hiển thị trạng thái Action Scheduler trong WP-Admin
add_action('admin_notices', function() {
    if (!current_user_can('manage_options')) return;
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && $screen->id === 'plugins') {
        if (!function_exists('as_enqueue_async_action')) {
            echo '<div class="notice notice-warning is-dismissible">';
            echo '<p><strong>[Background Job Queue]</strong> Plugin <code>Action Scheduler</code> chưa được cài đặt/kích hoạt. Hệ thống đang chạy cơ chế hàng đợi dự phòng (Self-Healing Async Engine).</p>';
            echo '</div>';
        }
    }
});

// 2. BACKGROUND WORKER: XỬ LÝ GỌI AI NGẦM
// Trạng thái: scoring -> in_review
add_action( 'pcs_background_ai_scoring_job', 'pcs_execute_ai_scoring', 10, 2 );

function pcs_execute_ai_scoring( $version_id, $asset_id = 0 ) {
    if ( session_status() === PHP_SESSION_ACTIVE ) {
        @session_write_close();
    }

    $version_id = (int) $version_id;
    $asset_id   = (int) $asset_id;
    if ( $version_id <= 0 ) {
        return;
    }

    // Ưu tiên chạy qua Single-Run + Global Concurrency Lock ở backend.php để đảm bảo
    // không bao giờ gọi Gemini trùng hoặc chiếm > 1 PHP worker cùng lúc trên Pantheon.
    if ( function_exists( 'pcs_run_ai_job_once' ) ) {
        $state = pcs_run_ai_job_once( $version_id, $asset_id );
        if ( $state === 'busy' && function_exists( 'as_schedule_single_action' ) ) {
            // Có version khác đang chấm -> lùi lại 12 giây, tránh giữ worker chờ
            if ( ! function_exists( 'as_next_scheduled_action' ) || ! as_next_scheduled_action( 'pcs_background_ai_scoring_job', [ 'version_id' => $version_id, 'asset_id' => $asset_id ] ) ) {
                as_schedule_single_action( time() + 12, 'pcs_background_ai_scoring_job', [
                    'version_id' => $version_id,
                    'asset_id'   => $asset_id,
                ] );
            }
        }
        return;
    }

    // Fallback an toàn nếu theme backend chưa được nạp (vẫn dùng khóa atomic + 1 lời gọi hợp nhất)
    if ( (int) get_post_meta( $version_id, '_ai_completed', true ) === 1 ) {
        update_post_meta( $version_id, '_status', 'in_review' );
        return;
    }

    $ver_lock    = 'pcs_ai_lock_' . $version_id;
    $global_lock = 'pcs_ai_global_lock';
    $now         = time();

    if ( ! add_option( $ver_lock, $now, '', 'no' ) ) {
        $ts = (int) get_option( $ver_lock, 0 );
        if ( $ts > 0 && ( $now - $ts ) < 90 ) {
            return;
        }
        delete_option( $ver_lock );
        if ( ! add_option( $ver_lock, $now, '', 'no' ) ) {
            return;
        }
    }

    if ( ! add_option( $global_lock, $now, '', 'no' ) ) {
        $gts = (int) get_option( $global_lock, 0 );
        if ( $gts > 0 && ( $now - $gts ) < 60 ) {
            delete_option( $ver_lock );
            if ( function_exists( 'as_schedule_single_action' ) ) {
                as_schedule_single_action( time() + 12, 'pcs_background_ai_scoring_job', [
                    'version_id' => $version_id,
                    'asset_id'   => $asset_id,
                ] );
            }
            return;
        }
        delete_option( $global_lock );
        if ( ! add_option( $global_lock, $now, '', 'no' ) ) {
            delete_option( $ver_lock );
            return;
        }
    }

    if ( function_exists( 'set_time_limit' ) ) {
        @set_time_limit( 45 );
    }

    try {
        if ( function_exists( 'pcs_run_ai_scoring_for_version' ) ) {
            pcs_run_ai_scoring_for_version( $version_id );
        } else {
            // Yêu cầu file hàm gọi API (đảm bảo nạp AI Engine chuẩn v2.5.0)
            if ( ! function_exists( 'pcs_call_gemini_api' ) ) {
                if ( file_exists( plugin_dir_path( __FILE__ ) . 'brand-compliance-ai/ai-compliance-poc.php' ) ) {
                    require_once plugin_dir_path( __FILE__ ) . 'brand-compliance-ai/ai-compliance-poc.php';
                } elseif ( file_exists( plugin_dir_path( __FILE__ ) . 'ai-compliance-poc.php' ) ) {
                    require_once plugin_dir_path( __FILE__ ) . 'ai-compliance-poc.php';
                }
            }

            $file_url       = get_post_meta( $version_id, '_file_url', true );
            $criteria       = [ 'foreign_logo', 'guideline', 'mas_rule' ];
            $model_version  = get_option( 'bca_model_name', 'gemini-3.5-flash-lite' );
            $prompt_version = 'v1.2';
            $deadline       = microtime( true ) + 22;

            foreach ( $criteria as $criterion ) {
                if ( microtime( true ) < $deadline && function_exists( 'pcs_call_gemini_api' ) ) {
                    $ai_response = pcs_call_gemini_api( $file_url, $criterion, $prompt_version );
                } elseif ( function_exists( 'pcs_run_heuristic_mock_engine' ) ) {
                    $ai_response = pcs_run_heuristic_mock_engine( $file_url, $criterion, $prompt_version );
                } else {
                    $ai_response = '';
                }
                $ai_data = json_decode( $ai_response, true );

                $real_ai_score = isset( $ai_data['score'] ) ? (int) $ai_data['score'] : 0;
                $quote         = isset( $ai_data['source_quote'] ) ? $ai_data['source_quote'] : '';
                $raw_json      = $ai_response;

                $result_id = wp_insert_post( [
                    'post_type'   => 'check_result',
                    'post_status' => 'publish',
                    'post_title'  => 'AI Score: ' . $criterion . ' (Version #' . $version_id . ')',
                    'post_author' => 0,
                ] );

                $verd = ( $real_ai_score >= 71 ) ? 'PASS' : ( ( $real_ai_score >= 31 ) ? 'NEEDS LOOK' : 'FAIL' );

                update_post_meta( $result_id, '_version_id', $version_id );
                update_post_meta( $result_id, '_criterion', $criterion );
                update_post_meta( $result_id, '_checker_type', 'ai' );
                update_post_meta( $result_id, '_is_override', '0' );
                update_post_meta( $result_id, '_prompt_version', $prompt_version );
                update_post_meta( $result_id, '_model_version', $model_version );
                update_post_meta( $result_id, '_raw_json', wp_slash( $raw_json ) );
                update_post_meta( $result_id, '_verdict', $verd );
                update_post_meta( $result_id, '_ai_score', $real_ai_score );
                update_post_meta( $result_id, '_ai_verdict', $verd );
                update_post_meta( $result_id, '_source_quote', $quote );
                update_post_meta( $result_id, '_score', $real_ai_score );

                if ( ! empty( $ai_data['finding'] ) ) {
                    update_post_meta( $result_id, '_finding', sanitize_text_field( $ai_data['finding'] ) );
                }
                if ( ! empty( $ai_data['analysis'] ) ) {
                    update_post_meta( $result_id, '_analysis', sanitize_text_field( $ai_data['analysis'] ) );
                }
                if ( ! empty( $ai_data['reason'] ) ) {
                    update_post_meta( $result_id, '_reason', sanitize_text_field( $ai_data['reason'] ) );
                }

                $reg_ref = $ai_data['regulatory_reference'] ?? [];
                if ( ! empty( $reg_ref['document'] ) ) {
                    update_post_meta( $result_id, '_regulatory_doc', sanitize_text_field( $reg_ref['document'] ) );
                }
                if ( ! empty( $reg_ref['section'] ) ) {
                    update_post_meta( $result_id, '_regulatory_section', sanitize_text_field( $reg_ref['section'] ) );
                }
                if ( ! empty( $reg_ref['page_number'] ) ) {
                    update_post_meta( $result_id, '_page_number', intval( $reg_ref['page_number'] ) );
                }
                if ( ! empty( $reg_ref['page_context'] ) ) {
                    update_post_meta( $result_id, '_page_context', sanitize_textarea_field( $reg_ref['page_context'] ) );
                }
                if ( ! empty( $reg_ref['rule_code'] ) ) {
                    update_post_meta( $result_id, '_rule', sanitize_text_field( $reg_ref['rule_code'] ) );
                }
            }
        }

        // CHUYỂN VÒNG ĐỜI SANG 'in_review' ĐỂ CHECKER VÀO DUYỆT
        update_post_meta( $version_id, '_ai_completed', 1 );
        update_post_meta( $version_id, '_status', 'in_review' );
        if ( function_exists( 'pcs_server_meta' ) ) {
            pcs_server_meta( $version_id, '_ai_completed', 1 );
            pcs_server_meta( $version_id, '_status', 'in_review' );
            if ( ! empty( $asset_id ) ) {
                pcs_server_meta( $asset_id, '_current_version_id', $version_id );
            }
        }
        if ( function_exists( 'pcs_transition_version_to_in_review' ) ) {
            pcs_transition_version_to_in_review( $version_id, $asset_id );
        }
    } finally {
        delete_option( $ver_lock );
        delete_option( $global_lock );
    }
}