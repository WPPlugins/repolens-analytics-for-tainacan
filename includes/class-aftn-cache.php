<?php
/**
 * Cache persistente com invalidação por versão de coleção.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cada coleção tem um número de versão, guardado na opção `aftn_cache_versions`.
 * A chave de cada resultado em cache inclui as versões das coleções de que
 * ele depende. Quando um item é salvo, excluído ou tem metadados/termos
 * alterados, a versão da coleção sobe e as chaves antigas deixam de ser
 * usadas (expiram sozinhas pelo TTL). Alterações estruturais (coleções,
 * metadados, taxonomias, termos) sobem a versão global.
 */
class AFTN_Cache {

	const OPTION = 'aftn_cache_versions';
	const PREFIX = 'aftn3_';

	/**
	 * Máximo de combinações de filtros guardadas por gráfico de painel público.
	 */
	const VISITOR_ENTRIES = 20;

	/**
	 * Versões a incrementar no fim da requisição.
	 *
	 * @var array
	 */
	private static $pending = array();

	/**
	 * Versões carregadas.
	 *
	 * @var array|null
	 */
	private static $versions = null;

	/**
	 * Registra os hooks de invalidação.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'deleted_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'trashed_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_post' ), 10, 1 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 2 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 2 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta' ), 10, 2 );
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_term' ), 10, 3 );
		}
		add_action( 'shutdown', array( __CLASS__, 'flush' ) );
	}

	/**
	 * O cache pode ser desligado com o filtro `aftn_cache_enabled`.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) apply_filters( 'aftn_cache_enabled', true );
	}

	/**
	 * Tempo de vida máximo, mesmo sem alterações (filtro `aftn_cache_ttl`).
	 *
	 * @return int
	 */
	public static function ttl() {
		return max( 60, (int) apply_filters( 'aftn_cache_ttl', 12 * HOUR_IN_SECONDS ) );
	}

	/**
	 * Mudança em um post: item de coleção ou entidade estrutural do Tainacan.
	 *
	 * @param int $post_id ID do post.
	 */
	public static function on_post( $post_id ) {
		$type = get_post_type( (int) $post_id );
		if ( ! $type ) {
			return;
		}
		if ( preg_match( '/^tnc_col_(\d+)_item$/', $type, $m ) ) {
			self::$pending[ 'c' . $m[1] ] = true;
		} elseif ( in_array( $type, array( 'tainacan-collection', 'tainacan-metadatum', 'tainacan-taxonomy', 'tainacan-metasection' ), true ) ) {
			self::$pending['global'] = true;
		}
	}

	/**
	 * Mudança em metadado de post.
	 *
	 * @param int|array $meta_id   ID(s) do metadado.
	 * @param int       $object_id ID do post.
	 */
	public static function on_meta( $meta_id, $object_id ) {
		self::on_post( $object_id );
	}

	/**
	 * Mudança em termo de taxonomia do Tainacan.
	 *
	 * @param int    $term_id  ID do termo.
	 * @param int    $tt_id    ID term_taxonomy.
	 * @param string $taxonomy Taxonomia.
	 */
	public static function on_term( $term_id, $tt_id = 0, $taxonomy = '' ) {
		if ( is_string( $taxonomy ) && strpos( $taxonomy, 'tnc_tax_' ) === 0 ) {
			self::$pending['global'] = true;
		}
	}

	/**
	 * Grava as versões alteradas uma única vez por requisição.
	 */
	public static function flush() {
		if ( ! self::$pending ) {
			return;
		}
		$versions = (array) get_option( self::OPTION, array() );
		foreach ( array_keys( self::$pending ) as $key ) {
			$versions[ $key ] = ( (int) ( $versions[ $key ] ?? 0 ) ) + 1;
		}
		self::$pending  = array();
		self::$versions = $versions;
		update_option( self::OPTION, $versions, true );
	}

	/**
	 * Invalida todo o cache (botão "Limpar cache").
	 */
	public static function bump_all() {
		self::$pending['global'] = true;
		self::flush();
	}

