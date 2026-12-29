<?php
/**
 * Recomendações para montar painéis: perfil dos metadados, gráfico sugerido,
 * painel automático e modelos prontos.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tudo aqui olha só para dados públicos (os mesmos do painel publicado).
 */
class AFTN_Advisor {

	/**
	 * Nomes e descrições dos tipos de gráfico, em linguagem simples.
	 *
	 * @return array chart => [nome, para que serve]
	 */
	public static function charts() {
		return array(
			'card'    => array( __( 'Número em destaque', 'repolens-analytics-for-tainacan' ), __( 'Um número grande: total de itens, soma, média.', 'repolens-analytics-for-tainacan' ) ),
			'bar'     => array( __( 'Barras', 'repolens-analytics-for-tainacan' ), __( 'Compara categorias; funciona bem com nomes longos.', 'repolens-analytics-for-tainacan' ) ),
			'column'  => array( __( 'Colunas', 'repolens-analytics-for-tainacan' ), __( 'Mostra a evolução ao longo do tempo ou compara poucas categorias.', 'repolens-analytics-for-tainacan' ) ),
			'line'    => array( __( 'Linha do tempo', 'repolens-analytics-for-tainacan' ), __( 'Mostra a tendência ao longo dos anos.', 'repolens-analytics-for-tainacan' ) ),
			'donut'   => array( __( 'Rosca', 'repolens-analytics-for-tainacan' ), __( 'Mostra a proporção de cada parte; ideal para até 6 categorias.', 'repolens-analytics-for-tainacan' ) ),
			'table'   => array( __( 'Tabela', 'repolens-analytics-for-tainacan' ), __( 'Lista as categorias com os números; boa para muitas categorias.', 'repolens-analytics-for-tainacan' ) ),
			'tree'    => array( __( 'Blocos proporcionais', 'repolens-analytics-for-tainacan' ), __( 'Cada categoria vira um bloco do tamanho da sua quantidade.', 'repolens-analytics-for-tainacan' ) ),
			'cloud'   => array( __( 'Nuvem de palavras', 'repolens-analytics-for-tainacan' ), __( 'Categorias mais frequentes aparecem maiores.', 'repolens-analytics-for-tainacan' ) ),
			'geo'     => array( __( 'Mapa', 'repolens-analytics-for-tainacan' ), __( 'Pontos no mapa a partir de coordenadas (latitude, longitude).', 'repolens-analytics-for-tainacan' ) ),
			'stack'   => array( __( 'Colunas empilhadas', 'repolens-analytics-for-tainacan' ), __( 'Cruza dois metadados: cada coluna dividida pelas categorias do segundo.', 'repolens-analytics-for-tainacan' ) ),
			'heat'    => array( __( 'Mapa de calor', 'repolens-analytics-for-tainacan' ), __( 'Cruza dois metadados numa tabela colorida pela quantidade.', 'repolens-analytics-for-tainacan' ) ),
			'network' => array( __( 'Rede de relações', 'repolens-analytics-for-tainacan' ), __( 'Liga as categorias de dois metadados que aparecem juntas.', 'repolens-analytics-for-tainacan' ) ),
			'fill'    => array( __( 'Preenchimento dos metadados', 'repolens-analytics-for-tainacan' ), __( 'Porcentagem de itens com cada metadado preenchido.', 'repolens-analytics-for-tainacan' ) ),
		);
	}

	/**
	 * Nome amigável do tipo de metadado.
	 *
	 * @param string $kind Tipo (AFTN_Source::kind).
	 * @param string $type Classe do Tainacan.
	 * @return string
	 */
	public static function kind_label( $kind, $type = '' ) {
		$labels = array(
			'core_title'       => __( 'Título', 'repolens-analytics-for-tainacan' ),
			'core_description' => __( 'Descrição', 'repolens-analytics-for-tainacan' ),
			'taxonomy'         => __( 'Taxonomia', 'repolens-analytics-for-tainacan' ),
			'relationship'     => __( 'Relacionamento', 'repolens-analytics-for-tainacan' ),
			'date'             => __( 'Data', 'repolens-analytics-for-tainacan' ),
			'numeric'          => __( 'Número', 'repolens-analytics-for-tainacan' ),
			'geocoordinate'    => __( 'Coordenadas', 'repolens-analytics-for-tainacan' ),
			'control'          => __( 'Controle do Tainacan', 'repolens-analytics-for-tainacan' ),
		);
		if ( 'aftn_collection' === $type ) {
			return __( 'Coleção do item', 'repolens-analytics-for-tainacan' );
		}
		if ( isset( $labels[ $kind ] ) ) {
			return $labels[ $kind ];
		}
		if ( false !== stripos( $type, 'selectbox' ) ) {
			return __( 'Lista de opções', 'repolens-analytics-for-tainacan' );
		}
		if ( false !== stripos( $type, 'textarea' ) ) {
			return __( 'Texto longo', 'repolens-analytics-for-tainacan' );
		}
		return __( 'Texto', 'repolens-analytics-for-tainacan' );
	}

