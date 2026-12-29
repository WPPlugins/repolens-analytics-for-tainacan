<?php
/**
 * Leitura de coleções, metadados e valores públicos do Tainacan.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Só lê coleções, metadados e itens publicados e sem senha.
 */
class AFTN_Source {

	const MAX_ITEMS  = 50000;
	const MAX_VALUES = 200000;

	/**
	 * Tipos que ainda não são suportados.
	 *
	 * @var string[]
	 */
	const UNSUPPORTED = array( 'compound', 'user', 'attachment' );

	/**
	 * Descritores dos metadados: type, options, name, multiple.
	 *
	 * @var array
	 */
	public static $descriptors = array();

	/**
	 * Último erro ao listar metadados (exibido no editor).
	 *
	 * @var string
	 */
	public static $field_error = '';

	/**
	 * Caches da requisição.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Coleções publicadas e sem senha.
	 *
	 * @return array
	 */
	public static function collections() {
		if ( isset( self::$memo['collections'] ) ) {
			return self::$memo['collections'];
		}
		$out = array();
		if ( class_exists( '\Tainacan\Repositories\Collections' ) ) {
			try {
				$items = \Tainacan\Repositories\Collections::get_instance()->fetch(
					array(
						'posts_per_page' => -1,
						'post_status'    => 'publish',
					),
					'OBJECT'
				);
				foreach ( is_array( $items ) ? $items : array() as $c ) {
					$p = get_post( $c->get_id() );
					if ( $p && 'publish' === $p->post_status && '' === $p->post_password ) {
						$out[] = $c;
					}
				}
			} catch ( \Throwable $e ) {
				$out = array();
			}
		}
		self::$memo['collections'] = $out;
		return $out;
	}

