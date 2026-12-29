<?php
/**
 * Inicialização, instalação e atualização do esquema.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ponto de entrada do plugin.
 *
 * Até a versão 0.12 o plugin se chamava "Tainacan Analytics" e usava o
 * prefixo ta_. A 1.0 usa aftn_ e copia os dados antigos na primeira execução
 * (ver migrate_legacy()).
 */
class AFTN_Analytics {

	/**
	 * Registra todos os hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'upgrade' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_public_assets' ) );
		add_shortcode( 'repolens', array( 'AFTN_Dashboard', 'shortcode' ) );
		// Nome usado nas versões 1.0 e 1.1, mantido para páginas já publicadas.
		add_shortcode( 'analytics_for_tainacan', array( 'AFTN_Dashboard', 'shortcode' ) );
		// Páginas criadas com o plugin antigo continuam funcionando.
		if ( get_option( 'aftn_legacy_shortcode' ) && ! shortcode_exists( 'tainacan_analytics' ) ) {
			add_shortcode( 'tainacan_analytics', array( 'AFTN_Dashboard', 'shortcode' ) );
		}

		AFTN_Cache::init();
		AFTN_Admin::init();
		AFTN_Quality_Page::init();
		AFTN_Export::init();
		AFTN_Tracking::init();
		AFTN_Geo::init();
		AFTN_Item_Stats::init();
		AFTN_Term_Cleanup::init();
	}

	/**
	 * Capacidade exigida para criar e editar painéis.
	 *
	 * Pode ser alterada com o filtro `aftn_capability`, por exemplo para
	 * permitir que editores do acervo gerenciem painéis.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'aftn_capability', 'manage_options' );
	}

	/**
	 * Painéis salvos.
	 *
	 * @return array
	 */
	public static function panels() {
		$panels = (array) get_option( 'aftn_panels', array() );
		// Painéis de várias coleções ou de taxonomia usam uma coleção virtual,
		// registrada aqui para o resto da requisição.
		foreach ( $panels as $id => $p ) {
			if ( is_array( $p ) && AFTN_Group::is_group_panel( $p ) ) {
				$panels[ $id ]['collection'] = AFTN_Group::register( $p );
			}
		}
		return $panels;
	}

	/**
	 * Visualizações de um painel. Mantém compatibilidade com painéis da
	 * versão 0.2, que tinham um único gráfico no nível do painel.
	 *
	 * @param array $panel Painel.
	 * @return array
	 */
	public static function widgets( $panel ) {
		if ( ! empty( $panel['widgets'] ) && is_array( $panel['widgets'] ) ) {
			return $panel['widgets'];
		}
		return array(
			array(
				'field' => $panel['field'] ?? 0,
				'chart' => $panel['chart'] ?? 'bar',
				'color' => $panel['color'] ?? '#003366',
				'title' => '',
				'op'    => 'count',
			),
		);
	}

	/**
	 * Registra os arquivos públicos (carregados só quando o shortcode aparece).
	 */
	public static function register_public_assets() {
		wp_register_style( 'aftn-dashboard', plugins_url( 'assets/dashboard.css', AFTN_FILE ), array(), AFTN_VERSION );
		wp_register_script( 'aftn-dashboard', plugins_url( 'assets/dashboard.js', AFTN_FILE ), array(), AFTN_VERSION, true );
		wp_localize_script(
			'aftn-dashboard',
			'aftnDashboard',
			array(
				'png'      => __( 'Baixar gráfico PNG', 'repolens-analytics-for-tainacan' ),
				'pngError' => __( 'Não foi possível exportar este gráfico.', 'repolens-analytics-for-tainacan' ),
				'filterBy' => __( 'Filtrar por', 'repolens-analytics-for-tainacan' ),
			)
		);
		// Carrega no <head> quando o shortcode está no conteúdo; nos demais casos
		// (widgets, templates) o próprio shortcode enfileira os arquivos.
		$post = get_post();
		if ( is_singular() && $post && ( has_shortcode( (string) $post->post_content, 'repolens' ) || has_shortcode( (string) $post->post_content, 'analytics_for_tainacan' ) || has_shortcode( (string) $post->post_content, 'tainacan_analytics' ) ) ) {
			self::enqueue_public_assets();
		}
	}

