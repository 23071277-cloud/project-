<?php
/**
 * Custom Elementor Widgets for Brand Compliance AI
 * Loaded on elementor/widgets/register when Elementor is active.
 */

if (!defined('ABSPATH') || !class_exists('\Elementor\Widget_Base')) {
    exit;
}

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

class PCS_Elementor_KPI_Bar_Widget extends Widget_Base {
    public function get_name() {
        return 'pcs_kpi_bar';
    }

    public function get_title() {
        return 'Compliance KPI Bar';
    }

    public function get_icon() {
        return 'eicon-number-field';
    }

    public function get_categories() {
        return ['brand-compliance-ai'];
    }

    protected function register_controls() {
        $this->start_controls_section('section_content', [
            'label' => 'KPI Settings',
        ]);

        $this->add_control('title', [
            'label'   => 'Heading',
            'type'    => Controls_Manager::TEXT,
            'default' => 'Compliance KPI Overview',
        ]);

        $this->add_control('role', [
            'label'   => 'Role Dataset',
            'type'    => Controls_Manager::SELECT,
            'default' => 'checker',
            'options' => [
                'maker'   => 'Maker Pipeline (6 statuses)',
                'checker' => 'Checker Pipeline (6 statuses)',
                'admin'   => 'Admin Campaigns (3 states)',
            ],
        ]);

        $this->add_control('show_title', [
            'label'        => 'Show Heading',
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => 'Yes',
            'label_off'    => 'No',
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style', [
            'label' => 'Appearance',
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('accent_color', [
            'label'   => 'Accent Color',
            'type'    => Controls_Manager::COLOR,
            'default' => '#4E56A6',
        ]);

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        echo pcs_el_render_kpi_bar([
            'role'         => $settings['role'] ?? 'checker',
            'title'        => $settings['title'] ?? 'Compliance KPI Overview',
            'accent_color' => $settings['accent_color'] ?? '#4E56A6',
            'show_title'   => ($settings['show_title'] ?? '') === 'yes' ? 'yes' : 'no',
        ]);
    }
}

class PCS_Elementor_Review_Queue_Widget extends Widget_Base {
    public function get_name() {
        return 'pcs_review_queue';
    }

    public function get_title() {
        return 'Review & Approval Queue';
    }

    public function get_icon() {
        return 'eicon-table';
    }

    public function get_categories() {
        return ['brand-compliance-ai'];
    }

    protected function register_controls() {
        $this->start_controls_section('section_content', [
            'label' => 'Queue Settings',
        ]);

        $this->add_control('mode', [
            'label'   => 'Queue Role',
            'type'    => Controls_Manager::SELECT,
            'default' => 'checker',
            'options' => [
                'checker' => 'Checker Review Queue',
                'admin'   => 'Admin Final Approval Queue',
            ],
        ]);

        $this->add_control('title', [
            'label'       => 'Custom Heading',
            'type'        => Controls_Manager::TEXT,
            'default'     => '',
            'placeholder' => 'Leave blank for default title',
        ]);

        $this->add_control('filter', [
            'label'   => 'Status Filter',
            'type'    => Controls_Manager::SELECT,
            'default' => 'all',
            'options' => [
                'all'              => 'All',
                'in_review'        => 'In Review (Checker)',
                'approved'         => 'Approved',
                'awaiting_release' => 'Awaiting Release (Admin)',
                'released'         => 'Released',
            ],
        ]);

        $this->add_control('limit', [
            'label'   => 'Max Rows',
            'type'    => Controls_Manager::NUMBER,
            'min'     => 1,
            'max'     => 100,
            'default' => 10,
        ]);

        $this->add_control('show_score', [
            'label'        => 'Show AI Score Column',
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => 'Yes',
            'label_off'    => 'No',
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style', [
            'label' => 'Appearance',
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('accent_color', [
            'label'   => 'Accent Color',
            'type'    => Controls_Manager::COLOR,
            'default' => '#4E56A6',
        ]);

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        echo pcs_el_render_review_queue([
            'mode'         => $settings['mode'] ?? 'checker',
            'filter'       => $settings['filter'] ?? 'all',
            'limit'        => (int) ($settings['limit'] ?? 10),
            'title'        => $settings['title'] ?? '',
            'accent_color' => $settings['accent_color'] ?? '#4E56A6',
            'show_score'   => ($settings['show_score'] ?? '') === 'yes' ? 'yes' : 'no',
        ]);
    }
}

class PCS_Elementor_Audit_Log_Widget extends Widget_Base {
    public function get_name() {
        return 'pcs_audit_log';
    }

    public function get_title() {
        return 'Immutable Audit Log Feed';
    }

    public function get_icon() {
        return 'eicon-history';
    }

    public function get_categories() {
        return ['brand-compliance-ai'];
    }

    protected function register_controls() {
        $this->start_controls_section('section_content', [
            'label' => 'Audit Log Settings',
        ]);

        $this->add_control('title', [
            'label'   => 'Heading',
            'type'    => Controls_Manager::TEXT,
            'default' => 'Immutable Audit Log',
        ]);

        $this->add_control('action_filter', [
            'label'   => 'Action Filter',
            'type'    => Controls_Manager::SELECT,
            'default' => '',
            'options' => [
                ''                => 'All Events',
                'upload'          => 'Upload',
                'approved'        => 'Approved',
                'rejected'        => 'Rejected',
                'override'        => 'Override',
                'released'        => 'Released',
                'approve_blocked' => 'Approve Blocked',
            ],
        ]);

        $this->add_control('limit', [
            'label'   => 'Max Entries',
            'type'    => Controls_Manager::NUMBER,
            'min'     => 1,
            'max'     => 100,
            'default' => 15,
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style', [
            'label' => 'Appearance',
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('accent_color', [
            'label'   => 'Accent Color',
            'type'    => Controls_Manager::COLOR,
            'default' => '#4E56A6',
        ]);

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        echo pcs_el_render_audit_log_feed([
            'limit'         => (int) ($settings['limit'] ?? 15),
            'action_filter' => $settings['action_filter'] ?? '',
            'title'         => $settings['title'] ?? 'Immutable Audit Log',
            'accent_color'  => $settings['accent_color'] ?? '#4E56A6',
        ]);
    }
}

class PCS_Elementor_Workspace_Embed_Widget extends Widget_Base {
    public function get_name() {
        return 'pcs_workspace_embed';
    }

    public function get_title() {
        return 'Compliance Workspace Screen';
    }

    public function get_icon() {
        return 'eicon-inner-section';
    }

    public function get_categories() {
        return ['brand-compliance-ai'];
    }

    protected function register_controls() {
        $this->start_controls_section('section_content', [
            'label' => 'Workspace Screen',
        ]);

        $this->add_control('screen', [
            'label'   => 'Target Screen',
            'type'    => Controls_Manager::SELECT,
            'default' => 'checker-dashboard.php',
            'options' => function_exists('pcs_el_allowed_screens') ? pcs_el_allowed_screens() : [
                'checker-dashboard.php' => 'Checker Dashboard & Review Queue',
            ],
        ]);

        $this->add_control('title', [
            'label'       => 'Header Bar Title',
            'type'        => Controls_Manager::TEXT,
            'default'     => '',
            'placeholder' => 'Leave blank for default title',
        ]);

        $this->add_control('show_header', [
            'label'        => 'Show Top Bar',
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => 'Yes',
            'label_off'    => 'No',
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->add_control('height', [
            'label'   => 'Frame Height (px)',
            'type'    => Controls_Manager::NUMBER,
            'min'     => 400,
            'max'     => 2000,
            'step'    => 20,
            'default' => 820,
        ]);

        $this->add_control('query_args', [
            'label'       => 'Optional Query Params',
            'type'        => Controls_Manager::TEXT,
            'default'     => '',
            'placeholder' => 'e.g. campaign_id=12&asset_id=34&version_id=56',
        ]);

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
        echo pcs_el_render_workspace_embed([
            'screen'      => $settings['screen'] ?? 'checker-dashboard.php',
            'height'      => (int) ($settings['height'] ?? 820),
            'title'       => $settings['title'] ?? '',
            'show_header' => ($settings['show_header'] ?? '') === 'yes' ? 'yes' : 'no',
            'query_args'  => $settings['query_args'] ?? '',
        ]);
    }
}