	/**
	 * Coleção por ID, se pública.
	 *
	 * @param int $id ID.
	 * @return \Tainacan\Entities\Collection|null
	 */
	public static function collection( $id ) {
		if ( AFTN_Group::is_group( $id ) ) {
			// Coleção virtual (várias coleções ou taxonomia): objeto simples.
			return AFTN_Group::get( $id ) ? (object) array( 'group' => (int) $id ) : null;
		}
		foreach ( self::collections() as $c ) {
			if ( (int) $c->get_id() === (int) $id ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Nome de uma coleção, real ou virtual.
	 *
	 * @param int $cid ID.
	 * @return string
	 */
	public static function name( $cid ) {
		if ( AFTN_Group::is_group( $cid ) ) {
			return AFTN_Group::name( $cid );
		}
		return (string) ( self::collection_options()[ (int) $cid ] ?? '' );
	}

	/**
	 * Lista "ID => nome" das coleções.
	 *
	 * @return array
	 */
	public static function collection_options() {
		$out = array();
		foreach ( self::collections() as $c ) {
			$out[ (int) $c->get_id() ] = $c->get_name();
		}
		return $out;
	}

	/**
	 * Metadados públicos da coleção (inclui os nativos Título e Descrição e os
	 * de controle Tipo de documento e Possui miniatura).
	 *
	 * Lê pelo repositório do Tainacan, sem limite de quantidade; se falhar,
	 * usa a API REST paginada.
	 *
	 * @param int $cid ID da coleção.
	 * @return array ID => nome.
	 */
	public static function fields( $cid ) {
		$cid = (int) $cid;
		if ( AFTN_Group::is_group( $cid ) ) {
			return AFTN_Group::fields( $cid );
		}
		if ( isset( self::$memo['fields'][ $cid ] ) ) {
			return self::$memo['fields'][ $cid ];
		}
		self::$field_error = '';
		$c                 = self::collection( $cid );
		if ( ! $c ) {
			return array();
		}
		$found             = AFTN_Cache::remember(
			array( 'fields', $cid ),
			array(),
			function () use ( $c, $cid ) {
				$out = self::fields_from_repository( $c );
				if ( ! $out ) {
					$out = self::fields_from_rest( $cid );
				}
				return array(
					'fields'      => $out,
					'descriptors' => array_intersect_key( self::$descriptors, $out ),
				);
			},
			function ( $value ) {
				return ! empty( $value['fields'] );
			}
		);
		self::$descriptors = $found['descriptors'] + self::$descriptors;
		if ( $found['fields'] ) {
			self::$field_error = '';
		}
		self::$memo['fields'][ $cid ] = $found['fields'];
		return $found['fields'];
	}

	/**
	 * Metadados pelo repositório.
	 *
	 * @param \Tainacan\Entities\Collection $c Coleção.
	 * @return array
	 */
	private static function fields_from_repository( $c ) {
		$out = array();
		try {
			$ms = \Tainacan\Repositories\Metadata::get_instance()->fetch_by_collection(
				$c,
				array(
					'posts_per_page'                 => -1,
					'post_status'                    => 'publish',
					'include_control_metadata_types' => true,
				)
			);
			if ( $ms instanceof \WP_Query ) {
				$ms = $ms->posts;
			}
			foreach ( (array) $ms as $m ) {
				if ( ! is_object( $m ) || ! method_exists( $m, 'get_id' ) ) {
					continue;
				}
				if ( method_exists( $m, 'get_status' ) && 'publish' !== $m->get_status() ) {
					continue;
				}
				$desc = array(
					'type'     => (string) $m->get_metadata_type(),
					'options'  => (array) $m->get_metadata_type_options(),
					'name'     => (string) $m->get_name(),
					'multiple' => method_exists( $m, 'is_multiple' ) ? (bool) $m->is_multiple() : false,
				);
				if ( ! self::accept( (int) $m->get_id(), $desc ) ) {
					continue;
				}
				$out[ (int) $m->get_id() ] = self::label( $desc );
			}
		} catch ( \Throwable $e ) {
			self::$field_error = $e->getMessage();
		}
		return $out;
	}

	/**
	 * Metadados pela API REST, com paginação.
	 *
	 * @param int $cid ID da coleção.
	 * @return array
	 */
	private static function fields_from_rest( $cid ) {
		$out = array();
		try {
			for ( $page = 1; $page <= 20; $page++ ) {
				$req = new \WP_REST_Request( 'GET', '/tainacan/v2/collection/' . absint( $cid ) . '/metadata' );
				$req->set_param( 'perpage', 100 );
				$req->set_param( 'paged', $page );
				$req->set_param( 'context', 'view' );
				$req->set_param( 'include_control_metadata_types', 'true' );
				$response = rest_do_request( $req );
				if ( $response->is_error() ) {
					break;
				}
				$rows = $response->get_data();
				if ( isset( $rows['metadata'] ) ) {
					$rows = $rows['metadata'];
				}
				$rows = (array) $rows;
				foreach ( $rows as $m ) {
					if ( ! is_array( $m ) || empty( $m['id'] ) || empty( $m['name'] ) ) {
						continue;
					}
					if ( 'publish' !== ( $m['status'] ?? 'publish' ) || 'publish' !== get_post_status( (int) $m['id'] ) ) {
						continue;
					}
					$desc = array(
						'type'     => (string) ( $m['metadata_type'] ?? '' ),
						'options'  => (array) ( $m['metadata_type_options'] ?? array() ),
						'name'     => (string) $m['name'],
						'multiple' => 'yes' === ( $m['multiple'] ?? 'no' ),
					);
					if ( self::accept( (int) $m['id'], $desc ) ) {
						$out[ (int) $m['id'] ] = self::label( $desc );
					}
				}
				if ( count( $rows ) < 100 ) {
					break;
				}
			}
		} catch ( \Throwable $e ) {
			self::$field_error = $e->getMessage();
		}
		return $out;
	}

	/**
	 * Guarda o descritor e decide se o metadado entra na lista.
	 *
	 * @param int   $id   ID.
	 * @param array $desc Descritor.
	 * @return bool
	 */
	private static function accept( $id, array $desc ) {
		self::$descriptors[ $id ] = $desc;
		if ( 'control' === self::kind( $id ) ) {
			// O metadado de controle "Coleção" não acrescenta nada dentro de uma coleção.
			return in_array( $desc['options']['control_metadatum'] ?? '', array( 'document_type', 'has_thumbnail' ), true );
		}
		return true;
	}

	/**
	 * Nome exibido, com indicação dos tipos especiais.
	 *
	 * @param array $desc Descritor.
	 * @return string
	 */
	private static function label( array $desc ) {
		$type = strtolower( $desc['type'] );
		if ( false !== strpos( $type, 'control' ) ) {
			$which = $desc['options']['control_metadatum'] ?? '';
			if ( 'document_type' === $which ) {
				return __( 'Tipo de documento (controle)', 'repolens-analytics-for-tainacan' );
			}
			if ( 'has_thumbnail' === $which ) {
				return __( 'Possui miniatura (controle)', 'repolens-analytics-for-tainacan' );
			}
		}
		return $desc['name'];
	}

	/**
	 * Tipo do metadado, a partir da classe do Tainacan.
	 *
	 * @param int $f ID do metadado.
	 * @return string core_title|core_description|taxonomy|relationship|date|numeric|geocoordinate|control|compound|user|attachment|simple
	 */
	public static function kind( $f ) {
		return self::kind_of_type( (string) ( self::$descriptors[ (int) $f ]['type'] ?? '' ) );
	}

	/**
	 * Tipo a partir do nome da classe do metadado.
	 *
	 * @param string $type Classe (ex.: Tainacan\Metadata_Types\Taxonomy).
	 * @return string
	 */
	public static function kind_of_type( $type ) {
		$type = strtolower( (string) $type );
		$map  = array(
			'core_title'       => 'core_title',
			'core_description' => 'core_description',
			'taxonomy'         => 'taxonomy',
			'relationship'     => 'relationship',
			'compound'         => 'compound',
			'user'             => 'user',
			'attachment'       => 'attachment',
			'geocoordinate'    => 'geocoordinate',
			'numeric'          => 'numeric',
			'date'             => 'date',
			'control'          => 'control',
		);
		foreach ( $map as $needle => $kind ) {
			if ( false !== strpos( $type, $needle ) ) {
				return $kind;
			}
		}
		return 'simple';
	}

	/**
	 * Indica se o tipo é suportado.
	 *
	 * @param int $f ID do metadado.
	 * @return bool
	 */
	public static function supported( $f ) {
		return ! in_array( self::kind( $f ), self::UNSUPPORTED, true );
	}

	/**
	 * Indica se a taxonomia do metadado tem termos com pai.
	 *
	 * @param int $f ID do metadado.
	 * @return bool
	 */
	public static function is_hierarchical( $f ) {
		if ( 'taxonomy' !== self::kind( $f ) ) {
			return false;
		}
		$slug = self::taxonomy_slug( $f );
		if ( ! $slug ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->term_taxonomy} WHERE taxonomy=%s AND parent<>0 LIMIT 1", $slug ) );
	}

	/**
	 * Coleção ligada por um metadado de relacionamento.
	 *
	 * @param int $f ID do metadado.
	 * @return int
	 */
	public static function related_collection( $f ) {
		if ( 'relationship' !== self::kind( $f ) ) {
			return 0;
		}
		return absint( self::$descriptors[ (int) $f ]['options']['collection_id'] ?? 0 );
	}

	/**
	 * Slug da taxonomia ligada ao metadado (tnc_tax_ID), se pública.
	 *
	 * @param int $f ID do metadado.
	 * @return string
	 */
	private static function taxonomy_slug( $f ) {
		$tid = absint( self::$descriptors[ (int) $f ]['options']['taxonomy_id'] ?? 0 );
		if ( ! $tid || 'publish' !== get_post_status( $tid ) ) {
			return '';
		}
		try {
			$tax = new \Tainacan\Entities\Taxonomy( $tid );
			return (string) $tax->get_db_identifier();
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * IDs dos itens publicados e sem senha, como chaves.
	 *
	 * @param int $cid ID da coleção.
	 * @return array
	 * @throws \RuntimeException Quando a coleção passa do limite.
	 */
	public static function public_ids( $cid ) {
		$cid = (int) $cid;
		if ( AFTN_Group::is_group( $cid ) ) {
			return AFTN_Group::public_ids( $cid );
		}
		if ( isset( self::$memo['ids'][ $cid ] ) ) {
			return self::$memo['ids'][ $cid ];
		}
		$c = self::collection( $cid );
		if ( ! $c ) {
			return array();
		}
		global $wpdb;
		$limit = self::MAX_ITEMS + 1;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish' AND post_password='' ORDER BY ID LIMIT %d", $c->get_db_identifier(), $limit ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( esc_html__( 'Falha ao consultar a coleção.', 'repolens-analytics-for-tainacan' ) );
		}
		if ( count( $ids ) > self::MAX_ITEMS ) {
			/* translators: %s: limite de itens */
			throw new \RuntimeException( esc_html( sprintf( __( 'Coleção com mais de %s itens: limite desta versão; não foi gerada uma amostra parcial.', 'repolens-analytics-for-tainacan' ), number_format_i18n( self::MAX_ITEMS ) ) ) );
		}
		self::$memo['ids'][ $cid ] = array_fill_keys( array_map( 'intval', $ids ), true );
		return self::$memo['ids'][ $cid ];
	}

	/**
	 * Normaliza um valor para uso como categoria.
	 *
	 * Remove tags e junta espaços e quebras de linha, para que o rótulo exibido
	 * e o valor recebido pelos filtros sejam iguais.
	 *
	 * @param string $v Valor.
	 * @return string
	 */
	public static function normalize( $v ) {
		$v = wp_strip_all_tags( (string) $v );
		$v = preg_replace( '/\s+/u', ' ', $v );
		return trim( (string) $v );
	}

	/**
	 * Valores por item: [item_id => [valor => valor]].
	 *
	 * @param int   $cid  ID da coleção.
	 * @param int   $f    ID do metadado.
	 * @param array $args raw (IDs em vez de títulos nos relacionamentos),
	 *                    level ('term' ou 'root' nas taxonomias).
	 * @return array
	 * @throws \RuntimeException Em tipos sem suporte ou acima dos limites.
	 */
	public static function values( $cid, $f, array $args = array() ) {
		global $wpdb;
		$cid   = (int) $cid;
		$f     = (int) $f;
		$raw   = ! empty( $args['raw'] );
		$level = ( $args['level'] ?? 'term' ) === 'root' ? 'root' : 'term';
		$key   = "$cid:$f:" . (int) $raw . ":$level";
		if ( isset( self::$memo['values'][ $key ] ) ) {
			return self::$memo['values'][ $key ];
		}
		if ( AFTN_Group::is_group( $cid ) ) {
			self::$memo['values'][ $key ] = AFTN_Group::values( $cid, $f, $args );
			return self::$memo['values'][ $key ];
		}
		$fields = self::fields( $cid );
		$c      = self::collection( $cid );
		if ( ! $c || ! isset( $fields[ $f ] ) ) {
			return array();
		}
		if ( ! self::supported( $f ) ) {
			throw new \RuntimeException( esc_html__( 'Este tipo de metadado ainda não é suportado.', 'repolens-analytics-for-tainacan' ) );
		}
		$ids   = self::public_ids( $cid );
		$kind  = self::kind( $f );
		$where = $wpdb->prepare( "p.post_type=%s AND p.post_status='publish' AND p.post_password=''", $c->get_db_identifier() );
		$limit = self::MAX_VALUES + 1;

		switch ( $kind ) {
			case 'core_title':
			case 'core_description':
				$col = 'core_title' === $kind ? 'post_title' : 'post_content';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- consulta agregada sem API equivalente; resultado guardado em cache pelo AFTN_Cache.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.%i AS val FROM {$wpdb->posts} p WHERE $where AND p.%i<>'' LIMIT %d", $col, $col, $limit ), ARRAY_A );
				break;
			case 'taxonomy':
				$rows = self::taxonomy_rows( $f, $where, $level, $limit );
				break;
			case 'relationship':
				$rows = self::relationship_rows( $f, $where, $raw, $limit );
				break;
			default:
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- consulta agregada sem API equivalente; resultado guardado em cache pelo AFTN_Cache.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, m.meta_value AS val FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE $where AND m.meta_key=%s AND m.meta_value<>'' LIMIT %d", (string) $f, $limit ), ARRAY_A );
		}
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( esc_html__( 'Falha ao consultar metadados.', 'repolens-analytics-for-tainacan' ) );
		}
		if ( count( $rows ? $rows : array() ) > self::MAX_VALUES ) {
			/* translators: %s: limite de valores */
			throw new \RuntimeException( esc_html( sprintf( __( 'Metadado excede %s valores: limite de segurança desta versão.', 'repolens-analytics-for-tainacan' ), number_format_i18n( self::MAX_VALUES ) ) ) );
		}
		$labels = 'control' === $kind ? self::control_labels() : array();
		$out    = array();
		foreach ( $rows ? $rows : array() as $r ) {
			$id = (int) $r['ID'];
			$v  = (string) $r['val'];
			if ( ! isset( $ids[ $id ] ) || is_serialized( $v ) ) {
				continue;
			}
			$v = self::normalize( $v );
			if ( '' === $v || strlen( $v ) > 2000 ) {
				continue;
			}
			if ( isset( $labels[ $v ] ) ) {
				$v = $labels[ $v ];
			}
			$out[ $id ][ $v ] = $v;
		}
		self::$memo['values'][ $key ] = $out;
		return $out;
	}

	/**
	 * Valores de taxonomia: nome do termo ou do termo de nível superior.
	 *
	 * Para Tainacan, cada taxonomia só pode ser usada por um metadado na
	 * coleção, então a taxonomia identifica o metadado.
	 *
	 * @param int    $f     ID do metadado.
	 * @param string $where Condição dos itens.
	 * @param string $level term|root.
	 * @param int    $limit Limite.
	 * @return array
	 */
	private static function taxonomy_rows( $f, $where, $level, $limit ) {
		global $wpdb;
		$slug = self::taxonomy_slug( $f );
		if ( ! $slug ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $where é montado com $wpdb->prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, t.term_id, t.name AS val FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} tr ON tr.object_id=p.ID JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE $where AND tt.taxonomy=%s LIMIT %d", $slug, $limit ), ARRAY_A );
		if ( 'root' !== $level || ! $rows ) {
			return $rows;
		}
		// Uma consulta com todos os termos da taxonomia para subir até a raiz.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$terms  = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, tt.parent, t.name FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE tt.taxonomy=%s", $slug ), OBJECT_K );
		$root   = array();
		$finder = function ( $id ) use ( $terms, &$root ) {
			$start = $id;
			$seen  = array();
			while ( isset( $terms[ $id ] ) && (int) $terms[ $id ]->parent && ! isset( $seen[ $id ] ) ) {
				$seen[ $id ] = true;
				$id          = (int) $terms[ $id ]->parent;
			}
			$root[ $start ] = isset( $terms[ $id ] ) ? $terms[ $id ]->name : '';
			return $root[ $start ];
		};
		foreach ( $rows as &$r ) {
			$tid      = (int) $r['term_id'];
			$r['val'] = $root[ $tid ] ?? $finder( $tid );
		}
		unset( $r );
		return $rows;
	}

	/**
	 * Valores de relacionamento em duas etapas, sem junção por texto:
	 * 1) IDs gravados no metadado; 2) títulos dos itens relacionados públicos.
	 *
	 * @param int    $f     ID do metadado.
	 * @param string $where Condição dos itens.
	 * @param bool   $raw   Devolve IDs em vez de títulos.
	 * @param int    $limit Limite.
	 * @return array
	 */
	private static function relationship_rows( $f, $where, $raw, $limit ) {
		global $wpdb;
		$types = array();
		foreach ( self::collections() as $col ) {
			$types[] = $col->get_db_identifier();
		}
		if ( ! $types ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $where é montado com $wpdb->prepare().
		$links = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, m.meta_value AS rel FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE $where AND m.meta_key=%s AND m.meta_value<>'' LIMIT %d", (string) $f, $limit ), ARRAY_A );
		if ( ! $links ) {
			return array();
		}
		$targets = array();
		foreach ( $links as $l ) {
			if ( ctype_digit( (string) $l['rel'] ) ) {
				$targets[ (int) $l['rel'] ] = true;
			}
		}
		$titles = array();
		$tph    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		foreach ( array_chunk( array_keys( $targets ), 1000 ) as $chunk ) {
			$iph = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- consulta agregada sem API equivalente; resultado guardado em cache pelo AFTN_Cache.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN ($iph) AND post_status='publish' AND post_password='' AND post_type IN ($tph)", array_merge( $chunk, $types ) ), ARRAY_A );
			foreach ( $found ? $found : array() as $row ) {
				$titles[ (int) $row['ID'] ] = $row['post_title'];
			}
		}
		$rows = array();
		foreach ( $links as $l ) {
			$rel = (int) $l['rel'];
			if ( isset( $titles[ $rel ] ) ) {
				$rows[] = array(
					'ID'  => $l['ID'],
					'val' => $raw ? (string) $rel : $titles[ $rel ],
				);
			}
		}
		return $rows;
	}

	/**
	 * Rótulos legíveis dos metadados de controle.
	 *
	 * @return array
	 */
	private static function control_labels() {
		return array(
			'yes'        => __( 'Com miniatura', 'repolens-analytics-for-tainacan' ),
			'no'         => __( 'Sem miniatura', 'repolens-analytics-for-tainacan' ),
			'empty'      => __( 'Sem documento', 'repolens-analytics-for-tainacan' ),
			'url'        => __( 'Link (URL)', 'repolens-analytics-for-tainacan' ),
			'text'       => __( 'Texto', 'repolens-analytics-for-tainacan' ),
			'attachment' => __( 'Arquivo', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * Limpa os caches da requisição (usado nos testes).
	 */
	public static function reset() {
		self::$memo        = array();
		self::$descriptors = array();
	}
}
