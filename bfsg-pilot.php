<?php
/**
 * Plugin Name:       BFSG-Pilot
 * Plugin URI:        https://bfsg-pilot.de/bfsg-wordpress-woocommerce
 * Description:       WCAG 2.1 AA & BFSG accessibility scanner for WordPress with opt-in auto-fixes, media alt-text assistant, and accessibility statement generator.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            komputerkidz GmbH (BFSG-Pilot)
 * Author URI:        https://bfsg-pilot.de
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bfsg-pilot
 */
if (! defined('ABSPATH')) {
    exit;
}

define('BFSG_PILOT_VERSION', '1.4.0');
define('BFSG_PILOT_API_BASE', 'https://bfsg-pilot.de/api/v1');
define('BFSG_PILOT_OPTION_LAST_SCAN', 'bfsg_pilot_last_scan');
define('BFSG_PILOT_OPTION_AUTOFIXES', 'bfsg_pilot_autofixes');

final class BFSG_Pilot_Plugin
{
    /**
     * Singleton instance.
     *
     * @var self|null
     */
    private static $instance = null;

    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self;
        }

        return self::$instance;
    }

    private function __construct()
    {
        add_action('admin_menu', [$this, 'register_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('wp_dashboard_setup', [$this, 'register_dashboard_widget']);
        add_action('wp_ajax_bfsg_pilot_start_scan', [$this, 'ajax_start_scan']);
        add_action('wp_ajax_bfsg_pilot_poll_scan', [$this, 'ajax_poll_scan']);
        add_action('wp_ajax_bfsg_pilot_create_statement', [$this, 'ajax_create_statement_page']);
        add_action('wp_ajax_bfsg_pilot_save_alt', [$this, 'ajax_save_attachment_alt']);
        add_action('admin_post_bfsg_pilot_save_autofixes', [$this, 'handle_save_autofixes']);
        add_filter('plugin_action_links_'.plugin_basename(__FILE__), [$this, 'add_plugin_action_links']);
        add_shortcode('bfsg_pilot_badge', [$this, 'render_badge_shortcode']);

        // Apply opt-in native WordPress accessibility auto-fixes on the frontend.
        $this->register_frontend_autofixes();
    }

    /**
     * Returns the saved opt-in auto-fix settings.
     *
     * @return array<string, bool>
     */
    private function get_autofixes()
    {
        $saved = get_option(BFSG_PILOT_OPTION_AUTOFIXES, []);
        if (! is_array($saved)) {
            $saved = [];
        }

        return [
            'skip_link' => ! empty($saved['skip_link']),
            'focus_outline' => ! empty($saved['focus_outline']),
            'underline_links' => ! empty($saved['underline_links']),
            'viewport_zoom' => ! empty($saved['viewport_zoom']),
        ];
    }

    /**
     * Hooks enabled opt-in accessibility fixes into WordPress frontend output.
     */
    private function register_frontend_autofixes()
    {
        if (is_admin()) {
            return;
        }

        $fixes = $this->get_autofixes();

        if ($fixes['skip_link']) {
            add_action('wp_body_open', [$this, 'output_skip_link'], 1);
        }

        if ($fixes['focus_outline'] || $fixes['underline_links'] || $fixes['skip_link']) {
            add_action('wp_enqueue_scripts', [$this, 'enqueue_accessibility_css'], 99);
        }

        if ($fixes['viewport_zoom']) {
            add_action('wp_head', [$this, 'output_viewport_zoom_fix'], 1);
        }
    }

    /**
     * Outputs an accessible skip-to-content link right after <body>.
     */
    public function output_skip_link()
    {
        echo '<a class="bfsg-pilot-skip-link" href="#main-content">'.esc_html__('Direkt zum Hauptinhalt springen', 'bfsg-pilot').'</a>';
    }

    /**
     * Enqueues minimal, clean inline CSS for enabled accessibility improvements.
     */
    public function enqueue_accessibility_css()
    {
        $fixes = $this->get_autofixes();
        $css = '';

        if ($fixes['skip_link']) {
            $css .= '.bfsg-pilot-skip-link{position:absolute;left:-9999px;top:8px;z-index:999999;background:#1e1b4b;color:#fff;padding:10px 16px;border-radius:6px;font-weight:700;text-decoration:none}.bfsg-pilot-skip-link:focus{left:8px}';
        }

        if ($fixes['focus_outline']) {
            $css .= 'a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,[tabindex]:focus-visible{outline:3px solid #4f46e5!important;outline-offset:2px!important}';
        }

        if ($fixes['underline_links']) {
            $css .= 'main p a,article p a,.entry-content p a{text-decoration:underline!important;text-underline-offset:2px}';
        }

        if ($css !== '') {
            wp_register_style('bfsg-pilot-a11y', false, [], BFSG_PILOT_VERSION);
            wp_enqueue_style('bfsg-pilot-a11y');
            wp_add_inline_style('bfsg-pilot-a11y', $css);
        }
    }

    /**
     * Ensures mobile users can zoom at least 200% (WCAG 1.4.4).
     */
    public function output_viewport_zoom_fix()
    {
        echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">'."\n";
    }

    /**
     * Adds a quick action link on the WordPress Plugins page.
     *
     * @param  array<int, string>  $links  Existing plugin action links.
     * @return array<int, string>
     */
    public function add_plugin_action_links($links)
    {
        $url = admin_url('tools.php?page=bfsg-pilot');
        array_unshift(
            $links,
            '<a href="'.esc_url($url).'">'.esc_html__('Scanner & Werkzeuge', 'bfsg-pilot').'</a>'
        );

        return $links;
    }

    /**
     * Registers the admin page under Tools -> BFSG-Pilot.
     */
    public function register_admin_menu()
    {
        add_management_page(
            __('BFSG-Pilot Barrierefreiheits-Scanner', 'bfsg-pilot'),
            __('BFSG-Pilot', 'bfsg-pilot'),
            'manage_options',
            'bfsg-pilot',
            [$this, 'render_admin_page']
        );
    }

    /**
     * Enqueues admin CSS and JavaScript exclusively on the BFSG-Pilot tools page.
     *
     * @param  string  $hook_suffix  The current admin page hook suffix.
     */
    public function enqueue_admin_assets($hook_suffix)
    {
        if ($hook_suffix !== 'tools_page_bfsg-pilot') {
            return;
        }

        wp_enqueue_style(
            'bfsg-pilot-admin',
            plugins_url('assets/admin.css', __FILE__),
            [],
            BFSG_PILOT_VERSION
        );

        wp_enqueue_script(
            'bfsg-pilot-admin',
            plugins_url('assets/admin.js', __FILE__),
            [],
            BFSG_PILOT_VERSION,
            true
        );

        wp_localize_script(
            'bfsg-pilot-admin',
            'bfsgPilotAdmin',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('bfsg_pilot_ajax'),
                'i18n' => [
                    'timeout' => __('Die Prüfung dauert länger als erwartet. Bitte lade die Seite in wenigen Sekunden neu.', 'bfsg-pilot'),
                    'pollFailed' => __('Statusabfrage fehlgeschlagen.', 'bfsg-pilot'),
                    'running' => __('Prüfung läuft', 'bfsg-pilot'),
                    'autoResult' => __('Ergebnis erscheint automatisch…', 'bfsg-pilot'),
                    'pollConnectionError' => __('Verbindungsfehler beim Abrufen des Prüfergebnisses.', 'bfsg-pilot'),
                    'starting' => __('Starte Barrierefreiheits-Prüfung auf bfsg-pilot.de…', 'bfsg-pilot'),
                    'startFailed' => __('Scan konnte nicht gestartet werden.', 'bfsg-pilot'),
                    'scanning' => __('Deine Website wird auf Desktop & Smartphone geprüft (ca. 10–20 Sekunden)…', 'bfsg-pilot'),
                    'connectionError' => __('Keine Verbindung zu bfsg-pilot.de möglich.', 'bfsg-pilot'),
                    'checkingUnlock' => __('Prüfe aktuellen Freischaltungs-Status bei bfsg-pilot.de…', 'bfsg-pilot'),
                    'statementFailed' => __('Seite konnte nicht erstellt werden.', 'bfsg-pilot'),
                    'draftCreated' => __('Entwurf erstellt!', 'bfsg-pilot'),
                    'editStatement' => __('Seite /barrierefreiheit jetzt bearbeiten →', 'bfsg-pilot'),
                    'saved' => __('Gespeichert!', 'bfsg-pilot'),
                    'saveError' => __('Fehler beim Speichern', 'bfsg-pilot'),
                    'copied' => __('Kopiert!', 'bfsg-pilot'),
                ],
            ]
        );
    }

    /**
     * Registers the WordPress Dashboard summary widget.
     */
    public function register_dashboard_widget()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'bfsg_pilot_dashboard_widget',
            __('BFSG-Pilot – Barrierefreiheits-Status', 'bfsg-pilot'),
            [$this, 'render_dashboard_widget']
        );
    }

    /**
     * Renders the WP Dashboard widget.
     */
    public function render_dashboard_widget()
    {
        $last_scan = get_option(BFSG_PILOT_OPTION_LAST_SCAN, []);
        $page_url = admin_url('tools.php?page=bfsg-pilot');

        if (empty($last_scan) || ! isset($last_scan['score'])) {
            echo '<p>'.esc_html__('Deine Website wurde noch nicht auf Barrierefreiheit (BFSG / WCAG 2.1 AA) geprüft.', 'bfsg-pilot').'</p>';
            echo '<p><a class="button button-primary" href="'.esc_url($page_url).'">'.esc_html__('Jetzt kostenlos prüfen', 'bfsg-pilot').'</a></p>';

            return;
        }

        $score = (int) $last_scan['score'];
        $color = $score >= 90 ? '#059669' : ($score >= 70 ? '#d97706' : '#dc2626');
        $report_url = isset($last_scan['links']['report_url']) ? $last_scan['links']['report_url'] : 'https://bfsg-pilot.de';

        echo '<div style="display:flex;align-items:center;gap:16px;margin-bottom:12px;">';
        echo '<div style="font-size:30px;font-weight:800;line-height:1;color:'.esc_attr($color).';">'.esc_html($score).'<span style="font-size:14px;color:#64748b;">/100</span></div>';
        echo '<div>';
        echo '<strong>'.esc_html(isset($last_scan['score_label']) ? $last_scan['score_label'] : '').'</strong><br>';
        echo '<span style="color:#64748b;font-size:12px;">';
        echo esc_html(
            sprintf(
                /* translators: 1: critical count, 2: serious count */
                __('Kritisch: %1$d | Schwerwiegend: %2$d', 'bfsg-pilot'),
                (int) (isset($last_scan['critical_count']) ? $last_scan['critical_count'] : 0),
                (int) (isset($last_scan['serious_count']) ? $last_scan['serious_count'] : 0)
            )
        );
        echo '</span></div></div>';

        echo '<p style="display:flex;gap:8px;flex-wrap:wrap;margin:0;">';
        echo '<a class="button button-primary" href="'.esc_url($page_url).'">'.esc_html__('Details & Auto-Fixes', 'bfsg-pilot').'</a>';
        echo '<a class="button" target="_blank" rel="noopener noreferrer" href="'.esc_url($report_url).'">'.esc_html__('Bericht öffnen', 'bfsg-pilot').'</a>';
        echo '</p>';
    }

    /**
     * Handles saving the opt-in WordPress Auto-Fix checkboxes.
     */
    public function handle_save_autofixes()
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Keine Berechtigung.', 'bfsg-pilot'));
        }

        check_admin_referer('bfsg_pilot_autofixes_save', 'bfsg_pilot_autofixes_nonce');

        $settings = [
            'skip_link' => ! empty($_POST['skip_link']),
            'focus_outline' => ! empty($_POST['focus_outline']),
            'underline_links' => ! empty($_POST['underline_links']),
            'viewport_zoom' => ! empty($_POST['viewport_zoom']),
        ];

        update_option(BFSG_PILOT_OPTION_AUTOFIXES, $settings, false);

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => 'bfsg-pilot',
                    'tab' => 'autofixes',
                    'updated' => '1',
                ],
                admin_url('tools.php')
            )
        );
        exit;
    }

    /**
     * Queries WordPress Media Library images missing an alt text.
     *
     * @return array<int, WP_Post>
     */
    private function get_images_missing_alt($limit = 20)
    {
        return get_posts(
            [
                'post_type' => 'attachment',
                'post_mime_type' => 'image',
                'post_status' => 'inherit',
                'posts_per_page' => (int) $limit,
                'orderby' => 'date',
                'order' => 'DESC',
                'meta_query' => [
                    'relation' => 'OR',
                    [
                        'key' => '_wp_attachment_image_alt',
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key' => '_wp_attachment_image_alt',
                        'value' => '',
                        'compare' => '=',
                    ],
                ],
            ]
        );
    }

    /**
     * Renders the main Tools -> BFSG-Pilot admin page with modern tabs.
     */
    public function render_admin_page()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $site_url = home_url('/');
        $last_scan = get_option(BFSG_PILOT_OPTION_LAST_SCAN, []);
        $is_unlocked = ! empty($last_scan['is_unlocked']);
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
        if (! in_array($active_tab, ['overview', 'autofixes', 'media', 'statement'], true)) {
            $active_tab = 'overview';
        }

        $missing_alt_images = $this->get_images_missing_alt(25);
        $missing_alt_count = count($missing_alt_images);
        ?>
		<div class="bfsg-wrap">
			<div class="bfsg-hero">
				<div>
					<div style="margin-bottom:8px;">
						<span class="bfsg-pill <?php echo $is_unlocked ? 'bfsg-pill-pro' : 'bfsg-pill-free'; ?>">
							<?php echo $is_unlocked ? esc_html__('Pro Freigeschaltet', 'bfsg-pilot') : esc_html__('Kostenlose Version', 'bfsg-pilot'); ?>
						</span>
					</div>
					<h1><?php esc_html_e('BFSG-Pilot für WordPress', 'bfsg-pilot'); ?></h1>
					<p><?php esc_html_e('Prüfe deine Website auf Barrierefreiheit (BFSG / WCAG 2.1 AA), korrigiere typische WordPress-Barrieren direkt hier und erstelle deine Seite /barrierefreiheit.', 'bfsg-pilot'); ?></p>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
					<button type="button" id="bfsg-pilot-start-btn" class="button bfsg-btn-primary">
						<?php esc_html_e('Website jetzt prüfen', 'bfsg-pilot'); ?>
					</button>
					<?php if (! empty($last_scan['id'])) { ?>
						<button type="button" id="bfsg-pilot-refresh-btn" class="button bfsg-btn-secondary" data-scan-id="<?php echo esc_attr((string) $last_scan['id']); ?>">
							<?php esc_html_e('Freischaltung prüfen', 'bfsg-pilot'); ?>
						</button>
					<?php } ?>
				</div>
			</div>

			<div id="bfsg-pilot-status" style="display:none;margin-top:14px;padding:14px 16px;border-radius:10px;background:#eef2ff;border:1px solid #c7d2fe;color:#312e81;font-size:13px;">
				<span class="spinner is-active" style="float:none;margin:0 8px 0 0;"></span>
				<span id="bfsg-pilot-status-text"><?php esc_html_e('Deine Website wird gerade geprüft (ca. 10–20 Sekunden)…', 'bfsg-pilot'); ?></span>
			</div>
			<div id="bfsg-pilot-error" style="display:none;margin-top:14px;padding:12px 16px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:13px;"></div>

			<nav class="bfsg-tabs" aria-label="BFSG-Pilot Bereiche">
				<a class="bfsg-tab <?php echo $active_tab === 'overview' ? 'active' : ''; ?>" href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=overview')); ?>">
					<?php esc_html_e('Übersicht & Scan', 'bfsg-pilot'); ?>
				</a>
				<a class="bfsg-tab <?php echo $active_tab === 'autofixes' ? 'active' : ''; ?>" href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=autofixes')); ?>">
					<?php esc_html_e('WordPress Auto-Fixes', 'bfsg-pilot'); ?>
				</a>
				<a class="bfsg-tab <?php echo $active_tab === 'media' ? 'active' : ''; ?>" href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=media')); ?>">
					<?php esc_html_e('Mediathek Alt-Texte', 'bfsg-pilot'); ?>
					<span class="bfsg-badge-count"><?php echo esc_html($missing_alt_count); ?></span>
				</a>
				<a class="bfsg-tab <?php echo $active_tab === 'statement' ? 'active' : ''; ?>" href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=statement')); ?>">
					<?php esc_html_e('Erklärung & Siegel', 'bfsg-pilot'); ?>
				</a>
			</nav>

			<?php if ($active_tab === 'overview') { ?>
				<?php $this->render_results_markup($last_scan, $site_url); ?>
			<?php } elseif ($active_tab === 'autofixes') { ?>
				<?php $this->render_autofixes_tab(); ?>
			<?php } elseif ($active_tab === 'media') { ?>
				<?php $this->render_media_alt_tab($missing_alt_images); ?>
			<?php } else { ?>
				<?php $this->render_statement_and_badge_tab($last_scan); ?>
			<?php } ?>
		</div>
		<?php
    }

    /**
     * Renders Tab 1: Overview & Scan Results.
     *
     * @param  array<string, mixed>  $scan  Scan payload.
     * @param  string  $site_url  Home URL.
     */
    private function render_results_markup($scan, $site_url)
    {
        if (empty($scan) || ! isset($scan['score'])) {
            echo '<div class="bfsg-card" style="text-align:center;padding:36px 24px;">';
            echo '<h2 style="margin-top:0;">'.esc_html__('Bereit für deinen ersten BFSG-Check?', 'bfsg-pilot').'</h2>';
            echo '<p style="color:#475569;max-width:520px;margin:0 auto 14px auto;">'.esc_html(
                sprintf(
                    /* translators: %s: site home URL */
                    __('Klicke oben rechts auf „Website jetzt prüfen“, um %s kostenlos auf Desktop und Smartphone zu testen.', 'bfsg-pilot'),
                    $site_url
                )
            ).'</p>';
            echo '</div>';

            return;
        }

        $score = (int) $scan['score'];
        $color = $score >= 90 ? '#059669' : ($score >= 70 ? '#d97706' : '#dc2626');
        $is_unlocked = ! empty($scan['is_unlocked']);
        $report_url = isset($scan['links']['report_url']) ? $scan['links']['report_url'] : 'https://bfsg-pilot.de';
        $pdf_url = isset($scan['links']['pdf_download_url']) ? $scan['links']['pdf_download_url'] : $report_url;
        $top_issues = isset($scan['top_issues']) && is_array($scan['top_issues']) ? $scan['top_issues'] : [];
        $review_items = isset($scan['review_items']) && is_array($scan['review_items']) ? $scan['review_items'] : [];
        $review_count = (int) (isset($scan['review_needed_count']) ? $scan['review_needed_count'] : count($review_items));
        $total_issues = (int) (isset($scan['total_issues_count']) ? $scan['total_issues_count'] : 0);
        $locked_issues = $is_unlocked ? 0 : (int) (isset($scan['locked_issues_count']) ? $scan['locked_issues_count'] : max(0, $total_issues - 3));
        ?>
		<div class="bfsg-card">
			<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:20px;border-bottom:1px solid #e2e8f0;padding-bottom:18px;margin-bottom:18px;">
				<div style="display:flex;align-items:center;gap:18px;">
					<div style="position:relative;width:82px;height:82px;flex-shrink:0;">
						<svg viewBox="0 0 36 36" style="width:100%;height:100%;transform:rotate(-90deg);">
							<path stroke="#e2e8f0" stroke-width="3.5" fill="none" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
							<path stroke="<?php echo esc_attr($color); ?>" stroke-width="3.5" stroke-dasharray="<?php echo esc_attr($score); ?>, 100" stroke-linecap="round" fill="none" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"/>
						</svg>
						<div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;">
							<span style="font-size:22px;font-weight:900;color:#0f172a;line-height:1;"><?php echo esc_html($score); ?></span>
							<span style="font-size:10px;color:#64748b;font-weight:700;">/100</span>
						</div>
					</div>
					<div>
						<div style="font-size:11px;text-transform:uppercase;color:#64748b;font-weight:700;"><?php echo esc_html($is_unlocked ? __('BFSG-Score (Pro Vollversion)', 'bfsg-pilot') : __('BFSG-Score (Kostenlose Vorschau)', 'bfsg-pilot')); ?></div>
						<div style="font-size:16px;font-weight:800;color:<?php echo esc_attr($color); ?>;margin:3px 0;">
							<?php echo esc_html(isset($scan['score_label']) ? $scan['score_label'] : ''); ?>
						</div>
						<div style="font-size:12px;color:#64748b;"><?php echo esc_html($site_url); ?></div>
					</div>
				</div>

				<div style="display:flex;flex-wrap:wrap;gap:8px;">
					<a href="<?php echo esc_url($report_url); ?>" target="_blank" rel="noopener noreferrer" class="button bfsg-btn-primary">
						<?php echo esc_html($is_unlocked ? __('Vollständigen Bericht öffnen', 'bfsg-pilot') : __('Top-3-Lösungen kostenlos ansehen', 'bfsg-pilot')); ?>
					</a>
					<a href="<?php echo esc_url($pdf_url); ?>" target="_blank" rel="noopener noreferrer" class="button bfsg-btn-secondary">
						<?php echo esc_html($is_unlocked ? __('PDF-Bericht herunterladen', 'bfsg-pilot') : __('PDF-Vorschau (Kostenlos)', 'bfsg-pilot')); ?>
					</a>
				</div>
			</div>

			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:20px;">
				<div style="padding:12px 14px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;">
					<div style="font-size:11px;font-weight:700;color:#b91c1c;"><?php esc_html_e('Kritisch', 'bfsg-pilot'); ?></div>
					<div style="font-size:24px;font-weight:800;color:#0f172a;"><?php echo esc_html((int) (isset($scan['critical_count']) ? $scan['critical_count'] : 0)); ?></div>
				</div>
				<div style="padding:12px 14px;border-radius:10px;background:#fff7ed;border:1px solid #fed7aa;">
					<div style="font-size:11px;font-weight:700;color:#c2410c;"><?php esc_html_e('Schwerwiegend', 'bfsg-pilot'); ?></div>
					<div style="font-size:24px;font-weight:800;color:#0f172a;"><?php echo esc_html((int) (isset($scan['serious_count']) ? $scan['serious_count'] : 0)); ?></div>
				</div>
				<div style="padding:12px 14px;border-radius:10px;background:#fefce8;border:1px solid #fef08a;">
					<div style="font-size:11px;font-weight:700;color:#a16207;"><?php esc_html_e('Mittel', 'bfsg-pilot'); ?></div>
					<div style="font-size:24px;font-weight:800;color:#0f172a;"><?php echo esc_html((int) (isset($scan['moderate_count']) ? $scan['moderate_count'] : 0)); ?></div>
				</div>
				<div style="padding:12px 14px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
					<div style="font-size:11px;font-weight:700;color:#475569;"><?php esc_html_e('Gering', 'bfsg-pilot'); ?></div>
					<div style="font-size:24px;font-weight:800;color:#0f172a;"><?php echo esc_html((int) (isset($scan['minor_count']) ? $scan['minor_count'] : 0)); ?></div>
				</div>
			</div>

			<?php if ($is_unlocked && ! empty($scan['master_ai_prompt'])) { ?>
				<div style="margin-bottom:20px;padding:16px;border-radius:10px;background:#eef2ff;border:1px solid #c7d2fe;">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px;">
						<strong style="color:#1e1b4b;font-size:14px;"><?php esc_html_e('Master-KI-Prompt: Alle Barrieren auf einmal beheben', 'bfsg-pilot'); ?></strong>
						<button type="button" id="bfsg-copy-master-prompt" class="button bfsg-btn-primary"><?php esc_html_e('Master-Prompt kopieren', 'bfsg-pilot'); ?></button>
					</div>
					<textarea id="bfsg-master-prompt-text" readonly rows="4" style="width:100%;font-family:monospace;font-size:11px;border-radius:6px;"><?php echo esc_textarea((string) $scan['master_ai_prompt']); ?></textarea>
				</div>
			<?php } ?>

			<?php if (! empty($top_issues)) { ?>
				<h3 style="margin:0 0 12px 0;font-size:15px;">
					<?php echo esc_html($is_unlocked ? __('Alle gefundenen Fehler-Kategorien & Lösungen', 'bfsg-pilot') : __('Wichtigste Fehler-Kategorien (Kostenlose Vorschau)', 'bfsg-pilot')); ?>
				</h3>
				<?php foreach ($top_issues as $issue) { ?>
					<div style="padding:14px 16px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:10px;background:#f8fafc;">
						<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
							<div style="font-weight:700;color:#0f172a;font-size:14px;">
								[<?php echo esc_html(isset($issue['impact_label']) ? $issue['impact_label'] : ''); ?>]
								<?php echo esc_html(isset($issue['rule_title_de']) ? $issue['rule_title_de'] : ''); ?>
							</div>
							<div style="display:flex;gap:6px;align-items:center;">
								<?php if (! empty($issue['occurrences']) && (int) $issue['occurrences'] > 1) { ?>
									<span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;background:#eef2ff;color:#4338ca;">
										<?php echo esc_html((int) $issue['occurrences']); ?>&times; gefunden
									</span>
								<?php } ?>
								<?php if (isset($issue['rule_id']) && in_array($issue['rule_id'], ['image-alt', 'bfsg-suspicious-alt-text'], true)) { ?>
									<a href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=media')); ?>" style="font-size:12px;font-weight:700;color:#4f46e5;">
										<?php esc_html_e('Direkt in Mediathek beheben &rarr;', 'bfsg-pilot'); ?>
									</a>
								<?php } elseif (isset($issue['rule_id']) && $issue['rule_id'] === 'bfsg-accessibility-statement') { ?>
									<a href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=statement')); ?>" style="font-size:12px;font-weight:700;color:#4f46e5;">
										<?php esc_html_e('Erklärung jetzt erstellen &rarr;', 'bfsg-pilot'); ?>
									</a>
								<?php } elseif (isset($issue['rule_id']) && $issue['rule_id'] === 'bfsg-keyboard-focus-visible') { ?>
									<a href="<?php echo esc_url(admin_url('tools.php?page=bfsg-pilot&tab=autofixes')); ?>" style="font-size:12px;font-weight:700;color:#4f46e5;">
										<?php esc_html_e('Fokus-Ring per Auto-Fix aktivieren &rarr;', 'bfsg-pilot'); ?>
									</a>
								<?php } ?>
							</div>
						</div>
						<p style="margin:0;font-size:13px;color:#334155;">
							<?php echo esc_html(isset($issue['explanation_de']) ? $issue['explanation_de'] : ''); ?>
						</p>
						<?php if ($is_unlocked && ! empty($issue['code_fix'])) { ?>
							<div class="bfsg-code bfsg-code-fix"><?php echo esc_html((string) $issue['code_fix']); ?></div>
						<?php } ?>
					</div>
				<?php } ?>
			<?php } ?>

			<?php if (! empty($review_items)) { ?>
				<div style="margin-top:16px;padding:16px 18px;border-radius:10px;background:#f0f9ff;border:1px solid #bae6fd;">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;">
						<strong style="color:#0c4a6e;font-size:14px;">
							<?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %d: review hints count */
                                    __('Prüfhinweise – manuelle Sichtprüfung empfohlen (%d)', 'bfsg-pilot'),
                                    $review_count
                                )
                            );
			    ?>
						</strong>
						<span style="font-size:11px;color:#0369a1;"><?php esc_html_e('Kein Punktabzug im Score', 'bfsg-pilot'); ?></span>
					</div>
					<?php foreach (array_slice($review_items, 0, 5) as $review) { ?>
						<div style="padding:10px 12px;border-radius:8px;background:#fff;border:1px solid #e0f2fe;margin-bottom:8px;">
							<div style="font-weight:700;color:#0f172a;font-size:13px;">
								<?php echo esc_html(isset($review['rule_title_de']) ? $review['rule_title_de'] : ''); ?>
								<?php if (! empty($review['occurrences'])) { ?>
									<span style="font-weight:600;color:#0284c7;">(<?php echo esc_html((int) $review['occurrences']); ?>&times;)</span>
								<?php } ?>
							</div>
							<p style="margin:4px 0 0 0;font-size:12px;color:#334155;">
								<?php echo esc_html(isset($review['explanation_de']) ? $review['explanation_de'] : ''); ?>
							</p>
						</div>
					<?php } ?>
				</div>
			<?php } ?>

			<?php
            $ai_deep_check = isset($scan['ai_deep_check']) && is_array($scan['ai_deep_check']) ? $scan['ai_deep_check'] : null;
        if (! empty($ai_deep_check)) {
            $deep_status = isset($ai_deep_check['status']) ? (string) $ai_deep_check['status'] : '';
            ?>
				<div style="margin-top:16px;padding:16px 18px;border-radius:10px;background:#eef2ff;border:1px solid #c7d2fe;">
					<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
						<strong style="color:#1e1b4b;font-size:14px;"><?php esc_html_e('KI-Tiefenprüfung (Anlage 3 BFSG, Alt-Texte & Semantik)', 'bfsg-pilot'); ?></strong>
						<span style="font-size:11px;font-weight:700;color:#4338ca;"><?php echo esc_html($deep_status === 'completed' ? __('Freigeschaltet', 'bfsg-pilot') : __('Im Komplett-Audit', 'bfsg-pilot')); ?></span>
					</div>
					<?php if ($deep_status === 'completed') { ?>
						<p style="margin:0 0 8px 0;font-size:12px;color:#334155;"><?php echo esc_html(isset($ai_deep_check['summary_de']) ? (string) $ai_deep_check['summary_de'] : ''); ?></p>
						<?php if (! empty($ai_deep_check['findings']) && is_array($ai_deep_check['findings'])) { ?>
							<?php foreach (array_slice($ai_deep_check['findings'], 0, 5) as $finding) { ?>
								<div style="padding:10px 12px;border-radius:8px;background:#fff;border:1px solid #e0e7ff;margin-bottom:8px;">
									<div style="font-weight:700;color:#0f172a;font-size:13px;"><?php echo esc_html(isset($finding['title_de']) ? (string) $finding['title_de'] : ''); ?></div>
									<p style="margin:4px 0 0 0;font-size:12px;color:#334155;"><?php echo esc_html(isset($finding['explanation_de']) ? (string) $finding['explanation_de'] : ''); ?></p>
									<?php if (! empty($finding['suggestion_de'])) { ?>
										<p style="margin:4px 0 0 0;font-size:12px;color:#047857;"><strong><?php esc_html_e('Vorschlag:', 'bfsg-pilot'); ?></strong> <?php echo esc_html((string) $finding['suggestion_de']); ?></p>
									<?php } ?>
								</div>
							<?php } ?>
						<?php } ?>
					<?php } else { ?>
						<p style="margin:0;font-size:12px;color:#334155;"><?php echo esc_html(isset($ai_deep_check['teaser_de']) ? (string) $ai_deep_check['teaser_de'] : ''); ?></p>
					<?php } ?>
				</div>
			<?php } ?>

			<?php
            $manual_checklist = isset($scan['manual_checklist']) && is_array($scan['manual_checklist']) ? $scan['manual_checklist'] : [];
        if (! empty($manual_checklist)) {
            ?>
				<details style="margin-top:16px;padding:14px 16px;border-radius:10px;background:#f8fafc;border:1px solid #cbd5e1;">
					<summary style="cursor:pointer;font-weight:700;color:#0f172a;font-size:14px;">
						<?php
                    echo esc_html(
                        sprintf(
                            /* translators: %d: manual checklist items count */
                            __('Rest-Checkliste für die letzten ~15–20 %% (%d manuelle Kurz-Checks)', 'bfsg-pilot'),
                            count($manual_checklist)
                        )
                    );
            ?>
					</summary>
					<div style="margin-top:12px;">
						<?php foreach ($manual_checklist as $check) { ?>
							<div style="padding:10px 12px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;margin-bottom:8px;">
								<div style="font-weight:700;color:#0f172a;font-size:13px;">
									&#9744; <?php echo esc_html(isset($check['title_de']) ? (string) $check['title_de'] : ''); ?>
									<span style="font-weight:500;color:#64748b;font-size:11px;">(<?php echo esc_html(isset($check['wcag']) ? (string) $check['wcag'] : ''); ?>)</span>
								</div>
								<p style="margin:4px 0 0 0;font-size:12px;color:#334155;"><?php echo esc_html(isset($check['how_to_test_de']) ? (string) $check['how_to_test_de'] : ''); ?></p>
							</div>
						<?php } ?>
					</div>
				</details>
			<?php } ?>

			<?php if ($locked_issues > 0) { ?>
				<div style="margin-top:18px;padding:20px 22px;border-radius:12px;background:linear-gradient(135deg,#eef2ff 0%,#f5f3ff 100%);border:1px solid #c7d2fe;">
					<div style="font-size:16px;font-weight:800;color:#1e1b4b;margin-bottom:6px;">
						<?php
                echo esc_html(
                    sprintf(
                        /* translators: %d: locked issues count */
                        __('Noch %d weitere Barrieren gefunden – Vollversion & komplettes PDF freischalten', 'bfsg-pilot'),
                        $locked_issues
                    )
                );
			    ?>
					</div>
					<p style="margin:0 0 14px 0;font-size:13px;color:#334155;line-height:1.55;">
						<?php esc_html_e('Nach der Freischaltung auf bfsg-pilot.de stehen dir alle Lösungen, der Master-KI-Prompt und das vollständige PDF auch direkt hier im WordPress-Plugin zur Verfügung (klicke danach einfach oben auf „Freischaltung prüfen“).', 'bfsg-pilot'); ?>
					</p>
					<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
						<a href="<?php echo esc_url($report_url); ?>" target="_blank" rel="noopener noreferrer" class="button bfsg-btn-primary">
							<?php esc_html_e('Komplett-Audit freischalten (29 € einmalig)', 'bfsg-pilot'); ?>
						</a>
						<a href="<?php echo esc_url($report_url); ?>" target="_blank" rel="noopener noreferrer" class="button bfsg-btn-secondary">
							<?php esc_html_e('Wöchentliches Monitoring (19 € / Monat)', 'bfsg-pilot'); ?>
						</a>
					</div>
				</div>
			<?php } ?>
		</div>
		<?php
    }

    /**
     * Renders Tab 2: Opt-in native WordPress Auto-Fixes.
     */
    private function render_autofixes_tab()
    {
        $fixes = $this->get_autofixes();
        $updated = ! empty($_GET['updated']);
        ?>
		<div class="bfsg-card">
			<h2 style="margin-top:0;"><?php esc_html_e('WordPress Auto-Fixes (mit deiner ausdrücklichen Freigabe)', 'bfsg-pilot'); ?></h2>
			<p style="font-size:13px;color:#475569;max-width:720px;">
				<?php esc_html_e('Aktiviere gezielt sichere, native Barrierefreiheits-Verbesserungen für dein WordPress-Frontend – komplett ohne schweres Overlay-Widget und ohne dein Design zu beschädigen.', 'bfsg-pilot'); ?>
			</p>

			<?php if ($updated) { ?>
				<div style="padding:10px 14px;border-radius:8px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:13px;margin-bottom:16px;">
					<?php esc_html_e('Auto-Fix-Einstellungen gespeichert! Starte am besten gleich einen neuen Scan, um den verbesserten Score zu sehen.', 'bfsg-pilot'); ?>
				</div>
			<?php } ?>

			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="bfsg_pilot_save_autofixes" />
				<?php wp_nonce_field('bfsg_pilot_autofixes_save', 'bfsg_pilot_autofixes_nonce'); ?>

				<div style="display:grid;gap:12px;margin:16px 0 20px 0;">
					<label style="display:flex;gap:12px;align-items:flex-start;padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer;">
						<input type="checkbox" name="skip_link" value="1" <?php checked($fixes['skip_link']); ?> style="margin-top:3px;" />
						<span>
							<strong style="display:block;color:#0f172a;"><?php esc_html_e('Tastatur-Sprunglink („Direkt zum Hauptinhalt springen“) aktivieren', 'bfsg-pilot'); ?></strong>
							<span style="font-size:12px;color:#475569;"><?php esc_html_e('Nur für Tastatur- und Screenreader-Nutzer sichtbar, behebt WCAG-Kriterium 2.4.1 (bypass).', 'bfsg-pilot'); ?></span>
						</span>
					</label>

					<label style="display:flex;gap:12px;align-items:flex-start;padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer;">
						<input type="checkbox" name="focus_outline" value="1" <?php checked($fixes['focus_outline']); ?> style="margin-top:3px;" />
						<span>
							<strong style="display:block;color:#0f172a;"><?php esc_html_e('Sichtbaren Tastatur-Fokus-Ring (:focus-visible) sicherstellen', 'bfsg-pilot'); ?></strong>
							<span style="font-size:12px;color:#475569;"><?php esc_html_e('Zeigt bei Tastaturnavigation einen klaren Fokusrahmen an, ohne Mausklicks optisch zu verändern.', 'bfsg-pilot'); ?></span>
						</span>
					</label>

					<label style="display:flex;gap:12px;align-items:flex-start;padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer;">
						<input type="checkbox" name="underline_links" value="1" <?php checked($fixes['underline_links']); ?> style="margin-top:3px;" />
						<span>
							<strong style="display:block;color:#0f172a;"><?php esc_html_e('Links im Fließtext automatisch unterstreichen', 'bfsg-pilot'); ?></strong>
							<span style="font-size:12px;color:#475569;"><?php esc_html_e('Behebt WCAG 1.4.1 (link-in-text-block), damit farbenblinde Nutzer Links sofort erkennen.', 'bfsg-pilot'); ?></span>
						</span>
					</label>

					<label style="display:flex;gap:12px;align-items:flex-start;padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer;">
						<input type="checkbox" name="viewport_zoom" value="1" <?php checked($fixes['viewport_zoom']); ?> style="margin-top:3px;" />
						<span>
							<strong style="display:block;color:#0f172a;"><?php esc_html_e('Zoom-Möglichkeit auf Smartphones freigeben', 'bfsg-pilot'); ?></strong>
							<span style="font-size:12px;color:#475569;"><?php esc_html_e('Stellt sicher, dass mobile Nutzer Inhalte auf mindestens 200 % vergrößern können (WCAG 1.4.4).', 'bfsg-pilot'); ?></span>
						</span>
					</label>
				</div>

				<button type="submit" class="button bfsg-btn-primary">
					<?php esc_html_e('Auto-Fixes speichern', 'bfsg-pilot'); ?>
				</button>
			</form>
		</div>
		<?php
    }

    /**
     * Renders Tab 3: WordPress Media Library Alt-Text Assistant.
     *
     * @param  array<int, WP_Post>  $images  Attachments without alt text.
     */
    private function render_media_alt_tab($images)
    {
        ?>
		<div class="bfsg-card">
			<h2 style="margin-top:0;"><?php esc_html_e('Mediathek Alt-Text-Assistent', 'bfsg-pilot'); ?></h2>
			<p style="font-size:13px;color:#475569;">
				<?php esc_html_e('Fehlende Bildbeschreibungen (alt-Texte) gehören zu den häufigsten BFSG-Verstößen. Hier kannst du fehlende Alt-Texte deiner WordPress-Mediathek direkt ergänzen oder das Bild in der Mediathek öffnen.', 'bfsg-pilot'); ?>
			</p>

			<?php if (empty($images)) { ?>
				<div style="padding:18px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-weight:600;">
					<?php esc_html_e('Super! Alle geprüften Bilder in deiner Mediathek haben bereits einen Alternativtext.', 'bfsg-pilot'); ?>
				</div>
			<?php } else { ?>
				<div style="display:grid;gap:12px;margin-top:16px;">
					<?php foreach ($images as $img) { ?>
						<?php
                        $thumb = wp_get_attachment_image_url($img->ID, 'thumbnail');
					    $edit_link = get_edit_post_link($img->ID);
					    $suggested = ucfirst(trim((string) preg_replace('/[-_]+/', ' ', $img->post_title)));
					    ?>
						<div style="display:flex;flex-wrap:wrap;align-items:center;gap:14px;padding:12px 14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;">
							<?php if ($thumb) { ?>
								<img src="<?php echo esc_url($thumb); ?>" alt="" style="width:54px;height:54px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;" />
							<?php } ?>
							<div style="flex:1;min-width:220px;">
								<div style="font-size:12px;font-weight:700;color:#0f172a;margin-bottom:6px;">
									<?php echo esc_html($img->post_title); ?>
									<?php if ($edit_link) { ?>
										&nbsp;&middot;&nbsp;<a href="<?php echo esc_url($edit_link); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('In Mediathek öffnen', 'bfsg-pilot'); ?></a>
									<?php } ?>
								</div>
								<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
									<input type="text" id="bfsg-alt-input-<?php echo esc_attr($img->ID); ?>" value="<?php echo esc_attr($suggested); ?>" placeholder="<?php esc_attr_e('Bildinhalt kurz beschreiben…', 'bfsg-pilot'); ?>" style="flex:1;min-width:200px;" />
									<button type="button" class="button bfsg-btn-primary bfsg-save-alt-btn" data-id="<?php echo esc_attr($img->ID); ?>">
										<?php esc_html_e('Alt-Text speichern', 'bfsg-pilot'); ?>
									</button>
									<span id="bfsg-alt-msg-<?php echo esc_attr($img->ID); ?>" style="font-size:12px;font-weight:700;"></span>
								</div>
							</div>
						</div>
					<?php } ?>
				</div>
			<?php } ?>
		</div>
		<?php
    }

    /**
     * Renders Tab 4: /barrierefreiheit Statement Generator & Status Badge.
     *
     * @param  array<string, mixed>  $scan  Scan payload.
     */
    private function render_statement_and_badge_tab($scan)
    {
        ?>
		<div class="bfsg-card">
			<h2 style="margin-top:0;"><?php esc_html_e('Gesetzliche Erklärung zur Barrierefreiheit (/barrierefreiheit)', 'bfsg-pilot'); ?></h2>
			<p style="font-size:13px;color:#475569;">
				<?php esc_html_e('Erstelle mit einem Klick den strukturierten Entwurf für deine Barrierefreiheitserklärung gemäß § 3 BFSG – automatisch befüllt mit dem aktuellen Prüfergebnis deiner Website.', 'bfsg-pilot'); ?>
			</p>
			<?php if (! empty($scan['statement_html'])) { ?>
				<button type="button" id="bfsg-pilot-create-statement-btn" class="button bfsg-btn-primary">
					<?php esc_html_e('Seite /barrierefreiheit als Entwurf anlegen', 'bfsg-pilot'); ?>
				</button>
				<div id="bfsg-pilot-statement-msg" style="margin-top:12px;font-size:13px;"></div>
			<?php } else { ?>
				<p style="font-size:13px;color:#b45309;font-weight:600;"><?php esc_html_e('Bitte starte oben rechts zuerst einen kostenlosen Scan, damit wir die Erklärung automatisch aus deinen Ergebnissen generieren können.', 'bfsg-pilot'); ?></p>
			<?php } ?>
		</div>

		<div class="bfsg-card">
			<h2 style="margin-top:0;"><?php esc_html_e('Live-Status-Siegel im Footer einbinden', 'bfsg-pilot'); ?></h2>
			<p style="font-size:13px;color:#475569;">
				<?php esc_html_e('Kopiere diesen Shortcode in deinen Footer oder auf deine Barrierefreiheits-Seite (leichtgewichtiges SVG-Siegel, 0 KB JavaScript):', 'bfsg-pilot'); ?>
			</p>
			<code style="display:inline-block;padding:8px 12px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;margin-bottom:14px;">[bfsg_pilot_badge]</code>
			<div style="margin-top:6px;">
				<div style="font-size:12px;color:#64748b;margin-bottom:6px;"><?php esc_html_e('Vorschau:', 'bfsg-pilot'); ?></div>
				<?php echo $this->render_badge_shortcode([]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>
			</div>
		</div>
		<?php
    }

    /**
     * AJAX handler: starts a new scan via BFSG-Pilot API.
     */
    public function ajax_start_scan()
    {
        check_ajax_referer('bfsg_pilot_ajax', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'bfsg-pilot')], 403);
        }

        $response = wp_remote_post(
            BFSG_PILOT_API_BASE.'/scan',
            [
                'timeout' => 20,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'body' => wp_json_encode(
                    [
                        'url' => home_url('/'),
                        'source' => 'wordpress-plugin-'.BFSG_PILOT_VERSION,
                    ]
                ),
            ]
        );

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()], 500);
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code >= 400 || ! is_array($data) || empty($data['id'])) {
            $msg = is_array($data) && ! empty($data['message'])
                ? (string) $data['message']
                : __('Scan konnte nicht gestartet werden (ist deine Website öffentlich erreichbar?).', 'bfsg-pilot');
            wp_send_json_error(['message' => $msg], $code >= 400 ? $code : 500);
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX handler: polls the scan status via BFSG-Pilot API.
     */
    public function ajax_poll_scan()
    {
        check_ajax_referer('bfsg_pilot_ajax', 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'bfsg-pilot')], 403);
        }

        $scan_id = isset($_POST['scan_id']) ? sanitize_text_field(wp_unslash($_POST['scan_id'])) : '';
        if (! preg_match('/^[a-f0-9-]{36}$/i', $scan_id)) {
            wp_send_json_error(['message' => __('Ungültige Scan-ID.', 'bfsg-pilot')], 422);
        }

        $response = wp_remote_get(
            BFSG_PILOT_API_BASE.'/scans/'.rawurlencode($scan_id),
            [
                'timeout' => 20,
                'headers' => ['Accept' => 'application/json'],
            ]
        );

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()], 500);
        }

        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($data)) {
            wp_send_json_error(['message' => __('Ungültige Antwort von bfsg-pilot.de.', 'bfsg-pilot')], 500);
        }

        if (! empty($data['finished']) && isset($data['score'])) {
            update_option(BFSG_PILOT_OPTION_LAST_SCAN, $data, false);
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX handler: saves an attachment's alt text directly from the Media Assistant tab.
     */
    public function ajax_save_attachment_alt()
    {
        check_ajax_referer('bfsg_pilot_ajax', 'nonce');

        $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;
        $alt_text = isset($_POST['alt_text']) ? sanitize_text_field(wp_unslash($_POST['alt_text'])) : '';

        if ($attachment_id <= 0 || ! current_user_can('edit_post', $attachment_id)) {
            wp_send_json_error(['message' => __('Keine Berechtigung.', 'bfsg-pilot')], 403);
        }

        update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);
        wp_send_json_success(['saved' => true]);
    }

    /**
     * AJAX handler: creates a draft /barrierefreiheit page from the scan statement HTML.
     */
    public function ajax_create_statement_page()
    {
        check_ajax_referer('bfsg_pilot_ajax', 'nonce');

        if (! current_user_can('publish_pages')) {
            wp_send_json_error(['message' => __('Keine Berechtigung zum Erstellen von Seiten.', 'bfsg-pilot')], 403);
        }

        $last_scan = get_option(BFSG_PILOT_OPTION_LAST_SCAN, []);
        if (empty($last_scan['statement_html'])) {
            wp_send_json_error(['message' => __('Bitte führe zuerst einen Scan durch.', 'bfsg-pilot')], 422);
        }

        $existing = get_page_by_path('barrierefreiheit');
        if ($existing instanceof WP_Post) {
            wp_send_json_success(
                [
                    'post_id' => $existing->ID,
                    'edit_url' => get_edit_post_link($existing->ID, 'raw'),
                ]
            );
        }

        $post_id = wp_insert_post(
            [
                'post_title' => __('Erklärung zur Barrierefreiheit', 'bfsg-pilot'),
                'post_name' => 'barrierefreiheit',
                'post_status' => 'draft',
                'post_type' => 'page',
                'post_content' => wp_kses_post((string) $last_scan['statement_html']),
            ],
            true
        );

        if (is_wp_error($post_id)) {
            wp_send_json_error(['message' => $post_id->get_error_message()], 500);
        }

        wp_send_json_success(
            [
                'post_id' => $post_id,
                'edit_url' => get_edit_post_link($post_id, 'raw'),
            ]
        );
    }

    /**
     * Renders the [bfsg_pilot_badge] shortcode.
     *
     * @param  array<string, string>  $atts  Shortcode attributes.
     * @return string
     */
    public function render_badge_shortcode($atts)
    {
        $atts = shortcode_atts(
            [
                'align' => 'left',
            ],
            $atts,
            'bfsg_pilot_badge'
        );

        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        if (empty($host)) {
            return '';
        }

        $last_scan = get_option(BFSG_PILOT_OPTION_LAST_SCAN, []);
        $score = isset($last_scan['score']) ? (int) $last_scan['score'] : 100;
        $badge_url = add_query_arg(
            ['score' => $score],
            'https://bfsg-pilot.de/badges/'.rawurlencode(strtolower($host)).'.svg'
        );

        $align = in_array($atts['align'], ['left', 'center', 'right'], true) ? $atts['align'] : 'left';

        return sprintf(
            '<div style="text-align:%1$s;"><a href="%2$s" target="_blank" rel="noopener noreferrer"><img src="%3$s" alt="%4$s" height="22" loading="lazy" decoding="async" /></a></div>',
            esc_attr($align),
            esc_url('https://bfsg-pilot.de'),
            esc_url($badge_url),
            esc_attr__('BFSG Barrierefreiheits-Score geprüft mit BFSG-Pilot', 'bfsg-pilot')
        );
    }
}

BFSG_Pilot_Plugin::instance();
