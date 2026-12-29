<?php
/**
 * Aparência do painel: paleta de cores, cartões e elementos visíveis.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Estilos do painel (chave "style" do painel salvo).
 */
class AFTN_Style {

	/**
	 * Paletas prontas: chave => [nome, cores].
	 *
	 * @return array
	 */
	public static function palettes() {
		return array(
			'tainacan'  => array( __( 'Tainacan', 'repolens-analytics-for-tainacan' ), array( '#187181', '#d59a2a', '#76c6cc', '#1d3968', '#a85c78', '#25a189', '#a06522', '#8796a8' ) ),
			'classico'  => array( __( 'Clássica (versões anteriores)', 'repolens-analytics-for-tainacan' ), array( '#278b87', '#d49b42', '#6479a8', '#a85c78', '#71964c', '#8796a8', '#ba7754' ) ),
			'azul'      => array( __( 'Azul institucional', 'repolens-analytics-for-tainacan' ), array( '#1d3968', '#3f6fb5', '#7aa6d8', '#0e7c86', '#e0a030', '#5d6d7e', '#a3c4e8', '#2c3e50' ) ),
			'terra'     => array( __( 'Terra', 'repolens-analytics-for-tainacan' ), array( '#8c5a3c', '#c58b4b', '#6b8e4e', '#d9b36c', '#4f6d6a', '#a0522d', '#b5a27a', '#5e4b3c' ) ),
			'vibrante'  => array( __( 'Vibrante', 'repolens-analytics-for-tainacan' ), array( '#2563eb', '#f97316', '#16a34a', '#db2777', '#9333ea', '#0891b2', '#ca8a04', '#dc2626' ) ),
			'acessivel' => array( __( 'Acessível para daltônicos', 'repolens-analytics-for-tainacan' ), array( '#0072b2', '#e69f00', '#009e73', '#cc79a7', '#56b4e9', '#d55e00', '#8a7a00', '#000000' ) ),
			'sobrio'    => array( __( 'Sóbria (cinzas)', 'repolens-analytics-for-tainacan' ), array( '#373839', '#187181', '#6b6d6e', '#9a9c9d', '#505253', '#c5c7c8', '#7f8182', '#a5a5a5' ) ),
			'pastel'    => array( __( 'Pastel', 'repolens-analytics-for-tainacan' ), array( '#6fa8b8', '#e8b07a', '#a7c49a', '#d79ab0', '#9fa8da', '#e3cd7d', '#88c5c0', '#c4a484' ) ),
			'custom'    => array( __( 'Minhas cores', 'repolens-analytics-for-tainacan' ), array() ),
		);
	}

	/**
	 * Valores padrão. Painéis salvos antes da 0.12 não têm "style" e usam a
	 * paleta clássica, para não mudarem de aparência.
	 *
	 * @param bool $legacy Painel sem estilo salvo.
	 * @return array
	 */
	public static function defaults( $legacy = false ) {
		return array(
			'palette'       => $legacy ? 'classico' : 'tainacan',
			'custom'        => array(),
			'layout'        => $legacy ? 'flow' : 'masonry',
			'cards'         => 'shadow',
			'corners'       => 'round',
			'gap'           => 'normal',
			'title_color'   => '',
			'kpi_size'      => 'normal',
			'show_title'    => true,
			'show_count'    => true,
			'show_footnote' => true,
			'show_print'    => true,
			'show_png'      => true,
			'show_data'     => true,
		);
	}

