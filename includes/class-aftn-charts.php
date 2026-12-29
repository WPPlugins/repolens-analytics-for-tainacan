<?php
/**
 * Desenho dos gráficos em HTML/SVG, sem bibliotecas externas.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A marcação e as classes CSS são as mesmas da 0.4.0.
 */
class AFTN_Charts {

	const PALETTE = array( '#278b87', '#d49b42', '#6479a8', '#a85c78', '#71964c', '#8796a8', '#ba7754' );

	/**
	 * Opções da visualização em desenho (definidas pelo painel).
	 *
	 * @var array
	 */
	private static $opt = array();

	/**
	 * Define a paleta e as opções de cor da próxima visualização.
	 *
	 * @param array $opt palette (cores), cat_colors (categoria => cor), multi, labels, legend.
	 */
	public static function configure( array $opt ) {
		self::$opt = $opt;
	}

	/**
	 * Volta às opções padrão.
	 */
	public static function reset() {
		self::$opt = array();
	}

	/**
	 * Cores na ordem de uso: a cor principal e depois a paleta.
	 *
	 * @param string $base Cor principal.
	 * @return string[]
	 */
	private static function sequence( $base ) {
		$palette = ! empty( self::$opt['palette'] ) ? self::$opt['palette'] : self::PALETTE;
		return array_values( array_unique( array_merge( array( $base ), $palette ) ) );
	}

	/**
	 * Cor de uma categoria.
	 *
	 * @param string $k     Categoria.
	 * @param int    $i     Posição.
	 * @param string $base  Cor principal.
	 * @param bool   $multi  Uma cor por categoria mesmo sem a opção marcada.
	 * @param array  $legacy Cores fixas da paleta clássica (versões anteriores).
	 * @return string
	 */
	private static function pick( $k, $i, $base, $multi = false, array $legacy = array() ) {
		$map = self::$opt['cat_colors'] ?? array();
		if ( isset( $map[ (string) $k ] ) ) {
			return $map[ (string) $k ];
		}
		if ( ! $multi && empty( self::$opt['multi'] ) ) {
			return $base;
		}
		// Paleta clássica: mantém as cores exatas das versões anteriores.
		$seq = $legacy && ( empty( self::$opt['palette'] ) || self::PALETTE === self::$opt['palette'] ) ? array_merge( array( $base ), $legacy ) : self::sequence( $base );
		return $seq[ $i % count( $seq ) ];
	}