	/**
	 * Perfil dos metadados públicos da coleção, com gráficos sugeridos (com cache).
	 *
	 * @param int $cid Coleção.
	 * @return array total, fields (id => perfil)
	 */
	public static function profile( $cid ) {
		$cid = (int) $cid;
		return AFTN_Cache::remember(
			array( 'advisor', $cid, 'v2' ),
			array( $cid ),
			function () use ( $cid ) {
				$fields = AFTN_Source::fields( $cid );
				try {
					$ids = AFTN_Source::public_ids( $cid );
				} catch ( \Throwable $e ) {
					$ids = array();
				}
				$total = count( $ids );
				$out   = array();
				foreach ( $fields as $f => $name ) {
					$kind = AFTN_Source::kind( $f );
					$type = (string) ( AFTN_Source::$descriptors[ $f ]['type'] ?? '' );
					$info = array(
						'id'           => (int) $f,
						'name'         => $name,
						'kind'         => $kind,
						'kind_label'   => self::kind_label( $kind, $type ),
						'supported'    => AFTN_Source::supported( $f ),
						'distinct'     => 0,
						'filled'       => 0,
						'pct'          => 0,
						'hierarchical' => AFTN_Source::is_hierarchical( $f ),
						'related'      => AFTN_Group::is_group( $cid ) ? 0 : AFTN_Source::related_collection( $f ),
						'years'        => 0,
						'coverage'     => 0,
					);
					if ( AFTN_Group::is_group( $cid ) ) {
						$comb             = AFTN_Group::combined( $cid );
						$info['coverage'] = AFTN_Group::COLLECTION_FIELD === (int) $f ? count( AFTN_Group::members( $cid ) ) : (int) ( $comb[ $f ]['coverage'] ?? 0 );
					}
					if ( $info['supported'] && $total ) {
						try {
							$map              = AFTN_Source::values( $cid, $f );
							$cats             = AFTN_Engine::categories( $map, $ids );
							$info['distinct'] = count( $cats );
							$info['filled']   = count( array_intersect_key( $map, $ids ) );
							$info['pct']      = round( 100 * $info['filled'] / $total );
							if ( 'date' === $kind ) {
								$info['years'] = count( AFTN_Engine::categories( AFTN_Engine::apply_bin( $map, 'year' ), $ids ) );
							}
						} catch ( \Throwable $e ) {
							$info['supported'] = false;
						}
					}
					$info['suggest'] = self::suggest( $info, $total );
					$info['title']   = self::default_title( $info, $info['suggest'][0] ?? 'bar' );
					$info['note']    = self::note( $info );
					$out[ (int) $f ] = $info;
				}
				return array(
					'total'  => $total,
					'fields' => $out,
				);
			}
		);
	}

	/**
	 * Gráficos sugeridos para um metadado, do mais ao menos indicado.
	 *
	 * @param array $i     Perfil.
	 * @param int   $total Itens.
	 * @return string[]
	 */
	public static function suggest( array $i, $total ) {
		if ( ! $i['supported'] ) {
			return array();
		}
		$d = $i['distinct'];
		switch ( $i['kind'] ) {
			case 'date':
				return array( 'column', 'line', 'table', 'card' );
			case 'numeric':
				return array( 'card', 'column', 'bar', 'table' );
			case 'geocoordinate':
				return array( 'geo', 'table' );
			case 'control':
				return array( 'donut', 'bar', 'table' );
			case 'core_title':
			case 'core_description':
				return array( 'card', 'table' );
		}
		// Quase um valor diferente por item (códigos, títulos): gráfico pouco útil.
		if ( $total && $d > 30 && $d >= 0.8 * $i['filled'] ) {
			return array( 'table', 'card', 'cloud' );
		}
		if ( $d <= 6 ) {
			return array( 'donut', 'bar', 'column', 'table' );
		}
		if ( $d <= 30 ) {
			return array( 'bar', 'tree', 'donut', 'table', 'cloud' );
		}
		return array( 'bar', 'table', 'cloud', 'tree' );
	}

