<?php
/**
 * Painéis com várias coleções ou de uma taxonomia.
 *
 * Um grupo vira uma "coleção virtual", com ID negativo, que o AFTN_Source
 * trata como uma coleção comum: os itens são a soma dos itens públicos das
 * coleções escolhidas, e os metadados são os metadados combinados, isto é,
 * os que existem em mais de uma coleção (mesma taxonomia, ou mesmo nome e
 * tipo). A pessoa pode ajustar, coleção por coleção, qual metadado entra em
 * cada metadado combinado.
 *
 * Os IDs dos metadados combinados são fixos (derivados da chave), então os
 * gráficos salvos continuam válidos quando coleções entram ou saem do painel.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coleções virtuais.
 */
class AFTN_Group {

	/**
	 * Início da faixa de IDs dos metadados combinados.
	 */
	const FIELD_BASE = 800000000;

	/**
	 * ID do metadado virtual "Coleção".
	 */
	const COLLECTION_FIELD = 800000001;

	/**
	 * Grupos registrados nesta requisição: ID virtual => definição.
	 *
	 * @var array
	 */
	private static $groups = array();

	/**
	 * Metadados combinados calculados: ID virtual => lista.
	 *
	 * @var array
	 */
	private static $combined = array();

	/**
	 * Indica se o painel usa várias coleções ou uma taxonomia.
	 *
	 * @param array $p Painel.
	 * @return bool
	 */
	public static function is_group_panel( array $p ) {
		return in_array( $p['source'] ?? 'collection', array( 'group', 'taxonomy' ), true );
	}

	/**
	 * Indica se um ID de coleção é virtual.
	 *
	 * @param int $cid ID.
	 * @return bool
	 */
	public static function is_group( $cid ) {
		return (int) $cid < 0;
	}