	/**
	 * Gráfico de uma série.
	 *
	 * @param array  $data  Categoria => valor.
	 * @param string $chart Tipo.
	 * @param string $color Cor.
	 * @param string $label Título para leitores de tela.
	 * @param string $suffix Sufixo dos valores (por exemplo, %).
	 * @return string
	 */
	public static function render( array $data, $chart, $color, $label = '', $suffix = '' ) {
		if ( ! $data ) {
			return '<p class="aftn-note">' . esc_html__( 'Sem dados disponíveis.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		$color = sanitize_hex_color( $color ) ? sanitize_hex_color( $color ) : '#287d80';
		switch ( $chart ) {
			case 'cloud':
				return self::cloud( $data, $color );
			case 'tree':
				return self::treemap( $data, $color );
			case 'geo':
				return self::geo( $data, $color, $label );
		}
		return self::basic( $data, $chart, $color, $label, $suffix );
	}

	/**
	 * Barras, colunas, linhas, rosca e tabela.
	 *
	 * @param array  $data  Dados.
	 * @param string $chart Tipo.
	 * @param string $color Cor.
	 * @param string $label Rótulo acessível.
	 * @param string $suffix Sufixo dos valores (por exemplo, %).
	 * @return string
	 */
	private static function basic( array $data, $chart, $color, $label, $suffix = '' ) {
		$max = max( 1, max( $data ) );
		$sum = max( 1, array_sum( $data ) );
		$o   = '<div class="aftn-chart" style="--aftn-color:' . esc_attr( $color ) . '">';

		if ( 'bar' === $chart ) {
			$i = 0;
			foreach ( $data as $k => $v ) {
				$c  = self::pick( $k, $i++, $color );
				$o .= '<div class="aftn-bar-row" data-aftn-category="' . esc_attr( $k ) . '" title="' . esc_attr( $k . ' — ' . $v ) . '">'
					. '<div class="aftn-bar-label">' . esc_html( $k ) . '</div>'
					. '<div class="aftn-bar-track"><span style="width:' . esc_attr( round( 100 * $v / $max, 3 ) ) . '%' . ( $c !== $color ? ';background:' . esc_attr( $c ) : '' ) . '"></span></div>'
					. '<b>' . esc_html( number_format_i18n( $v ) . $suffix ) . '</b></div>';
			}
			return $o . '</div>';
		}

		if ( 'line' === $chart || 'column' === $chart ) {
			$o .= self::series( $data, $chart, $color, $max, $label );
		}

		if ( 'donut' === $chart ) {
			$o .= self::donut( $data, $color, $sum );
		}

		$table = '<div class="aftn-scroll"><table class="aftn-data"><thead><tr><th>' . esc_html__( 'Categoria', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Valor', 'repolens-analytics-for-tainacan' ) . '</th></tr></thead><tbody>';
		foreach ( $data as $k => $v ) {
			$table .= '<tr><td>' . esc_html( $k ) . '</td><td>' . esc_html( number_format_i18n( $v ) . $suffix ) . '</td></tr>';
		}
		$table .= '</tbody></table></div>';

		if ( 'table' === $chart ) {
			return $o . $table . '</div>';
		}
		return $o . '<details class="aftn-details"><summary>' . esc_html__( 'Ver dados', 'repolens-analytics-for-tainacan' ) . '</summary>' . $table . '</details></div>';
	}

	/**
	 * Série em SVG (linhas ou colunas).
	 *
	 * @param array  $data  Dados.
	 * @param string $chart line|column.
	 * @param string $color Cor.
	 * @param float  $max   Maior valor.
	 * @param string $label Rótulo acessível.
	 * @return string
	 */
	private static function series( array $data, $chart, $color, $max, $label ) {
		$n = count( $data );
		// Muitas categorias: colunas mais estreitas, para o gráfico não ficar
		// largo demais e o texto ilegível depois de reduzido.
		$width = max( 600, $n * ( $n > 20 ? 26 : 42 ) + 65 );
		$step  = ( $width - 70 ) / max( 1, $n );
		$aria  = '' !== $label ? $label : __( 'Série de valores', 'repolens-analytics-for-tainacan' );
		$max   = self::nice_max( $max );
		$o     = '<div class="aftn-scroll"><svg class="aftn-series" viewBox="0 0 ' . $width . ' 255" style="min-width:' . min( $width, 420 ) . 'px" role="img" aria-label="' . esc_attr( $aria ) . '">';
		for ( $j = 0; $j <= 4; $j++ ) {
			$y  = 200 - $j * 43;
			$o .= '<line x1="48" x2="' . ( $width - 12 ) . '" y1="' . $y . '" y2="' . $y . '" stroke="#dce3ea"/>'
				. '<text x="43" y="' . ( $y + 4 ) . '" text-anchor="end" font-size="10">' . esc_html( number_format_i18n( $max * $j / 4, 0 ) ) . '</text>';
		}
		$pts   = array();
		$marks = '';
		$every = max( 1, (int) ceil( $n / 12 ) );
		$i     = 0;
		foreach ( $data as $k => $v ) {
			$x     = round( 50 + $step * ( $i + .5 ), 2 );
			$y     = round( 200 - 172 * $v / $max, 2 );
			$pts[] = "$x,$y";
			$title = '<title>' . esc_html( $k . ' — ' . number_format_i18n( $v ) ) . '</title>';
			$c     = self::pick( $k, $i, $color );
			if ( 'line' === $chart ) {
				$marks .= '<circle data-aftn-category="' . esc_attr( $k ) . '" cx="' . $x . '" cy="' . $y . '" r="4" fill="' . esc_attr( $c ) . '">' . $title . '</circle>';
			} else {
				$marks .= '<rect data-aftn-category="' . esc_attr( $k ) . '" x="' . round( $x - $step * .32, 2 ) . '" y="' . $y . '" width="' . round( $step * .64, 2 ) . '" height="' . round( 200 - $y, 2 ) . '" rx="3" fill="' . esc_attr( $c ) . '">' . $title . '</rect>';
			}
			if ( ! empty( self::$opt['labels'] ) && $v ) {
				$marks .= '<text class="aftn-value-label" x="' . $x . '" y="' . round( $y - 5, 2 ) . '" font-size="10" text-anchor="middle">' . esc_html( number_format_i18n( $v ) ) . '</text>';
			}
			if ( 0 === $i % $every ) {
				$marks .= '<text x="' . $x . '" y="216" font-size="10" text-anchor="end" transform="rotate(-35 ' . $x . ' 216)">' . esc_html( wp_html_excerpt( (string) $k, 16, '…' ) ) . '</text>';
			}
			++$i;
		}
		if ( 'line' === $chart ) {
			$o .= '<polyline points="' . esc_attr( implode( ' ', $pts ) ) . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="3"/>';
		}
		return $o . $marks . '</svg></div>';
	}

	/**
	 * Topo "redondo" do eixo, para que as quatro divisões sejam números
	 * inteiros e redondos.
	 *
	 * @param float $max Maior valor.
	 * @return float
	 */
	private static function nice_max( $max ) {
		if ( $max <= 4 ) {
			return 4;
		}
		$raw  = $max / 4;
		$pow  = pow( 10, floor( log10( $raw ) ) );
		$step = $pow;
		foreach ( array( 1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10 ) as $m ) {
			if ( $m * $pow >= $raw ) {
				$step = $m * $pow;
				break;
			}
		}
		// Divisões sempre inteiras (contagens).
		return ceil( $step ) * 4;
	}

	/**
	 * Rosca em CSS.
	 *
	 * @param array  $data  Dados.
	 * @param string $color Cor.
	 * @param float  $sum   Total.
	 * @return string
	 */
	private static function donut( array $data, $color, $sum ) {
		$stops  = array();
		$legend = '';
		$pos    = 0;
		$i      = 0;
		$mode   = self::$opt['legend'] ?? 'pct';
		foreach ( $data as $k => $v ) {
			$c       = self::pick( $k, $i++, $color, true );
			$end     = $pos + 100 * $v / $sum;
			$stops[] = $c . ' ' . round( $pos, 3 ) . '% ' . round( $end, 3 ) . '%';
			$pos     = $end;
			$pct     = number_format_i18n( 100 * $v / $sum, 1 ) . '%';
			$num     = number_format_i18n( $v );
			$shown   = 'value' === $mode ? $num : ( 'both' === $mode ? $num . ' (' . $pct . ')' : $pct );
			$legend .= '<div class="aftn-legend" data-aftn-category="' . esc_attr( $k ) . '"><i style="background:' . esc_attr( $c ) . '"></i><span>' . esc_html( $k ) . '</span><b>' . esc_html( $shown ) . '</b></div>';
		}
		return '<div class="aftn-donut" style="background:conic-gradient(' . esc_attr( implode( ',', $stops ) ) . ')"><div><b>' . esc_html( number_format_i18n( array_sum( $data ) ) ) . '</b><small>' . esc_html__( 'Total', 'repolens-analytics-for-tainacan' ) . '</small></div></div>' . $legend;
	}

	/**
	 * Nuvem de categorias.
	 *
	 * @param array  $data  Dados.
	 * @param string $color Cor.
	 * @return string
	 */
	private static function cloud( array $data, $color ) {
		$max = max( 1, max( $data ) );
		$o   = '<div class="aftn-cloud">';
		$i   = 0;
		foreach ( $data as $k => $v ) {
			$o .= '<span style="font-size:' . round( 12 + 24 * sqrt( $v / $max ), 1 ) . 'px;color:' . esc_attr( self::pick( $k, $i++, $color ) ) . '" title="' . esc_attr( $k . ' — ' . $v ) . '">' . esc_html( $k ) . '</span>';
		}
		return $o . '</div>';
	}

	/**
	 * Treemap em faixas.
	 *
	 * @param array  $data  Dados.
	 * @param string $color Cor.
	 * @return string
	 */
	private static function treemap( array $data, $color ) {
		$sum = max( 1, array_sum( $data ) );
		$o   = '<div class="aftn-treemap">';
		$i   = 0;
		foreach ( $data as $k => $v ) {
			$w  = 100 * $v / $sum;
			$o .= '<div style="flex:' . (float) $v . ' 1 0;background:' . esc_attr( self::pick( $k, $i++, $color, true, array( '#176b65', '#367e95', '#526c91', '#707f9b', '#857058' ) ) ) . '" title="' . esc_attr( $k . ' — ' . $v . ' (' . round( $w, 1 ) . '%)' ) . '">'
				. ( $w >= 7 ? '<span>' . esc_html( wp_html_excerpt( (string) $k, 32, '…' ) ) . '</span><b>' . esc_html( number_format_i18n( $v ) ) . '</b>' : '' )
				. '</div>';
		}
		return $o . '</div><small>' . esc_html__( 'Área proporcional ao valor; veja os dados para categorias menores.', 'repolens-analytics-for-tainacan' ) . '</small>';
	}

	/**
	 * Mapa de coordenadas sobre o contorno Natural Earth.
	 *
	 * @param array  $data  "lat,lon" => itens.
	 * @param string $color Cor.
	 * @param string $label Rótulo acessível.
	 * @return string
	 */
	private static function geo( array $data, $color, $label ) {
		$aria = '' !== $label ? $label : __( 'Distribuição de coordenadas geográficas', 'repolens-analytics-for-tainacan' );
		$o    = '<div class="aftn-scroll"><svg class="aftn-series" viewBox="0 0 720 380" role="img" aria-label="' . esc_attr( $aria ) . '"><rect x="30" y="10" width="660" height="330" fill="#eaf3f3" stroke="#b9d3d3"/>';
		for ( $x = 30; $x <= 690; $x += 55 ) {
			$o .= '<line x1="' . $x . '" x2="' . $x . '" y1="10" y2="340" stroke="#d1e0e0"/>';
		}
		for ( $y = 10; $y <= 340; $y += 55 ) {
			$o .= '<line x1="30" x2="690" y1="' . $y . '" y2="' . $y . '" stroke="#d1e0e0"/>';
		}
		$map = file_get_contents( AFTN_DIR . 'assets/world-path.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		if ( false !== $map ) {
			$o .= '<path d="' . esc_attr( trim( $map ) ) . '" fill="#cbded9" stroke="#91b4ad" stroke-width=".45" fill-rule="evenodd"/>';
		}
		$n = 0;
		foreach ( $data as $k => $v ) {
			if ( ! preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*[,;]\s*(-?\d+(?:\.\d+)?)\s*$/', (string) $k, $m ) ) {
				continue;
			}
			$lat = (float) $m[1];
			$lon = (float) $m[2];
			if ( abs( $lat ) > 90 || abs( $lon ) > 180 ) {
				continue;
			}
			++$n;
			$x  = round( 30 + ( $lon + 180 ) / 360 * 660, 2 );
			$y  = round( 10 + ( 90 - $lat ) / 180 * 330, 2 );
			$o .= '<circle cx="' . $x . '" cy="' . $y . '" r="' . round( min( 14, 3 + sqrt( $v ) ), 2 ) . '" fill="' . esc_attr( $color ) . '" fill-opacity=".75"><title>' . esc_html( $k . ' — ' . $v ) . '</title></circle>';
		}
		$o .= '<text x="30" y="355" font-size="11">−180°</text><text x="690" y="355" text-anchor="end" font-size="11">180°</text><text x="360" y="355" text-anchor="middle" font-size="11">' . esc_html__( 'Longitude', 'repolens-analytics-for-tainacan' ) . '</text><text x="25" y="18" text-anchor="end" font-size="10">90°</text><text x="25" y="340" text-anchor="end" font-size="10">−90°</text></svg></div>';
		if ( ! $n ) {
			return '<p class="aftn-note">' . esc_html__( 'Nenhuma coordenada reconhecida. Use latitude, longitude em graus decimais.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		return $o . '<small>' . esc_html__( 'Mapa-base Natural Earth (baixa resolução); latitude, longitude em graus decimais.', 'repolens-analytics-for-tainacan' ) . '</small>';
	}

	/**
	 * Gráficos de cruzamento: mapa de calor, rede e colunas empilhadas.
	 *
	 * @param array|null $m     Matriz recortada (rows, cols, cells).
	 * @param string     $chart heat|network|stack.
	 * @param string     $color Cor.
	 * @param string     $label Rótulo acessível.
	 * @return string
	 */
	public static function matrix( $m, $chart, $color, $label = '' ) {
		if ( ! $m || ! $m['cells'] ) {
			return '<p class="aftn-note">' . esc_html__( 'Selecione dois metadados com valores para cruzar.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		$color  = sanitize_hex_color( $color ) ? sanitize_hex_color( $color ) : '#287d80';
		$rows   = $m['rows'];
		$cols   = $m['cols'];
		$cells  = $m['cells'];
		$colors = array();
		foreach ( array_values( $cols ) as $j => $c ) {
			$colors[ $j ] = self::pick( $c, $j, $color, true, array( '#459e9a', '#d39945', '#797cb1', '#b76c89', '#88a25f', '#628aa5', '#a37759', '#c1a54b', '#8e9a9c' ) );
		}
		$o = '<div class="aftn-matrix">';

		if ( 'heat' === $chart ) {
			list( $r, $g, $b ) = sscanf( $color, '#%02x%02x%02x' );
			$top               = 1;
			foreach ( $cells as $row ) {
				$top = max( $top, max( $row ) );
			}
			$o .= '<div class="aftn-scroll"><table class="aftn-heat"><thead><tr><th>' . esc_html__( 'Categoria', 'repolens-analytics-for-tainacan' ) . '</th>';
			foreach ( $cols as $c ) {
				$o .= '<th>' . esc_html( $c ) . '</th>';
			}
			$o .= '</tr></thead><tbody>';
			foreach ( $rows as $a ) {
				$o .= '<tr><th>' . esc_html( $a ) . '</th>';
				foreach ( $cols as $c ) {
					$n     = $cells[ $a ][ $c ] ?? 0;
					$alpha = round( 0.07 + 0.7 * $n / $top, 3 );
					$o    .= '<td style="background:' . esc_attr( sprintf( '#%02x%02x%02x', (int) round( 255 - ( 255 - $r ) * $alpha ), (int) round( 255 - ( 255 - $g ) * $alpha ), (int) round( 255 - ( 255 - $b ) * $alpha ) ) ) . ';color:' . ( $n / $top > .65 ? '#fff' : '#20383a' ) . '">' . esc_html( number_format_i18n( $n ) ) . '</td>';
				}
				$o .= '</tr>';
			}
			return $o . '</tbody></table></div><small>' . esc_html__( 'Até 20 × 10 categorias; cada célula conta itens da origem.', 'repolens-analytics-for-tainacan' ) . '</small></div>';
		}

		if ( 'network' === $chart ) {
			$h    = max( 180, 40 * max( count( $rows ), count( $cols ) ) + 30 );
			$aria = '' !== $label ? $label : __( 'Rede bipartida', 'repolens-analytics-for-tainacan' );
			$o   .= '<div class="aftn-scroll"><svg class="aftn-series aftn-network" viewBox="0 0 720 ' . $h . '" role="img" aria-label="' . esc_attr( $aria ) . '">';
			foreach ( $rows as $i => $a ) {
				foreach ( $cols as $j => $c ) {
					$n = $cells[ $a ][ $c ] ?? 0;
					if ( ! $n ) {
						continue;
					}
					$y  = 25 + $i * 40;
					$z  = 25 + $j * 40;
					$o .= '<path d="M 245 ' . $y . ' C 340 ' . $y . ',380 ' . $z . ',475 ' . $z . '" stroke="' . esc_attr( $colors[ $j ] ) . '" stroke-opacity=".48" stroke-width="' . round( min( 12, 1 + sqrt( $n ) ), 2 ) . '" fill="none"><title>' . esc_html( $a . ' → ' . $c . ' — ' . $n ) . '</title></path>';
				}
			}
			foreach ( $rows as $i => $a ) {
				$o .= '<circle cx="245" cy="' . ( 25 + $i * 40 ) . '" r="5" fill="' . esc_attr( $color ) . '"/><text x="232" y="' . ( 29 + $i * 40 ) . '" text-anchor="end" font-size="12">' . esc_html( wp_html_excerpt( (string) $a, 33, '…' ) ) . '<title>' . esc_html( $a ) . '</title></text>';
			}
			foreach ( $cols as $j => $c ) {
				$o .= '<circle cx="475" cy="' . ( 25 + $j * 40 ) . '" r="5" fill="' . esc_attr( $colors[ $j ] ) . '"/><text x="488" y="' . ( 29 + $j * 40 ) . '" font-size="12">' . esc_html( wp_html_excerpt( (string) $c, 31, '…' ) ) . '<title>' . esc_html( $c ) . '</title></text>';
			}
			return $o . '</svg></div><small>' . esc_html__( 'Rede de coocorrências; até 20 categorias à esquerda e 10 à direita.', 'repolens-analytics-for-tainacan' ) . '</small></div>';
		}

		// Colunas empilhadas.
		$max = 1;
		foreach ( $rows as $a ) {
			$max = max( $max, array_sum( $cells[ $a ] ?? array() ) );
		}
		$n     = count( $rows );
		$width = max( 560, $n * 47 + 72 );
		$step  = ( $width - 70 ) / max( 1, $n );
		$aria  = '' !== $label ? $label : __( 'Colunas empilhadas', 'repolens-analytics-for-tainacan' );
		$o    .= '<div class="aftn-scroll"><svg class="aftn-series" viewBox="0 0 ' . $width . ' 280" role="img" aria-label="' . esc_attr( $aria ) . '">';
		for ( $i = 0; $i <= 4; $i++ ) {
			$y  = 210 - $i * 45;
			$o .= '<line x1="50" x2="' . ( $width - 8 ) . '" y1="' . $y . '" y2="' . $y . '" stroke="#e0e7e9"/><text x="45" y="' . ( $y + 4 ) . '" text-anchor="end" font-size="10">' . esc_html( number_format_i18n( $max * $i / 4, 0 ) ) . '</text>';
		}
		foreach ( $rows as $i => $a ) {
			$x = round( 54 + $i * $step, 2 );
			$y = 210;
			foreach ( $cols as $j => $c ) {
				$v = $cells[ $a ][ $c ] ?? 0;
				if ( ! $v ) {
					continue;
				}
				$h  = 180 * $v / $max;
				$y -= $h;
				$o .= '<rect x="' . $x . '" y="' . round( $y, 2 ) . '" width="' . round( $step * .64, 2 ) . '" height="' . round( $h, 2 ) . '" fill="' . esc_attr( $colors[ $j ] ) . '"><title>' . esc_html( $a . ' / ' . $c . ' — ' . $v ) . '</title></rect>';
			}
			$cx = round( $x + $step * .32, 2 );
			$o .= '<text x="' . $cx . '" y="223" font-size="10" text-anchor="end" transform="rotate(-35 ' . $cx . ' 223)">' . esc_html( wp_html_excerpt( (string) $a, 15, '…' ) ) . '</text>';
		}
		$o .= '</svg></div><div class="aftn-series-legend">';
		foreach ( $cols as $j => $c ) {
			$o .= '<span><i style="background:' . esc_attr( $colors[ $j ] ) . '"></i>' . esc_html( $c ) . '</span>';
		}
		return $o . '</div><small>' . esc_html__( 'As séries são coocorrências; um item pode aparecer em mais de uma categoria.', 'repolens-analytics-for-tainacan' ) . '</small></div>';
	}
}