	/**
	 * Observação curta sobre o metadado (mostrada no assistente).
	 *
	 * @param array $i     Perfil.
	 * @return string
	 */
	public static function note( array $i ) {
		if ( ! $i['supported'] ) {
			return __( 'Tipo ainda não suportado nos gráficos.', 'repolens-analytics-for-tainacan' );
		}
		if ( ! $i['filled'] ) {
			return __( 'Nenhum item publicado tem este metadado preenchido.', 'repolens-analytics-for-tainacan' );
		}
		if ( in_array( $i['kind'], array( 'core_title', 'core_description' ), true ) || ( ! in_array( $i['kind'], array( 'date', 'numeric', 'geocoordinate', 'control' ), true ) && $i['distinct'] > 30 && $i['distinct'] >= 0.8 * $i['filled'] ) ) {
			return __( 'Quase todo item tem um valor diferente: serve mais para contagem ou tabela do que para gráfico.', 'repolens-analytics-for-tainacan' );
		}
		if ( 'date' === $i['kind'] && $i['years'] > 40 ) {
			return __( 'Muitos anos: considere agrupar por década.', 'repolens-analytics-for-tainacan' );
		}
		return '';
	}

	/**
	 * Título sugerido.
	 *
	 * @param array  $i     Perfil (ou null para total de itens).
	 * @param string $chart Gráfico.
	 * @return string
	 */
	public static function default_title( $i, $chart ) {
		if ( 'fill' === $chart ) {
			return __( 'Preenchimento dos metadados', 'repolens-analytics-for-tainacan' );
		}
		if ( ! $i ) {
			return __( 'Total de itens', 'repolens-analytics-for-tainacan' );
		}
		$name = $i['name'];
		if ( 'geo' === $chart ) {
			/* translators: %s: metadado */
			return sprintf( __( 'Mapa: %s', 'repolens-analytics-for-tainacan' ), $name );
		}
		if ( 'date' === $i['kind'] ) {
			/* translators: %s: metadado */
			return sprintf( __( 'Itens por ano (%s)', 'repolens-analytics-for-tainacan' ), $name );
		}
		if ( 'card' === $chart && 'numeric' === $i['kind'] ) {
			/* translators: %s: metadado */
			return sprintf( __( 'Total de %s', 'repolens-analytics-for-tainacan' ), mb_strtolower( $name ) );
		}
		if ( 'card' === $chart ) {
			/* translators: %s: metadado */
			return sprintf( __( '%s diferentes', 'repolens-analytics-for-tainacan' ), $name );
		}
		/* translators: %s: metadado */
		return sprintf( __( 'Itens por %s', 'repolens-analytics-for-tainacan' ), mb_strtolower( $name ) );
	}

	/**
	 * Visualização pronta para um metadado e um gráfico.
	 *
	 * @param array|null $i     Perfil (null = total de itens).
	 * @param string     $chart Gráfico.
	 * @param array      $extra Ajustes.
	 * @return array
	 */
	public static function widget( $i, $chart, array $extra = array() ) {
		$w = array(
			'field'        => $i ? (int) $i['id'] : 0,
			'title'        => self::default_title( $i, $chart ),
			'chart'        => $chart,
			'op'           => 'count',
			'sort'         => 'auto',
			'limit'        => 15,
			'width'        => in_array( $chart, array( 'card', 'donut' ), true ) ? 'third' : ( in_array( $chart, array( 'geo', 'column', 'line', 'stack', 'heat', 'fill' ), true ) ? 'full' : 'half' ),
			'height'       => 'auto',
			'color'        => '',
			'group'        => 0,
			'local'        => 0,
			'local_value'  => '',
			'target'       => 0,
			'target_field' => 0,
			'bin'          => '',
			'gbin'         => '',
		);
		if ( $i && 'date' === $i['kind'] && in_array( $chart, array( 'column', 'line', 'table', 'bar' ), true ) ) {
			$w['bin'] = $i['years'] > 40 ? 'decade' : 'year';
			if ( $i['years'] > 40 ) {
				/* translators: %s: metadado */
				$w['title'] = sprintf( __( 'Itens por década (%s)', 'repolens-analytics-for-tainacan' ), $i['name'] );
			}
		}
		if ( $i && 'card' === $chart ) {
			$w['op'] = 'numeric' === $i['kind'] ? 'sum' : 'distinct';
		}
		if ( 'donut' === $chart ) {
			$w['limit'] = 6;
		}
		return array_merge( $w, $extra );
	}