	/**
	 * Coleções que usam uma taxonomia (em algum metadado público).
	 *
	 * @param int $tid Taxonomia.
	 * @return int[]
	 */
	public static function collections_with_taxonomy( $tid ) {
		$out = array();
		foreach ( AFTN_Source::collection_options() as $cid => $name ) {
			foreach ( array_keys( AFTN_Source::fields( $cid ) ) as $f ) {
				if ( 'taxonomy' === AFTN_Source::kind( $f ) && (int) ( AFTN_Source::$descriptors[ $f ]['options']['taxonomy_id'] ?? 0 ) === (int) $tid ) {
					$out[] = (int) $cid;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Definição limpa do grupo a partir de dados do painel ou do editor.
	 *
	 * @param array $p Painel (source, collections, taxonomy, mapping).
	 * @return array|null
	 */
	public static function definition( array $p ) {
		$source = in_array( $p['source'] ?? '', array( 'group', 'taxonomy' ), true ) ? $p['source'] : '';
		if ( '' === $source ) {
			return null;
		}
		$public = AFTN_Source::collection_options();
		$tid    = 'taxonomy' === $source ? absint( $p['taxonomy'] ?? 0 ) : 0;
		if ( 'taxonomy' === $source && ( ! $tid || 'publish' !== get_post_status( $tid ) ) ) {
			return null;
		}
		$cols = array_map( 'absint', (array) ( $p['collections'] ?? array() ) );
		if ( 'all' === ( $p['collections'] ?? '' ) ) {
			$cols = array_keys( $public );
		}
		if ( ! $cols && $tid ) {
			$cols = self::collections_with_taxonomy( $tid );
		}
		$cols = array_values( array_unique( array_intersect( $cols, array_map( 'intval', array_keys( $public ) ) ) ) );
		sort( $cols );
		if ( ! $cols ) {
			return null;
		}
		$mapping = array();
		foreach ( (array) ( $p['mapping'] ?? array() ) as $key => $per ) {
			$key = (string) $key;
			$key = (string) $key;
			if ( ! self::valid_key( $key ) || ! is_array( $per ) ) {
				continue;
			}
			foreach ( $per as $cid => $mid ) {
				$cid = absint( $cid );
				$mid = absint( $mid );
				if ( ! in_array( $cid, $cols, true ) ) {
					continue;
				}
				if ( $mid && ! isset( AFTN_Source::fields( $cid )[ $mid ] ) ) {
					continue;
				}
				$mapping[ $key ][ $cid ] = $mid;
			}
			if ( isset( $mapping[ $key ] ) ) {
				ksort( $mapping[ $key ] );
			}
		}
		ksort( $mapping );
		return array(
			'source'      => $source,
			'taxonomy'    => $tid,
			'collections' => $cols,
			'mapping'     => $mapping,
		);
	}

	/**
	 * Registra o grupo e devolve o ID virtual (negativo), ou 0 se inválido.
	 *
	 * @param array $p Painel ou definição.
	 * @return int
	 */
	public static function register( array $p ) {
		$def = self::definition( $p );
		if ( ! $def ) {
			return 0;
		}
		$vcid                  = -1 - ( absint( crc32( (string) wp_json_encode( $def ) ) ) % 2000000000 );
		self::$groups[ $vcid ] = $def;
		return $vcid;
	}

	/**
	 * ID de coleção (real ou virtual) de um painel.
	 *
	 * @param array $p Painel.
	 * @return int
	 */
	public static function cid_for( array $p ) {
		return self::is_group_panel( $p ) ? self::register( $p ) : (int) ( $p['collection'] ?? 0 );
	}

	/**
	 * Definição de um grupo registrado.
	 *
	 * @param int $vcid ID virtual.
	 * @return array|null
	 */
	public static function get( $vcid ) {
		return self::$groups[ (int) $vcid ] ?? null;
	}

	/**
	 * Coleções de um grupo (ou a própria coleção, se real).
	 *
	 * @param int $cid ID.
	 * @return int[]
	 */
	public static function members( $cid ) {
		if ( ! self::is_group( $cid ) ) {
			return array( (int) $cid );
		}
		$g = self::get( $cid );
		return $g ? $g['collections'] : array();
	}

	/**
	 * Nome do grupo para títulos e listas.
	 *
	 * @param int $vcid ID virtual.
	 * @return string
	 */
	public static function name( $vcid ) {
		$g = self::get( $vcid );
		if ( ! $g ) {
			return '';
		}
		if ( 'taxonomy' === $g['source'] ) {
			return (string) get_the_title( $g['taxonomy'] );
		}
		$all = AFTN_Source::collection_options();
		if ( count( $g['collections'] ) === count( $all ) ) {
			return __( 'Todas as coleções', 'repolens-analytics-for-tainacan' );
		}
		/* translators: %s: número de coleções */
		return sprintf( _n( '%s coleção', '%s coleções', count( $g['collections'] ), 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $g['collections'] ) ) );
	}

	/**
	 * Chave de correspondência de um metadado entre coleções.
	 *
	 * @param int $f Metadado (real).
	 * @return string
	 */
	public static function key_for( $f ) {
		$kind = AFTN_Source::kind( $f );
		$desc = AFTN_Source::$descriptors[ (int) $f ] ?? array();
		if ( 'taxonomy' === $kind && ! empty( $desc['options']['taxonomy_id'] ) ) {
			return 'tax:' . absint( $desc['options']['taxonomy_id'] );
		}
		if ( in_array( $kind, array( 'core_title', 'core_description' ), true ) ) {
			return 'core:' . $kind;
		}
		$name = remove_accents( strtolower( AFTN_Source::normalize( (string) ( $desc['name'] ?? '' ) ) ) );
		$name = preg_replace( '/[^a-z0-9]+/', '-', $name );
		return 'name:' . substr( trim( (string) $name, '-' ), 0, 150 ) . '|' . $kind;
	}

	/**
	 * Uma chave de metadado combinado só pode ter o formato gerado por
	 * key_for(): tax:<ID>, core:core_title, core:core_description ou
	 * name:<slug>|<tipo>, com letras minúsculas sem acento, números e hífen.
	 *
	 * @param string $key Chave.
	 * @return bool
	 */
	public static function valid_key( $key ) {
		return 1 === preg_match( '/^(?:tax:[1-9][0-9]{0,18}|core:core_(?:title|description)|name:[a-z0-9-]{0,150}\|[a-z_]{1,30})$/', (string) $key );
	}

	/**
	 * ID fixo do metadado combinado de uma chave.
	 *
	 * @param string $key Chave.
	 * @return int
	 */
	public static function field_id( $key ) {
		return self::FIELD_BASE + 10 + ( absint( crc32( $key ) ) % 99999989 );
	}

	/**
	 * Metadados combinados do grupo.
	 *
	 * Cada item: key, id, name, kind, members (coleção => metadado),
	 * auto (sugestão automática), coverage (coleções com o metadado).
	 *
	 * @param int $vcid ID virtual.
	 * @return array ID virtual do metadado => informações.
	 */
	public static function combined( $vcid ) {
		$vcid = (int) $vcid;
		if ( isset( self::$combined[ $vcid ] ) ) {
			return self::$combined[ $vcid ];
		}
		$g = self::get( $vcid );
		if ( ! $g ) {
			return array();
		}
		$auto  = array();
		$names = array();
		$first = array();
		foreach ( $g['collections'] as $cid ) {
			foreach ( AFTN_Source::fields( $cid ) as $f => $name ) {
				if ( ! AFTN_Source::supported( $f ) ) {
					continue;
				}
				$key = self::key_for( $f );
				if ( isset( $auto[ $key ][ $cid ] ) ) {
					continue;
				}
				$auto[ $key ][ $cid ] = (int) $f;
				$names[ $key ][]      = $name;
				$first[ $key ]        = $first[ $key ] ?? (int) $f;
			}
		}
		$out = array();
		$all = array_unique( array_merge( array_keys( $auto ), array_keys( $g['mapping'] ) ) );
		foreach ( $all as $key ) {
			$members = $auto[ $key ] ?? array();
			foreach ( $g['mapping'][ $key ] ?? array() as $cid => $mid ) {
				if ( $mid ) {
					$members[ $cid ] = (int) $mid;
				} else {
					unset( $members[ $cid ] );
				}
			}
			ksort( $members );
			$keep = count( $members ) >= 2 || ( $members && ( 1 === count( $g['collections'] ) || 'tax:' . $g['taxonomy'] === $key || isset( $g['mapping'][ $key ] ) ) );
			if ( ! $keep ) {
				continue;
			}
			$base = $first[ $key ] ?? reset( $members );
			if ( 0 === strpos( $key, 'tax:' ) ) {
				$name = (string) get_the_title( absint( substr( $key, 4 ) ) );
			} else {
				$count = array_count_values( $names[ $key ] ?? array( $key ) );
				arsort( $count );
				$name = (string) array_key_first( $count );
			}
			$id         = self::field_id( $key );
			$out[ $id ] = array(
				'key'      => $key,
				'id'       => $id,
				'name'     => '' !== $name ? $name : $key,
				'base'     => (int) $base,
				'members'  => $members,
				'auto'     => $auto[ $key ] ?? array(),
				'coverage' => count( $members ),
			);
		}
		uasort(
			$out,
			function ( $a, $b ) {
				return array( $b['coverage'], $a['name'] ) <=> array( $a['coverage'], $b['name'] );
			}
		);
		self::$combined[ $vcid ] = $out;
		return $out;
	}

	/**
	 * Metadados do grupo ("Coleção" + combinados), e seus descritores.
	 *
	 * @param int $vcid ID virtual.
	 * @return array ID => nome.
	 */
	public static function fields( $vcid ) {
		if ( ! self::get( $vcid ) ) {
			return array();
		}
		$out = array( self::COLLECTION_FIELD => __( 'Coleção', 'repolens-analytics-for-tainacan' ) );
		AFTN_Source::$descriptors[ self::COLLECTION_FIELD ] = array(
			'type'     => 'aftn_collection',
			'options'  => array(),
			'name'     => __( 'Coleção', 'repolens-analytics-for-tainacan' ),
			'multiple' => false,
		);
		foreach ( self::combined( $vcid ) as $id => $c ) {
			$desc                            = AFTN_Source::$descriptors[ $c['base'] ] ?? array();
			$desc['name']                    = $c['name'];
			AFTN_Source::$descriptors[ $id ] = $desc;
			$out[ $id ]                      = $c['name'];
		}
		return $out;
	}

	/**
	 * Itens públicos de todas as coleções do grupo.
	 *
	 * @param int $vcid ID virtual.
	 * @return array ID do item => true.
	 */
	public static function public_ids( $vcid ) {
		$out = array();
		foreach ( self::members( $vcid ) as $cid ) {
			$out += AFTN_Source::public_ids( $cid );
		}
		return $out;
	}

	/**
	 * Valores por item de um metadado combinado: junta os valores do
	 * metadado correspondente de cada coleção.
	 *
	 * @param int   $vcid ID virtual.
	 * @param int   $f    Metadado combinado.
	 * @param array $args Argumentos de AFTN_Source::values().
	 * @return array
	 */
	public static function values( $vcid, $f, array $args = array() ) {
		$out = array();
		if ( self::COLLECTION_FIELD === (int) $f ) {
			$names = AFTN_Source::collection_options();
			foreach ( self::members( $vcid ) as $cid ) {
				$name = (string) ( $names[ $cid ] ?? '#' . $cid );
				foreach ( array_keys( AFTN_Source::public_ids( $cid ) ) as $id ) {
					$out[ $id ] = array( $name => $name );
				}
			}
			return $out;
		}
		$c = self::combined( $vcid )[ (int) $f ] ?? null;
		if ( ! $c ) {
			return array();
		}
		foreach ( $c['members'] as $cid => $mid ) {
			$out += AFTN_Source::values( $cid, $mid, $args );
		}
		return $out;
	}

	/**
	 * Dados do grupo para o editor: coleções, metadados combinados e, por
	 * coleção, os metadados que podem ser escolhidos.
	 *
	 * @param int $vcid ID virtual.
	 * @return array
	 */
	public static function editor_data( $vcid ) {
		$g     = self::get( $vcid );
		$names = AFTN_Source::collection_options();
		$cols  = array();
		foreach ( $names as $cid => $name ) {
			try {
				$n = count( AFTN_Source::public_ids( $cid ) );
			} catch ( \Throwable $e ) {
				$n = 0;
			}
			$cols[] = array(
				'id'    => (int) $cid,
				'name'  => $name,
				'items' => $n,
				'on'    => $g && in_array( (int) $cid, $g['collections'], true ),
			);
		}
		$per = array();
		foreach ( $g ? $g['collections'] : array() as $cid ) {
			foreach ( AFTN_Source::fields( $cid ) as $f => $name ) {
				if ( AFTN_Source::supported( $f ) ) {
					$per[ $cid ][] = array(
						'id'   => (int) $f,
						'name' => $name,
						'kind' => AFTN_Advisor::kind_label( AFTN_Source::kind( $f ), (string) ( AFTN_Source::$descriptors[ $f ]['type'] ?? '' ) ),
					);
				}
			}
		}
		$combined = array();
		foreach ( self::combined( $vcid ) as $c ) {
			$combined[] = array(
				'key'      => $c['key'],
				'id'       => $c['id'],
				'name'     => $c['name'],
				'members'  => (object) $c['members'],
				'auto'     => (object) $c['auto'],
				'coverage' => $c['coverage'],
			);
		}
		return array(
			'source'      => $g ? $g['source'] : 'group',
			'taxonomy'    => $g ? $g['taxonomy'] : 0,
			'collections' => $cols,
			'combined'    => $combined,
			'perField'    => (object) $per,
			'mapping'     => (object) ( $g ? $g['mapping'] : array() ),
			'names'       => (object) $names,
		);
	}
}