	/**
	 * Versão atual de uma chave.
	 *
	 * @param string $key 'global' ou 'c{ID}'.
	 * @return int
	 */
	public static function version( $key ) {
		if ( null === self::$versions ) {
			self::$versions = (array) get_option( self::OPTION, array() );
		}
		return (int) ( self::$versions[ $key ] ?? 0 );
	}

	/**
	 * Lê do cache ou calcula e grava.
	 *
	 * Exceções não são guardadas: a próxima visita tenta de novo.
	 *
	 * @param array    $parts       Partes que identificam o resultado.
	 * @param int[]    $collections Coleções de que o resultado depende.
	 * @param callable $compute     Função que calcula o resultado.
	 * @param callable $store_if    Opcional: decide se o resultado deve ser guardado.
	 * @param bool     $force       Recalcula mesmo havendo cache (e grava o novo valor).
	 * @return mixed
	 */
	public static function remember( array $parts, array $collections, callable $compute, $store_if = null, $force = false ) {
		if ( ! self::enabled() ) {
			return $compute();
		}
		$key    = self::PREFIX . md5( wp_json_encode( array( $parts, self::deps( $collections ) ) ) );
		$cached = $force ? false : get_transient( $key );
		if ( is_array( $cached ) && array_key_exists( 'value', $cached ) ) {
			return $cached['value'];
		}
		$value = $compute();
		if ( is_callable( $store_if ) && ! $store_if( $value ) ) {
			return $value;
		}
		set_transient( $key, array( 'value' => $value ), self::ttl() );
		return $value;
	}

	/**
	 * Como remember(), mas para resultados que dependem de escolhas do
	 * visitante (filtros do painel público). Todos os resultados de um mesmo
	 * grupo ficam num único transient com no máximo $max entradas; as mais
	 * antigas saem primeiro. Assim o número e o tamanho das entradas de cache
	 * não crescem com as combinações de filtros usadas pelos visitantes.
	 *
	 * @param string   $bucket      Identificador do grupo (painel + gráfico).
	 * @param array    $parts       Partes que identificam o resultado.
	 * @param int[]    $collections Coleções de que o resultado depende.
	 * @param callable $compute     Função que calcula o resultado.
	 * @param int      $max         Máximo de resultados guardados no grupo.
	 * @return mixed
	 */
	public static function remember_limited( $bucket, array $parts, array $collections, callable $compute, $max = self::VISITOR_ENTRIES ) {
		if ( ! self::enabled() ) {
			return $compute();
		}
		$key   = self::PREFIX . 'v_' . md5( wp_json_encode( array( (string) $bucket, self::deps( $collections ) ) ) );
		$entry = md5( wp_json_encode( $parts ) );
		$store = get_transient( $key );
		$store = is_array( $store ) ? $store : array();
		if ( array_key_exists( $entry, $store ) ) {
			return $store[ $entry ];
		}
		$value           = $compute();
		$store[ $entry ] = $value;
		$max             = max( 1, (int) $max );
		if ( count( $store ) > $max ) {
			$store = array_slice( $store, -$max, null, true );
		}
		set_transient( $key, $store, self::ttl() );
		return $value;
	}

	/**
	 * Versões de que um resultado depende.
	 *
	 * @param int[] $collections Coleções (virtuais são expandidas nas que as compõem).
	 * @return array
	 */
	private static function deps( array $collections ) {
		$deps     = array(
			'v' => AFTN_VERSION,
			'g' => self::version( 'global' ),
		);
		$expanded = array();
		foreach ( array_filter( array_map( 'intval', $collections ) ) as $cid ) {
			$expanded = array_merge( $expanded, AFTN_Group::is_group( $cid ) ? AFTN_Group::members( $cid ) : array( $cid ) );
		}
		$expanded = array_unique( $expanded );
		sort( $expanded );
		foreach ( $expanded as $cid ) {
			$deps[ 'c' . $cid ] = self::version( 'c' . $cid );
		}
		return $deps;
	}

	/**
	 * Remove transients com um prefixo (sem object cache persistente).
	 *
	 * @param string $prefix Prefixo.
	 */
	public static function delete_transients( $prefix ) {
		global $wpdb;
		$like = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
		$tout = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like, $tout ) );
	}
}