	/**
	 * Escolhe metadados por regra.
	 *
	 * @param array    $fields Perfis.
	 * @param callable $test   Filtro.
	 * @param int      $max    Quantidade.
	 * @return array
	 */
	private static function pick( array $fields, callable $test, $max ) {
		$list = array_filter( $fields, $test );
		uasort(
			$list,
			function ( $a, $b ) {
				return $b['pct'] <=> $a['pct'];
			}
		);
		return array_slice( $list, 0, $max, true );
	}

	/**
	 * Metadados "categóricos" úteis: taxonomias e listas com poucas categorias.
	 *
	 * @param array $i Perfil.
	 * @return bool
	 */
	private static function categorical( array $i ) {
		return AFTN_Group::COLLECTION_FIELD !== (int) $i['id'] && $i['supported'] && $i['pct'] >= 20 && $i['distinct'] >= 2 && $i['distinct'] <= 60
			&& in_array( $i['kind'], array( 'taxonomy', 'simple', 'relationship' ), true )
			&& ! ( $i['distinct'] > 30 && $i['distinct'] >= 0.8 * $i['filled'] );
	}

	/**
	 * Modelos de painel. Cada um diz se pode ser usado na coleção.
	 *
	 * @param int $cid Coleção.
	 * @return array chave => [nome, descrição, disponível, motivo]
	 */
	public static function templates( $cid ) {
		$p               = self::profile( $cid );
		$f               = $p['fields'];
		$dates           = self::pick(
			$f,
			function ( $i ) {
				return 'date' === $i['kind'] && $i['filled'];
			},
			1
		);
		$cats            = self::pick( $f, array( __CLASS__, 'categorical' ), 4 );
		$geo             = self::pick(
			$f,
			function ( $i ) {
				return 'geocoordinate' === $i['kind'] && $i['filled'];
			},
			1
		);
		$ctrl            = self::pick(
			$f,
			function ( $i ) {
				return 'control' === $i['kind'];
			},
			2
		);
		$out             = array(
			'auto'    => array( __( 'Visão geral', 'repolens-analytics-for-tainacan' ), __( 'Total de itens, evolução no tempo, principais categorias e mapa, conforme os metadados da coleção.', 'repolens-analytics-for-tainacan' ), true, '' ),
			'time'    => array( __( 'Evolução no tempo', 'repolens-analytics-for-tainacan' ), __( 'Quantos itens por ano e por década, e como as categorias mudam ao longo do tempo.', 'repolens-analytics-for-tainacan' ), (bool) $dates, __( 'Precisa de um metadado do tipo Data preenchido.', 'repolens-analytics-for-tainacan' ) ),
			'profile' => array( __( 'Perfil do acervo', 'repolens-analytics-for-tainacan' ), __( 'Como o acervo se distribui entre as categorias de cada metadado.', 'repolens-analytics-for-tainacan' ), count( $cats ) >= 1, __( 'Precisa de taxonomia ou lista de opções com poucas categorias.', 'repolens-analytics-for-tainacan' ) ),
			'quality' => array( __( 'Qualidade do acervo', 'repolens-analytics-for-tainacan' ), __( 'Preenchimento dos metadados, itens com miniatura e tipo de documento.', 'repolens-analytics-for-tainacan' ), true, '' ),
			'map'     => array( __( 'Cobertura geográfica', 'repolens-analytics-for-tainacan' ), __( 'Mapa com as coordenadas dos itens e as categorias ligadas a lugares.', 'repolens-analytics-for-tainacan' ), (bool) $geo, __( 'Precisa de um metadado de coordenadas preenchido.', 'repolens-analytics-for-tainacan' ) ),
			'cross'   => array( __( 'Cruzamentos', 'repolens-analytics-for-tainacan' ), __( 'Relações entre dois metadados: colunas empilhadas, mapa de calor e rede.', 'repolens-analytics-for-tainacan' ), count( $cats ) >= 2 || ( $dates && $cats ), __( 'Precisa de dois metadados com categorias (ou uma data e uma categoria).', 'repolens-analytics-for-tainacan' ) ),
		);
		$taxes           = self::pick(
			$f,
			function ( $i ) {
				return 'taxonomy' === $i['kind'] && $i['filled'];
			},
			1
		);
		$out['taxonomy'] = array( __( 'Panorama da taxonomia', 'repolens-analytics-for-tainacan' ), __( 'Termos mais usados, termos de nível superior e como eles se distribuem pelas coleções e pelo tempo.', 'repolens-analytics-for-tainacan' ), (bool) $taxes, __( 'Precisa de uma taxonomia com itens vinculados.', 'repolens-analytics-for-tainacan' ) );
		if ( AFTN_Group::is_group( $cid ) ) {
			$out['collections'] = array( __( 'Comparar coleções', 'repolens-analytics-for-tainacan' ), __( 'Itens por coleção, preenchimento dos metadados comuns e categorias de cada coleção.', 'repolens-analytics-for-tainacan' ), true, '' );
		}
		unset( $ctrl );
		return $out;
	}

