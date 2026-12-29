<?php
/**
 * Coleta local de acessos (sem IP, sem cookies, respeitando Do Not Track).
 *
 * Comportamento igual ao da 0.4.0; só reorganizado.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coleta e relatório de acessos.
 */
class AFTN_Tracking {

	const BOT_UA = '/bot|crawler|spider|curl|wget|headless/i';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'tracker' ) );
		add_action( 'admin_post_aftn_traffic_csv', array( __CLASS__, 'csv' ) );
	}

	/**
	 * Tabela de visualizações.
	 *
	 * @return string
	 */
	public static function views_table() {
		global $wpdb;
		return $wpdb->prefix . 'aftn_views';
	}

	/**
	 * Tabela de eventos.
	 *
	 * @return string
	 */
	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . 'aftn_events';
	}

	/**
	 * Eventos e rótulos aceitos.
	 *
	 * @return array
	 */
	private static function allowed_events() {
		return array(
			'download' => array( 'Arquivo' ),
			'search'   => array( 'Busca realizada' ),
			'device'   => array( 'Tablet', 'Celular', 'Computador' ),
			'source'   => array( 'Direto', 'Interno', 'Busca', 'Social', 'Outros sites' ),
		);
	}

	/**
	 * Rotas REST públicas.
	 */
	public static function routes() {
		$id = array(
			'type'              => 'integer',
			'minimum'           => 0,
			'default'           => 0,
			'validate_callback' => 'rest_validate_request_arg',
			'sanitize_callback' => 'absint',
		);
		register_rest_route(
			'repolens-analytics-for-tainacan/v1',
			'/event',
			array(
				'methods'             => 'POST',
				// Rota pública de propósito: conta acessos de visitantes anônimos.
				// Aceita só eventos e rótulos da lista fixa (allowed_events).
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'event' ),
				'args'                => array(
					'id'    => $id,
					'event' => array(
						'type'              => 'string',
						'required'          => true,
						'enum'              => array_keys( self::allowed_events() ),
						'validate_callback' => 'rest_validate_request_arg',
					),
					'label' => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => 40,
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);
		register_rest_route(
			'repolens-analytics-for-tainacan/v1',
			'/view',
			array(
				'methods'             => 'POST',
				// Rota pública de propósito: conta visualizações de visitantes anônimos.
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'view' ),
				'args'                => array( 'id' => $id ),
			)
		);
	}

	/**
	 * Enfileira o script de coleta (rodapé, carregamento adiado).
	 */
	public static function tracker() {
		if ( ! get_option( 'aftn_enabled' ) || is_user_logged_in() || is_preview() || post_password_required() ) {
			return;
		}
		wp_enqueue_script(
			'aftn-tracker',
			plugins_url( 'assets/tracker.js', AFTN_FILE ),
			array(),
			AFTN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'aftn-tracker',
			'aftnTracker',
			array(
				'id'     => is_singular() ? (int) get_queried_object_id() : 0,
				'base'   => esc_url_raw( rest_url( 'repolens-analytics-for-tainacan/v1/' ) ),
				'search' => is_search() ? 1 : 0,
			)
		);
	}

	/**
	 * Recusa requisições de robôs ou de outra origem.
	 *
	 * @return int|null Código HTTP de recusa ou null quando aceita.
	 */
	private static function reject() {
		if ( ! get_option( 'aftn_enabled' ) || is_user_logged_in() ) {
			return 204;
		}
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( ! $ua || preg_match( self::BOT_UA, $ua ) ) {
			return 204;
		}
		if ( ! $origin || wp_parse_url( $origin, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return 403;
		}
		return null;
	}

	/**
	 * Valida o objeto acessado.
	 *
	 * @param int $id ID.
	 * @return \WP_Post|null|false Post, null para páginas de listagem, false se inválido.
	 */
	private static function target( $id ) {
		if ( ! $id ) {
			return null;
		}
		$p = get_post( $id );
		if ( ! $p || 'publish' !== $p->post_status || $p->post_password || ! is_post_type_viewable( $p->post_type ) ) {
			return false;
		}
		return $p;
	}

	/**
	 * Registra evento.
	 *
	 * @param \WP_REST_Request $req Requisição.
	 * @return \WP_REST_Response
	 */
	public static function event( $req ) {
		$code = self::reject();
		if ( $code ) {
			return new \WP_REST_Response( null, $code );
		}
		$event   = $req->get_param( 'event' );
		$label   = $req->get_param( 'label' );
		$allowed = self::allowed_events();
		if ( ! is_string( $event ) || ! isset( $allowed[ $event ] ) || ! in_array( $label, $allowed[ $event ], true ) ) {
			return new \WP_REST_Response( null, 400 );
		}
		$id = absint( $req->get_param( 'id' ) );
		if ( false === self::target( $id ) ) {
			return new \WP_REST_Response( null, 404 );
		}
		global $wpdb;
		$t = self::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day,object_id,event,label,n) VALUES (%s,%d,%s,%s,1) ON DUPLICATE KEY UPDATE n=n+1', $t, current_time( 'Y-m-d' ), $id, $event, $label ) );
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Registra visualização.
	 *
	 * @param \WP_REST_Request $req Requisição.
	 * @return \WP_REST_Response
	 */
	public static function view( $req ) {
		$code = self::reject();
		if ( $code ) {
			return new \WP_REST_Response( null, 403 === $code ? 403 : 204 );
		}
		$id = absint( $req->get_param( 'id' ) );
		$p  = self::target( $id );
		if ( false === $p ) {
			return new \WP_REST_Response( null, 404 );
		}
		$kind = $p ? ( 0 === strpos( $p->post_type, 'tnc_col_' ) ? 'item' : 'page' ) : 'archive';
		global $wpdb;
		$t = self::views_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day,object_id,kind,views) VALUES (%s,%d,%s,1) ON DUPLICATE KEY UPDATE views=views+1', $t, current_time( 'Y-m-d' ), $id, $kind ) );
		// País: descoberto a partir do IP nesta requisição; o IP não é gravado.
		$cc = AFTN_Geo::country();
		if ( '' !== $cc ) {
			$e = self::events_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (day,object_id,event,label,n) VALUES (%s,%d,'country',%s,1) ON DUPLICATE KEY UPDATE n=n+1", $e, current_time( 'Y-m-d' ), $id, $cc ) );
		}
		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Tipos de evento, com nome amigável.
	 *
	 * @return array
	 */
	private static function event_labels() {
		return array(
			'download' => __( 'Cliques em arquivos', 'repolens-analytics-for-tainacan' ),
			'search'   => __( 'Buscas WordPress', 'repolens-analytics-for-tainacan' ),
			'device'   => __( 'Dispositivos', 'repolens-analytics-for-tainacan' ),
			'source'   => __( 'Origem do tráfego', 'repolens-analytics-for-tainacan' ),
			'country'  => __( 'País', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Lista de países com bandeira, barra e porcentagem.
	 *
	 * @param array $countries Código => acessos (ordem decrescente).
	 * @return string
	 */
	private static function country_list( array $countries ) {
		$sum = max( 1, array_sum( $countries ) );
		$max = max( 1, max( $countries ) );
		$o   = '<ol class="aftn-countries">';
		foreach ( $countries as $cc => $n ) {
			$o .= '<li><span class="aftn-country-name">' . AFTN_Geo::flag( $cc ) . '<span>' . esc_html( AFTN_Geo::name( $cc ) ) . ( 'ZZ' !== $cc ? ' <small>' . esc_html( $cc ) . '</small>' : '' ) . '</span></span>'
				. '<span class="aftn-country-bar"><span style="width:' . esc_attr( round( 100 * $n / $max, 2 ) ) . '%"></span></span>'
				. '<b>' . esc_html( number_format_i18n( $n ) ) . '</b><em>' . esc_html( number_format_i18n( 100 * $n / $sum, 1 ) ) . '%</em></li>';
		}
		return $o . '</ol>';
	}

	/**
	 * Formulário para baixar os dados de acesso em CSV.
	 */
	private static function csv_form() {
		$today = current_time( 'Y-m-d' );
		$from  = gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) );
		echo '<div class="aftn-box"><div class="aftn-box-head"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span><div><h2>' . esc_html__( 'Baixar os dados de acesso', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Planilha (CSV) para abrir no Excel, LibreOffice ou Google Planilhas. Não contém IP nem dados de visitantes, só contagens.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aftn-q-form aftn-traffic-csv"><input type="hidden" name="action" value="aftn_traffic_csv">';
		wp_nonce_field( 'aftn_traffic_csv', '_wpnonce', false );
		echo '<label>' . esc_html__( 'O que baixar', 'repolens-analytics-for-tainacan' ) . '<select name="type">';
		foreach ( array(
			'days'      => __( 'Visualizações por dia', 'repolens-analytics-for-tainacan' ),
			'pages'     => __( 'Visualizações por página ou item', 'repolens-analytics-for-tainacan' ),
			'countries' => __( 'Acessos por país', 'repolens-analytics-for-tainacan' ),
			'events'    => __( 'Cliques, buscas, dispositivos e origem (por dia)', 'repolens-analytics-for-tainacan' ),
			'detail'    => __( 'Tudo detalhado: cada página em cada dia', 'repolens-analytics-for-tainacan' ),
		) as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $v ) . '</option>';
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'De', 'repolens-analytics-for-tainacan' ) . '<input type="date" name="from" value="' . esc_attr( $from ) . '" max="' . esc_attr( $today ) . '"></label>';
		echo '<label>' . esc_html__( 'Até', 'repolens-analytics-for-tainacan' ) . '<input type="date" name="to" value="' . esc_attr( $today ) . '" max="' . esc_attr( $today ) . '"></label>';
		echo '<label>' . esc_html__( 'Separador', 'repolens-analytics-for-tainacan' ) . '<select name="sep"><option value=";">' . esc_html__( 'Ponto e vírgula (Excel em português)', 'repolens-analytics-for-tainacan' ) . '</option><option value=",">' . esc_html__( 'Vírgula', 'repolens-analytics-for-tainacan' ) . '</option></select></label>';
		echo '<button class="button aftn-primary"><span class="dashicons dashicons-download" aria-hidden="true"></span> ' . esc_html__( 'Baixar CSV', 'repolens-analytics-for-tainacan' ) . '</button></form>';
		echo '<p class="aftn-hint">' . esc_html__( 'Atalhos de período:', 'repolens-analytics-for-tainacan' ) . ' ';
		$links = array();
		foreach ( array(
			7   => __( '7 dias', 'repolens-analytics-for-tainacan' ),
			30  => __( '30 dias', 'repolens-analytics-for-tainacan' ),
			90  => __( '90 dias', 'repolens-analytics-for-tainacan' ),
			365 => __( '12 meses', 'repolens-analytics-for-tainacan' ),
			0   => __( 'desde o início', 'repolens-analytics-for-tainacan' ),
		) as $d => $label ) {
			$links[] = '<a href="#" data-aftn-period="' . (int) $d . '">' . esc_html( $label ) . '</a>';
		}
		echo wp_kses( implode( ' · ', $links ) . '</p></div>', AFTN_Kses::allowed() );
	}

	/**
	 * Gera o CSV de acessos.
	 */
	public static function csv() {
		global $wpdb;
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_traffic_csv' );
		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'days';
		$today = current_time( 'Y-m-d' );
		$valid = function ( $d ) {
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) ) ? $d : '';
		};
		$from  = $valid( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '' );
		$to    = $valid( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' );
		$sep   = isset( $_GET['sep'] ) && ',' === sanitize_text_field( wp_unslash( $_GET['sep'] ) ) ? ',' : ';';
		$t     = self::views_table();
		$e     = self::events_table();
		if ( '' === $from ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
			$first = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', $t ) );
			$from  = $first ? $first : $today;
		}
		if ( '' === $to || $to > $today ) {
			$to = $today;
		}
		if ( $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
		$rows  = array();
		$pages = function ( $id ) {
			$id = (int) $id;
			if ( ! $id ) {
				return array( __( 'Listagens e arquivos', 'repolens-analytics-for-tainacan' ), '' );
			}
			$title = get_the_title( $id );
			return array( '' !== $title ? $title : '#' . $id, (string) get_permalink( $id ) );
		};
		$kinds = array(
			'item'    => __( 'Item do acervo', 'repolens-analytics-for-tainacan' ),
			'page'    => __( 'Página', 'repolens-analytics-for-tainacan' ),
			'archive' => __( 'Listagem', 'repolens-analytics-for-tainacan' ),
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		switch ( $type ) {
			case 'pages':
				$rows[] = array( __( 'ID', 'repolens-analytics-for-tainacan' ), __( 'Título', 'repolens-analytics-for-tainacan' ), __( 'Tipo', 'repolens-analytics-for-tainacan' ), __( 'Endereço', 'repolens-analytics-for-tainacan' ), __( 'Visualizações', 'repolens-analytics-for-tainacan' ) );
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, kind, SUM(views) n FROM %i WHERE day BETWEEN %s AND %s GROUP BY object_id, kind ORDER BY n DESC', $t, $from, $to ), ARRAY_A ) as $r ) {
					list( $title, $url ) = $pages( $r['object_id'] );
					$rows[]              = array( (int) $r['object_id'], $title, $kinds[ $r['kind'] ] ?? $r['kind'], $url, (int) $r['n'] );
				}
				break;
			case 'countries':
				$rows[] = array( __( 'Código', 'repolens-analytics-for-tainacan' ), __( 'País', 'repolens-analytics-for-tainacan' ), __( 'Acessos', 'repolens-analytics-for-tainacan' ), __( '% do total', 'repolens-analytics-for-tainacan' ) );
				$list   = (array) $wpdb->get_results( $wpdb->prepare( "SELECT label, SUM(n) n FROM %i WHERE event='country' AND day BETWEEN %s AND %s GROUP BY label ORDER BY n DESC", $e, $from, $to ), ARRAY_A );
				$sum    = max( 1, array_sum( array_map( 'intval', array_column( $list, 'n' ) ) ) );
				foreach ( $list as $r ) {
					$rows[] = array( $r['label'], AFTN_Geo::name( $r['label'] ), (int) $r['n'], number_format( 100 * $r['n'] / $sum, 1, ',' === $sep ? '.' : ',', '' ) );
				}
				break;
			case 'events':
				$labels = self::event_labels();
				$rows[] = array( __( 'Data', 'repolens-analytics-for-tainacan' ), __( 'Tipo', 'repolens-analytics-for-tainacan' ), __( 'Valor', 'repolens-analytics-for-tainacan' ), __( 'Quantidade', 'repolens-analytics-for-tainacan' ) );
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, event, label, SUM(n) n FROM %i WHERE day BETWEEN %s AND %s GROUP BY day, event, label ORDER BY day, event, n DESC', $e, $from, $to ), ARRAY_A ) as $r ) {
					$value  = 'country' === $r['event'] ? AFTN_Geo::name( $r['label'] ) . ' (' . $r['label'] . ')' : $r['label'];
					$rows[] = array( $r['day'], $labels[ $r['event'] ] ?? $r['event'], $value, (int) $r['n'] );
				}
				break;
			case 'detail':
				$rows[] = array( __( 'Data', 'repolens-analytics-for-tainacan' ), __( 'ID', 'repolens-analytics-for-tainacan' ), __( 'Título', 'repolens-analytics-for-tainacan' ), __( 'Tipo', 'repolens-analytics-for-tainacan' ), __( 'Endereço', 'repolens-analytics-for-tainacan' ), __( 'Visualizações', 'repolens-analytics-for-tainacan' ) );
				$cache  = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, object_id, kind, views FROM %i WHERE day BETWEEN %s AND %s ORDER BY day, views DESC', $t, $from, $to ), ARRAY_A ) as $r ) {
					$key = $r['object_id'];
					if ( ! isset( $cache[ $key ] ) ) {
						$cache[ $key ] = $pages( $r['object_id'] );
					}
					$rows[] = array( $r['day'], (int) $r['object_id'], $cache[ $key ][0], $kinds[ $r['kind'] ] ?? $r['kind'], $cache[ $key ][1], (int) $r['views'] );
				}
				break;
			default:
				$type   = 'days';
				$byday  = array_map( 'intval', array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(views) n FROM %i WHERE day BETWEEN %s AND %s GROUP BY day', $t, $from, $to ), ARRAY_A ), 'n', 'day' ) );
				$rows[] = array( __( 'Data', 'repolens-analytics-for-tainacan' ), __( 'Dia da semana', 'repolens-analytics-for-tainacan' ), __( 'Visualizações', 'repolens-analytics-for-tainacan' ) );
				for ( $d = strtotime( $from . ' 12:00:00' ), $end = strtotime( $to . ' 12:00:00' ); $d <= $end; $d += DAY_IN_SECONDS ) {
					$day    = gmdate( 'Y-m-d', $d );
					$rows[] = array( $day, wp_date( 'l', $d ), $byday[ $day ] ?? 0 );
				}
		}
		// phpcs:enable
		$slug = array(
			'days'      => 'por-dia',
			'pages'     => 'por-pagina',
			'countries' => 'por-pais',
			'events'    => 'eventos',
			'detail'    => 'detalhado',
		);
		$name = 'acessos-' . ( $slug[ $type ] ?? 'por-dia' ) . '-' . $from . '-a-' . $to . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$fp = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fwrite( $fp, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		foreach ( $rows as $row ) {
			foreach ( $row as &$cell ) {
				// Evita que o Excel interprete textos como fórmulas.
				if ( is_string( $cell ) && '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
					$cell = "'" . $cell;
				}
			}
			unset( $cell );
			fputcsv( $fp, $row, $sep, '"', '\\' );
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		exit;
	}

	/**
	 * Relatório de acessos no admin.
	 */
	public static function report() {
		global $wpdb;
		$t = self::views_table();
		$e = self::events_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$total   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i', $t ) );
		$last30  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i WHERE day>=DATE_SUB(CURDATE(),INTERVAL 29 DAY)', $t ) );
		$today_n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(views) FROM %i WHERE day=%s', $t, current_time( 'Y-m-d' ) ) );
		$crow    = $wpdb->get_results( $wpdb->prepare( "SELECT label, SUM(n) n FROM %i WHERE event='country' GROUP BY label ORDER BY n DESC", $e ), ARRAY_A );
		$ccount  = count(
			array_filter(
				array_column( $crow ? $crow : array(), 'label' ),
				function ( $c ) {
					return 'ZZ' !== $c;
				}
			)
		);

		echo '<div class="aftn-box aftn-monitor"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_save"><input type="hidden" name="settings" value="1"><input type="hidden" name="back" value="traffic">';
		if ( (int) get_option( 'aftn_remove_data', 0 ) ) {
			echo '<input type="hidden" name="remove_data" value="1">';
		}
		wp_nonce_field( 'aftn_save' );
		echo '<label class="aftn-switch"><input type="checkbox" name="enabled" data-aftn-autosubmit="1" ' . checked( (int) get_option( 'aftn_enabled', 0 ), 1, false ) . '><span aria-hidden="true"></span>' . esc_html__( 'Contar os acessos ao site', 'repolens-analytics-for-tainacan' ) . '</label><noscript><button class="button">' . esc_html__( 'Salvar', 'repolens-analytics-for-tainacan' ) . '</button></noscript></form></div>';

		echo '<div class="aftn-summary aftn-summary-4"><div><span>' . esc_html__( 'Visualizações (total)', 'repolens-analytics-for-tainacan' ) . '</span><b>' . esc_html( number_format_i18n( $total ) ) . '</b></div><div><span>' . esc_html__( 'Últimos 30 dias', 'repolens-analytics-for-tainacan' ) . '</span><b>' . esc_html( number_format_i18n( $last30 ) ) . '</b></div><div><span>' . esc_html__( 'Hoje', 'repolens-analytics-for-tainacan' ) . '</span><b>' . esc_html( number_format_i18n( $today_n ) ) . '</b></div><div><span>' . esc_html__( 'Países', 'repolens-analytics-for-tainacan' ) . '</span><b>' . esc_html( number_format_i18n( $ccount ) ) . '</b></div></div>';

		self::csv_form();

		echo '<div class="aftn-box">';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(views) n FROM %i WHERE day>=DATE_SUB(CURDATE(),INTERVAL 29 DAY) GROUP BY day ORDER BY day', $t ), ARRAY_A );
		$byday = array_map( 'intval', array_column( $rows ? $rows : array(), 'n', 'day' ) );
		// Todos os 30 dias, com zero nos dias sem acesso.
		$series = array();
		$today  = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp -- usado só para montar rótulos de data no fuso do site.
		for ( $i = 29; $i >= 0; $i-- ) {
			$day = gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS );
			$series[ wp_date( 'd/m', strtotime( $day . ' 12:00:00' ) ) ] = $byday[ $day ] ?? 0;
		}
		echo '<h2>' . esc_html__( 'Visualizações nos últimos 30 dias', 'repolens-analytics-for-tainacan' ) . '</h2>';
		echo wp_kses( AFTN_Charts::render( $series, 'column', '#187181', __( 'Visualizações por dia', 'repolens-analytics-for-tainacan' ) ), AFTN_Kses::allowed() );
		echo '</div>';

		// Países.
		echo '<div class="aftn-box" id="aftn-countries"><h2>' . esc_html__( 'Acessos por país', 'repolens-analytics-for-tainacan' ) . '</h2>';
		if ( $crow ) {
			$countries = array_map( 'intval', array_column( $crow, 'n', 'label' ) );
			echo wp_kses( self::country_list( array_slice( $countries, 0, 30, true ) ), AFTN_Kses::allowed() );
			if ( count( $countries ) > 30 ) {
				echo wp_kses( '<details><summary>' . esc_html( sprintf( /* translators: %s: número */ __( 'Ver os outros %s países', 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $countries ) - 30 ) ) ) . '</summary>' . self::country_list( array_slice( $countries, 30, null, true ) ) . '</details>', AFTN_Kses::allowed() );
			}
			/* translators: %s: número de países */
			echo '<p class="description">' . esc_html( sprintf( _n( '%s país identificado', '%s países identificados', $ccount, 'repolens-analytics-for-tainacan' ), number_format_i18n( $ccount ) ) ) . ' · ' . wp_kses_post( __( '<a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a>', 'repolens-analytics-for-tainacan' ) ) . ' · ' . esc_html__( 'Bandeiras: flag-icons (MIT)', 'repolens-analytics-for-tainacan' ) . '</p>';
			echo '<p class="description">' . esc_html__( 'Contados a partir da ativação da localização; acessos anteriores não têm país. "Não identificado": IP fora da base (rede interna, por exemplo).', 'repolens-analytics-for-tainacan' ) . '</p>';
		} elseif ( AFTN_Geo::available() ) {
			echo '<p>' . esc_html__( 'Localização ativa; os países aparecem aqui a partir dos próximos acessos.', 'repolens-analytics-for-tainacan' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Para ver o país de origem, importe a base de IP por país em', 'repolens-analytics-for-tainacan' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . AFTN_Admin::PAGE . '&tab=settings#aftn-geo' ) ) . '">' . esc_html__( 'Configurações', 'repolens-analytics-for-tainacan' ) . '</a>.</p>';
		}
		echo '</div>';

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT object_id, kind, SUM(views) n FROM %i GROUP BY object_id, kind ORDER BY n DESC LIMIT 20', $t ), ARRAY_A );
		$data = array();
		foreach ( $rows ? $rows : array() as $r ) {
			$name = $r['object_id'] ? get_the_title( (int) $r['object_id'] ) : __( 'Listagens e arquivos', 'repolens-analytics-for-tainacan' );
			$data[ ( $name ? $name : __( 'Arquivo', 'repolens-analytics-for-tainacan' ) ) . ' (#' . $r['object_id'] . ')' ] = (int) $r['n'];
		}
		echo wp_kses( '<div class="aftn-box"><h2>' . esc_html__( 'Páginas mais acessadas', 'repolens-analytics-for-tainacan' ) . '</h2>' . AFTN_Charts::render( $data, 'bar', '#187181' ) . '</div>', AFTN_Kses::allowed() );

		echo '<div class="aftn-q-grid">';
		foreach ( self::event_labels() as $event => $label ) {
			if ( 'country' === $event ) {
				continue;
			}
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT label, SUM(n) n FROM %i WHERE event=%s GROUP BY label ORDER BY n DESC LIMIT 30', $e, $event ), ARRAY_A );
			echo wp_kses( '<div class="aftn-box"><h2>' . esc_html( $label ) . '</h2>' . AFTN_Charts::render( array_map( 'intval', array_column( $rows ? $rows : array(), 'n', 'label' ) ), 'bar', '#187181' ) . '</div>', AFTN_Kses::allowed() );
		}
		echo '</div>';
		// phpcs:enable
		echo '<p class="aftn-hint">' . esc_html__( 'Cliques não comprovam downloads concluídos. A coleta não identifica visitantes únicos e não grava endereços IP: o país é obtido do IP no momento do acesso e o IP é descartado.', 'repolens-analytics-for-tainacan' ) . '</p>';
	}
}
