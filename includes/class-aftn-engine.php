<?php
/**
 * Cálculo das visualizações: categorias, agrupamentos, métricas e cruzamentos.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Funções puras sobre os mapas [item_id => [valor => valor]] do AFTN_Source.
 */
class AFTN_Engine {

	const MAX_PAIRS = 500000;

	/**
	 * Tipos de gráfico.
	 *
	 * @return array
	 */
	public static function chart_types() {
		return array(
			'card'    => __( 'Indicador', 'repolens-analytics-for-tainacan' ),
			'bar'     => __( 'Barras horizontais', 'repolens-analytics-for-tainacan' ),
			'column'  => __( 'Colunas', 'repolens-analytics-for-tainacan' ),
			'line'    => __( 'Linhas', 'repolens-analytics-for-tainacan' ),
			'donut'   => __( 'Rosca', 'repolens-analytics-for-tainacan' ),
			'table'   => __( 'Tabela', 'repolens-analytics-for-tainacan' ),
			'stack'   => __( 'Colunas empilhadas', 'repolens-analytics-for-tainacan' ),
			'heat'    => __( 'Mapa de calor', 'repolens-analytics-for-tainacan' ),
			'tree'    => __( 'Treemap (faixas)', 'repolens-analytics-for-tainacan' ),
			'cloud'   => __( 'Nuvem de categorias', 'repolens-analytics-for-tainacan' ),
			'network' => __( 'Rede bipartida', 'repolens-analytics-for-tainacan' ),
			'geo'     => __( 'Mapa de coordenadas (latitude, longitude)', 'repolens-analytics-for-tainacan' ),
			'fill'    => __( 'Preenchimento dos metadados (%)', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Operações.
	 *
	 * @return array
	 */
	public static function operations() {
		return array(
			'count'    => __( 'Contagem de itens', 'repolens-analytics-for-tainacan' ),
			'distinct' => __( 'Categorias distintas', 'repolens-analytics-for-tainacan' ),
			'sum'      => __( 'Soma (indicador)', 'repolens-analytics-for-tainacan' ),
			'avg'      => __( 'Média (indicador)', 'repolens-analytics-for-tainacan' ),
			'min'      => __( 'Mínimo (indicador)', 'repolens-analytics-for-tainacan' ),
			'max'      => __( 'Máximo (indicador)', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Formas de agrupar valores.
	 *
	 * @return array
	 */
	public static function bins() {
		return array(
			''       => __( 'Valor exato', 'repolens-analytics-for-tainacan' ),
			'year'   => __( 'Ano (datas)', 'repolens-analytics-for-tainacan' ),
			'month'  => __( 'Mês — AAAA-MM (datas)', 'repolens-analytics-for-tainacan' ),
			'decade' => __( 'Década (datas)', 'repolens-analytics-for-tainacan' ),
			'root'   => __( 'Termo de nível superior (taxonomia)', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Gráficos que cruzam dois metadados.
	 *
	 * @return string[]
	 */
	public static function matrix_charts() {
		return array( 'stack', 'heat', 'network' );
	}

	/**
	 * Converte texto em número, aceitando o formato brasileiro.
	 *
	 * Exemplos: "1.234,5" → 1234.5; "1,5" → 1.5; "1234.5" → 1234.5;
	 * "1,234.5" → 1234.5. "1,234" é lido como decimal (1.234), seguindo o
	 * padrão pt-BR.
	 *
	 * @param string $s Texto.
	 * @return float|null
	 */
	public static function to_number( $s ) {
		$s = str_replace( array( ' ', "\xC2\xA0" ), '', trim( (string) $s ) );
		if ( '' === $s ) {
			return null;
		}
		if ( preg_match( '/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s ) ) {
			$s = str_replace( array( '.', ',' ), array( '', '.' ), $s );
		} elseif ( preg_match( '/^-?\d+,\d+$/', $s ) ) {
			$s = str_replace( ',', '.', $s );
		} elseif ( preg_match( '/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s ) ) {
			$s = str_replace( ',', '', $s );
		}
		return is_numeric( $s ) ? (float) $s : null;
	}

	/**
	 * Agrupa uma data (AAAA, AAAA-MM ou AAAA-MM-DD) por ano, mês ou década.
	 * Valores que não são datas permanecem como estão.
	 *
	 * @param string $v    Valor.
	 * @param string $mode year|month|decade.
	 * @return string
	 */
	public static function bin_value( $v, $mode ) {
		if ( ! preg_match( '/^(-?\d{1,4})(?:-(\d{1,2}))?(?:-\d{1,2})?(?:[ T].*)?$/', $v, $m ) ) {
			return $v;
		}
		$year = (int) $m[1];
		if ( 'year' === $mode ) {
			return (string) $year;
		}
		if ( 'month' === $mode ) {
			return isset( $m[2] ) ? sprintf( '%04d-%02d', $year, (int) $m[2] ) : (string) $year;
		}
		if ( 'decade' === $mode ) {
			$start = (int) ( floor( $year / 10 ) * 10 );
			return $start . '–' . ( $start + 9 );
		}
		return $v;
	}

	/**
	 * Aplica o agrupamento a um mapa, sem contar o mesmo item duas vezes na
	 * mesma categoria.
	 *
	 * @param array  $map  Mapa.
	 * @param string $mode Agrupamento.
	 * @return array
	 */
	public static function apply_bin( array $map, $mode ) {
		if ( ! in_array( $mode, array( 'year', 'month', 'decade' ), true ) ) {
			return $map;
		}
		foreach ( $map as $id => $values ) {
			$new = array();
			foreach ( $values as $v ) {
				$b         = self::bin_value( (string) $v, $mode );
				$new[ $b ] = $b;
			}
			$map[ $id ] = $new;
		}
		return $map;
	}

	/**
	 * Itens por categoria.
	 *
	 * @param array $map Mapa.
	 * @param array $ids Itens considerados (como chaves).
	 * @return array
	 */
	public static function categories( array $map, array $ids ) {
		$data = array();
		foreach ( $ids as $id => $_ ) {
			foreach ( $map[ $id ] ?? array() as $v ) {
				$data[ $v ] = ( $data[ $v ] ?? 0 ) + 1;
			}
		}
		return $data;
	}

	/**
	 * Itens que têm o valor informado.
	 *
	 * @param array  $ids   Itens.
	 * @param array  $map   Mapa.
	 * @param string $value Valor exato (já normalizado).
	 * @return array
	 */
	public static function subset( array $ids, array $map, $value ) {
		if ( '' === $value ) {
			return $ids;
		}
		foreach ( $ids as $id => $_ ) {
			if ( ! isset( $map[ $id ][ $value ] ) ) {
				unset( $ids[ $id ] );
			}
		}
		return $ids;
	}

	/**
	 * Ordena as categorias. "Automática" usa ordem cronológica/numérica para
	 * datas, números e agrupamentos temporais; nos demais, maior valor primeiro.
	 * Campos de texto chamados "ano", "data" ou "year" também seguem a ordem
	 * cronológica, como na 0.4.0.
	 *
	 * @param array  $data Dados.
	 * @param string $sort auto|desc|asc|name|reverse.
	 * @param string $kind Tipo do metadado.
	 * @param string $name Nome do metadado.
	 * @param string $bin  Agrupamento.
	 */
	public static function sort( array &$data, $sort, $kind = 'simple', $name = '', $bin = '' ) {
		if ( 'auto' === $sort ) {
			$temporal = in_array( $kind, array( 'date', 'numeric' ), true ) || in_array( $bin, array( 'year', 'month', 'decade' ), true ) || preg_match( '/\b(ano|data|year|date)\b/iu', $name );
			$sort     = $temporal ? 'name' : 'desc';
		}
		if ( 'name' === $sort ) {
			uksort( $data, array( __CLASS__, 'compare_labels' ) );
		} elseif ( 'reverse' === $sort ) {
			uksort(
				$data,
				function ( $a, $b ) {
					return self::compare_labels( $b, $a );
				}
			);
		} elseif ( 'asc' === $sort ) {
			asort( $data, SORT_NUMERIC );
		} else {
			arsort( $data, SORT_NUMERIC );
		}
	}

	/**
	 * Compara rótulos: numericamente quando ambos são números, senão por
	 * ordem natural sem diferenciar maiúsculas.
	 *
	 * @param string|int $a Rótulo.
	 * @param string|int $b Rótulo.
	 * @return int
	 */
	public static function compare_labels( $a, $b ) {
		$na = self::to_number( (string) $a );
		$nb = self::to_number( (string) $b );
		if ( null !== $na && null !== $nb && $na !== $nb ) {
			return $na < $nb ? -1 : 1;
		}
		return strnatcasecmp( (string) $a, (string) $b );
	}

	/**
	 * Preenche anos sem itens com zero, para séries temporais contínuas.
	 *
	 * @param array $data Dados agrupados por ano.
	 * @return array
	 */
	public static function fill_years( array $data ) {
		$years = array_filter( array_keys( $data ), 'is_int' );
		if ( count( $years ) < 2 || count( $years ) !== count( $data ) ) {
			return $data;
		}
		$min = min( $years );
		$max = max( $years );
		if ( $max - $min > 300 ) {
			return $data;
		}
		$out = array();
		for ( $y = $min; $y <= $max; $y++ ) {
			$out[ $y ] = $data[ $y ] ?? 0;
		}
		return $out;
	}

	/**
	 * Indicador numérico.
	 *
	 * @param array  $data Dados (valor => itens).
	 * @param string $op   Operação.
	 * @return int|float
	 */
	public static function metric( array $data, $op ) {
		if ( 'distinct' === $op ) {
			return count( $data );
		}
		if ( in_array( $op, array( 'sum', 'avg', 'min', 'max' ), true ) ) {
			$sum = 0.0;
			$n   = 0;
			$min = null;
			$max = null;
			foreach ( $data as $k => $v ) {
				$x = self::to_number( (string) $k );
				if ( null === $x ) {
					continue;
				}
				$sum += $x * $v;
				$n   += $v;
				$min  = null === $min ? $x : min( $min, $x );
				$max  = null === $max ? $x : max( $max, $x );
			}
			switch ( $op ) {
				case 'avg':
					return $n ? round( $sum / $n, 2 ) : 0;
				case 'min':
					return null === $min ? 0 : $min;
				case 'max':
					return null === $max ? 0 : $max;
				default:
					return $sum;
			}
		}
		return array_sum( $data );
	}

	/**
	 * Mapa de um relacionamento com outra coleção: categorias são os títulos
	 * dos itens relacionados ou os valores de um metadado deles.
	 *
	 * @param int    $cid    Coleção de origem.
	 * @param int    $f      Metadado de relacionamento.
	 * @param int    $target Coleção relacionada.
	 * @param int    $tf     Metadado da coleção relacionada (0 = título).
	 * @param string $level  Nível da taxonomia.
	 * @return array
	 */
	public static function target_map( $cid, $f, $target, $tf, $level = 'term' ) {
		$links = AFTN_Source::values( $cid, $f, array( 'raw' => true ) );
		$ids   = AFTN_Source::public_ids( $target );
		$map   = $tf ? AFTN_Source::values( $target, $tf, array( 'level' => $level ) ) : array();
		$out   = array();
		foreach ( $links as $id => $values ) {
			foreach ( $values as $rel ) {
				$rel = (int) $rel;
				if ( ! isset( $ids[ $rel ] ) ) {
					continue;
				}
				$vs = $tf ? ( $map[ $rel ] ?? array() ) : array( AFTN_Source::normalize( get_the_title( $rel ) ) );
				foreach ( $vs as $v ) {
					if ( '' !== $v ) {
						$out[ $id ][ $v ] = $v;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Dados completos de uma visualização.
	 *
	 * @param int   $cid    Coleção.
	 * @param array $w      Configuração da visualização.
	 * @param array $ids    Itens após os filtros globais.
	 * @param array $fields Metadados da coleção.
	 * @return array [dados, indicador, matriz]
	 * @throws \RuntimeException Quando a configuração não pode ser calculada.
	 */
	public static function widget_data( $cid, array $w, array $ids, array $fields ) {
		$f      = absint( $w['field'] ?? 0 );
		$g      = absint( $w['group'] ?? 0 );
		$local  = absint( $w['local'] ?? 0 );
		$target = absint( $w['target'] ?? 0 );
		$tf     = absint( $w['target_field'] ?? 0 );
		$bin    = (string) ( $w['bin'] ?? '' );
		$gbin   = (string) ( $w['gbin'] ?? '' );
		$chart  = (string) ( $w['chart'] ?? 'bar' );

		if ( 'fill' === $chart ) {
			return self::fill_data( $cid, $ids, $fields );
		}
		if ( $f && ! isset( $fields[ $f ] ) ) {
			throw new \RuntimeException( esc_html__( 'Metadado indisponível.', 'repolens-analytics-for-tainacan' ) );
		}
		if ( $local ) {
			if ( ! isset( $fields[ $local ] ) ) {
				throw new \RuntimeException( esc_html__( 'Filtro específico indisponível.', 'repolens-analytics-for-tainacan' ) );
			}
			$ids = self::subset( $ids, AFTN_Source::values( $cid, $local ), AFTN_Source::normalize( (string) ( $w['local_value'] ?? '' ) ) );
		}
		if ( $target && ( ! AFTN_Source::collection( $target ) || 'relationship' !== AFTN_Source::kind( $f ) || ( $tf && ! isset( AFTN_Source::fields( $target )[ $tf ] ) ) ) ) {
			throw new \RuntimeException( esc_html__( 'Relacionamento indisponível.', 'repolens-analytics-for-tainacan' ) );
		}
		if ( in_array( $chart, self::matrix_charts(), true ) && ( ! $f || ! $g || ! isset( $fields[ $g ] ) ) ) {
			throw new \RuntimeException( esc_html__( 'Selecione dois metadados públicos para este gráfico.', 'repolens-analytics-for-tainacan' ) );
		}

		$level = 'root' === $bin ? 'root' : 'term';
		$map   = array();
		if ( $f ) {
			$map = $target ? self::target_map( $cid, $f, $target, $tf, $level ) : AFTN_Source::values( $cid, $f, array( 'level' => $level ) );
			// "Juntar com": soma os valores de outros metadados aos do principal
			// (ex.: taxonomia Assunto + metadado Palavras-chave). Um item com o
			// mesmo valor nos dois conta uma vez só.
			foreach ( self::merge_ids( $w, $fields ) as $m ) {
				foreach ( AFTN_Source::values( $cid, $m, array( 'level' => $level ) ) as $id => $vals ) {
					$map[ $id ] = ( $map[ $id ] ?? array() ) + $vals;
				}
			}
			$map = self::apply_bin( $map, $bin );
		}
		$data = $f ? self::categories( $map, $ids ) : array( __( 'Itens publicados', 'repolens-analytics-for-tainacan' ) => count( $ids ) );

		$op = (string) ( $w['op'] ?? 'count' );
		if ( 'count' === $op ) {
			$metric = $f ? count( array_intersect_key( $map, $ids ) ) : count( $ids );
		} else {
			$metric = self::metric( $data, $op );
		}

		$matrix = array();
		if ( $g && isset( $fields[ $g ] ) && $f && in_array( $chart, self::matrix_charts(), true ) ) {
			$gm    = self::apply_bin( AFTN_Source::values( $cid, $g, array( 'level' => 'root' === $gbin ? 'root' : 'term' ) ), $gbin );
			$pairs = 0;
			foreach ( $ids as $id => $_ ) {
				foreach ( $map[ $id ] ?? array() as $a ) {
					foreach ( $gm[ $id ] ?? array() as $b ) {
						if ( ++$pairs > self::MAX_PAIRS ) {
							/* translators: %s: limite de pares */
							throw new \RuntimeException( esc_html( sprintf( __( 'Cruzamento excede %s pares.', 'repolens-analytics-for-tainacan' ), number_format_i18n( self::MAX_PAIRS ) ) ) );
						}
						$matrix[ $a ][ $b ] = ( $matrix[ $a ][ $b ] ?? 0 ) + 1;
					}
				}
			}
		}
		return array( $data, $metric, $matrix );
	}

	/**
	 * Metadados que o gráfico junta ao principal ("Juntar com").
	 *
	 * @param array $w      Visualização.
	 * @param array $fields Metadados.
	 * @return int[]
	 */
	public static function merge_ids( array $w, array $fields ) {
		$f   = absint( $w['field'] ?? 0 );
		$out = array();
		if ( ! $f || ! empty( $w['target'] ) ) {
			return $out;
		}
		foreach ( (array) ( $w['merge'] ?? array() ) as $m ) {
			$m = absint( $m );
			if ( $m && $m !== $f && isset( $fields[ $m ] ) && AFTN_Source::supported( $m ) && ! in_array( $m, $out, true ) ) {
				$out[] = $m;
			}
		}
		return array_slice( $out, 0, 5 );
	}

	/**
	 * Preenchimento: porcentagem dos itens com valor em cada metadado.
	 *
	 * @param int   $cid    Coleção.
	 * @param array $ids    Itens.
	 * @param array $fields Metadados.
	 * @return array
	 */
	public static function fill_data( $cid, array $ids, array $fields ) {
		$data  = array();
		$total = count( $ids );
		foreach ( $fields as $f => $name ) {
			if ( AFTN_Group::COLLECTION_FIELD === (int) $f || ! AFTN_Source::supported( $f ) || 'control' === AFTN_Source::kind( $f ) ) {
				continue;
			}
			try {
				$map = AFTN_Source::values( $cid, $f );
			} catch ( \Throwable $e ) {
				continue;
			}
			$label = $name;
			while ( isset( $data[ $label ] ) ) {
				$label .= ' ';
			}
			$data[ $label ] = $total ? (int) round( 100 * count( array_intersect_key( $map, $ids ) ) / $total ) : 0;
		}
		return array( $data, $data ? round( array_sum( $data ) / count( $data ), 1 ) : 0, array() );
	}

	/**
	 * Recorta a matriz: até 20 linhas e 10 colunas de maior total.
	 *
	 * Para séries temporais (ordenação por categoria), as linhas mantêm a
	 * ordem cronológica.
	 *
	 * @param array  $matrix Matriz completa.
	 * @param int    $limit  Limite de categorias.
	 * @param string $sort   Ordenação escolhida.
	 * @return array rows, cols, cells.
	 */
	public static function trim_matrix( array $matrix, $limit, $sort = 'desc' ) {
		$tot = array();
		$col = array();
		foreach ( $matrix as $a => $row ) {
			$tot[ $a ] = array_sum( $row );
			foreach ( $row as $b => $n ) {
				$col[ $b ] = ( $col[ $b ] ?? 0 ) + $n;
			}
		}
		arsort( $tot );
		arsort( $col );
		$rows = array_keys( array_slice( $tot, 0, min( 20, $limit ), true ) );
		$cols = array_keys( array_slice( $col, 0, min( 10, $limit ), true ) );
		if ( in_array( $sort, array( 'name', 'reverse' ), true ) ) {
			usort( $rows, array( __CLASS__, 'compare_labels' ) );
			if ( 'reverse' === $sort ) {
				$rows = array_reverse( $rows );
			}
		}
		$cells = array();
		foreach ( $rows as $a ) {
			foreach ( $cols as $b ) {
				if ( isset( $matrix[ $a ][ $b ] ) ) {
					$cells[ $a ][ $b ] = $matrix[ $a ][ $b ];
				}
			}
		}
		return array(
			'rows'  => $rows,
			'cols'  => $cols,
			'cells' => $cells,
		);
	}

	/**
	 * Resultado compacto de uma visualização, pronto para desenhar e guardar
	 * em cache.
	 *
	 * @param int   $cid    Coleção.
	 * @param array $w      Visualização.
	 * @param array $ids    Itens após os filtros.
	 * @param array $fields Metadados.
	 * @return array
	 */
	public static function widget_result( $cid, array $w, array $ids, array $fields ) {
		list( $data, $metric, $matrix ) = self::widget_data( $cid, $w, $ids, $fields );
		$f                              = absint( $w['field'] ?? 0 );
		$bin                            = (string) ( $w['bin'] ?? '' );
		$sort                           = (string) ( $w['sort'] ?? 'auto' );
		$chart                          = (string) ( $w['chart'] ?? 'bar' );
		$name                           = $fields[ $f ] ?? '';
		$kind                           = $f && empty( $w['target'] ) ? AFTN_Source::kind( $f ) : 'simple';
		self::sort( $data, $sort, $kind, $name, $bin );
		if ( 'year' === $bin && in_array( $chart, array( 'line', 'column' ), true ) && in_array( $sort, array( 'auto', 'name' ), true ) ) {
			$data = self::fill_years( $data );
		}
		$limit    = max( 5, min( 100, absint( $w['limit'] ?? 15 ) ) );
		$shown    = array_slice( $data, 0, $limit, true );
		$temporal = 'date' === $kind || in_array( $bin, array( 'year', 'month', 'decade' ), true );
		$msort    = 'auto' === $sort ? ( $temporal ? 'name' : 'desc' ) : $sort;
		return array(
			'shown'  => $shown,
			'total'  => count( $data ),
			'other'  => array_sum( $data ) - array_sum( $shown ),
			'metric' => $metric,
			'matrix' => $matrix ? self::trim_matrix( $matrix, $limit, $msort ) : null,
		);
	}
}
