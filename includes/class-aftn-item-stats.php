<?php
/**
 * Estatísticas de acesso na página do item do Tainacan.
 *
 * Mostra, no fim da página de cada item publicado, quantas vezes ele foi
 * visto e de quais países vieram os acessos. Usa só os totais diários que a
 * contagem de acessos já guarda (sem IP, sem cookies). Pode ser ligado nas
 * Configurações ou posto em qualquer lugar com o shortcode
 * [repolens_item_stats].
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bloco de estatísticas do item.
 */
class AFTN_Item_Stats {

	const OPTION = 'aftn_item_stats';

	/**
	 * Se o bloco já foi mostrado nesta página (evita repetir).
	 *
	 * @var array
	 */
	private static $shown = array();

	/**
	 * Registra os ganchos.
	 */
	public static function init() {
		add_shortcode( 'repolens_item_stats', array( __CLASS__, 'shortcode' ) );
		// Depois do Tainacan (prioridade 10), que monta o conteúdo da página do item.
		add_filter( 'the_content', array( __CLASS__, 'append' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Ajustes, com valores padrão.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = (array) get_option( self::OPTION, array() );
		$s = wp_parse_args(
			$s,
			array(
				'enabled'   => 0,
				'countries' => 1,
				'period'    => 'all',
				'limit'     => 10,
				'cols'      => array(),
			)
		);
		return array(
			'cols'      => array_values( array_filter( array_map( 'absint', (array) $s['cols'] ) ) ),
			'enabled'   => (int) ! empty( $s['enabled'] ),
			'countries' => (int) ! empty( $s['countries'] ),
			'period'    => in_array( $s['period'], array( 'all', '365', '30' ), true ) ? $s['period'] : 'all',
			'limit'     => in_array( (int) $s['limit'], array( 5, 10, 20 ), true ) ? (int) $s['limit'] : 10,
		);
	}

	/**
	 * Grava os ajustes enviados pela tela de Configurações (nonce e permissão
	 * verificados em AFTN_Admin::save()).
	 *
	 * @param array $in Valores já higienizados.
	 */
	public static function save( array $in ) {
		update_option(
			self::OPTION,
			array(
				'enabled'   => ! empty( $in['enabled'] ) ? 1 : 0,
				'countries' => ! empty( $in['countries'] ) ? 1 : 0,
				'period'    => in_array( $in['period'] ?? '', array( 'all', '365', '30' ), true ) ? $in['period'] : 'all',
				'limit'     => in_array( (int) ( $in['limit'] ?? 10 ), array( 5, 10, 20 ), true ) ? (int) $in['limit'] : 10,
				'cols'      => array_values( array_filter( array_map( 'absint', (array) ( $in['cols'] ?? array() ) ) ) ),
			),
			false
		);
	}

	/**
	 * É um item publicado e público do Tainacan?
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public static function is_public_item( $post ) {
		return $post instanceof WP_Post
			&& 1 === preg_match( '/^tnc_col_\d+_item$/', $post->post_type )
			&& 'publish' === $post->post_status
			&& '' === $post->post_password;
	}

	/**
	 * A coleção do item está entre as escolhidas? Sem escolha, vale para todas.
	 *
	 * @param WP_Post $post Item.
	 * @param array   $s    Ajustes.
	 * @return bool
	 */
	public static function collection_allowed( $post, array $s ) {
		if ( ! $s['cols'] ) {
			return true;
		}
		return preg_match( '/^tnc_col_(\d+)_item$/', $post->post_type, $m ) && in_array( (int) $m[1], $s['cols'], true );
	}

	/**
	 * Acrescenta o bloco no fim da página do item.
	 *
	 * @param string $content Conteúdo.
	 * @return string
	 */
	public static function append( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$s = self::settings();
		if ( ! $s['enabled'] || ! get_option( 'aftn_enabled' ) ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || (int) get_queried_object_id() !== (int) $post->ID || ! self::is_public_item( $post ) ) {
			return $content;
		}
		/**
		 * Permite esconder o bloco em alguns itens ou coleções.
		 *
		 * @param bool    $show Mostrar o bloco.
		 * @param WP_Post $post Item.
		 */
		if ( ! self::collection_allowed( $post, $s ) || ! apply_filters( 'aftn_item_stats_show', true, $post ) ) {
			return $content;
		}
		return $content . self::render( $post->ID );
	}

	/**
	 * Shortcode [repolens_item_stats id="123" countries="1"].
	 *
	 * Sem id, usa o item da página atual.
	 *
	 * @param array|string $atts Atributos.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'        => 0,
				'countries' => '',
			),
			$atts,
			'repolens_item_stats'
		);
		if ( ! get_option( 'aftn_enabled' ) ) {
			return '';
		}
		$id   = absint( $atts['id'] ) ? absint( $atts['id'] ) : (int) get_the_ID();
		$post = get_post( $id );
		if ( ! self::is_public_item( $post ) ) {
			return '';
		}
		$countries = '' === $atts['countries'] ? null : in_array( strtolower( (string) $atts['countries'] ), array( '1', 'yes', 'sim', 'true' ), true );
		wp_enqueue_style( 'aftn-item-stats' );
		return self::render( $post->ID, $countries );
	}

	/**
	 * Carrega o estilo nas páginas de item (o shortcode também pede o estilo).
	 */
	public static function enqueue() {
		wp_register_style( 'aftn-item-stats', plugins_url( 'assets/item-stats.css', AFTN_FILE ), array(), AFTN_VERSION );
		$s = self::settings();
		if ( is_singular() && $s['enabled'] && get_option( 'aftn_enabled' ) && self::is_public_item( get_queried_object() ) && self::collection_allowed( get_queried_object(), $s ) ) {
			wp_enqueue_style( 'aftn-item-stats' );
		}
	}

	/**
	 * Totais do item no período: acessos, primeiro dia registrado e países.
	 *
	 * Fica em cache por uma hora (uma entrada por item visitado).
	 *
	 * @param int    $id     Item.
	 * @param string $period all, 365 ou 30.
	 * @return array{views:int,since:string,countries:array}
	 */
	public static function data( $id, $period ) {
		$id  = absint( $id );
		$key = AFTN_Cache::PREFIX . 'is_' . $id . '_' . $period;
		$hit = get_transient( $key );
		if ( is_array( $hit ) && isset( $hit['views'] ) ) {
			return $hit;
		}
		global $wpdb;
		$from = 'all' === $period ? '1000-01-01' : wp_date( 'Y-m-d', time() - ( (int) $period - 1 ) * DAY_IN_SECONDS );
		$vt   = AFTN_Tracking::views_table();
		$et   = AFTN_Tracking::events_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- tabelas próprias do plugin; resultado em cache por uma hora logo abaixo.
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(views),0) AS v, MIN(day) AS d FROM %i WHERE object_id = %d AND day >= %s', $vt, $id, $from ), ARRAY_A );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT label, SUM(n) AS n FROM %i WHERE object_id = %d AND event = 'country' AND day >= %s GROUP BY label ORDER BY n DESC", $et, $id, $from ), ARRAY_A );
		// phpcs:enable
		$countries = array();
		foreach ( (array) $rows as $r ) {
			$cc = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $r['label'] ) );
			// ZZ = país não identificado; não entra na lista.
			if ( 2 === strlen( $cc ) && 'ZZ' !== $cc ) {
				$countries[ $cc ] = (int) $r['n'];
			}
		}
		$out = array(
			'views'     => (int) ( $row['v'] ?? 0 ),
			'since'     => (string) ( $row['d'] ?? '' ),
			'countries' => $countries,
		);
		set_transient( $key, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * HTML do bloco.
	 *
	 * @param int       $id        Item.
	 * @param bool|null $countries Mostrar países (null = usar o ajuste).
	 * @return string
	 */
	public static function render( $id, $countries = null ) {
		$id = absint( $id );
		if ( isset( self::$shown[ $id ] ) ) {
			return '';
		}
		self::$shown[ $id ] = true;
		$s                  = self::settings();
		$countries          = null === $countries ? (bool) $s['countries'] : $countries;
		$d                  = self::data( $id, $s['period'] );

		if ( '30' === $s['period'] ) {
			$when = __( 'nos últimos 30 dias', 'repolens-analytics-for-tainacan' );
		} elseif ( '365' === $s['period'] ) {
			$when = __( 'nos últimos 12 meses', 'repolens-analytics-for-tainacan' );
		} elseif ( '' !== $d['since'] ) {
			/* translators: %s: data do primeiro acesso registrado */
			$when = sprintf( __( 'desde %s', 'repolens-analytics-for-tainacan' ), date_i18n( get_option( 'date_format' ), strtotime( $d['since'] ) ) );
		} else {
			$when = '';
		}

		$out  = '<aside class="aftn-item-stats" aria-label="' . esc_attr__( 'Estatísticas de acesso deste item', 'repolens-analytics-for-tainacan' ) . '">';
		$out .= '<h2 class="aftn-item-stats-title">' . esc_html__( 'Acessos a este item', 'repolens-analytics-for-tainacan' ) . '</h2>';
		if ( $d['views'] < 1 ) {
			$out .= '<p class="aftn-item-stats-empty">' . esc_html__( 'Ainda não há acessos registrados.', 'repolens-analytics-for-tainacan' ) . '</p></aside>';
			return wp_kses( $out, AFTN_Kses::allowed() );
		}
		$out .= '<p class="aftn-item-stats-total"><strong>' . esc_html( number_format_i18n( $d['views'] ) ) . '</strong> ';
		$out .= esc_html( _n( 'visualização', 'visualizações', $d['views'], 'repolens-analytics-for-tainacan' ) );
		$out .= '' !== $when ? ' <span>' . esc_html( $when ) . '</span>' : '';
		$out .= '</p>';

		if ( $countries && $d['countries'] ) {
			$list = array_slice( $d['countries'], 0, $s['limit'], true );
			$rest = count( $d['countries'] ) - count( $list );
			$out .= '<p class="aftn-item-stats-sub">' . esc_html(
				sprintf(
					/* translators: %s: número de países */
					_n( 'Acessos de %s país', 'Acessos de %s países', count( $d['countries'] ), 'repolens-analytics-for-tainacan' ),
					number_format_i18n( count( $d['countries'] ) )
				)
			) . '</p><ul class="aftn-item-stats-countries">';
			foreach ( $list as $cc => $n ) {
				$out .= '<li>' . AFTN_Geo::flag( $cc ) . '<span class="aftn-item-stats-country">' . esc_html( AFTN_Geo::name( $cc ) ) . '</span><span class="aftn-item-stats-n">' . esc_html( number_format_i18n( $n ) ) . '</span></li>';
			}
			$out .= '</ul>';
			if ( $rest > 0 ) {
				/* translators: %s: número de outros países */
				$out .= '<p class="aftn-item-stats-more">' . esc_html( sprintf( _n( 'e mais %s país', 'e mais %s países', $rest, 'repolens-analytics-for-tainacan' ), number_format_i18n( $rest ) ) ) . '</p>';
			}
		}
		$out .= '</aside>';
		return wp_kses( $out, AFTN_Kses::allowed() );
	}
}
