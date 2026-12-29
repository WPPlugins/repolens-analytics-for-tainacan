<?php
/**
 * Plugin Name:       RepoLens – Analytics for Tainacan
 * Description:       Dashboards, metadata quality reports, CSV exports and privacy-friendly visit statistics for Tainacan repositories.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  tainacan
 * Author:            Marília Augusta de Freitas
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       repolens-analytics-for-tainacan
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AFTN_VERSION', '1.2.0' );
define( 'AFTN_FILE', __FILE__ );
define( 'AFTN_DIR', __DIR__ . '/' );
define( 'AFTN_SCHEMA', '5' );

require_once AFTN_DIR . 'includes/class-aftn-kses.php';
require_once AFTN_DIR . 'includes/class-aftn-cache.php';
require_once AFTN_DIR . 'includes/class-aftn-source.php';
require_once AFTN_DIR . 'includes/class-aftn-group.php';
require_once AFTN_DIR . 'includes/class-aftn-engine.php';
require_once AFTN_DIR . 'includes/class-aftn-charts.php';
require_once AFTN_DIR . 'includes/class-aftn-style.php';
require_once AFTN_DIR . 'includes/class-aftn-dashboard.php';
require_once AFTN_DIR . 'includes/class-aftn-advisor.php';
require_once AFTN_DIR . 'includes/class-aftn-admin.php';
require_once AFTN_DIR . 'includes/class-aftn-tracking.php';
require_once AFTN_DIR . 'includes/class-aftn-geo.php';
require_once AFTN_DIR . 'includes/class-aftn-item-stats.php';
require_once AFTN_DIR . 'includes/class-aftn-term-cleanup.php';
require_once AFTN_DIR . 'includes/class-aftn-quality.php';
require_once AFTN_DIR . 'includes/class-aftn-quality-page.php';
require_once AFTN_DIR . 'includes/class-aftn-export.php';
require_once AFTN_DIR . 'includes/class-aftn-analytics.php';

register_activation_hook( __FILE__, array( 'AFTN_Analytics', 'install' ) );
AFTN_Analytics::init();
