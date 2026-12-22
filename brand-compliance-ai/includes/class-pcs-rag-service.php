<?php
/**
 * Reusable RAG Document Extraction, Indexing & Retrieval Service
 *
 * Powers the Compliance AI Assistant with grounded retrieval over:
 * 1. Official MAS Regulatory PDFs (MAS-FSG-03, MAS-FSG-G02, MAS-FSG-G04)
 * 2. Platform Internal Brand Guidelines (brand-governance-manual.pdf, corporate-identity-spec.pdf, WP settings)
 * 3. Campaign-Specific Brand Guideline documents (via existing pcs_get_campaign_guidelines())
 *
 * Designed for Pantheon / standard WordPress PHP 8+ environments with zero external vector DB dependencies.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PCS_RAG_Service')) {

class PCS_RAG_Service {

    private static $instance = null;
    private $static_index = null;

    /**
     * Common stopwords ignored during BM25 scoring.
     */
    private static $stopwords = [
        'a', 'an', 'the', 'and', 'or', 'but', 'if', 'then', 'else', 'when', 'where', 'why', 'how',
        'what', 'which', 'who', 'whom', 'whose', 'this', 'that', 'these', 'those', 'is', 'are',
        'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will',
        'would', 'should', 'could', 'can', 'may', 'might', 'must', 'shall', 'of', 'in', 'on',
        'at', 'to', 'for', 'with', 'by', 'from', 'about', 'into', 'through', 'during', 'before',
        'after', 'above', 'below', 'between', 'under', 'over', 'as', 'it', 'its', 'my', 'your',
        'our', 'their', 'me', 'we', 'you', 'they', 'i', 'please', 'tell', 'explain', 'give',
        'show', 'help', 'know', 'need', 'want', 'make', 'get', 'any', 'some', 'all', 'more',
        'most', 'very', 'just', 'only', 'also', 'than', 'too', 'so', 'not', 'no', 'yes',
        'cua', 'cho', 'voi', 'cac', 'nay', 'nhu', 'khi', 'tai', 'sao', 'gi', 'la', 'va', 'thi'
    ];

    /**
     * Domain-specific synonym groups for regulatory & brand compliance queries.
     */
    private static $synonyms = [
        'disclaimer'  => ['disclosure', 'warning', 'footnote', 'risk', 'prominent', 'legible', 'caveat'],
        'disclosure'  => ['disclaimer', 'warning', 'footnote', 'material', 'prominent', 'clear'],
        'warning'     => ['disclaimer', 'risk', 'disclosure', 'fluctuate', 'past performance'],
        'logo'        => ['trademark', 'emblem', 'mark', 'brand', 'third-party', 'competitor', 'clearance'],
        'foreign'     => ['third-party', 'competitor', 'unauthorized', 'external', 'trademark', 'logo'],
        'trademark'   => ['logo', 'mark', 'brand', 'intellectual property', 'third-party'],
        'misleading'  => ['false', 'deceptive', 'inaccurate', 'unbalanced', 'exaggerated', 'unfair', 'biased'],
        'advertising' => ['advertisement', 'advertisements', 'marketing', 'promotional', 'digital', 'banner'],
        'advertisement' => ['advertising', 'advertisements', 'marketing', 'promotional', 'digital'],
        'digital'     => ['online', 'social media', 'influencer', 'advertising', 'advertisement', 'fsg-03'],
        'social'      => ['digital', 'influencer', 'media', 'platform', 'advertising'],
        'influencer'  => ['digital', 'social media', 'endorsement', 'advertising', 'fsg-03'],
        'fair'        => ['dealing', 'fsg-g04', 'customer', 'outcome', 'transparent', 'clear'],
        'return'      => ['returns', 'yield', 'interest', 'performance', 'rate', 'guaranteed', 'capital'],
        'guaranteed'  => ['return', 'risk', 'misleading', 'prominent', 'capital', 'promise'],
        'free'        => ['zero', 'fee', 'charges', 'conditions', 'terms', 'prominent'],
        'color'       => ['colour', 'palette', 'chromatic', 'navy', 'gold', 'visual', 'brand'],
        'colour'      => ['color', 'palette', 'chromatic', 'navy', 'gold', 'visual', 'brand'],
        'font'        => ['size', 'legible', 'readable', 'prominent', 'typography', 'disclaimer'],
        'guideline'   => ['guidelines', 'brand', 'identity', 'visual', 'standard', 'policy', 'rule'],
        'sdic'        => ['deposit', 'insured', 'scheme', 'disclosure', 'bank'],
        'safeguard'   => ['safeguards', 'conduct', 'fsg-03', 'digital', 'advertising'],
    ];

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Load the verified pre-extracted MAS & Brand RAG index from disk.
     */
    public function load_static_index() {
        if ($this->static_index !== null) {
            return $this->static_index;
        }

        $candidates = [
            (defined('BCA_PLUGIN_DIR') ? BCA_PLUGIN_DIR : dirname(__DIR__) . '/') . 'mas_docs/mas_rag_index.json',
            dirname(__DIR__) . '/mas_docs/mas_rag_index.json',
        ];

        $raw = null;
        foreach ($candidates as $path) {
            if (file_exists($path) && is_readable($path)) {
                $raw = @file_get_contents($path);
                if (!empty($raw)) {
                    break;
                }
            }
        }

        $decoded = $raw ? json_decode($raw, true) : null;
        if (!is_array($decoded) || empty($decoded['chunks'])) {
            $this->static_index = ['documents' => [], 'chunks' => []];
            return $this->static_index;
        }

        // Enrich every static chunk with its live clickable View Source URL
        foreach ($decoded['chunks'] as &$chunk) {
            $chunk['source_url'] = $this->build_static_source_url(
                $chunk['doc_id'] ?? '',
                $chunk['filename'] ?? '',
                (int) ($chunk['page'] ?? 1)
            );
        }
        unset($chunk);

        $this->static_index = $decoded;
        return $this->static_index;
    }

    /**
     * Build a clickable PDF URL pointing directly to the referenced page.
     */
    public function build_static_source_url($doc_id, $filename, $page = 1) {
        $page = max(1, (int) $page);
        if (in_array($doc_id, ['MAS-FSG-03', 'MAS-FSG-G02', 'MAS-FSG-G04'], true)) {
            $base = function_exists('admin_url')
                ? admin_url('admin-ajax.php?action=bca_get_mas_pdf&doc_id=' . rawurlencode($doc_id))
                : '/wp-admin/admin-ajax.php?action=bca_get_mas_pdf&doc_id=' . rawurlencode($doc_id);
            return $base . '#page=' . $page;
        }
        $plugin_url = defined('BCA_PLUGIN_URL') ? BCA_PLUGIN_URL : '/wp-content/plugins/brand-compliance-ai/';
        return rtrim($plugin_url, '/') . '/assets/docs/' . rawurlencode($filename) . '#page=' . $page;
    }

    /**
     * Build chunks from WordPress Admin configured Custom Brand Rules & Approved Logos.
     */
    public function get_configured_brand_rule_chunks() {
        $chunks = [];
        if (!function_exists('get_option')) {
            return $chunks;
        }

        $custom_rules = trim((string) get_option('bca_custom_guidelines', ''));
        $approved_logos = trim((string) get_option('bca_approved_logos', 'DBS, OCBC, UOB, Standard Chartered, HSBC, Citibank, PayNow, GrabPay, Visa, Mastercard, MariBank'));

        if ($custom_rules !== '') {
            $chunks[] = [
                'chunk_id'     => 'WP-BRAND-CUSTOM-p1-c1',
                'doc_id'       => 'INTERNAL-CUSTOM-GUIDELINES',
                'filename'     => 'Platform Custom Brand Rules (WP Settings)',
                'title'        => 'Configured Internal Brand Compliance Rules',
                'category'     => 'internal_brand_guideline',
                'guideline_no' => 'Internal Policy',
                'page'         => 1,
                'section'      => 'Custom Brand Guidelines',
                'source_url'   => '',
                'text'         => "Internal Configured Brand Guidelines:\n" . $custom_rules,
            ];
        }

        if ($approved_logos !== '') {
            $chunks[] = [
                'chunk_id'     => 'WP-APPROVED-LOGOS-p1-c1',
                'doc_id'       => 'INTERNAL-APPROVED-LOGOS',
                'filename'     => 'Approved Partner & Payment Logos Registry (WP Settings)',
                'title'        => 'Approved Partner & Brand Marks List',
                'category'     => 'internal_brand_guideline',
                'guideline_no' => 'Internal Logo Allowlist',
                'page'         => 1,
                'section'      => 'Approved Logos',
                'source_url'   => '',
                'text'         => "Platform Approved Brand/Partner Logos (subject to campaign authorization): " . $approved_logos . ". Any unapproved third-party bank, financial institution, or external mark not cleared for the campaign must be flagged under Foreign Logo (FL-01).",
            ];
        }

        return $chunks;
    }

    /**
     * Extract and chunk campaign-specific brand guideline documents stored via pcs_get_campaign_guidelines().
     * Cached in a WordPress transient keyed by campaign ID + file signature.
     *
     * @param int $campaign_id Authorized campaign post ID
     * @return array
     */
    public function get_campaign_guideline_chunks($campaign_id) {
        $cid = (int) $campaign_id;
        if ($cid <= 0 || !function_exists('pcs_get_campaign_guidelines')) {
            return [];
        }

        $guidelines = pcs_get_campaign_guidelines($cid);
        if (empty($guidelines) || !is_array($guidelines)) {
            return [];
        }

        $camp_title = function_exists('get_the_title') ? (string) get_the_title($cid) : ('Campaign #' . $cid);
        $sig_parts  = [$cid];
        foreach ($guidelines as $g) {
            $u = (string) ($g['url'] ?? '');
            $p = $this->resolve_local_file_path($u);
            $sig_parts[] = $u . '|' . ($p && file_exists($p) ? (string) @filemtime($p) . ':' . (string) @filesize($p) : '0');
        }
        $cache_key = 'pcs_rag_camp_' . $cid . '_' . substr(md5(implode(';', $sig_parts)), 0, 12);

        if (function_exists('get_transient')) {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $chunks = [];
        foreach ($guidelines as $idx => $g) {
            $url  = (string) ($g['url'] ?? '');
            $name = (string) ($g['name'] ?? ('Campaign Guideline ' . ($idx + 1)));
            $ext  = strtolower((string) ($g['ext'] ?? pathinfo(parse_url($url, PHP_URL_PATH) ?: $name, PATHINFO_EXTENSION)));
            $local_path = $this->resolve_local_file_path($url);

            if (!$local_path || !file_exists($local_path) || !is_readable($local_path)) {
                continue;
            }

            // Cap file size at 8MB to protect Pantheon PHP worker memory
            if (@filesize($local_path) > 8 * 1024 * 1024) {
                continue;
            }

            $pages = $this->extract_document_pages($local_path, $ext);
            if (empty($pages)) {
                continue;
            }

            $doc_id = 'CAMP-' . $cid . '-G' . ($idx + 1);
            $cur_section = 'Campaign Brand Guideline';
            foreach ($pages as $page_num => $page_text) {
                $clean = $this->normalize_text($page_text);
                if ($clean === '') {
                    continue;
                }
                $cur_section = $this->detect_section_heading($clean, $cur_section);
                $sub_chunks  = $this->chunk_text($clean, 900, 180);
                foreach ($sub_chunks as $c_idx => $c_text) {
                    $chunks[] = [
                        'chunk_id'     => $doc_id . '-p' . $page_num . '-c' . ($c_idx + 1),
                        'doc_id'       => $doc_id,
                        'filename'     => $name,
                        'title'        => $camp_title . ' — ' . $name,
                        'category'     => 'campaign_guideline',
                        'guideline_no' => 'Campaign #' . $cid . ' Guideline',
                        'campaign_id'  => $cid,
                        'page'         => (int) $page_num,
                        'section'      => $cur_section,
                        'source_url'   => $url . ($ext === 'pdf' ? '#page=' . (int) $page_num : ''),
                        'text'         => $c_text,
                    ];
                }
            }
        }

        if (function_exists('set_transient')) {
            set_transient($cache_key, $chunks, 12 * HOUR_IN_SECONDS);
        }

        return $chunks;
    }

    /**
     * Resolve a WordPress upload URL safely to a readable local disk path within ABSPATH / uploads.
     * Prevents path traversal or arbitrary filesystem reads.
     */
    public function resolve_local_file_path($file_url) {
        $file_url = trim((string) $file_url);
        if ($file_url === '') {
            return null;
        }

        $allowed_roots = [];
        if (function_exists('wp_upload_dir')) {
            $upload = wp_upload_dir();
            if (!empty($upload['basedir'])) {
                $real = realpath($upload['basedir']);
                if ($real) $allowed_roots[] = $real;
            }
            if (!empty($upload['baseurl']) && strpos($file_url, $upload['baseurl']) === 0) {
                $rel  = substr($file_url, strlen($upload['baseurl']));
                $cand = realpath($upload['basedir'] . $rel);
                if ($cand && $this->is_path_within_roots($cand, $allowed_roots)) {
                    return $cand;
                }
            }
        }

        if (defined('BCA_PLUGIN_DIR')) {
            $real_plugin = realpath(BCA_PLUGIN_DIR);
            if ($real_plugin) $allowed_roots[] = $real_plugin;
        }
        if (defined('WP_CONTENT_DIR')) {
            $real_content = realpath(WP_CONTENT_DIR);
            if ($real_content) $allowed_roots[] = $real_content;
        }

        $parsed_path = parse_url($file_url, PHP_URL_PATH);
        if (!empty($parsed_path)) {
            $decoded_path = rawurldecode($parsed_path);
            if (defined('WP_CONTENT_DIR') && strpos($decoded_path, '/wp-content/') !== false) {
                $sub  = substr($decoded_path, strpos($decoded_path, '/wp-content/') + 12);
                $cand = realpath(WP_CONTENT_DIR . '/' . ltrim($sub, '/'));
                if ($cand && $this->is_path_within_roots($cand, $allowed_roots)) {
                    return $cand;
                }
            }
            if (defined('ABSPATH')) {
                $cand = realpath(ABSPATH . ltrim($decoded_path, '/'));
                if ($cand && $this->is_path_within_roots($cand, $allowed_roots)) {
                    return $cand;
                }
            }
        }

        return null;
    }

    private function is_path_within_roots($path, array $roots) {
        foreach ($roots as $root) {
            if ($path === $root || strpos($path, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Extract text page-by-page from PDF, DOCX, TXT, MD, or CSV files in pure PHP.
     *
     * @return array<int, string> Map of 1-based page number => extracted text
     */
    public function extract_document_pages($local_path, $ext = '') {
        $ext = strtolower($ext ?: pathinfo($local_path, PATHINFO_EXTENSION));

        if (in_array($ext, ['txt', 'md', 'csv'], true)) {
            $content = @file_get_contents($local_path);
            return !empty($content) ? [1 => (string) $content] : [];
        }

        if ($ext === 'docx' && class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($local_path) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
                if ($xml !== false) {
                    $xml = preg_replace('/<\/w:p>/', "\n", $xml);
                    $xml = preg_replace('/<w:tab\/>/', ' ', $xml);
                    $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                    return trim($text) !== '' ? [1 => $text] : [];
                }
            }
            return [];
        }

        if ($ext === 'pdf') {
            return $this->extract_pdf_pages_php($local_path);
        }

        return [];
    }

    /**
     * Pure-PHP PDF text extractor supporting uncompressed & FlateDecode streams,
     * ObjStm (PDF 1.5+), ToUnicode CMap decoding, and Tj/TJ text operators.
     *
     * @return array<int, string>
     */
    public function extract_pdf_pages_php($local_path) {
        $raw = @file_get_contents($local_path);
        if (empty($raw) || strpos($raw, '%PDF') === false) {
            return [];
        }

        // 1. Parse indirect objects: "N G obj ... endobj"
        $objects = [];
        if (preg_match_all('/(\d+)\s+\d+\s+obj\b(.*?)endobj/s', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $objects[(int) $m[1]] = $m[2];
            }
        }

        // 2. Unpack PDF 1.5+ /ObjStm compressed object streams
        foreach ($objects as $obj_id => $obj_body) {
            if (strpos($obj_body, '/ObjStm') === false) {
                continue;
            }
            $stream_data = $this->extract_and_decompress_stream($obj_body);
            if ($stream_data === null) {
                continue;
            }
            if (preg_match('/\/First\s+(\d+)/', $obj_body, $fm) && preg_match('/\/N\s+(\d+)/', $obj_body, $nm)) {
                $first  = (int) $fm[1];
                $count  = (int) $nm[1];
                $header = trim(substr($stream_data, 0, $first));
                $nums   = preg_split('/\s+/', $header);
                for ($i = 0; $i < $count && ($i * 2 + 1) < count($nums); $i++) {
                    $inner_id  = (int) $nums[$i * 2];
                    $offset    = $first + (int) $nums[$i * 2 + 1];
                    $next_off  = ($i + 1 < $count && (($i + 1) * 2 + 1) < count($nums))
                        ? ($first + (int) $nums[($i + 1) * 2 + 1])
                        : strlen($stream_data);
                    if (!isset($objects[$inner_id]) && $offset < strlen($stream_data)) {
                        $objects[$inner_id] = substr($stream_data, $offset, max(0, $next_off - $offset));
                    }
                }
            }
        }

        // 3. Build ToUnicode CMap lookup tables for CID fonts
        $global_cmap = [];
        foreach ($objects as $obj_body) {
            if (strpos($obj_body, 'begincmap') !== false || strpos($obj_body, '/ToUnicode') !== false) {
                $decoded = $this->extract_and_decompress_stream($obj_body);
                if ($decoded && strpos($decoded, 'beginbf') !== false) {
                    $global_cmap = $this->parse_tounicode_cmap($decoded) + $global_cmap;
                }
            }
        }

        // 4. Locate Page objects and their /Contents streams
        $pages_text = [];
        $page_index = 0;
        foreach ($objects as $obj_body) {
            if (!preg_match('/\/Type\s*\/Page\b(?!s)/', $obj_body)) {
                continue;
            }
            $page_index++;
            $content_ids = [];
            if (preg_match('/\/Contents\s+(\d+)\s+\d+\s+R/', $obj_body, $cm)) {
                $content_ids[] = (int) $cm[1];
            } elseif (preg_match('/\/Contents\s*\[(.*?)\]/s', $obj_body, $cm)) {
                if (preg_match_all('/(\d+)\s+\d+\s+R/', $cm[1], $rm)) {
                    foreach ($rm[1] as $rid) {
                        $content_ids[] = (int) $rid;
                    }
                }
            }

            $page_buf = '';
            foreach ($content_ids as $cid) {
                if (!isset($objects[$cid])) {
                    continue;
                }
                $stream = $this->extract_and_decompress_stream($objects[$cid]);
                if ($stream !== null) {
                    $page_buf .= "\n" . $this->extract_text_from_content_stream($stream, $global_cmap);
                }
            }

            $page_buf = trim($page_buf);
            if ($page_buf !== '') {
                $pages_text[$page_index] = $page_buf;
            }
        }

        // Fallback for simple single-stream PDFs if no /Type /Page matched
        if (empty($pages_text)) {
            $buf = '';
            foreach ($objects as $obj_body) {
                $stream = $this->extract_and_decompress_stream($obj_body);
                if ($stream !== null && strpos($stream, 'BT') !== false && strpos($stream, 'ET') !== false) {
                    $buf .= "\n" . $this->extract_text_from_content_stream($stream, $global_cmap);
                }
            }
            if (trim($buf) !== '') {
                $pages_text[1] = trim($buf);
            }
        }

        return $pages_text;
    }

    private function extract_and_decompress_stream($obj_body) {
        if (!preg_match('/stream\r?\n(.*?)\r?\nendstream/s', $obj_body, $sm)) {
            return null;
        }
        $data = $sm[1];
        if (strpos($obj_body, '/FlateDecode') !== false) {
            if (function_exists('gzuncompress')) {
                $u = @gzuncompress($data);
                if ($u !== false) return $u;
            }
            if (function_exists('gzinflate')) {
                $u = @gzinflate(substr($data, 2));
                if ($u !== false) return $u;
            }
            return null;
        }
        return $data;
    }

    private function parse_tounicode_cmap($cmap_text) {
        $map = [];
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap_text, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER)) {
                    foreach ($pairs as $p) {
                        $map[strtoupper($p[1])] = $this->hex_utf16be_to_utf8($p[2]);
                    }
                }
            }
        }
        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap_text, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $ranges, PREG_SET_ORDER)) {
                    foreach ($ranges as $r) {
                        $start = hexdec($r[1]);
                        $end   = min($start + 256, hexdec($r[2]));
                        $dst   = hexdec($r[3]);
                        $pad   = strlen($r[1]);
                        for ($c = $start; $c <= $end; $c++) {
                            $src_hex = strtoupper(str_pad(dechex($c), $pad, '0', STR_PAD_LEFT));
                            $dst_hex = str_pad(dechex($dst + ($c - $start)), 4, '0', STR_PAD_LEFT);
                            $map[$src_hex] = $this->hex_utf16be_to_utf8($dst_hex);
                        }
                    }
                }
            }
        }
        return $map;
    }

    private function hex_utf16be_to_utf8($hex) {
        $hex = preg_replace('/[^0-9A-Fa-f]/', '', $hex);
        if (strlen($hex) % 2 !== 0) {
            $hex .= '0';
        }
        $bin = @hex2bin($hex);
        if ($bin === false) return '';
        if (strlen($bin) >= 2 && function_exists('mb_convert_encoding')) {
            return (string) @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
        }
        return $bin;
    }

    private function extract_text_from_content_stream($stream, array $cmap = []) {
        $out = '';
        if (!preg_match_all('/BT\b(.*?)\bET/s', $stream, $bt_blocks)) {
            return '';
        }

        foreach ($bt_blocks[1] as $block) {
            // Handle TJ arrays: [ (abc) -20 (def) <0041> ] TJ
            if (preg_match_all('/\[(.*?)\]\s*TJ/s', $block, $tj_arrays)) {
                foreach ($tj_arrays[1] as $arr) {
                    if (preg_match_all('/(\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]+>|-?\d+(?:\.\d+)?)/', $arr, $items)) {
                        foreach ($items[1] as $tok) {
                            if ($tok[0] === '(') {
                                $out .= $this->decode_pdf_literal(substr($tok, 1, -1));
                            } elseif ($tok[0] === '<') {
                                $out .= $this->decode_pdf_hex(substr($tok, 1, -1), $cmap);
                            } elseif (is_numeric($tok) && (float) $tok < -120) {
                                $out .= ' ';
                            }
                        }
                    }
                    $out .= "\n";
                }
            }

            // Handle Tj / ' / " single strings
            if (preg_match_all('/(\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]+>)\s*(?:Tj|\'|")/', $block, $tjs)) {
                foreach ($tjs[1] as $tok) {
                    if ($tok[0] === '(') {
                        $out .= $this->decode_pdf_literal(substr($tok, 1, -1)) . ' ';
                    } elseif ($tok[0] === '<') {
                        $out .= $this->decode_pdf_hex(substr($tok, 1, -1), $cmap) . ' ';
                    }
                }
                $out .= "\n";
            }
        }

        return $out;
    }

    private function decode_pdf_literal($str) {
        $str = str_replace(['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'], ["\n", "\r", "\t", '(', ')', '\\'], $str);
        $str = preg_replace_callback('/\\\\([0-7]{1,3})/', function ($m) {
            return chr(octdec($m[1]));
        }, $str);
        return preg_replace('/[^\x09\x0A\x0D\x20-\x7E\xC2-\xF4\x80-\xBF]/', '', $str);
    }

    private function decode_pdf_hex($hex, array $cmap) {
        $hex = strtoupper(preg_replace('/\s+/', '', $hex));
        if ($hex === '') return '';
        if (!empty($cmap)) {
            $out = '';
            $len = strlen($hex);
            for ($i = 0; $i < $len; ) {
                if ($i + 4 <= $len && isset($cmap[substr($hex, $i, 4)])) {
                    $out .= $cmap[substr($hex, $i, 4)];
                    $i += 4;
                } elseif ($i + 2 <= $len && isset($cmap[substr($hex, $i, 2)])) {
                    $out .= $cmap[substr($hex, $i, 2)];
                    $i += 2;
                } else {
                    $i += 2;
                }
            }
            if ($out !== '') return $out;
        }
        $bin = @hex2bin(strlen($hex) % 2 === 0 ? $hex : $hex . '0');
        return $bin !== false ? preg_replace('/[^\x20-\x7E]/', ' ', $bin) : '';
    }

    /**
     * Clean whitespace while keeping paragraph breaks.
     */
    private function normalize_text($text) {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }

    private function detect_section_heading($text, $fallback) {
        $lines = explode("\n", $text);
        foreach ($lines as $line) {
            $s = trim($line);
            if ($s === '' || strlen($s) > 120) continue;
            if (preg_match('/^(Safeguard\s+\d+|Outcome\s+\d+|Section\s+\d+|Part\s+[IVX\d]+|\d+\.\d+(?:\.\d+)?\s+[A-Z]|Appendix\s+[A-Z0-9]|Annex\s+[A-Z0-9])/i', $s)) {
                return $s;
            }
        }
        return $fallback;
    }

    /**
     * Split long page text into overlapping chunks for RAG retrieval.
     */
    public function chunk_text($text, $max_chars = 900, $overlap = 180) {
        $len = strlen($text);
        if ($len <= $max_chars) {
            return $len > 0 ? [$text] : [];
        }
        $chunks = [];
        $start  = 0;
        while ($start < $len) {
            $end = min($len, $start + $max_chars);
            if ($end < $len) {
                $half = $start + (int) ($max_chars * 0.5);
                $bp   = strrpos(substr($text, 0, $end), "\n\n");
                if ($bp === false || $bp < $half) {
                    $bp = strrpos(substr($text, 0, $end), '. ');
                    if ($bp !== false && $bp >= $half) {
                        $bp += 1;
                    } else {
                        $bp = strrpos(substr($text, 0, $end), ' ');
                    }
                }
                if ($bp !== false && $bp > $start) {
                    $end = $bp;
                }
            }
            $piece = trim(substr($text, $start, $end - $start));
            if ($piece !== '') {
                $chunks[] = $piece;
            }
            if ($end >= $len) {
                break;
            }
            $next = max($start + 1, $end - $overlap);
            $sp   = strpos($text, ' ', $next);
            if ($sp !== false && $sp < $end) {
                $next = $sp + 1;
            }
            $start = $next;
        }
        return $chunks;
    }

    /**
     * Tokenize text into normalized searchable terms.
     */
    public function tokenize($text, $expand_synonyms = false) {
        $lower = strtolower((string) $text);
        $lower = preg_replace('/[^a-z0-9\-\/]+/', ' ', $lower);
        $raw   = preg_split('/\s+/', trim($lower));
        if (empty($raw)) return [];

        $stop = array_flip(self::$stopwords);
        $tokens = [];
        foreach ($raw as $t) {
            $t = trim($t, '-/');
            if (strlen($t) < 2 || isset($stop[$t])) {
                continue;
            }
            $tokens[] = $t;
            // Basic suffix stem for plural/gerund matching
            if (strlen($t) > 4 && substr($t, -1) === 's' && substr($t, -2) !== 'ss') {
                $tokens[] = substr($t, 0, -1);
            } elseif (strlen($t) > 5 && substr($t, -3) === 'ing') {
                $tokens[] = substr($t, 0, -3);
            }
            if ($expand_synonyms && isset(self::$synonyms[$t])) {
                foreach (self::$synonyms[$t] as $syn) {
                    foreach (explode(' ', $syn) as $st) {
                        if (strlen($st) >= 2 && !isset($stop[$st])) {
                            $tokens[] = $st;
                        }
                    }
                }
            }
        }
        return array_values(array_unique($tokens));
    }

    /**
     * Retrieve the most relevant passages across official MAS docs, internal brand rules,
     * and authorized campaign-specific guidelines using BM25 + phrase/domain weighting.
     *
     * @param string $query
     * @param array  $options [
     *   'campaign_id' => int,
     *   'top_k'       => int (default 6),
     *   'min_score'   => float (default 1.35),
     *   'categories'  => array|null,
     * ]
     * @return array List of ranked passage arrays with metadata & verified source URLs
     */
    public function retrieve($query, array $options = []) {
        $query = trim((string) $query);
        if ($query === '') {
            return [];
        }

        $campaign_id = (int) ($options['campaign_id'] ?? 0);
        $top_k       = max(1, min(12, (int) ($options['top_k'] ?? 6)));
        $min_score   = (float) ($options['min_score'] ?? 1.35);
        $categories  = isset($options['categories']) && is_array($options['categories']) ? $options['categories'] : null;

        $index      = $this->load_static_index();
        $all_chunks = $index['chunks'] ?? [];

        // Append WP-Admin configured internal brand guidelines
        foreach ($this->get_configured_brand_rule_chunks() as $bc) {
            $all_chunks[] = $bc;
        }

        // Append authorized campaign-specific guideline chunks when campaign context is provided
        $campaign_chunks = [];
        if ($campaign_id > 0) {
            $campaign_chunks = $this->get_campaign_guideline_chunks($campaign_id);
            foreach ($campaign_chunks as $cc) {
                $all_chunks[] = $cc;
            }
        }

        if ($categories !== null) {
            $all_chunks = array_values(array_filter($all_chunks, function ($c) use ($categories) {
                return in_array($c['category'] ?? '', $categories, true);
            }));
        }

        if (empty($all_chunks)) {
            return [];
        }

        $core_terms     = $this->tokenize($query, false);
        $expanded_terms = $this->tokenize($query, true);
        if (empty($expanded_terms)) {
            return [];
        }
        $core_map = array_flip($core_terms);

        // Extract bigrams for exact phrase boost
        $bigrams = [];
        for ($i = 0; $i + 1 < count($core_terms); $i++) {
            $bigrams[] = $core_terms[$i] . ' ' . $core_terms[$i + 1];
        }

        // Compute document frequencies & average chunk length for BM25
        $N       = count($all_chunks);
        $df      = [];
        $doc_len = [];
        $doc_tf  = [];
        $total_len = 0;

        foreach ($all_chunks as $idx => $chunk) {
            $haystack = strtolower(
                ($chunk['title'] ?? '') . ' ' .
                ($chunk['section'] ?? '') . ' ' .
                ($chunk['guideline_no'] ?? '') . ' ' .
                ($chunk['text'] ?? '')
            );
            $words = preg_split('/[^a-z0-9\-\/]+/', $haystack, -1, PREG_SPLIT_NO_EMPTY);
            $len   = max(1, count($words));
            $doc_len[$idx] = $len;
            $total_len += $len;

            $tf = array_count_values($words);
            $doc_tf[$idx] = $tf;

            foreach ($expanded_terms as $term) {
                if (isset($tf[$term])) {
                    $df[$term] = ($df[$term] ?? 0) + 1;
                }
            }
        }

        $avgdl = max(1.0, $total_len / max(1, $N));
        $k1 = 1.5;
        $b  = 0.75;

        $q_lower = strtolower($query);
        $asks_campaign_brand = (bool) preg_match('/\b(campaign|guideline|brand|color|colour|palette|logo|font|visual|style|approved)\b/i', $q_lower);
        $asks_mas_specific   = (bool) preg_match('/\b(mas|fsg-03|fsg-g02|fsg-g04|fair dealing|digital advertising|marketing conduct|regulatory|regulation|safeguard|sdic|disclaimer|misleading)\b/i', $q_lower);

        $scored = [];
        foreach ($all_chunks as $idx => $chunk) {
            $tf    = $doc_tf[$idx];
            $dl    = $doc_len[$idx];
            $score = 0.0;
            $core_hits = 0;

            foreach ($expanded_terms as $term) {
                if (empty($tf[$term])) continue;
                $n_q = $df[$term] ?? 1;
                $idf = log(1.0 + (($N - $n_q + 0.5) / ($n_q + 0.5)));
                $f   = $tf[$term];
                $bm  = $idf * (($f * ($k1 + 1.0)) / ($f + $k1 * (1.0 - $b + $b * ($dl / $avgdl))));
                $weight = isset($core_map[$term]) ? 1.0 : 0.42;
                if (isset($core_map[$term])) {
                    $core_hits++;
                }
                $score += $bm * $weight;
            }

            if ($score <= 0.0) {
                continue;
            }

            $text_lower = strtolower(($chunk['section'] ?? '') . ' ' . ($chunk['text'] ?? ''));

            // Exact bigram phrase bonus
            foreach ($bigrams as $bg) {
                if (strpos($text_lower, $bg) !== false) {
                    $score += 1.4;
                }
            }

            // Explicit document code match boost (e.g., "FSG-03", "FSG-G04", "FSG-G02", "FL-01", "BG-01")
            $gno = strtolower((string) ($chunk['guideline_no'] ?? ''));
            if ($gno !== '' && strpos($q_lower, $gno) !== false) {
                $score += 3.5;
            }

            // Penalize pure Table of Contents or cover pages (page 1-2 short headings)
            $sec_upper = strtoupper((string) ($chunk['section'] ?? ''));
            if ($sec_upper === 'CONTENTS' || (strlen($chunk['text'] ?? '') < 180 && ($chunk['page'] ?? 0) <= 2)) {
                $score *= 0.45;
            }

            // Prioritize campaign-specific guidelines when campaign context is active
            $cat = $chunk['category'] ?? '';
            if ($cat === 'campaign_guideline' && $campaign_id > 0) {
                $score *= $asks_campaign_brand ? 1.45 : 1.25;
            } elseif ($cat === 'official_regulatory' && $asks_mas_specific) {
                $score *= 1.15;
            }

            // Require at least 1 core query term match (prevents synonym-only noise on off-topic queries)
            if ($core_hits === 0 && !empty($core_terms)) {
                $score *= 0.35;
            }

            if ($score >= $min_score) {
                $item = $chunk;
                $item['score']   = round($score, 3);
                $item['excerpt'] = $this->make_excerpt($chunk['text'] ?? '', $core_terms, 320);
                $scored[] = $item;
            }
        }

        usort($scored, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        // Diversity cap: avoid returning 6 chunks all from the exact same page
        $selected = [];
        $page_counts = [];
        foreach ($scored as $item) {
            $pkey = ($item['doc_id'] ?? '') . '#' . ($item['page'] ?? 0);
            if (($page_counts[$pkey] ?? 0) >= 2) {
                continue;
            }
            $page_counts[$pkey] = ($page_counts[$pkey] ?? 0) + 1;
            $selected[] = $item;
            if (count($selected) >= $top_k) {
                break;
            }
        }

        return $selected;
    }

    /**
     * Extract a concise, clean snippet centered on the first matched term.
     */
    private function make_excerpt($text, array $terms, $max_len = 320) {
        $flat = trim(preg_replace('/\s+/', ' ', (string) $text));
        if (strlen($flat) <= $max_len) {
            return $flat;
        }
        $pos = false;
        $lower = strtolower($flat);
        foreach ($terms as $t) {
            $p = strpos($lower, $t);
            if ($p !== false) {
                $pos = $p;
                break;
            }
        }
        $start = ($pos !== false && $pos > 80) ? max(0, $pos - 80) : 0;
        if ($start > 0) {
            $sp = strpos($flat, ' ', $start);
            if ($sp !== false && $sp < $start + 25) {
                $start = $sp + 1;
            }
        }
        $slice = substr($flat, $start, $max_len);
        $prefix = $start > 0 ? '...' : '';
        $suffix = ($start + $max_len < strlen($flat)) ? '...' : '';
        return $prefix . trim($slice) . $suffix;
    }
}

}