	/**
	 * Monta um painel a partir de um modelo.
	 *
	 * @param int    $cid      Coleção.
	 * @param string $template Modelo (auto, time, profile, quality, map, cross, blank).
	 * @return array Painel (não salvo).
	 */
	public static function build( $cid, $template ) {
		$p     = self::profile( $cid );
		$f     = $p['fields'];
		$cols  = AFTN_Source::collection_options();
		$date  = self::pick(
			$f,
			function ( $i ) {
				return 'date' === $i['kind'] && $i['filled'];
			},
			1
		);
		$date  = $date ? reset( $date ) : null;
		$cats  = self::pick( $f, array( __CLASS__, 'categorical' ), 4 );
		$geo   = self::pick(
			$f,
			function ( $i ) {
				return 'geocoordinate' === $i['kind'] && $i['filled'];
			},
			1
		);
		$geo   = $geo ? reset( $geo ) : null;
		$nums  = self::pick(
			$f,
			function ( $i ) {
				return 'numeric' === $i['kind'] && $i['filled'];
			},
			1
		);
		$ctrl  = self::pick(
			$f,
			function ( $i ) {
				return 'control' === $i['kind'] && $i['filled'];
			},
			2
		);
		$total = self::widget( null, 'card' );
		$w     = array();
		$name  = AFTN_Source::name( $cid );
		$title = $name;
		$group = AFTN_Group::get( $cid );
		$coll  = $group && isset( $f[ AFTN_Group::COLLECTION_FIELD ] ) ? $f[ AFTN_Group::COLLECTION_FIELD ] : null;
		// Taxonomia principal: a da fonte (painel de taxonomia) ou a mais preenchida.
		$tax = null;
		if ( $group && 'taxonomy' === $group['source'] ) {
			$tax = $f[ AFTN_Group::field_id( 'tax:' . $group['taxonomy'] ) ] ?? null;
		}
		if ( ! $tax ) {
			$found = self::pick(
				$f,
				function ( $i ) {
					return 'taxonomy' === $i['kind'] && $i['filled'];
				},
				1
			);
			$tax   = $found ? reset( $found ) : null;
		}
		if ( 'auto' === $template && $group && 'taxonomy' === $group['source'] ) {
			$template = 'taxonomy';
		}

		switch ( $template ) {
			case 'blank':
				$w = array( $total );
				break;
			case 'time':
				$title = sprintf( /* translators: %s: coleção */ __( '%s: evolução no tempo', 'repolens-analytics-for-tainacan' ), $name );
				$w[]   = $total;
				if ( $date ) {
					$w[]   = self::widget( $date, 'column' );
					$w[]   = self::widget(
						$date,
						'line',
						array(
							'bin'   => 'decade',
							'title' => sprintf( /* translators: %s: metadado */ __( 'Itens por década (%s)', 'repolens-analytics-for-tainacan' ), $date['name'] ),
							'width' => 'half',
						)
					);
					$first = $cats ? reset( $cats ) : null;
					if ( $first ) {
						$w[] = self::widget(
							$date,
							'stack',
							array(
								'group' => $first['id'],
								'bin'   => 'decade',
								'title' => sprintf( /* translators: %s: metadado */ __( 'Décadas por %s', 'repolens-analytics-for-tainacan' ), mb_strtolower( $first['name'] ) ),
								'width' => 'half',
								'limit' => 20,
							)
						);
					}
				}
				break;
			case 'profile':
				$title = sprintf( /* translators: %s: coleção */ __( '%s: perfil do acervo', 'repolens-analytics-for-tainacan' ), $name );
				$w[]   = $total;
				foreach ( $cats as $c ) {
					$chart = $c['distinct'] <= 6 ? 'donut' : ( $c['distinct'] <= 20 ? 'bar' : 'tree' );
					$w[]   = self::widget(
						$c,
						$chart,
						$c['hierarchical'] ? array(
							'bin'   => 'root',
							'title' => sprintf( /* translators: %s: metadado */ __( 'Itens por %s (nível superior)', 'repolens-analytics-for-tainacan' ), mb_strtolower( $c['name'] ) ),
						) : array()
					);
				}
				break;
			case 'quality':
				$title = sprintf( /* translators: %s: coleção */ __( '%s: qualidade do acervo', 'repolens-analytics-for-tainacan' ), $name );
				$w[]   = $total;
				foreach ( $ctrl as $c ) {
					$w[] = self::widget( $c, 'donut', array( 'title' => $c['name'] ) );
				}
				$w[] = self::widget(
					null,
					'fill',
					array(
						'title' => __( 'Preenchimento dos metadados', 'repolens-analytics-for-tainacan' ),
						'limit' => 50,
						'sort'  => 'asc',
					)
				);
				break;
			case 'map':
				$title = sprintf( /* translators: %s: coleção */ __( '%s: cobertura geográfica', 'repolens-analytics-for-tainacan' ), $name );
				$w[]   = $total;
				if ( $geo ) {
					$w[] = self::widget( $geo, 'geo', array( 'limit' => 100 ) );
				}
				foreach ( array_slice( $cats, 0, 2, true ) as $c ) {
					$w[] = self::widget( $c, 'bar' );
				}
				break;
			case 'cross':
				$title = sprintf( /* translators: %s: coleção */ __( '%s: cruzamentos', 'repolens-analytics-for-tainacan' ), $name );
				$list  = array_values( $cats );
				if ( count( $list ) >= 2 ) {
					$a   = $list[0];
					$b   = $list[1];
					$w[] = self::widget(
						$a,
						'heat',
						array(
							'group' => $b['id'],
							'title' => sprintf( '%s × %s', $a['name'], $b['name'] ),
							'limit' => 20,
						)
					);
					$w[] = self::widget(
						$a,
						'network',
						array(
							'group' => $b['id'],
							'title' => sprintf( /* translators: 1: metadado, 2: metadado */ __( 'Relação entre %1$s e %2$s', 'repolens-analytics-for-tainacan' ), mb_strtolower( $a['name'] ), mb_strtolower( $b['name'] ) ),
							'width' => 'full',
							'limit' => 20,
						)
					);
				}
				if ( $date && $list ) {
					$w[] = self::widget(
						$date,
						'stack',
						array(
							'group' => $list[0]['id'],
							'bin'   => $date['years'] > 15 ? 'decade' : 'year',
							'title' => sprintf( /* translators: %s: metadado */ __( 'Ao longo do tempo, por %s', 'repolens-analytics-for-tainacan' ), mb_strtolower( $list[0]['name'] ) ),
							'limit' => 20,
						)
					);
				}
				break;
			case 'taxonomy':
				$title = $tax ? $tax['name'] : $name;
				$w[]   = $total;
				if ( $tax ) {
					$root = $tax['hierarchical'] ? array( 'bin' => 'root' ) : array();
					$w[]  = self::widget(
						$tax,
						'card',
						array(
							'op'    => 'count',
							'title' => __( 'Itens com termo', 'repolens-analytics-for-tainacan' ),
						)
					);
					$w[]  = self::widget(
						$tax,
						'card',
						array(
							'op'    => 'distinct',
							'title' => __( 'Termos usados', 'repolens-analytics-for-tainacan' ),
						)
					);
					$w[]  = self::widget( $tax, $tax['hierarchical'] ? 'donut' : 'bar', $root + array( 'title' => $tax['hierarchical'] ? sprintf( /* translators: %s: taxonomia */ __( '%s: nível superior', 'repolens-analytics-for-tainacan' ), $tax['name'] ) : sprintf( /* translators: %s: taxonomia */ __( 'Itens por %s', 'repolens-analytics-for-tainacan' ), mb_strtolower( $tax['name'] ) ) ) );
					$w[]  = self::widget(
						$tax,
						'tree',
						array(
							'title' => __( 'Termos mais usados', 'repolens-analytics-for-tainacan' ),
							'limit' => 40,
							'width' => 'full',
						)
					);
					if ( $coll ) {
						$w[] = self::widget(
							$coll,
							'heat',
							array(
								'group' => $tax['id'],
								'gbin'  => $tax['hierarchical'] ? 'root' : '',
								'title' => sprintf( /* translators: %s: taxonomia */ __( '%s por coleção', 'repolens-analytics-for-tainacan' ), $tax['name'] ),
								'width' => 'full',
								'limit' => 30,
							)
						);
					}
					if ( $date ) {
						$w[] = self::widget(
							$date,
							'stack',
							array(
								'group' => $tax['id'],
								'gbin'  => $tax['hierarchical'] ? 'root' : '',
								'bin'   => $date['years'] > 15 ? 'decade' : 'year',
								'title' => sprintf( /* translators: %s: taxonomia */ __( '%s ao longo do tempo', 'repolens-analytics-for-tainacan' ), $tax['name'] ),
								'limit' => 20,
							)
						);
					}
				}
				break;
			case 'collections':
				$title = sprintf( /* translators: %s: grupo */ __( '%s: comparação', 'repolens-analytics-for-tainacan' ), $name );
				$w[]   = $total;
				if ( $coll ) {
					$w[] = self::widget(
						$coll,
						'bar',
						array(
							'title' => __( 'Itens por coleção', 'repolens-analytics-for-tainacan' ),
							'limit' => 60,
						)
					);
					foreach ( array_slice( $cats, 0, 2, true ) as $c ) {
						if ( AFTN_Group::COLLECTION_FIELD === (int) $c['id'] ) {
							continue;
						}
						$w[] = self::widget(
							$coll,
							'stack',
							array(
								'group' => $c['id'],
								'gbin'  => $c['hierarchical'] ? 'root' : '',
								'title' => sprintf( /* translators: %s: metadado */ __( '%s em cada coleção', 'repolens-analytics-for-tainacan' ), $c['name'] ),
								'limit' => 30,
							)
						);
					}
				}
				$w[] = self::widget(
					null,
					'fill',
					array(
						'title' => __( 'Preenchimento dos metadados comuns', 'repolens-analytics-for-tainacan' ),
						'limit' => 50,
						'sort'  => 'asc',
					)
				);
				break;
			default: // Visão geral (automático).
				$title = $name;
				$w[]   = $total;
				if ( $coll ) {
					$w[] = self::widget(
						$coll,
						'bar',
						array(
							'title' => __( 'Itens por coleção', 'repolens-analytics-for-tainacan' ),
							'limit' => 60,
						)
					);
				}
				foreach ( $nums as $n ) {
					$w[] = self::widget( $n, 'card' );
				}
				if ( $date ) {
					$w[] = self::widget( $date, 'column' );
				}
				foreach ( array_slice( $cats, 0, 3, true ) as $c ) {
					$w[] = self::widget( $c, $c['distinct'] <= 6 ? 'donut' : 'bar' );
				}
				if ( $geo ) {
					$w[] = self::widget( $geo, 'geo', array( 'limit' => 100 ) );
				}
		}

		// Filtros para os visitantes: até 3 metadados com categorias.
		$filters = array();
		foreach ( $cats as $c ) {
			if ( $c['distinct'] <= 60 && count( $filters ) < 3 ) {
				$filters[] = (int) $c['id'];
			}
		}
		$panel = array(
			'collection'  => (int) $cid,
			'title'       => $title,
			'description' => '',
			'filter'      => $filters[0] ?? 0,
			'filters'     => 'blank' === $template ? array() : $filters,
			'crossfilter' => 'blank' !== $template,
			'widgets'     => $w,
		);
		if ( $group ) {
			$panel['source']      = $group['source'];
			$panel['collections'] = $group['collections'];
			$panel['taxonomy']    = $group['taxonomy'];
			$panel['mapping']     = $group['mapping'];
			if ( $coll && ! in_array( AFTN_Group::COLLECTION_FIELD, $panel['filters'], true ) && 'blank' !== $template ) {
				array_unshift( $panel['filters'], AFTN_Group::COLLECTION_FIELD );
				$panel['filters'] = array_slice( $panel['filters'], 0, 4 );
			}
		}
		return $panel;
	}
}
