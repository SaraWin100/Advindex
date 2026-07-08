<?php
/**
 * Plugin Name: AdvIndex Lawyers Board
 * Description: Display AdvIndex lawyers board via shortcode from external DB.
 * Version: 1.0.0
 * Author: AdvIndex
 * License: GPL2+
 */

if (!defined('ABSPATH')) {
    exit;
}
if (!defined('ADVIDX_DB_HOST')) define('ADVIDX_DB_HOST', 'localhost');
if (!defined('ADVIDX_DB_NAME')) define('ADVIDX_DB_NAME', 'news100co_AdvIndex');
if (!defined('ADVIDX_DB_USER')) define('ADVIDX_DB_USER', 'news100co');
if (!defined('ADVIDX_DB_PASS')) define('ADVIDX_DB_PASS', 'fshsGFfghsje63737@#₪');
if (!defined('ADVIDX_DB_CHARSET')) define('ADVIDX_DB_CHARSET', 'utf8mb4');
if (!defined('ADVIDX_DB_TABLE')) define('ADVIDX_DB_TABLE', 'lawyers');

final class AdvIndex_Lawyers_Board {
    private static $instance = null;
    private static $shortcode_rendered = false;
    private static $shortcode_noindex = true;

    private $region_definitions = [
        'אזור המרכז' => ['מרכז', 'תל אביב', 'גוש דן', 'מרכז הארץ'],
        'ירושלים והסביבה' => ['ירושלים', 'מבשרת', 'בית שמש', 'מטה יהודה'],
        'אזור השפלה והסביבה' => ['שפלה', 'רחובות', 'ראשון לציון', 'נס ציונה', 'רמלה', 'לוד', 'מודיעין'],
        'אזור הדרום' => ['דרום', 'באר שבע', 'אשדוד', 'אשקלון', 'אילת', 'נגב'],
        'אזור הצפון' => ['צפון', 'חיפה', 'גליל', 'עמקים', 'טבריה', 'עכו', 'נצרת', 'קריות'],
        'אזור השרון והסביבה' => ['שרון', 'נתניה', 'כפר סבא', 'רעננה', 'הרצליה', 'הוד השרון'],
    ];

    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_shortcode('advindex_board', [$this, 'render_board_shortcode']);
        add_action('wp_head', [$this, 'inject_noindex_meta'], 1);
    }

    public static function activate() {
        $existing_page_id = (int) get_option('advx_board_draft_page_id', 0);
        if ($existing_page_id > 0 && get_post($existing_page_id)) {
            return;
        }

        $page_id = wp_insert_post([
            'post_title'   => 'AdvIndex Board (Draft)',
            'post_content' => '[advindex_board]',
            'post_status'  => 'draft',
            'post_type'    => 'page',
            'post_author'  => get_current_user_id() ?: 1,
        ]);

        if (!is_wp_error($page_id) && $page_id) {
            update_option('advx_board_draft_page_id', (int) $page_id);
        }
    }

    public function inject_noindex_meta() {
        if (!self::$shortcode_rendered || !self::$shortcode_noindex) {
            return;
        }

        echo "<meta name=\"robots\" content=\"noindex,nofollow,noarchive\" />\n";
    }

    public function render_board_shortcode($atts = []) {
        $atts = shortcode_atts([
            'per_page' => 50,
            'table'    => defined('ADVIDX_DB_TABLE') ? ADVIDX_DB_TABLE : 'lawyers',
            'noindex'  => '1',
        ], $atts, 'advindex_board');

        self::$shortcode_rendered = true;
        self::$shortcode_noindex = $atts['noindex'] !== '0';

        $per_page = max(10, min(200, (int) $atts['per_page']));
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $atts['table']);
        if ($table === '') {
            $table = 'lawyers';
        }

        $db = $this->connect_external_db();
        if (!$db) {
            return '<div class="advx-error">לא הצלחנו להתחבר למסד הנתונים של האינדקס.</div>';
        }

        $filters = $this->read_filters();
        $where = $this->build_where_clause($db, $filters);
        $current_page = max(1, (int) $filters['page']);
        $offset = ($current_page - 1) * $per_page;

        $total_rows = (int) $db->get_var($this->prepare($db, "SELECT COUNT(*) FROM `{$table}` {$where['sql']}", $where['params']));
        $total_pages = max(1, (int) ceil($total_rows / $per_page));
        if ($current_page > $total_pages) {
            $current_page = $total_pages;
            $offset = ($current_page - 1) * $per_page;
        }

        $lawyers_sql = "SELECT id, name_he, cert_date, district, settlement, field, Occupation, about, picURL, languages, email, mobile, phone, phone_alt
                        FROM `{$table}`
                        {$where['sql']}
                        ORDER BY id ASC
                        LIMIT %d OFFSET %d";
        $lawyers = $db->get_results($this->prepare($db, $lawyers_sql, array_merge($where['params'], [$per_page, $offset])), ARRAY_A);

        $stats = [
            'all' => (int) $db->get_var("SELECT COUNT(*) FROM `{$table}`"),
            'occupation' => (int) $db->get_var("SELECT COUNT(*) FROM `{$table}` WHERE Occupation IS NOT NULL AND Occupation != ''"),
            'about' => (int) $db->get_var("SELECT COUNT(*) FROM `{$table}` WHERE about IS NOT NULL AND about != ''"),
        ];

        $practice_areas = $this->fetch_practice_areas($db, $table);
        $region_cities = $this->fetch_region_cities($db, $table);

        $single_lawyer_id = isset($_GET['advx_lawyer_id']) ? (int) $_GET['advx_lawyer_id'] : 0;
        if ($single_lawyer_id > 0) {
            $lawyer = $db->get_row($this->prepare($db, "SELECT id, name_he, cert_date, district, settlement, field, Occupation, about, picURL, languages, email, mobile, phone, phone_alt FROM `{$table}` WHERE id = %d LIMIT 1", [$single_lawyer_id]), ARRAY_A);
            if ($lawyer) {
                return $this->render_single_lawyer($lawyer, $filters);
            }
        }

        ob_start();
        ?>
        <div class="advx-board-wrap">
            <?php $this->render_styles(); ?>

            <div class="advx-stats-grid">
                <?php echo $this->render_stat_card('all', 'סה"כ עורכי דין במסד', $stats['all'], 'users', $filters); ?>
                <?php echo $this->render_stat_card('occupation', 'תחומי עיסוק שעובדו ע"י AI', $stats['occupation'], 'briefcase', $filters); ?>
                <?php echo $this->render_stat_card('about', 'פסקאות אודות מבוססות AI', $stats['about'], 'file-text', $filters); ?>
            </div>

            <?php echo $this->render_search_form($filters); ?>

            <div class="advx-layout">
                <aside class="advx-sidebar">
                    <h4>סינון לפי אזור</h4>
                    <?php foreach ($this->region_definitions as $region_name => $_): ?>
                        <?php
                        $cities = isset($region_cities[$region_name]) ? $region_cities[$region_name] : [];
                        $region_total = array_sum($cities);
                        $region_active = ($filters['region_group'] === $region_name);
                        ?>
                        <details class="advx-region-box <?php echo $region_active ? 'active' : ''; ?>" <?php echo $region_active ? 'open' : ''; ?>>
                            <summary>
                                <span><?php echo esc_html($region_name); ?></span>
                                <span>(<?php echo number_format((int) $region_total); ?>)</span>
                            </summary>
                            <div class="advx-region-cities">
                                <a class="<?php echo ($region_active && $filters['region_city'] === '') ? 'active' : ''; ?>" href="<?php echo esc_url($this->build_url(['advx_region_group' => $region_name, 'advx_region_city' => null, 'advx_page' => null])); ?>">כל האזור</a>
                                <?php foreach ($cities as $city_name => $city_count): ?>
                                    <a class="<?php echo ($region_active && $filters['region_city'] === $city_name) ? 'active' : ''; ?>" href="<?php echo esc_url($this->build_url(['advx_region_group' => $region_name, 'advx_region_city' => $city_name, 'advx_page' => null])); ?>">
                                        <?php echo esc_html($city_name); ?> (<?php echo number_format((int) $city_count); ?>)
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>

                    <h4 class="advx-mt">תחומי עיסוק</h4>
                    <div class="advx-areas-scroll">
                        <?php foreach ($practice_areas as $area_name => $area_count): ?>
                            <?php $active_area = ($filters['search_field'] !== '' && $filters['search_field'] === $area_name); ?>
                            <a class="advx-area-item <?php echo $active_area ? 'active' : ''; ?>" href="<?php echo esc_url($this->build_field_filter_url($area_name)); ?>">
                                <span><?php echo esc_html($area_name); ?></span>
                                <span>(<?php echo number_format((int) $area_count); ?>)</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </aside>

                <section class="advx-results">
                    <?php if (empty($lawyers)): ?>
                        <div class="advx-empty">לא נמצאו תוצאות לפי הסינון הנוכחי.</div>
                    <?php else: ?>
                        <?php foreach ($lawyers as $lawyer): ?>
                            <?php echo $this->render_lawyer_card($lawyer); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($total_pages > 1): ?>
                        <div class="advx-pagination">
                            <?php for ($p = max(1, $current_page - 2); $p <= min($total_pages, $current_page + 2); $p++): ?>
                                <a class="<?php echo $p === $current_page ? 'active' : ''; ?>" href="<?php echo esc_url($this->build_url(['advx_page' => $p])); ?>">
                                    <?php echo (int) $p; ?>
                                </a>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <?php $this->render_scripts(); ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_single_lawyer(array $lawyer, array $filters) {
        ob_start();
        $phone_data = $this->prepare_phone_data($lawyer);
        $back_url = $this->build_url(['advx_lawyer_id' => null]);
        $district = trim((string) ($lawyer['district'] ?? ''));
        $settlement = trim((string) ($lawyer['settlement'] ?? ''));
        $cert_date = trim((string) ($lawyer['cert_date'] ?? ''));
        $languages = $this->display_languages((string) ($lawyer['languages'] ?? ''));
        $location_line = trim($settlement . ' ' . ($district !== '' ? '(' . $district . ')' : ''));
        $field_tags = $this->parse_field_tags((string) ($lawyer['field'] ?? ''));
        $about_text = trim((string) ($lawyer['about'] ?? ''));
        $occupation_text = trim((string) ($lawyer['Occupation'] ?? ''));
        $raw_mobile = trim((string) ($lawyer['mobile'] ?? ''));
        $raw_phone = trim((string) ($lawyer['phone'] ?? ''));
        $raw_phone_alt = trim((string) ($lawyer['phone_alt'] ?? ''));
        $raw_email = trim((string) ($lawyer['email'] ?? ''));
        ?>
        <div class="advx-board-wrap">
            <?php $this->render_styles(); ?>
            <?php
            echo $this->render_search_form($filters, [
                'form_action' => $this->build_url(['advx_lawyer_id' => null]),
                'use_filter_array_hidden' => true,
            ]);
            ?>
            <div class="advx-single-wrap">
                <a class="advx-back-link" href="<?php echo esc_url($back_url); ?>">לאינדקס המלא</a>
                <div class="advx-single-card">
                    <div class="advx-single-top">
                        <div class="advx-single-identity">
                            <div class="advx-single-avatar">
                                <img
                                    src="<?php echo esc_url($this->avatar_url($lawyer)); ?>"
                                    alt="<?php echo esc_attr((string) ($lawyer['name_he'] ?? 'עורך דין')); ?>"
                                    onerror="this.onerror=null;this.src='<?php echo esc_url(content_url('/images/media/default.png')); ?>';"
                                >
                            </div>
                            <div>
                                <h2><?php echo esc_html((string) $lawyer['name_he']); ?></h2>
                                <?php if ($location_line !== ''): ?>
                                    <div class="advx-meta-line"><i data-lucide="map-pin" class="advx-meta-icon"></i><?php echo esc_html($location_line); ?></div>
                                <?php endif; ?>
                                <?php if ($cert_date !== ''): ?>
                                    <div class="advx-meta-line"><i data-lucide="calendar" class="advx-meta-icon"></i>הוסמך/ה: <?php echo esc_html($cert_date); ?></div>
                                <?php endif; ?>
                                <div class="advx-meta-line"><i data-lucide="globe" class="advx-meta-icon"></i><?php echo esc_html($languages); ?></div>
                                <?php if (!empty($field_tags)): ?>
                                    <div class="advx-tags-wrapper advx-single-tags">
                                        <?php foreach ($field_tags as $tag): ?>
                                            <a class="advx-badge advx-badge-link" href="<?php echo esc_url($this->build_field_filter_url($tag)); ?>"><?php echo esc_html($tag); ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="advx-contact-col">
                            <?php echo $this->render_contact_buttons($phone_data, (string) $lawyer['email']); ?>
                        </div>
                    </div>
                    <div class="advx-single-grid">
                        <article class="advx-single-panel">
                            <h3><i data-lucide="phone"></i>פרטי יצירת קשר</h3>
                            <div class="advx-kv-list">
                                <div class="advx-kv-row"><span>נייד</span><span><?php echo esc_html($raw_mobile !== '' ? $raw_mobile : 'לא צוין'); ?></span></div>
                                <div class="advx-kv-row"><span>טלפון</span><span><?php echo esc_html($raw_phone !== '' ? $raw_phone : 'לא צוין'); ?></span></div>
                                <div class="advx-kv-row"><span>טלפון נוסף</span><span><?php echo esc_html($raw_phone_alt !== '' ? $raw_phone_alt : 'לא צוין'); ?></span></div>
                                <div class="advx-kv-row"><span>אימייל</span><span><?php echo esc_html($raw_email !== '' ? $raw_email : 'לא צוין'); ?></span></div>
                            </div>
                        </article>
                        <article class="advx-single-panel">
                            <h3><i data-lucide="map-pin"></i>מגורים</h3>
                            <div class="advx-kv-list">
                                <div class="advx-kv-row"><span>יישוב</span><span><?php echo esc_html($settlement !== '' ? $settlement : 'לא צוין'); ?></span></div>
                                <div class="advx-kv-row"><span>מחוז</span><span><?php echo esc_html($district !== '' ? $district : 'לא צוין'); ?></span></div>
                                <div class="advx-kv-row"><span>שפות שירות</span><span><?php echo esc_html($languages); ?></span></div>
                            </div>
                        </article>
                    </div>
                    <div class="advx-single-content-grid">
                        <article class="advx-single-panel">
                            <h3><i data-lucide="user-circle"></i>אודות</h3>
                            <p class="advx-panel-text"><?php echo $about_text !== '' ? nl2br(esc_html($about_text)) : 'לא צוין'; ?></p>
                        </article>
                        <article class="advx-single-panel">
                            <h3><i data-lucide="briefcase"></i>תחומי עיסוק</h3>
                            <p class="advx-panel-text"><?php echo $occupation_text !== '' ? nl2br(esc_html($occupation_text)) : 'לא צוין'; ?></p>
                        </article>
                    </div>
                </div>
            </div>
            <?php $this->render_scripts(); ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_lawyer_card(array $lawyer) {
        $phone_data = $this->prepare_phone_data($lawyer);

        $cert_date = trim((string) ($lawyer['cert_date'] ?? ''));
        $languages = $this->display_languages((string) ($lawyer['languages'] ?? ''));
        $district = trim((string) ($lawyer['district'] ?? ''));
        $settlement = trim((string) ($lawyer['settlement'] ?? ''));
        $field_tags = $this->parse_field_tags((string) ($lawyer['field'] ?? ''));

        ob_start();
        ?>
        <div class="advx-lawyer-card">
            <div class="advx-lawyer-main">
                <div class="advx-avatar">
                    <img
                        src="<?php echo esc_url($this->avatar_url($lawyer)); ?>"
                        alt="<?php echo esc_attr((string) $lawyer['name_he']); ?>"
                        onerror="this.onerror=null;this.src='<?php echo esc_url(content_url('/images/media/default.png')); ?>';"
                    >
                </div>
                <div class="advx-lawyer-details">
                    <a class="advx-lawyer-name" href="<?php echo esc_url($this->build_url(['advx_lawyer_id' => (int) $lawyer['id']])); ?>">
                        <?php echo esc_html((string) $lawyer['name_he']); ?>
                    </a>
                    <div class="advx-meta-line">
                        <i data-lucide="map-pin" class="advx-meta-icon"></i>
                        <?php echo esc_html($settlement); ?> <?php echo $district !== '' ? esc_html('(' . $district . ')') : ''; ?>
                    </div>
                    <?php if ($cert_date !== ''): ?>
                        <div class="advx-meta-line">
                            <i data-lucide="calendar" class="advx-meta-icon"></i>
                            הוסמך/ה: <?php echo esc_html($cert_date); ?>
                        </div>
                    <?php endif; ?>
                    <div class="advx-meta-line">
                        <i data-lucide="globe" class="advx-meta-icon"></i>
                        <?php echo esc_html($languages); ?>
                    </div>
                    <?php if (!empty($field_tags)): ?>
                        <div class="advx-tags-wrapper">
                            <?php foreach ($field_tags as $tag): ?>
                                <a class="advx-badge advx-badge-link" href="<?php echo esc_url($this->build_field_filter_url($tag)); ?>"><?php echo esc_html($tag); ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="advx-contact-col">
                <?php echo $this->render_contact_buttons($phone_data, (string) $lawyer['email']); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_contact_buttons(array $phone_data, $email_raw) {
        $email = trim((string) $email_raw);
        if ($email === '') {
            $email = 'shron@example.com';
        }

        ob_start();
        ?>
        <?php if ($phone_data['has_phone']): ?>
            <a class="advx-btn advx-btn-primary" href="tel:<?php echo esc_attr($phone_data['phone']); ?>">
                <i data-lucide="phone-call"></i>
                חייגו אלי <?php echo esc_html($phone_data['phone']); ?>
            </a>
            <a class="advx-btn" href="sms:<?php echo esc_attr($phone_data['sms']); ?>?body=<?php echo rawurlencode('שלום, אני מעוניין בפרטים'); ?>">
                <i data-lucide="message-square"></i>
                שלח SMS
            </a>
        <?php else: ?>
            <a class="advx-btn advx-btn-primary advx-btn-disabled" href="#" aria-disabled="true" onclick="return false;">
                <i data-lucide="phone-call"></i>
                חייגו אלי
            </a>
            <a class="advx-btn advx-btn-disabled" href="#" aria-disabled="true" onclick="return false;">
                <i data-lucide="message-square"></i>
                שלח SMS
            </a>
        <?php endif; ?>
        <a class="advx-btn" href="mailto:<?php echo esc_attr($email); ?>">
            <i data-lucide="mail"></i>
            שלח מייל
        </a>
        <?php
        return ob_get_clean();
    }

    private function prepare_phone_data(array $lawyer) {
        $raw_mobile = trim((string) ($lawyer['mobile'] ?? ''));
        $raw_phone = trim((string) ($lawyer['phone'] ?? ''));
        $raw_phone_alt = trim((string) ($lawyer['phone_alt'] ?? ''));
        $phone_raw = ($raw_mobile !== '') ? $raw_mobile : (($raw_phone !== '') ? $raw_phone : $raw_phone_alt);
        $phone = preg_replace('/\D+/', '', $phone_raw);
        $has_phone = ($phone !== '');
        $sms = '';

        if ($has_phone) {
            $sms = $phone;
            if (strpos($sms, '0') === 0) {
                $sms = '+972' . substr($sms, 1);
            } elseif (strpos($sms, '+') !== 0) {
                $sms = '+' . $sms;
            }
        }

        return [
            'has_phone' => $has_phone,
            'phone'     => $phone,
            'sms'       => $sms,
        ];
    }

    private function display_languages($languages_raw) {
        $languages = trim((string) $languages_raw);
        return $languages !== '' ? $languages : 'עברית';
    }

    private function parse_field_tags($field_raw) {
        $field_raw = trim((string) $field_raw);
        if ($field_raw === '') {
            return [];
        }

        $tags = [];
        foreach (explode(',', $field_raw) as $part) {
            $clean = trim($part);
            if ($clean !== '') {
                $tags[] = $clean;
            }
        }

        return $tags;
    }

    private function filter_param_keys() {
        return [
            'advx_name',
            'advx_region',
            'advx_field',
            'advx_region_group',
            'advx_region_city',
            'advx_dashboard_filter',
            'advx_page',
            'advx_lawyer_id',
        ];
    }

    private function board_base_url() {
        global $post;
        if ($post instanceof WP_Post) {
            return get_permalink($post->ID);
        }

        return remove_query_arg($this->filter_param_keys());
    }

    private function build_field_filter_url($field_name) {
        $field_name = trim((string) $field_name);
        if ($field_name === '') {
            return $this->board_base_url();
        }

        return add_query_arg('advx_field', $field_name, $this->board_base_url());
    }

    private function avatar_url(array $lawyer) {
        $pic = trim((string) ($lawyer['picURL'] ?? ''));
        if ($pic === '') {
            return content_url('/images/media/default.png');
        }
        return $pic;
    }

    private function fetch_practice_areas(wpdb $db, $table) {
        $areas = [];
        $rows = $db->get_results("SELECT field FROM `{$table}` WHERE field IS NOT NULL AND field != ''", ARRAY_A);
        foreach ($rows as $row) {
            $parts = explode(',', (string) $row['field']);
            foreach ($parts as $part) {
                $name = trim(preg_replace('/\s+/u', ' ', $part));
                if ($name === '') {
                    continue;
                }
                if (!isset($areas[$name])) {
                    $areas[$name] = 0;
                }
                $areas[$name]++;
            }
        }
        arsort($areas);
        return $areas;
    }

    private function fetch_region_cities(wpdb $db, $table) {
        $region_cities = [];
        foreach ($this->region_definitions as $region_name => $_) {
            $region_cities[$region_name] = [];
        }

        $rows = $db->get_results("SELECT district, settlement FROM `{$table}`", ARRAY_A);
        foreach ($rows as $row) {
            $district = trim((string) ($row['district'] ?? ''));
            $settlement = trim((string) ($row['settlement'] ?? ''));
            $text = $district . ' ' . $settlement;
            if ($text === '') {
                continue;
            }

            foreach ($this->region_definitions as $region_name => $keywords) {
                $in_region = false;
                foreach ($keywords as $keyword) {
                    if ($this->contains_text($text, $keyword)) {
                        $in_region = true;
                        break;
                    }
                }
                if (!$in_region || $settlement === '') {
                    continue;
                }
                if (!isset($region_cities[$region_name][$settlement])) {
                    $region_cities[$region_name][$settlement] = 0;
                }
                $region_cities[$region_name][$settlement]++;
            }
        }

        foreach ($region_cities as &$cities) {
            arsort($cities);
        }
        unset($cities);

        return $region_cities;
    }

    private function contains_text($haystack, $needle) {
        if (function_exists('mb_stripos')) {
            return mb_stripos($haystack, $needle) !== false;
        }
        return strpos($haystack, $needle) !== false;
    }

    private function read_filters() {
        $dashboard = isset($_GET['advx_dashboard_filter']) ? sanitize_text_field(wp_unslash($_GET['advx_dashboard_filter'])) : 'all';
        if (!in_array($dashboard, ['all', 'occupation', 'about'], true)) {
            $dashboard = 'all';
        }

        $region_group = isset($_GET['advx_region_group']) ? sanitize_text_field(wp_unslash($_GET['advx_region_group'])) : '';
        if ($region_group !== '' && !isset($this->region_definitions[$region_group])) {
            $region_group = '';
        }

        $region_city = isset($_GET['advx_region_city']) ? sanitize_text_field(wp_unslash($_GET['advx_region_city'])) : '';
        if ($region_group === '') {
            $region_city = '';
        }

        return [
            'search_name'      => isset($_GET['advx_name']) ? sanitize_text_field(wp_unslash($_GET['advx_name'])) : '',
            'search_region'    => isset($_GET['advx_region']) ? sanitize_text_field(wp_unslash($_GET['advx_region'])) : '',
            'search_field'     => isset($_GET['advx_field']) ? sanitize_text_field(wp_unslash($_GET['advx_field'])) : '',
            'region_group'     => $region_group,
            'region_city'      => $region_city,
            'dashboard_filter' => $dashboard,
            'page'             => isset($_GET['advx_page']) ? (int) $_GET['advx_page'] : 1,
        ];
    }

    private function build_where_clause(wpdb $db, array $filters) {
        $conditions = [];
        $params = [];

        if ($filters['search_name'] !== '') {
            $conditions[] = "(name_he LIKE %s OR full_name_he LIKE %s OR full_name_en LIKE %s)";
            $like = '%' . $db->esc_like($filters['search_name']) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($filters['search_region'] !== '') {
            $conditions[] = "(district LIKE %s OR settlement LIKE %s)";
            $like = '%' . $db->esc_like($filters['search_region']) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        if ($filters['search_field'] !== '') {
            $conditions[] = "(field LIKE %s OR Occupation LIKE %s)";
            $like = '%' . $db->esc_like($filters['search_field']) . '%';
            $params[] = $like;
            $params[] = $like;
        }

        if ($filters['region_group'] !== '') {
            $sub = [];
            foreach ($this->region_definitions[$filters['region_group']] as $keyword) {
                $sub[] = "district LIKE %s";
                $sub[] = "settlement LIKE %s";
                $like = '%' . $db->esc_like($keyword) . '%';
                $params[] = $like;
                $params[] = $like;
            }
            if (!empty($sub)) {
                $conditions[] = '(' . implode(' OR ', $sub) . ')';
            }
        }

        if ($filters['region_city'] !== '') {
            $conditions[] = "settlement LIKE %s";
            $params[] = '%' . $db->esc_like($filters['region_city']) . '%';
        }

        if ($filters['dashboard_filter'] === 'occupation') {
            $conditions[] = "Occupation IS NOT NULL AND Occupation != ''";
        } elseif ($filters['dashboard_filter'] === 'about') {
            $conditions[] = "about IS NOT NULL AND about != ''";
        }

        if (empty($conditions)) {
            return ['sql' => '', 'params' => []];
        }

        return ['sql' => 'WHERE ' . implode(' AND ', $conditions), 'params' => $params];
    }

    private function prepare(wpdb $db, $sql, array $params = []) {
        if (empty($params)) {
            return $sql;
        }
        return $db->prepare($sql, ...$params);
    }

    private function connect_external_db() {
        $host = defined('ADVIDX_DB_HOST') ? ADVIDX_DB_HOST : DB_HOST;
        $name = defined('ADVIDX_DB_NAME') ? ADVIDX_DB_NAME : DB_NAME;
        $user = defined('ADVIDX_DB_USER') ? ADVIDX_DB_USER : DB_USER;
        $pass = defined('ADVIDX_DB_PASS') ? ADVIDX_DB_PASS : DB_PASSWORD;
        $charset = defined('ADVIDX_DB_CHARSET') ? ADVIDX_DB_CHARSET : (defined('DB_CHARSET') && DB_CHARSET ? DB_CHARSET : 'utf8mb4');

        $db = new wpdb($user, $pass, $name, $host);
        if (!empty($db->error)) {
            return null;
        }
        $db->set_charset($db->dbh, $charset);
        return $db;
    }

    private function build_url(array $changes = []) {
        $keys = $this->filter_param_keys();

        $args = [];
        foreach ($keys as $key) {
            if (isset($_GET[$key])) {
                $args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
            }
        }
        foreach ($changes as $key => $value) {
            if ($value === null || $value === '') {
                unset($args[$key]);
            } else {
                $args[$key] = $value;
            }
        }

        return add_query_arg($args, remove_query_arg($keys));
    }

    private function render_stat_card($filter_key, $title, $value, $icon, array $filters) {
        $url = $this->build_url([
            'advx_dashboard_filter' => $filter_key,
            'advx_page' => null,
            'advx_lawyer_id' => null,
        ]);

        $active = ($filters['dashboard_filter'] === $filter_key) ? 'active' : '';
        ob_start();
        ?>
        <a class="advx-stat-link" href="<?php echo esc_url($url); ?>">
            <div class="advx-stat-card <?php echo esc_attr($active); ?>">
                <div class="advx-stat-icon advx-<?php echo esc_attr($filter_key); ?>"><i data-lucide="<?php echo esc_attr($icon); ?>"></i></div>
                <div>
                    <div class="advx-stat-title"><?php echo esc_html($title); ?></div>
                    <div class="advx-stat-value"><?php echo number_format((int) $value); ?></div>
                </div>
            </div>
        </a>
        <?php
        return ob_get_clean();
    }

    private function hidden_inputs(array $keys) {
        $out = '';
        foreach ($keys as $key) {
            if (!isset($_GET[$key])) {
                continue;
            }
            $out .= '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr(sanitize_text_field(wp_unslash($_GET[$key]))) . '">';
        }
        return $out;
    }

    private function render_search_hidden_from_filters(array $filters) {
        $out = '';
        if ($filters['region_group'] !== '') {
            $out .= '<input type="hidden" name="advx_region_group" value="' . esc_attr($filters['region_group']) . '">';
        }
        if ($filters['region_city'] !== '') {
            $out .= '<input type="hidden" name="advx_region_city" value="' . esc_attr($filters['region_city']) . '">';
        }
        if ($filters['dashboard_filter'] !== 'all') {
            $out .= '<input type="hidden" name="advx_dashboard_filter" value="' . esc_attr($filters['dashboard_filter']) . '">';
        }
        return $out;
    }

    private function render_search_form(array $filters, array $options = []) {
        $form_action = isset($options['form_action']) ? (string) $options['form_action'] : '';
        $use_filter_array_hidden = !empty($options['use_filter_array_hidden']);

        ob_start();
        ?>
        <div class="advx-search-sticky">
            <form method="get" class="advx-search-box advx-search-form"<?php echo $form_action !== '' ? ' action="' . esc_url($form_action) . '"' : ''; ?>>
                <?php
                if ($use_filter_array_hidden) {
                    echo $this->render_search_hidden_from_filters($filters);
                } else {
                    echo $this->hidden_inputs(['advx_region_group', 'advx_region_city', 'advx_dashboard_filter']);
                }
                ?>
                <div class="advx-search-row">
                    <input type="text" name="advx_name" placeholder="חיפוש לפי שם עורך דין" value="<?php echo esc_attr($filters['search_name']); ?>">
                    <button type="submit" class="advx-search-submit advx-search-submit-desktop">
                        <svg class="advx-search-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="31.4 31.4"></circle>
                        </svg>
                        <span class="advx-search-btn-text">חפש</span>
                    </button>
                </div>
                <div class="advx-search-row secondary">
                    <input type="text" name="advx_region" placeholder="אזור / עיר" value="<?php echo esc_attr($filters['search_region']); ?>">
                    <input type="text" name="advx_field" placeholder="תחום עיסוק" value="<?php echo esc_attr($filters['search_field']); ?>">
                    <button type="submit" class="advx-search-submit advx-search-submit-mobile">
                        <svg class="advx-search-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="31.4 31.4"></circle>
                        </svg>
                        <span class="advx-search-btn-text">חפש</span>
                    </button>
                    <button type="button" class="advx-reset">נקה סינון</button>
                </div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_styles() {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;
        ?>
        <style>
            @import url('https://fonts.googleapis.com/css2?family=Heebo:wght@400;500;600;700;800&display=swap');
            .advx-board-wrap,
            .advx-board-wrap * { font-family: 'Heebo', 'Assistant', sans-serif; }
            .advx-board-wrap { color: #0D0D0D; }
            .advx-board-wrap a { text-decoration: none !important; box-shadow: none !important; }
            .advx-error { background:#fff1f2; border:1px solid #fecdd3; color:#7f1d1d; padding:12px; border-radius:10px; }

            .advx-stats-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:24px; margin-bottom:24px; }
            .advx-stat-link { color: inherit; }
            .advx-stat-card { background:#fff; border:1px solid #e2e8f0; border-radius:16px; padding:24px; box-shadow:0 1px 2px rgba(0,0,0,.05); display:flex; align-items:center; gap:20px; transition:transform .2s, box-shadow .2s; }
            .advx-stat-card:hover { transform:translateY(-2px); box-shadow:0 4px 6px rgba(0,0,0,.1); }
            .advx-stat-card.active { border-color:#0A2A8E; box-shadow:0 0 0 2px rgba(10,42,142,.15); }
            .advx-stat-icon { width:56px; height:56px; border-radius:14px; display:flex; align-items:center; justify-content:center; }
            .advx-stat-icon i { width:28px; height:28px; }
            .advx-all { background:#e8eeff; color:#0A2A8E; }
            .advx-occupation { background:#ffe8e9; color:#AD1F23; }
            .advx-about { background:#ececec; color:#0D0D0D; }
            .advx-stat-title { font-size:14px; color:#64748b; font-weight:600; margin-bottom:4px; }
            .advx-stat-value { font-size:28px; font-weight:800; line-height:1; }

            .advx-search-sticky { position:sticky; top:0; z-index:50; margin-bottom:24px; }
            .advx-search-box { background:#fff; border:1px solid #e2e8f0; border-radius:16px; box-shadow:0 4px 6px rgba(0,0,0,.06); padding:24px; display:flex; flex-direction:column; gap:12px; }
            .advx-search-row { display:flex; gap:12px; width:100%; }
            .advx-search-row.secondary { margin-top:0; }
            .advx-search-row input { width:100%; padding:14px 16px; border:1px solid #e2e8f0; border-radius:12px; font-size:15px; background:#f8fafc; transition:all .2s; }
            .advx-search-row input:focus { outline:none; border-color:#0A2A8E; background:#fff; box-shadow:0 0 0 4px rgba(10,42,142,.1); }
            .advx-search-row .advx-search-submit { border:none; background:#0A2A8E; color:#fff; padding:0 34px; border-radius:12px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:52px; flex-shrink:0; transition:opacity .2s ease; }
            .advx-search-row .advx-search-submit:disabled { opacity:.72; cursor:not-allowed; }
            .advx-search-spinner { width:18px; height:18px; display:none; flex-shrink:0; animation:advx-spin .8s linear infinite; }
            .advx-search-submit.is-loading .advx-search-spinner { display:block; }
            .advx-search-row .advx-search-submit-mobile { display:none !important; }
            @keyframes advx-spin { to { transform:rotate(360deg); } }
            .advx-search-row .advx-reset { display:inline-flex !important; align-items:center !important; justify-content:center !important; box-sizing:border-box !important; padding:12px 18px !important; min-height:52px !important; height:auto !important; line-height:normal !important; border:1px solid #e2e8f0 !important; border-radius:12px; color:#64748b !important; background:#fff !important; white-space:nowrap; font-weight:600; overflow:visible !important; vertical-align:middle; text-transform:none !important; letter-spacing:normal !important; cursor:pointer; font-family:inherit; flex-shrink:0; }
            .advx-reset:before,.advx-reset:after { content:none !important; display:none !important; }
            .advx-search-row .advx-reset:hover { background:#f1f5f9 !important; color:#0D0D0D !important; }

            .advx-layout { display:grid; grid-template-columns:290px 1fr; gap:16px; align-items:flex-start; }
            .advx-sidebar { background:#fff; border:1px solid #e2e8f0; border-radius:16px; box-shadow:0 4px 6px rgba(0,0,0,.06); padding:12px; position:sticky; top:20px; max-height:86vh; overflow:auto; }
            .advx-sidebar h4 { margin:2px 0 10px; font-size:14px; font-weight:800; color:#64748b; }
            .advx-mt { margin-top:14px; }
            .advx-region-box { border:1px solid #e5e7eb; border-radius:10px; margin-bottom:8px; background:#fff; overflow:hidden; }
            .advx-region-box.active { border-color:#AD1F23; box-shadow:inset 0 0 0 1px #AD1F23; background:#fff7ed; }
            .advx-region-box summary { list-style:none; display:flex; justify-content:space-between; cursor:pointer; padding:10px 12px; font-size:14px; font-weight:700; color:#0f172a; }
            .advx-region-cities { padding:0 8px 8px; border-top:1px solid #f1f5f9; background:#fff; }
            .advx-region-cities a, .advx-area-item { display:block; color:#1f2937; font-size:13px; font-weight:600; border-radius:8px; padding:8px 10px; margin-top:6px; border:1px solid transparent; transition:all .2s ease; }
            .advx-region-cities a:hover, .advx-area-item:hover { background:#fff7ed; border-color:#fed7aa; }
            .advx-region-cities a.active, .advx-area-item.active { background:#fff1f2; border-color:#fda4af; color:#9f1239; }
            .advx-areas-scroll { max-height:32vh; overflow:auto; }

            .advx-results { background:#fff; border:1px solid #e2e8f0; border-radius:16px; box-shadow:0 4px 6px rgba(0,0,0,.06); padding:12px; }
            .advx-empty { padding:40px; text-align:center; color:#64748b; background:#f8fafc; border-radius:12px; border:1px dashed #cbd5e1; }
            .advx-lawyer-card { display:flex; justify-content:space-between; align-items:flex-start; gap:14px; padding:16px; border:1px solid #e2e8f0; border-radius:12px; margin-bottom:10px; transition:background-color .2s; overflow:visible !important; }
            .advx-lawyer-card:hover { background:#f8fafc; }
            .advx-lawyer-main { display:flex; gap:16px; min-width:0; flex:1 1 auto; align-items:flex-start; }
            .advx-avatar { width:66px; height:66px; border-radius:50%; overflow:hidden; border:1px solid #e2e8f0; background:#fff; flex-shrink:0; }
            .advx-avatar img { width:100%; height:100%; object-fit:contain; object-position:center; display:block; }
            .advx-lawyer-details { min-width:0; flex:1 1 auto; }
            .advx-lawyer-name { display:inline-block; font-size:18px; font-weight:700; color:#0A2A8E; }
            .advx-lawyer-name:hover { color:#081f67; text-decoration:underline !important; }
            .advx-meta-line { display:flex; align-items:center; gap:6px; color:#64748b; font-size:14px; margin-bottom:8px; }
            .advx-meta-icon { width:14px; height:14px; }
            .advx-tags-wrapper { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; padding-bottom:2px; }
            .advx-badge { background:#f1f5f9; color:#475569; padding:4px 10px; border-radius:20px; font-size:13px; font-weight:600; border:1px solid #e2e8f0; }
            .advx-badge-link { display:inline-block; transition:background .2s ease,border-color .2s ease,color .2s ease; }
            .advx-badge-link:hover { background:#fff7ed; border-color:#fdba74; color:#9a3412; }
            .advx-contact-col { display:flex; flex-direction:column; gap:8px; width:230px; margin-bottom:6px; flex-shrink:0; align-self:flex-start; }
            .advx-contact-col a { margin:0 !important; }
            .advx-btn { display:flex !important; align-items:center !important; justify-content:center !important; box-sizing:border-box !important; gap:6px; text-decoration:none !important; border:1px solid #0A2A8E; border-radius:8px; color:#0D0D0D; background:#fff; padding:12px 14px !important; min-height:52px !important; height:auto !important; font-size:14px; font-weight:600; line-height:normal !important; white-space:nowrap; transition:background .2s ease,color .2s ease,transform .2s ease; overflow:visible !important; vertical-align:middle; text-transform:none !important; letter-spacing:normal !important; }
            .advx-btn i { width:12px; height:12px; flex-shrink:0; color:#64748b; stroke-width:1.7; transition:color .2s ease; }
            .advx-btn:before,.advx-btn:after { content:none !important; display:none !important; }
            .advx-btn,.advx-btn:link,.advx-btn:visited,.advx-btn:hover,.advx-btn:active { text-decoration:none !important; line-height:normal !important; }
            .advx-btn:hover { background:#0A2A8E; color:#fff; transform:translateY(-1px); }
            .advx-btn:hover i { color:#fff; }
            .advx-btn-primary { background:#AD1F23; border-color:#AD1F23; color:#fff; }
            .advx-btn-primary i { color:#fff; }
            .advx-btn-primary:hover { background:#8e161a; border-color:#8e161a; }
            .advx-btn-disabled,.advx-btn-disabled:hover { background:#f8fafc; border-color:#e2e8f0; color:#94a3b8; cursor:not-allowed; transform:none; }
            .advx-btn-disabled i,.advx-btn-disabled:hover i { color:#cbd5e1; }
            .advx-pagination { display:flex; gap:8px; justify-content:center; margin-top:10px; }
            .advx-pagination a { width:36px; height:36px; border:1px solid #dbe1ea; border-radius:9px; display:flex; align-items:center; justify-content:center; color:#334155; }
            .advx-pagination a.active { background:#0A2A8E; border-color:#0A2A8E; color:#fff; }

            .advx-single-wrap { max-width:1100px; margin:0 auto; }
            .advx-back-link { display:inline-block; margin-bottom:10px; color:#0A2A8E; font-weight:700; }
            .advx-single-card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:16px; box-shadow:0 4px 14px rgba(15,23,42,.06); }
            .advx-single-top { display:flex; justify-content:space-between; gap:14px; border-bottom:1px solid #f1f5f9; padding-bottom:14px; margin-bottom:14px; }
            .advx-single-identity { display:flex; gap:14px; align-items:flex-start; min-width:0; }
            .advx-single-avatar { width:84px; height:84px; border-radius:50%; overflow:hidden; border:1px solid #e2e8f0; background:#fff; flex-shrink:0; }
            .advx-single-avatar img { width:100%; height:100%; object-fit:contain; object-position:center; display:block; }
            .advx-single-top h2 { margin:0 0 8px; font-size:28px; line-height:1.2; color:#0f172a; }
            .advx-single-tags { margin-top:10px; }
            .advx-single-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px; }
            .advx-single-content-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
            .advx-single-panel { border:1px solid #e2e8f0; border-radius:12px; padding:12px; background:#f8fafc; }
            .advx-single-panel h3 { margin:0 0 10px; display:flex; align-items:center; gap:6px; color:#0f172a; font-size:16px; }
            .advx-single-panel h3 i { width:16px; height:16px; color:#0A2A8E; }
            .advx-panel-text { margin:0; color:#334155; line-height:1.65; white-space:pre-line; }
            .advx-kv-list { display:flex; flex-direction:column; gap:8px; }
            .advx-kv-row { display:flex; justify-content:space-between; gap:10px; border-bottom:1px dashed #cbd5e1; padding-bottom:6px; font-size:14px; color:#334155; }
            .advx-kv-row:last-child { border-bottom:none; padding-bottom:0; }
            .advx-kv-row span:first-child { color:#64748b; font-weight:700; }

            @media (max-width:960px) {
                .advx-layout { grid-template-columns:1fr; }
                .advx-sidebar { position:static; max-height:none; }
                .advx-lawyer-card { flex-direction:column; }
                .advx-contact-col { width:100%; }
                .advx-search-row { flex-direction:column; }
                .advx-search-row .advx-search-submit-desktop { display:none !important; }
                .advx-search-row .advx-search-submit-mobile { display:inline-flex !important; width:100%; min-height:46px; }
                .advx-search-row .advx-reset { min-height:46px; width:100%; }
                .advx-single-top { flex-direction:column; }
                .advx-single-grid { grid-template-columns:1fr; }
                .advx-single-content-grid { grid-template-columns:1fr; }
            }
        </style>
        <?php
    }

    private function render_scripts() {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;
        ?>
        <script src="https://unpkg.com/lucide@latest"></script>
        <script>
            if (window.lucide && typeof window.lucide.createIcons === 'function') {
                window.lucide.createIcons();
            }

            document.querySelectorAll('.advx-search-form').forEach(function (form) {
                form.addEventListener('submit', function () {
                    form.querySelectorAll('.advx-search-submit').forEach(function (btn) {
                        if (!btn.disabled) {
                            btn.disabled = true;
                            btn.classList.add('is-loading');
                        }
                    });
                });

                var resetBtn = form.querySelector('.advx-reset');
                if (resetBtn) {
                    resetBtn.addEventListener('click', function () {
                        form.querySelectorAll('input[type="text"]').forEach(function (input) {
                            input.value = '';
                        });
                        form.querySelectorAll('input[type="hidden"]').forEach(function (input) {
                            input.remove();
                        });
                    });
                }
            });
        </script>
        <?php
    }
}

register_activation_hook(__FILE__, ['AdvIndex_Lawyers_Board', 'activate']);
AdvIndex_Lawyers_Board::instance();

