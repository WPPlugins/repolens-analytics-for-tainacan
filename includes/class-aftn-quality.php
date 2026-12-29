<?php
/**
 * Diagnóstico interno de qualidade de metadados e taxonomias.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calcula o relatório de qualidade de uma coleção.
 *
 * Diferente do painel público, considera também itens privados ou em
 * rascunho (conforme o escopo escolhido) e metadados privados. Só é usado
 * em telas do admin protegidas pela capacidade do plugin.
 */
class AFTN_Quality {

	const MAX_ITEMS    = 50000;
	const MAX_DISTINCT = 20000;
	const MAX_LINKS    = 300000;
	const EXAMPLES     = 5;

	/**
	 * Escopos de itens.
	 *
	 * @return array chave => [rótulo, status]
	 */
	public static function scopes() {
		return array(
			'public'   => array( __( 'Somente publicados', 'repolens-analytics-for-tainacan' ), array( 'publish' ) ),
			'internal' => array( __( 'Publicados e privados', 'repolens-analytics-for-tainacan' ), array( 'publish', 'private' ) ),
			'all'      => array( __( 'Todos, exceto lixeira (inclui rascunhos)', 'repolens-analytics-for-tainacan' ), array( 'publish', 'private', 'draft', 'pending', 'future' ) ),
		);
	}