	/**
	 * Opções de cada escolha (para validação e para o editor).
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'layout'   => array(
				'masonry' => __( 'Encaixar (sem espaços vazios)', 'repolens-analytics-for-tainacan' ),
				'rows'    => __( 'Linhas com a mesma altura', 'repolens-analytics-for-tainacan' ),
				'flow'    => __( 'Livre (como antes)', 'repolens-analytics-for-tainacan' ),
			),
			'cards'    => array(
				'shadow' => __( 'Com sombra', 'repolens-analytics-for-tainacan' ),
				'border' => __( 'Só contorno', 'repolens-analytics-for-tainacan' ),
				'flat'   => __( 'Sem moldura', 'repolens-analytics-for-tainacan' ),
			),
			'corners'  => array(
				'round'  => __( 'Arredondados', 'repolens-analytics-for-tainacan' ),
				'soft'   => __( 'Pouco arredondados', 'repolens-analytics-for-tainacan' ),
				'square' => __( 'Retos', 'repolens-analytics-for-tainacan' ),
			),
			'gap'      => array(
				'compact' => __( 'Juntos', 'repolens-analytics-for-tainacan' ),
				'normal'  => __( 'Normal', 'repolens-analytics-for-tainacan' ),
				'wide'    => __( 'Afastados', 'repolens-analytics-for-tainacan' ),
			),
			'kpi_size' => array(
				'small'  => __( 'Pequeno', 'repolens-analytics-for-tainacan' ),
				'normal' => __( 'Normal', 'repolens-analytics-for-tainacan' ),
				'large'  => __( 'Grande', 'repolens-analytics-for-tainacan' ),
			),
		);
	}

	/**
	 * Valida o estilo vindo do editor.
	 *
	 * @param mixed $raw Estilo bruto.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw            = is_array( $raw ) ? $raw : array();
		$d              = self::defaults();
		$out            = array();
		$out['palette'] = isset( self::palettes()[ $raw['palette'] ?? '' ] ) ? (string) $raw['palette'] : $d['palette'];
		$out['custom']  = array();
		foreach ( array_slice( (array) ( $raw['custom'] ?? array() ), 0, 10 ) as $c ) {
			$c = sanitize_hex_color( (string) $c );
			if ( $c ) {
				$out['custom'][] = $c;
			}
		}
		if ( 'custom' === $out['palette'] && ! $out['custom'] ) {
			$out['palette'] = $d['palette'];
		}
		foreach ( self::choices() as $k => $opts ) {
			$out[ $k ] = isset( $opts[ $raw[ $k ] ?? '' ] ) ? (string) $raw[ $k ] : $d[ $k ];
		}
		$tc                 = sanitize_hex_color( (string) ( $raw['title_color'] ?? '' ) );
		$out['title_color'] = $tc ? $tc : '';
		foreach ( array( 'show_title', 'show_count', 'show_footnote', 'show_print', 'show_png', 'show_data' ) as $k ) {
			$out[ $k ] = array_key_exists( $k, $raw ) ? ! empty( $raw[ $k ] ) : $d[ $k ];
		}
		return $out;
	}

	/**
	 * Estilo efetivo do painel.
	 *
	 * @param array $p Painel.
	 * @return array
	 */
	public static function get( array $p ) {
		if ( empty( $p['style'] ) || ! is_array( $p['style'] ) ) {
			return self::defaults( true );
		}
		return array_merge( self::defaults(), $p['style'] );
	}

	/**
	 * Cores da paleta escolhida.
	 *
	 * @param array $s Estilo.
	 * @return string[]
	 */
	public static function colors( array $s ) {
		if ( 'custom' === ( $s['palette'] ?? '' ) && ! empty( $s['custom'] ) ) {
			return array_values( $s['custom'] );
		}
		$all = self::palettes();
		return $all[ $s['palette'] ?? 'tainacan' ][1] ?? $all['tainacan'][1];
	}

	/**
	 * Classes CSS do painel.
	 *
	 * @param array $s Estilo.
	 * @return string
	 */
	public static function classes( array $s ) {
		return 'aftn-layout-' . $s['layout'] . ' aftn-cards-' . $s['cards'] . ' aftn-corners-' . $s['corners'] . ' aftn-gap-' . $s['gap'] . ' aftn-kpi-' . $s['kpi_size'] . ( $s['show_data'] ? '' : ' aftn-hide-data' );
	}

	/**
	 * Variáveis CSS do painel.
	 *
	 * @param array $s Estilo.
	 * @return string
	 */
	public static function css_vars( array $s ) {
		$c   = self::colors( $s );
		$css = '--aftn-accent:' . $c[0] . ';';
		if ( $s['title_color'] ) {
			$css .= '--aftn-title:' . $s['title_color'] . ';';
		}
		return $css;
	}
}