	/**
	 * Enfileira os arquivos públicos.
	 */
	public static function enqueue_public_assets() {
		if ( ! wp_script_is( 'aftn-dashboard', 'registered' ) ) {
			self::register_public_assets();
		}
		wp_enqueue_style( 'aftn-dashboard' );
		wp_enqueue_script( 'aftn-dashboard' );
	}

	/**
	 * Cria as tabelas de acessos.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		self::migrate_legacy();
		$charset = $wpdb->get_charset_collate();
		$views   = $wpdb->prefix . 'aftn_views';
		$events  = $wpdb->prefix . 'aftn_events';
		// O dbDelta exige uma coluna por linha; em uma linha só (0.4.0) ele
		// interpretava mal as colunas e tentava ALTER TABLE inválidos.
		dbDelta(
			"CREATE TABLE $views (
  day date NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL,
  views bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,object_id,kind),
  KEY object_day (object_id,day)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE $events (
  day date NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  event varchar(20) NOT NULL,
  label varchar(190) NOT NULL DEFAULT '',
  n bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,object_id,event,label),
  KEY object_event (object_id,event,day)
) $charset;"
		);
	}

	/**
	 * Atualiza o esquema quando necessário.
	 *
	 * Esquema 3 (0.5.0): mesmas tabelas; remove os transients antigos `aftn2_`
	 * da função data(), que não é mais usada.
	 * Esquema 5 (1.2.0): índices por item, para as estatísticas na página do item.
	 */
	public static function upgrade() {
		if ( get_option( 'aftn_schema' ) === AFTN_SCHEMA ) {
			return;
		}
		self::install();
		update_option( 'aftn_schema', AFTN_SCHEMA );
	}

	/**
	 * Copia os dados do plugin antigo "Tainacan Analytics" (prefixo ta_), se
	 * existirem: painéis, ajustes, histórico de exclusões, acessos e a base de
	 * países. Os dados antigos não são apagados; somem quando o plugin antigo
	 * for excluído. Roda uma vez só.
	 */
	private static function migrate_legacy() {
		global $wpdb;
		if ( get_option( 'aftn_migrated' ) ) {
			return;
		}
		$found = false;
		foreach ( array( 'panels', 'enabled', 'remove_data', 'term_deletions', 'geo_settings', 'geo_info' ) as $key ) {
			$old = get_option( 'ta_' . $key, null );
			if ( null !== $old && null === get_option( 'aftn_' . $key, null ) ) {
				update_option( 'aftn_' . $key, $old, 'enabled' === $key );
				$found = true;
			}
		}
		foreach ( array( 'views', 'events', 'geo' ) as $table ) {
			$old = $wpdb->prefix . 'ta_' . $table;
			$new = $wpdb->prefix . 'aftn_' . $table;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- nomes de tabela fixos, com o prefixo do WordPress.
			if ( $old !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
				continue;
			}
			$exists = $new === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new ) ) );
			if ( $exists && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) > 0 ) {
				continue;
			}
			if ( ! $exists ) {
				$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i LIKE %i', $new, $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabelas próprias do plugin.
			}
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i SELECT * FROM %i', $new, $old ) );
			// phpcs:enable
			$found = true;
		}
		if ( $found ) {
			update_option( 'aftn_legacy_shortcode', 1, true );
			$geo = (array) get_option( 'aftn_geo_settings', array() );
			if ( ! empty( $geo['auto'] ) ) {
				AFTN_Geo::schedule( true );
			}
		}
		update_option( 'aftn_migrated', 1, false );
	}
}