	/**
	 * Nomes legíveis dos status.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'publish' => __( 'Publicado', 'repolens-analytics-for-tainacan' ),
			'private' => __( 'Privado', 'repolens-analytics-for-tainacan' ),
			'draft'   => __( 'Rascunho', 'repolens-analytics-for-tainacan' ),
			'pending' => __( 'Pendente', 'repolens-analytics-for-tainacan' ),
			'future'  => __( 'Agendado', 'repolens-analytics-for-tainacan' ),
			'trash'   => __( 'Lixeira', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Tipos de problema nos valores.
	 *
	 * @return array
	 */
	public static function issue_labels() {
		return array(
			'spaces'   => __( 'Espaços extras (início, fim ou duplicados)', 'repolens-analytics-for-tainacan' ),
			'variants' => __( 'Variantes de grafia (maiúsculas, acentos, pontuação)', 'repolens-analytics-for-tainacan' ),
			'options'  => __( 'Fora da lista de opções do metadado', 'repolens-analytics-for-tainacan' ),
			'date'     => __( 'Data inválida (esperado AAAA-MM-DD)', 'repolens-analytics-for-tainacan' ),
			'numeric'  => __( 'Valor não numérico', 'repolens-analytics-for-tainacan' ),
			'geo'      => __( 'Coordenada inválida', 'repolens-analytics-for-tainacan' ),
			'broken'   => __( 'Relacionamento com item inexistente ou na lixeira', 'repolens-analytics-for-tainacan' ),
			'hidden'   => __( 'Relacionamento com item não publicado', 'repolens-analytics-for-tainacan' ),
			'html'     => __( 'Marcação HTML no valor', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Rótulos curtos (tabela de preenchimento).
	 *
	 * @return array
	 */
	public static function issue_short() {
		return array(
			'spaces'   => __( 'Espaços extras', 'repolens-analytics-for-tainacan' ),
			'variants' => __( 'Variantes de grafia', 'repolens-analytics-for-tainacan' ),
			'options'  => __( 'Fora das opções', 'repolens-analytics-for-tainacan' ),
			'date'     => __( 'Data inválida', 'repolens-analytics-for-tainacan' ),
			'numeric'  => __( 'Não numérico', 'repolens-analytics-for-tainacan' ),
			'geo'      => __( 'Coordenada inválida', 'repolens-analytics-for-tainacan' ),
			'broken'   => __( 'Vínculo quebrado', 'repolens-analytics-for-tainacan' ),
			'hidden'   => __( 'Vínculo não publicado', 'repolens-analytics-for-tainacan' ),
			'html'     => __( 'HTML no valor', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Escopo válido.
	 *
	 * @param string $scope Escopo pedido.
	 * @return string
	 */
	public static function scope( $scope ) {
		return isset( self::scopes()[ $scope ] ) ? $scope : 'internal';
	}

	/**
	 * Todas as coleções que não estão na lixeira (inclusive privadas).
	 *
	 * @return array ID => nome
	 */
	public static function collections() {
		$out = array();
		if ( ! class_exists( '\Tainacan\Repositories\Collections' ) ) {
			return $out;
		}
		try {
			$items = \Tainacan\Repositories\Collections::get_instance()->fetch(
				array(
					'posts_per_page' => -1,
					'post_status'    => array( 'publish', 'private', 'draft' ),
				),
				'OBJECT'
			);
			foreach ( is_array( $items ) ? $items : array() as $c ) {
				$out[ (int) $c->get_id() ] = $c->get_name();
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		natcasesort( $out );
		return $out;
	}

	/**
	 * Metadados da coleção, públicos e privados.
	 *
	 * @param int $cid Coleção.
	 * @return array ID => [name, type, kind, required, public, parent, options]
	 */
	public static function metadata( $cid ) {
		$out = array();
		try {
			$collection = new \Tainacan\Entities\Collection( (int) $cid );
			$list       = \Tainacan\Repositories\Metadata::get_instance()->fetch_by_collection(
				$collection,
				array(
					'posts_per_page'                 => -1,
					'post_status'                    => array( 'publish', 'private' ),
					'include_control_metadata_types' => true,
				)
			);
			if ( $list instanceof \WP_Query ) {
				$list = $list->posts;
			}
			// O Tainacan lista só metadados de primeiro nível; os filhos dos
			// compostos são buscados à parte.
			$list = (array) $list;
			foreach ( $list as $m ) {
				if ( is_object( $m ) && method_exists( $m, 'get_metadata_type' ) && 'compound' === AFTN_Source::kind_of_type( (string) $m->get_metadata_type() ) ) {
					$children = get_posts(
						array(
							'post_type'      => 'tainacan-metadatum',
							'post_parent'    => (int) $m->get_id(),
							'post_status'    => array( 'publish', 'private' ),
							'posts_per_page' => -1,
							'orderby'        => 'menu_order',
							'order'          => 'ASC',
						)
					);
					foreach ( $children as $child ) {
						$list[] = new \Tainacan\Entities\Metadatum( $child );
					}
				}
			}
			foreach ( $list as $m ) {
				if ( ! is_object( $m ) || ! method_exists( $m, 'get_id' ) ) {
					continue;
				}
				$type                      = (string) $m->get_metadata_type();
				$out[ (int) $m->get_id() ] = array(
					'name'     => (string) $m->get_name(),
					'type'     => $type,
					'kind'     => AFTN_Source::kind_of_type( $type ),
					'required' => method_exists( $m, 'is_required' ) && $m->is_required(),
					'public'   => 'publish' === $m->get_status(),
					'parent'   => (int) wp_get_post_parent_id( (int) $m->get_id() ),
					'options'  => (array) $m->get_metadata_type_options(),
				);
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		return $out;
	}

	/**
	 * Condição SQL dos itens do escopo.
	 *
	 * @param string $post_type Tipo de post da coleção.
	 * @param string $scope     Escopo.
	 * @return string
	 */
	private static function where( $post_type, $scope ) {
		global $wpdb;
		$statuses = self::scopes()[ self::scope( $scope ) ][1];
		$ph       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- só tabelas do $wpdb e placeholders gerados com array_fill(); valores passam por prepare().
		return $wpdb->prepare( "p.post_type=%s AND p.post_status IN ($ph)", array_merge( array( $post_type ), $statuses ) );
	}

	/**
	 * Tipo de post de uma coleção.
	 *
	 * @param int $cid Coleção.
	 * @return string
	 */
	private static function post_type( $cid ) {
		return 'tnc_col_' . absint( $cid ) . '_item';
	}

	/**
	 * Itens do escopo: ID => [título, status].
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @return array
	 * @throws \RuntimeException Acima do limite.
	 */
	public static function items( $cid, $scope ) {
		global $wpdb;
		$where = self::where( self::post_type( $cid ), $scope );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_status FROM {$wpdb->posts} p WHERE $where ORDER BY p.ID LIMIT %d", self::MAX_ITEMS + 1 ), ARRAY_N );
		if ( count( (array) $rows ) > self::MAX_ITEMS ) {
			/* translators: %s: limite */
			throw new \RuntimeException( esc_html( sprintf( __( 'Coleção com mais de %s itens no escopo: limite desta versão.', 'repolens-analytics-for-tainacan' ), number_format_i18n( self::MAX_ITEMS ) ) ) );
		}
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r[0] ] = array( (string) $r[1], (string) $r[2] );
		}
		return $out;
	}

	/**
	 * Metadados avaliados na completude: descritivos (exclui os de controle e
	 * os filhos de compostos, que contam pelo composto).
	 *
	 * @param array $meta Metadados.
	 * @return array
	 */
	public static function evaluated( array $meta ) {
		return array_filter(
			$meta,
			function ( $m ) use ( $meta ) {
				return 'control' !== $m['kind'] && ! ( $m['parent'] && isset( $meta[ $m['parent'] ] ) );
			}
		);
	}

	/**
	 * IDs (como chaves) dos itens do escopo com valor no metadado.
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @param int    $mid   Metadado.
	 * @param array  $meta  Metadados.
	 * @return array
	 */
	public static function filled( $cid, $scope, $mid, array $meta ) {
		global $wpdb;
		$m     = $meta[ $mid ];
		$where = self::where( self::post_type( $cid ), $scope );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		switch ( $m['kind'] ) {
			case 'core_title':
				$ids = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE $where AND TRIM(p.post_title)<>''" );
				break;
			case 'core_description':
				$ids = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE $where AND TRIM(p.post_content)<>''" );
				break;
			case 'taxonomy':
				$slug = self::taxonomy_slug( $m );
				$ids  = $slug ? $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE $where AND tt.taxonomy=%s", $slug ) ) : array();
				break;
			case 'compound':
				$children = array();
				foreach ( $meta as $id => $c ) {
					if ( (int) $c['parent'] === (int) $mid ) {
						$children[] = (string) $id;
					}
				}
				if ( ! $children ) {
					$ids = array();
					break;
				}
				$ph = implode( ',', array_fill( 0, count( $children ), '%s' ) );
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders gerados com array_fill() para a lista IN.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE $where AND m.meta_key IN ($ph) AND TRIM(m.meta_value)<>''", $children ) );
				break;
			default:
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE $where AND m.meta_key=%s AND TRIM(m.meta_value)<>''", (string) $mid ) );
		}
		// phpcs:enable
		return array_fill_keys( array_map( 'intval', (array) $ids ), true );
	}

	/**
	 * Slug da taxonomia ligada ao metadado.
	 *
	 * @param array $m Metadado.
	 * @return string
	 */
	private static function taxonomy_slug( array $m ) {
		$tid = absint( $m['options']['taxonomy_id'] ?? 0 );
		return $tid ? 'tnc_tax_' . $tid : '';
	}

	/**
	 * Chave para comparar grafias: sem acentos, minúsculas, sem pontuação e
	 * com espaços simples.
	 *
	 * @param string $v Valor.
	 * @return string
	 */
	public static function norm_key( $v ) {
		$v = remove_accents( wp_strip_all_tags( (string) $v ) );
		$v = function_exists( 'mb_strtolower' ) ? mb_strtolower( $v, 'UTF-8' ) : strtolower( $v );
		$v = preg_replace( '/[\p{P}\p{S}]+/u', ' ', $v );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $v ) );
	}

	/**
	 * Relatório completo (com cache por versão da coleção).
	 *
	 * @param int    $cid     Coleção.
	 * @param string $scope   Escopo.
	 * @param bool   $refresh Ignora o cache.
	 * @return array
	 */
	public static function report( $cid, $scope, $refresh = false ) {
		$scope   = self::scope( $scope );
		$compute = function () use ( $cid, $scope ) {
			return self::compute( $cid, $scope );
		};
		return AFTN_Cache::remember( array( 'quality', (int) $cid, $scope, 'v2' ), array( $cid ), $compute, null, (bool) $refresh );
	}

	/**
	 * Calcula o relatório.
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @return array
	 */
	public static function compute( $cid, $scope ) {
		global $wpdb;
		$start = microtime( true );
		$cid   = absint( $cid );
		$ptype = self::post_type( $cid );
		$meta  = self::metadata( $cid );
		$items = self::items( $cid, $scope );
		$total = count( $items );
		$where = self::where( $ptype, $scope );

		// Itens por status (todos, para referência).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT post_status, COUNT(*) n FROM {$wpdb->posts} WHERE post_type=%s AND post_status NOT IN ('auto-draft','inherit') GROUP BY post_status", $ptype ), ARRAY_A );
		$labels = self::status_labels();
		$status = array();
		foreach ( (array) $rows as $r ) {
			$status[ $labels[ $r['post_status'] ] ?? $r['post_status'] ] = (int) $r['n'];
		}
		arsort( $status );

		// Completude por metadado e por item.
		$evaluated = self::evaluated( $meta );
		$score     = array_fill_keys( array_keys( $items ), 0 );
		$req_miss  = array();
		$fields    = array();
		foreach ( $evaluated as $mid => $m ) {
			$filled = array_intersect_key( self::filled( $cid, $scope, $mid, $meta ), $items );
			foreach ( $filled as $id => $_ ) {
				++$score[ $id ];
			}
			if ( $m['required'] ) {
				foreach ( $items as $id => $_ ) {
					if ( ! isset( $filled[ $id ] ) ) {
						$req_miss[ $id ] = ( $req_miss[ $id ] ?? 0 ) + 1;
					}
				}
			}
			$fields[ $mid ] = array(
				'name'     => $m['name'],
				'kind'     => $m['kind'],
				'type'     => self::type_label( $m['type'] ),
				'required' => $m['required'],
				'public'   => $m['public'],
				'filled'   => count( $filled ),
				'pct'      => $total ? round( 100 * count( $filled ) / $total, 1 ) : 0,
				'distinct' => null,
				'issues'   => array(),
			);
		}

		// Problemas de valores (metadados gravados em postmeta).
		foreach ( $meta as $mid => $m ) {
			if ( in_array( $m['kind'], array( 'core_title', 'core_description', 'taxonomy', 'compound', 'control', 'user' ), true ) ) {
				continue;
			}
			$checked = self::check_values( $mid, $m, $where );
			$target  = isset( $fields[ $mid ] ) ? $mid : (int) $m['parent'];
			if ( ! isset( $fields[ $target ] ) ) {
				continue;
			}
			if ( $target === $mid ) {
				$fields[ $mid ]['distinct'] = $checked['distinct'];
				$fields[ $mid ]['partial']  = $checked['partial'];
			}
			foreach ( $checked['issues'] as $type => $issue ) {
				// Filhos de compostos: o problema aparece no composto, com o nome do filho.
				if ( $target !== $mid ) {
					$issue['child'] = $m['name'];
					$type          .= ':' . $mid;
				}
				$fields[ $target ]['issues'][ $type ] = $issue;
			}
		}

		// Título: grafias repetidas podem indicar duplicatas de itens.
		$dups = self::duplicate_titles( $where );

		// Documento e miniatura.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$with_doc   = $wpdb->get_col( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} t ON t.post_id=p.ID AND t.meta_key='document_type' AND t.meta_value<>'empty' JOIN {$wpdb->postmeta} d ON d.post_id=p.ID AND d.meta_key='document' AND d.meta_value<>'' WHERE $where" );
		$with_thumb = $wpdb->get_col( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_thumbnail_id' AND m.meta_value<>'' AND m.meta_value<>'0' WHERE $where" );
		// phpcs:enable
		$no_doc   = $total - count( array_intersect_key( array_fill_keys( array_map( 'intval', $with_doc ), 1 ), $items ) );
		$no_thumb = $total - count( array_intersect_key( array_fill_keys( array_map( 'intval', $with_thumb ), 1 ), $items ) );

		// Distribuição da completude e itens com mais lacunas.
		$n_eval = max( 1, count( $evaluated ) );
		$hist   = array(
			'0–24%'  => 0,
			'25–49%' => 0,
			'50–74%' => 0,
			'75–99%' => 0,
			'100%'   => 0,
		);
		$sum    = 0;
		foreach ( $score as $id => $s ) {
			$pct  = 100 * $s / $n_eval;
			$sum += $pct;
			if ( $pct >= 100 ) {
				++$hist['100%'];
			} elseif ( $pct >= 75 ) {
				++$hist['75–99%'];
			} elseif ( $pct >= 50 ) {
				++$hist['50–74%'];
			} elseif ( $pct >= 25 ) {
				++$hist['25–49%'];
			} else {
				++$hist['0–24%'];
			}
		}
		// Obrigatórios vazios primeiro; depois, menor completude.
		$order = array_keys( $score );
		usort(
			$order,
			function ( $a, $b ) use ( $score, $req_miss ) {
				return array( -( $req_miss[ $a ] ?? 0 ), $score[ $a ], $a ) <=> array( -( $req_miss[ $b ] ?? 0 ), $score[ $b ], $b );
			}
		);
		$worst = array();
		foreach ( array_slice( $order, 0, 50 ) as $id ) {
			$s = $score[ $id ];
			if ( $s >= $n_eval && empty( $req_miss[ $id ] ) ) {
				break;
			}
			$worst[] = array(
				'id'      => $id,
				'title'   => $items[ $id ][0],
				'status'  => $labels[ $items[ $id ][1] ] ?? $items[ $id ][1],
				'pct'     => round( 100 * $s / $n_eval ),
				'missing' => $n_eval - $s,
				'req'     => (int) ( $req_miss[ $id ] ?? 0 ),
			);
		}

		// Taxonomias usadas pela coleção (o diagnóstico fica na subaba Taxonomias).
		$taxonomies = array();
		foreach ( $meta as $mid => $m ) {
			$tid = absint( $m['options']['taxonomy_id'] ?? 0 );
			if ( 'taxonomy' === $m['kind'] && $tid ) {
				$taxonomies[ $mid ] = array(
					'name'        => $m['name'],
					'taxonomy_id' => $tid,
					'taxonomy'    => get_the_title( $tid ),
				);
			}
		}

		$issues = 0;
		foreach ( $fields as $f ) {
			foreach ( $f['issues'] as $i ) {
				$issues += $i['items'];
			}
		}

		return array(
			'collection' => $cid,
			'scope'      => $scope,
			'generated'  => time(),
			'seconds'    => round( microtime( true ) - $start, 2 ),
			'total'      => $total,
			'status'     => $status,
			'evaluated'  => count( $evaluated ),
			'avg'        => $total ? round( $sum / $total, 1 ) : 0,
			'complete'   => $hist['100%'],
			'req_items'  => count( $req_miss ),
			'required'   => count( array_filter( array_column( $evaluated, 'required' ) ) ),
			'no_doc'     => $no_doc,
			'no_thumb'   => $no_thumb,
			'hist'       => $hist,
			'fields'     => $fields,
			'titles'     => $dups,
			'worst'      => $worst,
			'taxonomies' => $taxonomies,
			'issues'     => $issues,
		);
	}

	/**
	 * Nome curto do tipo do metadado.
	 *
	 * @param string $type Classe.
	 * @return string
	 */
	public static function type_label( $type ) {
		$parts = explode( '\\', (string) $type );
		$name  = str_replace( '_', ' ', (string) end( $parts ) );
		$map   = array(
			'Core Title'       => __( 'Título (nativo)', 'repolens-analytics-for-tainacan' ),
			'Core Description' => __( 'Descrição (nativa)', 'repolens-analytics-for-tainacan' ),
			'Text'             => __( 'Texto simples', 'repolens-analytics-for-tainacan' ),
			'Textarea'         => __( 'Texto longo', 'repolens-analytics-for-tainacan' ),
			'Date'             => __( 'Data', 'repolens-analytics-for-tainacan' ),
			'Numeric'          => __( 'Numérico', 'repolens-analytics-for-tainacan' ),
			'Selectbox'        => __( 'Lista de seleção', 'repolens-analytics-for-tainacan' ),
			'Relationship'     => __( 'Relacionamento', 'repolens-analytics-for-tainacan' ),
			'Taxonomy'         => __( 'Taxonomia', 'repolens-analytics-for-tainacan' ),
			'Compound'         => __( 'Composto', 'repolens-analytics-for-tainacan' ),
			'User'             => __( 'Usuário', 'repolens-analytics-for-tainacan' ),
			'GeoCoordinate'    => __( 'Geocoordenada', 'repolens-analytics-for-tainacan' ),
			'URL'              => 'URL',
		);
		return $map[ $name ] ?? $name;
	}

	/**
	 * Verifica os valores de um metadado gravado em postmeta.
	 *
	 * @param int    $mid   Metadado.
	 * @param array  $m     Descritor.
	 * @param string $where Condição dos itens.
	 * @return array distinct, partial, issues[tipo => [items, values, examples]]
	 */
	private static function check_values( $mid, array $m, $where ) {
		$ctx    = self::analyze_values( $mid, $m, $where );
		$issues = array();
		$add    = function ( $key, $value, $n ) use ( &$issues ) {
			if ( ! isset( $issues[ $key ] ) ) {
				$issues[ $key ] = array(
					'items'    => 0,
					'values'   => 0,
					'examples' => array(),
				);
			}
			$issues[ $key ]['items']  += $n;
			$issues[ $key ]['values'] += 1;
			if ( count( $issues[ $key ]['examples'] ) < self::EXAMPLES ) {
				$value = (string) $value;
				$short = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 80, 'UTF-8' ) : substr( $value, 0, 80 );
				// Mantém espaços e quebras visíveis no exemplo.
				$issues[ $key ]['examples'][] = array( $short . ( $short !== $value ? '…' : '' ), $n );
			}
		};
		foreach ( $ctx['counts'] as $v => $n ) {
			$v = (string) $v;
			$c = self::classify( $v, $m, $ctx );
			foreach ( $c['issues'] as $type ) {
				if ( 'variants' === $type ) {
					continue;
				}
				$label = $v;
				if ( 'broken' === $type ) {
					/* translators: %s: ID do item */
					$label = sprintf( __( 'ID %s', 'repolens-analytics-for-tainacan' ), $v );
				} elseif ( 'hidden' === $type ) {
					$label = $ctx['rel'][ (int) $v ][1] . ' (#' . $v . ')';
				}
				$add( $type, $label, $n );
			}
		}
		if ( $ctx['groups'] ) {
			$items = 0;
			$vals  = 0;
			foreach ( $ctx['groups'] as $g ) {
				$items += array_sum( $g );
				$vals  += count( $g );
			}
			$issues['variants'] = array(
				'items'    => $items,
				'values'   => $vals,
				'groups'   => count( $ctx['groups'] ),
				'examples' => array(),
				'list'     => array_slice( $ctx['groups'], 0, 15 ),
			);
		}
		return array(
			'distinct' => count( $ctx['counts'] ),
			'partial'  => $ctx['partial'],
			'issues'   => $issues,
		);
	}

	/**
	 * Lê os valores distintos de um metadado e prepara o contexto usado na
	 * classificação: contagens, grupos de variantes com a grafia sugerida,
	 * opções da lista e situação dos itens relacionados.
	 *
	 * @param int    $mid   Metadado.
	 * @param array  $m     Descritor.
	 * @param string $where Condição dos itens.
	 * @return array
	 */
	private static function analyze_values( $mid, array $m, $where ) {
		global $wpdb;
		// BINARY evita que a collation agrupe "São Paulo" e "são paulo".
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value v, COUNT(DISTINCT m.post_id) n FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE $where AND m.meta_key=%s AND m.meta_value<>'' GROUP BY BINARY m.meta_value LIMIT %d", (string) $mid, self::MAX_DISTINCT + 1 ), ARRAY_N );
		$partial = count( $rows ) > self::MAX_DISTINCT;
		$type    = strtolower( $m['type'] );
		$ctx     = array(
			'counts'  => array(),
			'partial' => $partial,
			'long'    => false !== strpos( $type, 'textarea' ),
			'select'  => false !== strpos( $type, 'selectbox' ),
			'options' => array(),
			'groups'  => array(),
			'canon'   => array(),
			'rel'     => array(),
		);
		foreach ( array_slice( $rows, 0, self::MAX_DISTINCT ) as $r ) {
			if ( ! is_serialized( $r[0] ) ) {
				$ctx['counts'][ (string) $r[0] ] = (int) $r[1];
			}
		}
		if ( $ctx['select'] ) {
			$raw = $m['options']['options'] ?? '';
			foreach ( array_filter( array_map( 'trim', is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n/', (string) $raw ) ), 'strlen' ) as $opt ) {
				$ctx['options'][ $opt ] = self::norm_key( $opt );
			}
		}
		if ( 'relationship' === $m['kind'] ) {
			$ids = array();
			foreach ( array_keys( $ctx['counts'] ) as $v ) {
				if ( ctype_digit( (string) $v ) ) {
					$ids[] = (int) $v;
				}
			}
			foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
				$ph = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders gerados com array_fill() para a lista IN.
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status, post_title FROM {$wpdb->posts} WHERE ID IN ($ph)", $chunk ), ARRAY_N ) as $row ) {
					$ctx['rel'][ (int) $row[0] ] = array( $row[1], $row[2] );
				}
			}
			return $ctx;
		}
		if ( $ctx['long'] || in_array( $m['kind'], array( 'numeric', 'date', 'geocoordinate' ), true ) ) {
			return $ctx;
		}
		// Grupos de variantes e grafia sugerida para cada grupo.
		$groups = array();
		foreach ( $ctx['counts'] as $v => $n ) {
			$v = (string) $v;
			if ( strlen( $v ) > 300 ) {
				continue;
			}
			$key = self::norm_key( $v );
			if ( '' !== $key ) {
				$groups[ $key ][ $v ] = $n;
			}
		}
		foreach ( $groups as $g ) {
			if ( count( $g ) < 2 ) {
				continue;
			}
			arsort( $g );
			$ctx['groups'][] = $g;
			$canon           = self::canonical( $g );
			foreach ( $g as $v => $n ) {
				$ctx['canon'][ (string) $v ] = $canon;
			}
		}
		usort(
			$ctx['groups'],
			function ( $a, $b ) {
				return array_sum( $b ) <=> array_sum( $a );
			}
		);
		return $ctx;
	}

	/**
	 * Remove espaços nas pontas e repetidos (e quebras de linha).
	 *
	 * @param string $v Valor.
	 * @return string
	 */
	public static function clean_spaces( $v ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $v ) );
	}

	/**
	 * Grafia sugerida para um grupo de variantes.
	 *
	 * DOIs: minúsculas (DOIs não diferenciam maiúsculas). Demais: a grafia com
	 * mais letras acentuadas (em nomes em português e espanhol, a forma sem
	 * acento costuma ser a perda); em empate, a mais usada. Se ainda empatar,
	 * não há sugestão ('').
	 *
	 * @param array $group Valor => itens.
	 * @return string
	 */
	public static function canonical( array $group ) {
		$first = (string) array_key_first( $group );
		if ( preg_match( '~^\s*10\.\d{4,9}/~i', $first ) ) {
			$c = self::clean_spaces( $first );
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $c, 'UTF-8' ) : strtolower( $c );
		}
		$scored = array();
		foreach ( $group as $v => $n ) {
			$v        = (string) $v;
			$clean    = self::clean_spaces( wp_strip_all_tags( $v ) );
			$accents  = preg_match_all( '/[^\x00-\x7F]/u', $clean );
			$scored[] = array( (int) $accents, (int) $n, $clean );
		}
		usort(
			$scored,
			function ( $a, $b ) {
				return array( $b[0], $b[1] ) <=> array( $a[0], $a[1] );
			}
		);
		if ( isset( $scored[1] ) && $scored[0][0] === $scored[1][0] && $scored[0][1] === $scored[1][1] && $scored[0][2] !== $scored[1][2] ) {
			return '';
		}
		return $scored[0][2];
	}

	/**
	 * Problemas de um valor e correção sugerida.
	 *
	 * @param string $v   Valor.
	 * @param array  $m   Descritor.
	 * @param array  $ctx Contexto de analyze_values().
	 * @return array issues (tipos), suggest (string, '' = sem sugestão, null = remover o valor)
	 */
	private static function classify( $v, array $m, array $ctx ) {
		$issues  = array();
		$suggest = $v;
		$kind    = $m['kind'];
		if ( 'relationship' === $kind ) {
			if ( ctype_digit( $v ) ) {
				$st = $ctx['rel'][ (int) $v ][0] ?? null;
				if ( null === $st || 'trash' === $st ) {
					$issues[] = 'broken';
					$suggest  = null;
				} elseif ( 'publish' !== $st ) {
					$issues[] = 'hidden';
				}
			}
			return array(
				'issues'  => $issues,
				'suggest' => $suggest,
			);
		}
		$plain = ! in_array( $kind, array( 'numeric', 'date', 'geocoordinate' ), true );
		if ( $ctx['long'] ? trim( $v ) !== $v : ( self::clean_spaces( $v ) !== $v ) ) {
			$issues[] = 'spaces';
			$suggest  = $ctx['long'] ? trim( $suggest ) : self::clean_spaces( $suggest );
		}
		if ( $plain && preg_match( '/<\/?[a-z][^>]*>/i', $v ) ) {
			$issues[] = 'html';
			$suggest  = self::clean_spaces( wp_strip_all_tags( $suggest ) );
		}
		// Variantes: só é problema a grafia diferente da sugerida; sem
		// sugestão (empate), todas as grafias do grupo ficam para decisão.
		if ( isset( $ctx['canon'][ $v ] ) && $ctx['canon'][ $v ] !== $v ) {
			$issues[] = 'variants';
			$suggest  = '' !== $ctx['canon'][ $v ] ? $ctx['canon'][ $v ] : '';
		}
		if ( $ctx['select'] && $ctx['options'] && ! isset( $ctx['options'][ trim( $v ) ] ) ) {
			$issues[] = 'options';
			$match    = array_search( self::norm_key( $v ), $ctx['options'], true );
			$suggest  = false !== $match ? (string) $match : '';
		}
		if ( 'date' === $kind && ! self::valid_date( $v ) ) {
			$issues[] = 'date';
			$suggest  = self::fix_date( $v );
		}
		if ( 'numeric' === $kind && ! is_numeric( trim( $v ) ) ) {
			$issues[] = 'numeric';
			$n        = AFTN_Engine::to_number( $v );
			if ( null === $n && preg_match( '/-?\d+(?:[.,]\d+)?/', $v, $mm ) ) {
				$n = AFTN_Engine::to_number( $mm[0] );
			}
			$suggest = null === $n ? '' : rtrim( rtrim( number_format( $n, 6, '.', '' ), '0' ), '.' );
		}
		if ( 'geocoordinate' === $kind && ! self::valid_geo( $v ) ) {
			$issues[] = 'geo';
			$suggest  = '';
		}
		return array(
			'issues'  => $issues,
			'suggest' => $suggest,
		);
	}

	/**
	 * Converte datas comuns (DD/MM/AAAA, DD-MM-AAAA, AAAA/MM/DD) para
	 * AAAA-MM-DD. Devolve '' se não for possível ou se a data não existir.
	 *
	 * @param string $v Valor.
	 * @return string
	 */
	public static function fix_date( $v ) {
		$v = trim( $v );
		if ( preg_match( '/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $v, $m ) ) {
			list( , $d, $mo, $y ) = $m;
		} elseif ( preg_match( '/^(\d{4})[\/.\-](\d{1,2})[\/.\-](\d{1,2})$/', $v, $m ) ) {
			list( , $y, $mo, $d ) = $m;
		} else {
			return '';
		}
		return checkdate( (int) $mo, (int) $d, (int) $y ) ? sprintf( '%04d-%02d-%02d', $y, $mo, $d ) : '';
	}

	/**
	 * Metadados verificáveis na exportação para correção (valores em
	 * postmeta, sem os filhos de compostos).
	 *
	 * @param array $meta Metadados.
	 * @return array
	 */
	public static function correctable( array $meta ) {
		return array_filter(
			$meta,
			function ( $m ) use ( $meta ) {
				return ! in_array( $m['kind'], array( 'core_title', 'core_description', 'taxonomy', 'compound', 'control', 'user' ), true ) && ! ( $m['parent'] && isset( $meta[ $m['parent'] ] ) );
			}
		);
	}

	/**
	 * Linhas para a planilha de correção: só itens com problema, com todos os
	 * valores do metadado (o importador do Tainacan substitui o conjunto).
	 *
	 * @param int    $cid     Coleção.
	 * @param string $scope   Escopo.
	 * @param int[]  $only    Metadados a incluir (vazio = todos com problema).
	 * @param bool   $suggest Preenche a coluna de importação com a sugestão.
	 * @return array columns (ID => nome), rows
	 */
	public static function correction( $cid, $scope, array $only = array(), $suggest = true ) {
		global $wpdb;
		$scope = self::scope( $scope );
		$where = self::where( self::post_type( $cid ), $scope );
		$meta  = self::correctable( self::metadata( $cid ) );
		if ( $only ) {
			$meta = array_intersect_key( $meta, array_flip( $only ) );
		}
		$labels  = self::issue_short();
		$items   = array();
		$columns = array();
		foreach ( $meta as $mid => $m ) {
			$ctx = self::analyze_values( $mid, $m, $where );
			// Classificação por valor distinto (uma vez só).
			$class = array();
			foreach ( $ctx['counts'] as $v => $n ) {
				$c = self::classify( (string) $v, $m, $ctx );
				if ( $c['issues'] ) {
					$class[ (string) $v ] = $c;
				}
			}
			if ( ! $class ) {
				continue;
			}
			// Itens com pelo menos um valor problemático, com todos os valores.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
			$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE $where AND m.meta_key=%s AND m.meta_value<>'' ORDER BY m.post_id, m.meta_id", (string) $mid ), ARRAY_N );
			$by_item = array();
			foreach ( (array) $rows as $r ) {
				$by_item[ (int) $r[0] ][] = (string) $r[1];
			}
			foreach ( $by_item as $id => $values ) {
				$bad = array_intersect( $values, array_keys( $class ) );
				if ( ! $bad ) {
					continue;
				}
				$new   = array();
				$notes = array();
				$show  = function ( $v ) {
					return str_replace( array( "\r\n", "\r", "\n" ), '↵', (string) $v );
				};
				foreach ( $values as $v ) {
					if ( ! isset( $class[ $v ] ) ) {
						$new[] = $v;
						continue;
					}
					$c     = $class[ $v ];
					$types = array_map(
						function ( $t ) use ( $labels ) {
							return $labels[ $t ] ?? $t;
						},
						$c['issues']
					);
					if ( null === $c['suggest'] ) {
						/* translators: 1: valor, 2: problemas */
						$notes[] = sprintf( __( '"%1$s": %2$s → remover', 'repolens-analytics-for-tainacan' ), $show( $v ), implode( ', ', $types ) );
						if ( ! $suggest ) {
							$new[] = $v;
						}
					} elseif ( '' === $c['suggest'] ) {
						/* translators: 1: valor, 2: problemas */
						$notes[] = sprintf( __( '"%1$s": %2$s → sem sugestão, corrigir manualmente', 'repolens-analytics-for-tainacan' ), $show( $v ), implode( ', ', $types ) );
						$new[]   = $v;
					} elseif ( $c['suggest'] !== $v ) {
						/* translators: 1: valor, 2: problemas, 3: sugestão */
						$notes[] = sprintf( __( '"%1$s": %2$s → "%3$s"', 'repolens-analytics-for-tainacan' ), $show( $v ), implode( ', ', $types ), $c['suggest'] );
						$new[]   = $suggest ? $c['suggest'] : $v;
					} else {
						/* translators: 1: valor, 2: problemas */
						$notes[] = sprintf( __( '"%1$s": %2$s (verificar)', 'repolens-analytics-for-tainacan' ), $show( $v ), implode( ', ', $types ) );
						$new[]   = $v;
					}
				}
				$new = array_values( array_unique( $new ) );
				if ( ! $new && $m['required'] ) {
					$notes[] = __( 'metadado obrigatório: informe outro valor, senão o Tainacan recusa a célula vazia', 'repolens-analytics-for-tainacan' );
				}
				$items[ $id ][ $mid ] = array(
					'value'    => $new,
					'original' => $values,
					'notes'    => $notes,
				);
				$columns[ $mid ]      = $m['name'];
			}
		}
		// Colunas incluídas trazem o valor atual de todos os itens do arquivo:
		// uma célula vazia faria a importação apagar o valor do item.
		if ( $items && count( $columns ) > 1 ) {
			$ids = array_keys( $items );
			foreach ( $columns as $mid => $name ) {
				foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
					$ph = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- só tabelas do $wpdb e placeholders gerados com array_fill(); valores passam por prepare().
					$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s AND meta_value<>'' AND post_id IN ($ph) ORDER BY post_id, meta_id", array_merge( array( (string) $mid ), $chunk ) ), ARRAY_N );
					$current = array();
					foreach ( (array) $rows as $r ) {
						$current[ (int) $r[0] ][] = (string) $r[1];
					}
					foreach ( $chunk as $id ) {
						if ( ! isset( $items[ $id ][ $mid ] ) ) {
							$items[ $id ][ $mid ] = array(
								'value'    => $current[ $id ] ?? array(),
								'original' => $current[ $id ] ?? array(),
								'notes'    => array(),
							);
						}
					}
				}
			}
		}

		$out = array();
		if ( $items ) {
			ksort( $items );
			$ids = array_keys( $items );
			$ph  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders gerados com array_fill() para a lista IN.
			$titles = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE ID IN ($ph)", $ids ), OBJECT_K );
			foreach ( $items as $id => $cells ) {
				$out[] = array(
					'id'     => $id,
					'title'  => isset( $titles[ $id ] ) ? $titles[ $id ]->post_title : '',
					'status' => isset( $titles[ $id ] ) ? ( self::status_labels()[ $titles[ $id ]->post_status ] ?? $titles[ $id ]->post_status ) : '',
					'cells'  => $cells,
				);
			}
		}
		return array(
			'columns' => $columns,
			'rows'    => $out,
		);
	}

	/**
	 * Data AAAA-MM-DD válida.
	 *
	 * @param string $v Valor.
	 * @return bool
	 */
	public static function valid_date( $v ) {
		return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $v ), $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Coordenada "latitude,longitude" válida.
	 *
	 * @param string $v Valor.
	 * @return bool
	 */
	public static function valid_geo( $v ) {
		if ( ! preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/', $v, $m ) ) {
			return false;
		}
		return abs( (float) $m[1] ) <= 90 && abs( (float) $m[2] ) <= 180;
	}

	/**
	 * Títulos que se repetem (mesma grafia normalizada).
	 *
	 * @param string $where Condição dos itens.
	 * @return array lista de [título, quantidade]
	 */
	private static function duplicate_titles( $where ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$rows   = $wpdb->get_results( "SELECT p.post_title, COUNT(*) n FROM {$wpdb->posts} p WHERE $where AND p.post_title<>'' GROUP BY BINARY p.post_title", ARRAY_N );
		$groups = array();
		foreach ( (array) $rows as $r ) {
			$key = self::norm_key( $r[0] );
			if ( '' === $key ) {
				continue;
			}
			$groups[ $key ]['n']        = ( $groups[ $key ]['n'] ?? 0 ) + (int) $r[1];
			$groups[ $key ]['titles'][] = $r[0];
		}
		$out = array();
		foreach ( $groups as $g ) {
			if ( $g['n'] > 1 ) {
				$out[] = array( implode( ' / ', array_slice( array_unique( $g['titles'] ), 0, 3 ) ), $g['n'] );
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b[1] <=> $a[1];
			}
		);
		return array(
			'groups' => count( $out ),
			'list'   => array_slice( $out, 0, 20 ),
		);
	}

	/**
	 * Diagnóstico de uma taxonomia.
	 *
	 * @param array  $m     Metadado de taxonomia.
	 * @param string $where Condição dos itens.
	 * @return array
	 */
	public static function taxonomy_report( array $m, $where ) {
		global $wpdb;
		$tid  = absint( $m['options']['taxonomy_id'] ?? 0 );
		$slug = self::taxonomy_slug( $m );
		$out  = array(
			'name'         => $m['name'],
			'taxonomy'     => $tid ? get_the_title( $tid ) : '',
			'taxonomy_id'  => $tid,
			'terms'        => 0,
			'levels'       => array(),
			'depth'        => 0,
			'unused'       => array(),
			'unused_n'     => 0,
			'unused_all'   => 0,
			'no_desc'      => 0,
			'duplicates'   => array(),
			'spacing'      => array(),
			'orphans'      => array(),
			'redundant'    => 0,
			'generic'      => 0,
			'indexed'      => 0,
			'avg_terms'    => 0,
			'top'          => array(),
			'hierarchical' => false,
		);
		if ( ! $slug ) {
			return $out;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$terms = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, tt.parent, tt.description FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE tt.taxonomy=%s", $slug ), OBJECT_K );
		$usage = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, COUNT(DISTINCT p.ID) n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy=%s GROUP BY tt.term_id", $slug ), OBJECT_K );
		$all   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE p.post_type LIKE %s AND p.post_status NOT IN ('trash','auto-draft') AND tt.taxonomy=%s", 'tnc\_col\_%\_item', $slug ) );
		$links = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy=%s LIMIT %d", $slug, self::MAX_LINKS ), ARRAY_N );
		// phpcs:enable

		$out['terms'] = count( $terms );
		$used_all     = array_fill_keys( array_map( 'intval', (array) $all ), true );
		$children     = array();
		foreach ( $terms as $id => $t ) {
			$children[ (int) $t->parent ][] = (int) $id;
		}

		// Profundidade e caminho de cada termo.
		$depth = array();
		$path  = array();
		foreach ( $terms as $id => $t ) {
			$d     = 1;
			$names = array( $t->name );
			$seen  = array( (int) $id => true );
			$p     = (int) $t->parent;
			while ( $p && isset( $terms[ $p ] ) && ! isset( $seen[ $p ] ) ) {
				$seen[ $p ] = true;
				array_unshift( $names, $terms[ $p ]->name );
				$p = (int) $terms[ $p ]->parent;
				++$d;
			}
			if ( $p && ! isset( $terms[ $p ] ) ) {
				$out['orphans'][] = $t->name;
			}
			$depth[ $id ] = $d;
			$path[ $id ]  = implode( ' › ', $names );
		}
		$out['depth']        = $depth ? max( $depth ) : 0;
		$out['hierarchical'] = $out['depth'] > 1;
		foreach ( $depth as $d ) {
			/* translators: %d: nível */
			$label                   = sprintf( __( 'Nível %d', 'repolens-analytics-for-tainacan' ), $d );
			$out['levels'][ $label ] = ( $out['levels'][ $label ] ?? 0 ) + 1;
		}
		ksort( $out['levels'], SORT_NATURAL );

		// Uso, descrição, espaços e duplicatas.
		$norm = array();
		foreach ( $terms as $id => $t ) {
			$n = isset( $usage[ $id ] ) ? (int) $usage[ $id ]->n : 0;
			if ( ! $n ) {
				++$out['unused_n'];
				if ( count( $out['unused'] ) < 50 ) {
					$out['unused'][] = array( $path[ $id ], isset( $used_all[ (int) $id ] ), empty( $children[ (int) $id ] ) );
				}
			}
			if ( ! isset( $used_all[ (int) $id ] ) ) {
				++$out['unused_all'];
			}
			if ( '' === trim( (string) $t->description ) ) {
				++$out['no_desc'];
			}
			if ( trim( (string) preg_replace( '/\s+/u', ' ', $t->name ) ) !== $t->name ) {
				$out['spacing'][] = $path[ $id ];
			}
			$norm[ self::norm_key( $t->name ) ][] = (int) $id;
		}
		foreach ( $norm as $ids ) {
			if ( count( $ids ) > 1 ) {
				$out['duplicates'][] = array_map(
					function ( $id ) use ( $path, $usage ) {
						return array( $path[ $id ], isset( $usage[ $id ] ) ? (int) $usage[ $id ]->n : 0 );
					},
					$ids
				);
			}
		}
		$out['duplicates'] = array_slice( $out['duplicates'], 0, 30 );
		$out['spacing']    = array_slice( $out['spacing'], 0, 30 );
		$out['orphans']    = array_slice( $out['orphans'], 0, 30 );

		// Indexação por item: termo junto com seu ancestral; só termos genéricos.
		$by_item = array();
		foreach ( (array) $links as $l ) {
			$by_item[ (int) $l[0] ][ (int) $l[1] ] = true;
		}
		$out['indexed'] = count( $by_item );
		$sum            = 0;
		foreach ( $by_item as $set ) {
			$sum      += count( $set );
			$redundant = false;
			$generic   = $out['hierarchical'];
			foreach ( $set as $id => $_ ) {
				if ( empty( $children[ $id ] ) ) {
					$generic = false;
				}
				$p    = isset( $terms[ $id ] ) ? (int) $terms[ $id ]->parent : 0;
				$seen = array();
				while ( $p && ! isset( $seen[ $p ] ) ) {
					if ( isset( $set[ $p ] ) ) {
						$redundant = true;
						break;
					}
					$seen[ $p ] = true;
					$p          = isset( $terms[ $p ] ) ? (int) $terms[ $p ]->parent : 0;
				}
			}
			$out['redundant'] += $redundant ? 1 : 0;
			$out['generic']   += $generic ? 1 : 0;
		}
		$out['avg_terms'] = $by_item ? round( $sum / count( $by_item ), 1 ) : 0;

		$top = array();
		foreach ( $usage as $id => $u ) {
			if ( isset( $path[ $id ] ) ) {
				$top[ $path[ $id ] ] = (int) $u->n;
			}
		}
		arsort( $top );
		$out['top'] = array_slice( $top, 0, 15, true );
		return $out;
	}

	/**
	 * Itens do escopo sem valor em um metadado.
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @param int    $mid   Metadado.
	 * @return array ID => [título, status]
	 */
	public static function missing( $cid, $scope, $mid ) {
		$meta = self::metadata( $cid );
		if ( ! isset( $meta[ $mid ] ) ) {
			return array();
		}
		$items = self::items( $cid, self::scope( $scope ) );
		return array_diff_key( $items, self::filled( $cid, self::scope( $scope ), $mid, $meta ) );
	}

	/**
	 * Pendências por item (para CSV): metadados vazios e obrigatórios vazios.
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @return array
	 */
	public static function pending_by_item( $cid, $scope ) {
		$scope = self::scope( $scope );
		$meta  = self::metadata( $cid );
		$items = self::items( $cid, $scope );
		$eval  = self::evaluated( $meta );
		$miss  = array();
		foreach ( $eval as $mid => $m ) {
			$filled = self::filled( $cid, $scope, $mid, $meta );
			foreach ( $items as $id => $_ ) {
				if ( ! isset( $filled[ $id ] ) ) {
					$miss[ $id ][ $m['required'] ? 'req' : 'opt' ][] = $m['name'];
				}
			}
		}
		$out = array();
		foreach ( $items as $id => $it ) {
			$req   = $miss[ $id ]['req'] ?? array();
			$opt   = $miss[ $id ]['opt'] ?? array();
			$out[] = array(
				'id'       => $id,
				'title'    => $it[0],
				'status'   => self::status_labels()[ $it[1] ] ?? $it[1],
				'pct'      => count( $eval ) ? round( 100 * ( count( $eval ) - count( $req ) - count( $opt ) ) / count( $eval ) ) : 100,
				'required' => $req,
				'optional' => $opt,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return array( -count( $a['required'] ), $a['pct'] ) <=> array( -count( $b['required'] ), $b['pct'] );
			}
		);
		return $out;
	}

	/**
	 * Condição SQL dos itens de todas as coleções no escopo.
	 *
	 * @param string $scope Escopo.
	 * @return string
	 */
	private static function where_all( $scope ) {
		global $wpdb;
		$statuses = self::scopes()[ self::scope( $scope ) ][1];
		$ph       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- só tabelas do $wpdb e placeholders gerados com array_fill(); valores passam por prepare().
		return $wpdb->prepare( "p.post_type LIKE %s AND p.post_status IN ($ph)", array_merge( array( 'tnc\\_col\\_%\\_item' ), $statuses ) );
	}

	/**
	 * ID da coleção a partir do tipo de post do item.
	 *
	 * @param string $post_type tnc_col_N_item.
	 * @return int
	 */
	public static function collection_of( $post_type ) {
		return preg_match( '/^tnc_col_(\d+)_item$/', (string) $post_type, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * Taxonomias do Tainacan (publicadas, privadas e rascunhos).
	 *
	 * @return array ID => nome
	 */
	public static function taxonomies_list() {
		$out = array();
		if ( ! class_exists( '\Tainacan\Repositories\Taxonomies' ) ) {
			return $out;
		}
		try {
			$list = \Tainacan\Repositories\Taxonomies::get_instance()->fetch(
				array(
					'posts_per_page' => -1,
					'post_status'    => array( 'publish', 'private', 'draft' ),
				),
				'OBJECT'
			);
			foreach ( is_array( $list ) ? $list : array() as $t ) {
				$out[ (int) $t->get_id() ] = $t->get_name();
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		natcasesort( $out );
		return $out;
	}

	/**
	 * Coleções que têm metadado ligado a cada taxonomia.
	 *
	 * @return array taxonomy_id => [collection_id => nome do metadado]
	 */
	public static function taxonomy_usage_map() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = array();
		foreach ( array_keys( self::collections() ) as $cid ) {
			foreach ( self::metadata( $cid ) as $m ) {
				$tid = absint( $m['options']['taxonomy_id'] ?? 0 );
				if ( 'taxonomy' === $m['kind'] && $tid ) {
					$map[ $tid ][ $cid ] = $m['name'];
				}
			}
		}
		return $map;
	}

	/**
	 * Visão geral de todas as taxonomias (com cache).
	 *
	 * @param string $scope Escopo.
	 * @return array
	 */
	public static function taxonomies_overview( $scope ) {
		$scope = self::scope( $scope );
		return AFTN_Cache::remember(
			array( 'tax-overview', $scope, 'v1' ),
			array_keys( self::collections() ),
			function () use ( $scope ) {
				global $wpdb;
				$where = self::where_all( $scope );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
				$terms = $wpdb->get_results( "SELECT taxonomy, COUNT(*) n FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE 'tnc\\_tax\\_%' GROUP BY taxonomy", OBJECT_K );
				$items = $wpdb->get_results( "SELECT tt.taxonomy, COUNT(DISTINCT p.ID) n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy LIKE 'tnc\\_tax\\_%' GROUP BY tt.taxonomy", OBJECT_K );
				$used  = $wpdb->get_results( "SELECT tt.taxonomy, COUNT(DISTINCT tt.term_id) n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy LIKE 'tnc\\_tax\\_%' GROUP BY tt.taxonomy", OBJECT_K );
				// phpcs:enable
				$usage = self::taxonomy_usage_map();
				$out   = array();
				foreach ( self::taxonomies_list() as $tid => $name ) {
					$slug        = 'tnc_tax_' . $tid;
					$n_terms     = isset( $terms[ $slug ] ) ? (int) $terms[ $slug ]->n : 0;
					$out[ $tid ] = array(
						'name'        => $name,
						'terms'       => $n_terms,
						'items'       => isset( $items[ $slug ] ) ? (int) $items[ $slug ]->n : 0,
						'unused'      => $n_terms - ( isset( $used[ $slug ] ) ? (int) $used[ $slug ]->n : 0 ),
						'collections' => $usage[ $tid ] ?? array(),
					);
				}
				return $out;
			}
		);
	}

	/**
	 * Diagnóstico de uma taxonomia em todas as coleções (com cache).
	 *
	 * @param int    $tid     Taxonomia.
	 * @param string $scope   Escopo.
	 * @param bool   $refresh Recalcula.
	 * @return array
	 */
	public static function taxonomy_global( $tid, $scope, $refresh = false ) {
		$tid   = absint( $tid );
		$scope = self::scope( $scope );
		return AFTN_Cache::remember(
			array( 'taxq', $tid, $scope, 'v1' ),
			array_keys( self::collections() ),
			function () use ( $tid, $scope ) {
				global $wpdb;
				$start = microtime( true );
				$where = self::where_all( $scope );
				$name  = get_the_title( $tid );
				$r     = self::taxonomy_report(
					array(
						'name'    => $name,
						'options' => array( 'taxonomy_id' => $tid ),
					),
					$where
				);
				// Uso por coleção.
				$slug = 'tnc_tax_' . $tid;
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
				$linked = $wpdb->get_results( $wpdb->prepare( "SELECT p.post_type, COUNT(DISTINCT p.ID) n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy=%s GROUP BY p.post_type", $slug ), OBJECT_K );
				$totals = $wpdb->get_results( "SELECT p.post_type, COUNT(*) n FROM {$wpdb->posts} p WHERE $where GROUP BY p.post_type", OBJECT_K );
				// phpcs:enable
				$usage = self::taxonomy_usage_map()[ $tid ] ?? array();
				$cols  = self::collections();
				$rows  = array();
				$cids  = array_unique( array_merge( array_keys( $usage ), array_map( array( __CLASS__, 'collection_of' ), array_keys( $linked ) ) ) );
				foreach ( $cids as $cid ) {
					if ( ! $cid ) {
						continue;
					}
					$pt           = 'tnc_col_' . $cid . '_item';
					$total        = isset( $totals[ $pt ] ) ? (int) $totals[ $pt ]->n : 0;
					$n            = isset( $linked[ $pt ] ) ? (int) $linked[ $pt ]->n : 0;
					$rows[ $cid ] = array(
						'collection' => $cols[ $cid ] ?? sprintf( '#%d', $cid ),
						'metadatum'  => $usage[ $cid ] ?? '',
						'linked'     => $n,
						'total'      => $total,
						'pct'        => $total ? round( 100 * $n / $total, 1 ) : 0,
					);
				}
				uasort(
					$rows,
					function ( $a, $b ) {
						return $b['linked'] <=> $a['linked'];
					}
				);
				$r['by_collection'] = $rows;
				$r['scope']         = $scope;
				$r['generated']     = time();
				$r['seconds']       = round( microtime( true ) - $start, 2 );
				return $r;
			},
			null,
			(bool) $refresh
		);
	}

	/**
	 * Termos da taxonomia: ID => [nome, pai, descrição, caminho, nível].
	 *
	 * @param int $tid Taxonomia.
	 * @return array
	 */
	public static function taxonomy_terms( $tid ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$terms = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, tt.parent, tt.description FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE tt.taxonomy=%s", 'tnc_tax_' . absint( $tid ) ), OBJECT_K );
		$out   = array();
		foreach ( $terms as $id => $t ) {
			$names = array( $t->name );
			$seen  = array( (int) $id => true );
			$p     = (int) $t->parent;
			while ( $p && isset( $terms[ $p ] ) && ! isset( $seen[ $p ] ) ) {
				$seen[ $p ] = true;
				array_unshift( $names, $terms[ $p ]->name );
				$p = (int) $terms[ $p ]->parent;
			}
			$out[ (int) $id ] = array(
				'name'        => $t->name,
				'parent'      => (int) $t->parent,
				'description' => (string) $t->description,
				'path'        => implode( '>>', $names ),
				'level'       => count( $names ),
				'orphan'      => $p && ! isset( $terms[ $p ] ),
			);
		}
		uasort(
			$out,
			function ( $a, $b ) {
				return strnatcasecmp( $a['path'], $b['path'] );
			}
		);
		return $out;
	}

	/**
	 * Um termo e todos os que estão abaixo dele.
	 *
	 * @param array $terms Termos (taxonomy_terms).
	 * @param int   $term  Termo.
	 * @return int[]
	 */
	public static function with_descendants( array $terms, $term ) {
		$children = array();
		foreach ( $terms as $id => $t ) {
			$children[ $t['parent'] ][] = $id;
		}
		$out   = array();
		$queue = array( (int) $term );
		while ( $queue ) {
			$id = array_shift( $queue );
			if ( isset( $out[ $id ] ) ) {
				continue;
			}
			$out[ $id ] = true;
			foreach ( $children[ $id ] ?? array() as $c ) {
				$queue[] = $c;
			}
		}
		return array_keys( $out );
	}

	/**
	 * Itens de todas as coleções vinculados à taxonomia (ou a um termo).
	 *
	 * @param int    $tid      Taxonomia.
	 * @param string $scope    Escopo.
	 * @param int    $term     Termo (0 = qualquer termo).
	 * @param bool   $children Inclui os subtermos do termo.
	 * @return array lista de [id, title, status, collection, terms (IDs)]
	 */
	public static function taxonomy_items( $tid, $scope, $term = 0, $children = true ) {
		global $wpdb;
		$where = self::where_all( $scope );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_status, p.post_type, tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy=%s ORDER BY p.post_type, p.ID, tr.term_order, tt.term_id", 'tnc_tax_' . absint( $tid ) ), ARRAY_N );
		$items = array();
		foreach ( (array) $rows as $r ) {
			$id = (int) $r[0];
			if ( ! isset( $items[ $id ] ) ) {
				$items[ $id ] = array(
					'id'         => $id,
					'title'      => (string) $r[1],
					'status'     => (string) $r[2],
					'collection' => self::collection_of( $r[3] ),
					'terms'      => array(),
				);
			}
			$items[ $id ]['terms'][] = (int) $r[4];
		}
		if ( $term ) {
			$wanted = array_flip( $children ? self::with_descendants( self::taxonomy_terms( $tid ), $term ) : array( (int) $term ) );
			$items  = array_filter(
				$items,
				function ( $it ) use ( $wanted ) {
					return (bool) array_intersect_key( array_flip( $it['terms'] ), $wanted );
				}
			);
		}
		return array_values( $items );
	}

	/**
	 * Uso de cada termo, total e por coleção.
	 *
	 * @param int    $tid        Taxonomia.
	 * @param string $scope      Escopo.
	 * @param bool   $any_status Conta itens em qualquer situação.
	 * @return array term_id => [total, by_collection [cid => n]]
	 */
	public static function term_usage( $tid, $scope, $any_status = false ) {
		global $wpdb;
		// Com $any_status, conta itens em qualquer situação (inclusive rascunho e lixeira).
		$where = $any_status ? $wpdb->prepare( "p.post_type LIKE %s AND p.post_status NOT IN ('auto-draft','inherit')", 'tnc\\_col\\_%\\_item' ) : self::where_all( $scope );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where é montado com $wpdb->prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, p.post_type, COUNT(DISTINCT p.ID) n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID=tr.object_id WHERE $where AND tt.taxonomy=%s GROUP BY tt.term_id, p.post_type", 'tnc_tax_' . absint( $tid ) ), ARRAY_N );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$id                                  = (int) $r[0];
			$cid                                 = self::collection_of( $r[1] );
			$out[ $id ]['total']                 = ( $out[ $id ]['total'] ?? 0 ) + (int) $r[2];
			$out[ $id ]['by_collection'][ $cid ] = (int) $r[2];
		}
		return $out;
	}

	/**
	 * Termos sem itens vinculados no escopo, classificados.
	 *
	 * - leaf: termo sem subtermos e sem itens;
	 * - branch: termo com subtermos, sem itens nele nem em nenhum subtermo;
	 * - parent: termo sem itens diretos, mas com subtermos que têm itens.
	 *
	 * @param int    $tid   Taxonomia.
	 * @param string $scope Escopo.
	 * @return array lista de termos
	 */
	public static function unused_terms( $tid, $scope ) {
		$terms = self::taxonomy_terms( $tid );
		$in    = self::term_usage( $tid, $scope );
		$any   = self::term_usage( $tid, $scope, true );
		$kids  = array();
		$norm  = array();
		foreach ( $terms as $id => $t ) {
			$kids[ $t['parent'] ][]                 = $id;
			$norm[ self::norm_key( $t['name'] ) ][] = $id;
		}
		// Itens no ramo (o termo e todos os subtermos), sem contar o mesmo termo duas vezes.
		$branch = array();
		$sum    = function ( $id, array $seen = array() ) use ( &$sum, &$branch, $kids, $in ) {
			if ( isset( $branch[ $id ] ) ) {
				return $branch[ $id ];
			}
			if ( isset( $seen[ $id ] ) ) {
				return 0;
			}
			$seen[ $id ] = true;
			$n           = (int) ( $in[ $id ]['total'] ?? 0 );
			foreach ( $kids[ $id ] ?? array() as $c ) {
				$n += $sum( $c, $seen );
			}
			$branch[ $id ] = $n;
			return $n;
		};
		$out    = array();
		foreach ( $terms as $id => $t ) {
			if ( ! empty( $in[ $id ]['total'] ) ) {
				continue;
			}
			$has_kids  = ! empty( $kids[ $id ] );
			$in_branch = $sum( $id );
			$dups      = array();
			foreach ( $norm[ self::norm_key( $t['name'] ) ] as $other ) {
				if ( $other !== $id ) {
					$dups[] = array( $terms[ $other ]['path'], (int) ( $in[ $other ]['total'] ?? 0 ) );
				}
			}
			$out[] = array(
				'id'          => $id,
				'name'        => $t['name'],
				'path'        => $t['path'],
				'level'       => $t['level'],
				'parent'      => $t['parent'],
				'children'    => count( $kids[ $id ] ?? array() ),
				'type'        => ! $has_kids ? 'leaf' : ( $in_branch ? 'parent' : 'branch' ),
				'branch'      => $in_branch,
				'outside'     => (int) ( $any[ $id ]['total'] ?? 0 ),
				'duplicates'  => $dups,
				'description' => '' !== trim( $t['description'] ),
				'orphan'      => $t['orphan'],
			);
		}
		return $out;
	}

	/**
	 * Rótulos da situação dos termos sem itens.
	 *
	 * @return array
	 */
	public static function unused_labels() {
		return array(
			'leaf'   => __( 'Folha sem itens', 'repolens-analytics-for-tainacan' ),
			'branch' => __( 'Ramo vazio (termo e subtermos sem itens)', 'repolens-analytics-for-tainacan' ),
			'parent' => __( 'Sem itens diretos; subtermos usados', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Endereço público (permalink) de cada item, em lotes para não carregar
	 * todos os posts na memória de uma vez.
	 *
	 * @param int[] $ids Itens.
	 * @return array ID => URL
	 */
	public static function urls( array $ids ) {
		$out = array();
		foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $ids ) ) ), 500 ) as $chunk ) {
			if ( function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $chunk, false, false );
			}
			foreach ( $chunk as $id ) {
				$url        = get_permalink( $id );
				$out[ $id ] = $url ? $url : '';
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) && count( $ids ) > 2000 ) {
				wp_cache_flush_runtime();
			}
		}
		return $out;
	}

	/**
	 * Link de edição do item no admin do Tainacan.
	 *
	 * @param int $cid Coleção.
	 * @param int $id  Item.
	 * @return string
	 */
	public static function edit_url( $cid, $id ) {
		return admin_url( 'admin.php?page=tainacan_admin#/collections/' . absint( $cid ) . '/items/' . absint( $id ) . '/edit' );
	}

	/**
	 * Link da taxonomia no admin do Tainacan.
	 *
	 * @param int $tid Taxonomia.
	 * @return string
	 */
	public static function taxonomy_url( $tid ) {
		return admin_url( 'admin.php?page=tainacan_admin#/taxonomies/' . absint( $tid ) . '/edit' );
	}
}
