<?php
/**
 * Painel público (shortcode).
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Monta o painel. Os cálculos de cada visualização, as opções dos filtros e a
 * contagem de itens são guardados no AFTN_Cache; a parte que depende da URL
 * (formulário e links de filtro) é montada a cada visita.
 */
class AFTN_Dashboard {

	/**
	 * Shortcode [repolens id="..."] (e os nomes antigos [analytics_for_tainacan] e [tainacan_analytics]).
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$a      = shortcode_atts( array( 'id' => '' ), $atts );
		$panels = AFTN_Analytics::panels();
		if ( ! isset( $panels[ $a['id'] ] ) ) {
			return '';
		}
		AFTN_Analytics::enqueue_public_assets();
		try {
			return self::render( $panels[ $a['id'] ] );
		} catch ( \Throwable $e ) {
			return '<p>' . esc_html__( 'Painel temporariamente indisponível.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
	}

	/**
	 * Metadados usados como filtros globais (até 8, tipos suportados).
	 *
	 * @param array $p      Painel.
	 * @param array $fields Metadados da coleção.
	 * @return int[]
	 */
	public static function filters( array $p, array $fields ) {
		$list = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $p['filters'] ?? array( $p['filter'] ?? 0 ) ) ) ) ) );
		$list = array_values( array_intersect( $list, array_keys( $fields ) ) );
		return array_slice( array_values( array_filter( $list, array( 'AFTN_Source', 'supported' ) ) ), 0, 8 );
	}

	/**
	 * Coleções de que uma visualização depende (para a chave do cache).
	 *
	 * @param int   $cid Coleção do painel.
	 * @param array $w   Visualização.
	 * @return int[]
	 */
	public static function dependencies( $cid, array $w ) {
		$deps = array( $cid, absint( $w['target'] ?? 0 ) );
		foreach ( array( 'field', 'group', 'local' ) as $k ) {
			$deps[] = AFTN_Source::related_collection( absint( $w[ $k ] ?? 0 ) );
		}
		return $deps;
	}

	/**
	 * Opções de um filtro global: valor => itens, em ordem alfabética.
	 *
	 * @param int $cid Coleção.
	 * @param int $f   Metadado.
	 * @return array
	 */
	public static function filter_options( $cid, $f ) {
		return AFTN_Cache::remember(
			array( 'filter', $cid, $f ),
			array( $cid, AFTN_Source::related_collection( $f ) ),
			function () use ( $cid, $f ) {
				$opts = AFTN_Engine::categories( AFTN_Source::values( $cid, $f ), AFTN_Source::public_ids( $cid ) );
				uksort( $opts, array( 'AFTN_Engine', 'compare_labels' ) );
				return $opts;
			}
		);
	}

	/**
	 * Itens após os filtros ativos (calculado só quando algum resultado não
	 * está em cache).
	 *
	 * @param int   $cid    Coleção.
	 * @param array $active Metadado => valor.
	 * @return array
	 */
	private static function filtered_ids( $cid, array $active ) {
		static $memo = array();
		$key         = $cid . ':' . wp_json_encode( $active );
		if ( ! isset( $memo[ $key ] ) ) {
			$ids = AFTN_Source::public_ids( $cid );
			foreach ( $active as $f => $v ) {
				$ids = AFTN_Engine::subset( $ids, AFTN_Source::values( $cid, $f ), $v );
			}
			$memo[ $key ] = $ids;
		}
		return $memo[ $key ];
	}

	/**
	 * Lê um valor de filtro da URL. O valor ainda precisa coincidir com uma das
	 * opções existentes do filtro para ser aplicado.
	 *
	 * @param string $param Parâmetro.
	 * @return string
	 */
	private static function request_value( $param ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
		if ( ! isset( $_GET[ $param ] ) || ! is_string( $_GET[ $param ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
		$v = AFTN_Source::normalize( sanitize_text_field( wp_unslash( $_GET[ $param ] ) ) );
		return strlen( $v ) <= 2000 ? $v : '';
	}

	/**
	 * HTML do painel.
	 *
	 * @param array $p       Painel.
	 * @param bool  $preview Prévia do editor (sem filtros nem botão de impressão).
	 * @return string
	 */
	public static function render( array $p, $preview = false ) {
		$cid = AFTN_Group::cid_for( $p );
		if ( ! AFTN_Source::collection( $cid ) ) {
			return '<p>' . esc_html__( 'Coleção indisponível.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		$fields  = AFTN_Source::fields( $cid );
		$filters = self::filters( $p, $fields );
		$prefix  = 'aftn_f_' . substr( md5( wp_json_encode( $p ) ), 0, 10 ) . '_';
		$style   = AFTN_Style::get( $p );

		$out  = '<section class="aftn-dashboard ' . esc_attr( AFTN_Style::classes( $style ) ) . '" style="' . esc_attr( AFTN_Style::css_vars( $style ) ) . '" data-aftn-png="' . ( $style['show_png'] ? '1' : '0' ) . '">';
		$head = '';
		if ( $style['show_title'] && '' !== (string) ( $p['title'] ?? '' ) ) {
			$head .= '<h2>' . esc_html( $p['title'] ) . '</h2>';
		}
		$head .= ! empty( $p['description'] ) ? '<p>' . esc_html( $p['description'] ) . '</p>' : '';
		$print = ! $preview && $style['show_print'] ? '<button type="button" class="aftn-print">' . esc_html__( 'Imprimir / PDF', 'repolens-analytics-for-tainacan' ) . '</button>' : '';
		if ( '' !== $head || '' !== $print ) {
			$out .= '<div class="aftn-dash-head"><div>' . $head . '</div>' . $print . '</div>';
		}

		// Filtros globais.
		$active = array();
		if ( $filters && $preview ) {
			// Na prévia, só indica quais filtros o visitante verá.
			$out .= '<div class="aftn-preview-filters"><span>' . esc_html__( 'Filtros para os visitantes:', 'repolens-analytics-for-tainacan' ) . '</span>';
			foreach ( $filters as $f ) {
				$out .= '<em>' . esc_html( $fields[ $f ] ) . ' ▾</em>';
			}
			$out .= '</div>';
		} elseif ( $filters ) {
			$form = '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
			foreach ( array_slice( $_GET, 0, 20, true ) as $k => $v ) {
				$k = (string) $k;
				// Só parâmetros simples da página (ex.: page_id, p, lang) são repassados ao formulário.
				if ( ! is_string( $v ) || 0 === strpos( $k, $prefix ) || ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $k ) ) {
					continue;
				}
				$value = sanitize_text_field( wp_unslash( $v ) );
				$form .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $value ) . '">';
			}
			foreach ( $filters as $f ) {
				$param = $prefix . $f;
				try {
					$opts = self::filter_options( $cid, $f );
				} catch ( \Throwable $e ) {
					$opts = array();
				}
				$v      = self::request_value( $param );
				$lookup = array();
				foreach ( array_keys( $opts ) as $ok ) {
					$lookup[ AFTN_Source::normalize( sanitize_text_field( (string) $ok ) ) ] = (string) $ok;
				}
				if ( '' !== $v && isset( $lookup[ $v ] ) ) {
					$v            = $lookup[ $v ];
					$active[ $f ] = $v;
				} else {
					$v = '';
				}
				$form .= '<label>' . esc_html( $fields[ $f ] ) . '<select name="' . esc_attr( $param ) . '"><option value="">' . esc_html__( 'Todos', 'repolens-analytics-for-tainacan' ) . '</option>';
				$shown = array_slice( $opts, 0, 1000, true );
				foreach ( $shown as $k => $n ) {
					$form .= '<option value="' . esc_attr( $k ) . '" ' . selected( $v, (string) $k, false ) . '>' . esc_html( $k ) . '</option>';
				}
				if ( '' !== $v && ! array_key_exists( $v, $shown ) ) {
					$form .= '<option selected value="' . esc_attr( $v ) . '">' . esc_html( $v ) . '</option>';
				}
				$form .= '</select></label>';
			}
			$reset = remove_query_arg(
				array_map(
					function ( $f ) use ( $prefix ) {
						return $prefix . $f;
					},
					$filters
				)
			);
			$out  .= '<form method="get" class="aftn-filter-form">' . $form . '<button type="submit">' . esc_html__( 'Aplicar filtros', 'repolens-analytics-for-tainacan' ) . '</button><a class="aftn-reset" href="' . esc_url( $reset ) . '">' . esc_html__( 'Limpar', 'repolens-analytics-for-tainacan' ) . '</a></form>';
		}
		ksort( $active );

		try {
			$count_fn = function () use ( $cid, $active ) {
				return count( self::filtered_ids( $cid, $active ) );
			};
			$count    = $active
				? AFTN_Cache::remember_limited( $prefix . 'count', array( 'count', $cid, $active ), array( $cid ), $count_fn )
				: AFTN_Cache::remember( array( 'count', $cid ), array( $cid ), $count_fn );
			/* translators: %s: número de itens */
			$label = $active ? __( '%s itens publicados após filtros', 'repolens-analytics-for-tainacan' ) : __( '%s itens publicados', 'repolens-analytics-for-tainacan' );
			if ( $style['show_count'] || $active ) {
				$out .= '<p class="aftn-result-count">' . esc_html( sprintf( $label, number_format_i18n( $count ) ) ) . '</p>';
			}
		} catch ( \Throwable $e ) {
			$out .= '<p class="aftn-note">' . esc_html( $e->getMessage() ) . '</p>';
		}

		$out    .= '<div class="aftn-grid">';
		$palette = AFTN_Style::colors( $style );
		foreach ( AFTN_Analytics::widgets( $p ) as $i => $w ) {
			$out .= self::panel( $p, $w, $cid, $fields, $preview ? array() : $filters, $active, $prefix, $i, $palette );
		}
		$out .= '</div>' . ( $style['show_footnote'] ? '<small class="aftn-footnote">' . esc_html__( 'Dados públicos · contagem por categoria: itens distintos em cada categoria. Metadados múltiplos podem gerar totais superiores ao número de itens. Filtros: até 1.000 valores por campo.', 'repolens-analytics-for-tainacan' ) . '</small>' : '' ) . '</section>';
		return $out;
	}

	/**
	 * HTML de uma visualização.
	 *
	 * @param array  $p       Painel.
	 * @param array  $w       Visualização.
	 * @param int    $cid     Coleção.
	 * @param array  $fields  Metadados.
	 * @param int[]  $filters Filtros globais.
	 * @param array  $active  Filtros ativos.
	 * @param string $prefix  Prefixo dos parâmetros.
	 * @param int    $index   Posição no painel.
	 * @param array  $palette Cores da paleta.
	 * @return string
	 */
	private static function panel( array $p, array $w, $cid, array $fields, array $filters, array $active, $prefix, $index = 0, array $palette = array() ) {
		$f     = absint( $w['field'] ?? 0 );
		$chart = (string) ( $w['chart'] ?? 'bar' );
		$color = sanitize_hex_color( $w['color'] ?? '' ) ? sanitize_hex_color( $w['color'] ) : ( $palette ? $palette[0] : '#287d80' );
		$cats  = array();
		foreach ( (array) ( $w['cat_colors'] ?? array() ) as $k => $c ) {
			$c = sanitize_hex_color( (string) $c );
			if ( $c ) {
				$cats[ (string) $k ] = $c;
			}
		}
		AFTN_Charts::configure(
			array(
				'palette'    => $palette,
				'cat_colors' => $cats,
				'multi'      => ! empty( $w['multi'] ),
				'labels'     => ! empty( $w['labels'] ),
				'legend'     => in_array( $w['legend'] ?? '', array( 'pct', 'value', 'both' ), true ) ? $w['legend'] : 'pct',
			)
		);
		$name   = ! empty( $w['title'] ) ? $w['title'] : ( $fields[ $f ] ?? __( 'Total de itens', 'repolens-analytics-for-tainacan' ) );
		$width  = in_array( $w['width'] ?? 'half', array( 'quarter', 'third', 'half', 'wide', 'full' ), true ) ? ( $w['width'] ?? 'half' ) : 'half';
		$height = in_array( $w['height'] ?? 'auto', array( 'auto', 'compact', 'medium', 'large' ), true ) ? ( $w['height'] ?? 'auto' ) : 'auto';
		if ( 'fill' === $chart && empty( $w['title'] ) ) {
			$name = __( 'Preenchimento dos metadados', 'repolens-analytics-for-tainacan' );
		}
		$out = '<article class="aftn-panel aftn-width-' . esc_attr( $width ) . ' aftn-height-' . esc_attr( $height ) . '" data-aftn-widget="' . (int) $index . '"><h3>' . esc_html( $name ) . '</h3>';

		try {
			$widget_fn = function () use ( $cid, $w, $active, $fields ) {
				return AFTN_Engine::widget_result( $cid, $w, self::filtered_ids( $cid, $active ), $fields );
			};
			// Combinações de filtros escolhidas por visitantes ficam num cache limitado por gráfico.
			$r = $active
				? AFTN_Cache::remember_limited( $prefix . md5( wp_json_encode( $w ) ), array( 'widget', $cid, $w, $active ), self::dependencies( $cid, $w ), $widget_fn )
				: AFTN_Cache::remember( array( 'widget', $cid, $w ), self::dependencies( $cid, $w ), $widget_fn );

			if ( 'card' === $chart ) {
				$op       = (string) ( $w['op'] ?? 'count' );
				$labels   = array(
					'count'    => $f ? __( 'Itens com valor (sem duplicar)', 'repolens-analytics-for-tainacan' ) : __( 'Itens publicados', 'repolens-analytics-for-tainacan' ),
					'distinct' => __( 'Categorias distintas', 'repolens-analytics-for-tainacan' ),
					'sum'      => __( 'Soma dos valores numéricos', 'repolens-analytics-for-tainacan' ),
					'avg'      => __( 'Média dos valores numéricos', 'repolens-analytics-for-tainacan' ),
					'min'      => __( 'Menor valor numérico', 'repolens-analytics-for-tainacan' ),
					'max'      => __( 'Maior valor numérico', 'repolens-analytics-for-tainacan' ),
				);
				$metric   = $r['metric'];
				$decimals = ( is_float( $metric ) && floor( $metric ) !== $metric ) ? 2 : 0;
				$out     .= '<div class="aftn-kpi" style="color:' . esc_attr( $color ) . '">' . esc_html( number_format_i18n( $metric, $decimals ) ) . '</div><small>' . esc_html( $labels[ $op ] ?? __( 'Indicador', 'repolens-analytics-for-tainacan' ) ) . '</small>';
			} elseif ( in_array( $chart, AFTN_Engine::matrix_charts(), true ) ) {
				$out .= AFTN_Charts::matrix( $r['matrix'], $chart, $color, $name );
			} else {
				$plot = $r['shown'];
				if ( 'donut' === $chart && $r['total'] > count( $plot ) && $r['other'] > 0 ) {
					$other = __( 'Outras categorias (agrupadas)', 'repolens-analytics-for-tainacan' );
					while ( isset( $plot[ $other ] ) ) {
						$other .= '*';
					}
					$plot[ $other ] = $r['other'];
				}
				$out .= 'fill' === $chart ? AFTN_Charts::render( $plot, 'bar', $color, $name, '%' ) : AFTN_Charts::render( $plot, $chart, $color, $name );
				if ( in_array( $chart, array( 'tree', 'cloud', 'geo' ), true ) ) {
					$out .= '<details class="aftn-details"><summary>' . esc_html__( 'Ver dados', 'repolens-analytics-for-tainacan' ) . '</summary>' . AFTN_Charts::render( $r['shown'], 'table', $color ) . '</details>';
				}
				if ( $r['total'] > count( $r['shown'] ) ) {
					/* translators: 1: categorias exibidas, 2: total de categorias */
					$out .= '<p class="aftn-note">' . esc_html( sprintf( __( '%1$s de %2$s categorias exibidas.', 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $r['shown'] ) ), number_format_i18n( $r['total'] ) ) ) . '</p>';
				}
				$clickable = ! empty( $p['crossfilter'] ) && $f && in_array( $f, $filters, true ) && empty( $w['target'] ) && empty( $w['bin'] ) && empty( $w['merge'] );
				if ( $clickable ) {
					$out .= '<div class="aftn-click-filter" data-param="' . esc_attr( $prefix . $f ) . '"><small>' . esc_html__( 'Filtrar por categoria:', 'repolens-analytics-for-tainacan' ) . '</small>';
					foreach ( $r['shown'] as $k => $v ) {
						$out .= '<a href="' . esc_url( add_query_arg( $prefix . $f, rawurlencode( (string) $k ) ) ) . '" data-category="' . esc_attr( $k ) . '">' . esc_html( wp_html_excerpt( (string) $k, 35, '…' ) ) . '</a>';
					}
					$out .= '</div>';
				}
			}
		} catch ( \Throwable $e ) {
			$out .= '<p class="aftn-note">' . esc_html( $e->getMessage() ) . '</p>';
		}
		AFTN_Charts::reset();
		return $out . '</article>';
	}
}
