<?php
/**
 * Exclusão em lote de termos sem itens vinculados, com revisão e histórico.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Regras de segurança (verificadas de novo no momento da exclusão):
 * - o termo não pode ter nenhum vínculo, com qualquer objeto em qualquer
 *   situação (publicado, privado, rascunho ou lixeira);
 * - um termo com subtermos só é excluído se todos os subtermos também forem
 *   excluídos na mesma operação; assim nenhum subtermo é movido de lugar e
 *   nenhuma hierarquia em uso é desfeita;
 * - a exclusão usa o repositório do Tainacan (mesma permissão e mesmos
 *   registros da exclusão feita pelo Tainacan) e vai dos níveis mais
 *   profundos para os mais altos.
 */
class AFTN_Term_Cleanup {

	const LOG     = 'aftn_term_deletions';
	const LOG_MAX = 50;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_aftn_delete_terms', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_aftn_terms_backup', array( __CLASS__, 'handle_backup' ) );
		add_action( 'admin_post_aftn_terms_log', array( __CLASS__, 'handle_log' ) );
	}

	/**
	 * O usuário pode excluir termos desta taxonomia (regra do Tainacan:
	 * quem pode editar a taxonomia pode excluir os termos)?
	 *
	 * @param int $tid Taxonomia.
	 * @return bool
	 */
	public static function can_delete( $tid ) {
		if ( ! current_user_can( AFTN_Analytics::capability() ) || ! class_exists( '\Tainacan\Entities\Taxonomy' ) ) {
			return false;
		}
		try {
			$tax = new \Tainacan\Entities\Taxonomy( absint( $tid ) );
			return $tax->get_id() && $tax->can_edit();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Vínculos de cada termo com qualquer objeto, em qualquer situação.
	 *
	 * @param int $tid Taxonomia.
	 * @return array term_id => número de vínculos
	 */
	private static function links( $tid ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, COUNT(*) n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tt.taxonomy=%s GROUP BY tt.term_id", 'tnc_tax_' . absint( $tid ) ), ARRAY_N );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r[0] ] = (int) $r[1];
		}
		return $out;
	}

	/**
	 * Plano de exclusão: o que pode ser excluído (na ordem) e o que foi
	 * barrado, com o motivo.
	 *
	 * @param int   $tid Taxonomia.
	 * @param int[] $ids Termos selecionados.
	 * @return array delete (id => termo, do mais profundo ao mais alto), blocked (id => [termo, motivo])
	 */
	public static function plan( $tid, array $ids ) {
		$terms    = AFTN_Quality::taxonomy_terms( $tid );
		$links    = self::links( $tid );
		$selected = array_fill_keys( array_unique( array_filter( array_map( 'absint', $ids ) ) ), true );
		$kids     = array();
		foreach ( $terms as $id => $t ) {
			$kids[ $t['parent'] ][] = $id;
		}
		$ok      = array();
		$blocked = array();
		foreach ( array_keys( $selected ) as $id ) {
			if ( ! isset( $terms[ $id ] ) ) {
				$blocked[ $id ] = array(
					array(
						'name' => '#' . $id,
						'path' => '#' . $id,
					),
					__( 'o termo não existe mais nesta taxonomia', 'repolens-analytics-for-tainacan' ),
				);
			} elseif ( ! empty( $links[ $id ] ) ) {
				/* translators: %s: número de vínculos */
				$blocked[ $id ] = array( $terms[ $id ], sprintf( _n( 'tem %s item vinculado (contando rascunhos, privados e lixeira)', 'tem %s itens vinculados (contando rascunhos, privados e lixeira)', $links[ $id ], 'repolens-analytics-for-tainacan' ), number_format_i18n( $links[ $id ] ) ) );
			} else {
				$ok[ $id ] = true;
			}
		}
		// Um termo só sai se todos os subtermos também saírem (repete até estabilizar,
		// porque barrar um subtermo barra os termos acima dele).
		do {
			$changed = false;
			foreach ( array_keys( $ok ) as $id ) {
				foreach ( $kids[ $id ] ?? array() as $child ) {
					if ( ! isset( $ok[ $child ] ) ) {
						unset( $ok[ $id ] );
						$blocked[ $id ] = array( $terms[ $id ], __( 'tem subtermos que não serão excluídos (selecione o ramo inteiro, se todos estiverem sem itens)', 'repolens-analytics-for-tainacan' ) );
						$changed        = true;
						break;
					}
				}
			}
		} while ( $changed );

		$delete = array_intersect_key( $terms, $ok );
		uasort(
			$delete,
			function ( $a, $b ) {
				return array( $b['level'], $a['path'] ) <=> array( $a['level'], $b['path'] );
			}
		);
		return array(
			'delete'  => $delete,
			'blocked' => $blocked,
		);
	}

	/**
	 * Executa a exclusão (o plano é refeito aqui, com os dados do momento).
	 *
	 * @param int   $tid Taxonomia.
	 * @param int[] $ids Termos.
	 * @return array deleted (lista), failed (lista de [termo, motivo]), blocked
	 */
	public static function execute( $tid, array $ids ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- tarefa longa iniciada pelo administrador.
		}
		$plan    = self::plan( $tid, $ids );
		$repo    = \Tainacan\Repositories\Terms::get_instance();
		$slug    = 'tnc_tax_' . absint( $tid );
		$deleted = array();
		$failed  = array();
		foreach ( $plan['delete'] as $id => $t ) {
			$wp_term = get_term( $id, $slug );
			if ( ! $wp_term || is_wp_error( $wp_term ) ) {
				$failed[] = array( $t, __( 'termo não encontrado', 'repolens-analytics-for-tainacan' ) );
				continue;
			}
			// Última verificação, termo a termo, direto nos vínculos.
			global $wpdb;
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id=%d", (int) $wp_term->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
			if ( $n > 0 ) {
				$failed[] = array( $t, __( 'recebeu vínculo durante a operação', 'repolens-analytics-for-tainacan' ) );
				continue;
			}
			$entity = new \Tainacan\Entities\Term( $wp_term );
			if ( ! $repo->can_delete( $entity ) ) {
				$failed[] = array( $t, __( 'sem permissão para editar esta taxonomia', 'repolens-analytics-for-tainacan' ) );
				continue;
			}
			$record = array(
				'id'          => $id,
				'name'        => $t['name'],
				'path'        => $t['path'],
				'slug'        => $wp_term->slug,
				'parent'      => $t['parent'],
				'description' => $t['description'],
			);
			$result = $repo->delete( $entity );
			if ( true === $result ) {
				$deleted[] = $record;
			} else {
				$failed[] = array( $t, is_wp_error( $result ) ? $result->get_error_message() : __( 'o WordPress não excluiu o termo', 'repolens-analytics-for-tainacan' ) );
			}
		}
		if ( $deleted ) {
			$user  = wp_get_current_user();
			$log   = (array) get_option( self::LOG, array() );
			$log[] = array(
				'time'     => time(),
				'user'     => $user ? $user->display_name : '',
				'taxonomy' => absint( $tid ),
				'name'     => get_the_title( $tid ),
				'terms'    => $deleted,
			);
			update_option( self::LOG, array_slice( $log, -self::LOG_MAX ), false );
		}
		return array(
			'deleted' => $deleted,
			'failed'  => $failed,
			'blocked' => $plan['blocked'],
		);
	}

	/**
	 * IDs enviados no formulário.
	 *
	 * @return int[]
	 */
	public static function posted_ids() {
		// O nonce é verificado em handle_delete() e handle_backup(), antes desta leitura.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada ID passa por absint().
		$ids = isset( $_POST['terms'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['terms'] ) ) : array();
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Exclusão confirmada.
	 */
	public static function handle_delete() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_delete_terms' );
		$tid   = isset( $_POST['taxonomy'] ) ? absint( $_POST['taxonomy'] ) : 0;
		$scope = AFTN_Quality::scope( isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '' );
		if ( ! self::can_delete( $tid ) ) {
			wp_die( esc_html__( 'Sem permissão para excluir termos desta taxonomia.', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		if ( empty( $_POST['confirm'] ) ) {
			wp_die(
				esc_html__( 'Marque a confirmação antes de excluir.', 'repolens-analytics-for-tainacan' ),
				'',
				array(
					'back_link' => true,
					'response'  => 400,
				)
			);
		}
		$r = self::execute( $tid, self::posted_ids() );
		set_transient( 'aftn_terms_result_' . get_current_user_id(), $r, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AFTN_Admin::PAGE . '&tab=quality&view=taxonomies&taxonomy=' . $tid . '&scope=' . $scope . '#aftn-unused' ) );
		exit;
	}

	/**
	 * Resultado da última exclusão (mostrado uma vez).
	 *
	 * @return array|null
	 */
	public static function pop_result() {
		$key = 'aftn_terms_result_' . get_current_user_id();
		$r   = get_transient( $key );
		delete_transient( $key );
		return is_array( $r ) ? $r : null;
	}

	/**
	 * CSV de backup da seleção (antes de excluir).
	 */
	public static function handle_backup() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_terms_backup' );
		$tid  = isset( $_POST['taxonomy'] ) ? absint( $_POST['taxonomy'] ) : 0;
		$plan = self::plan( $tid, self::posted_ids() );
		$rows = array( array( 'term_id', __( 'Termo', 'repolens-analytics-for-tainacan' ), __( 'Caminho', 'repolens-analytics-for-tainacan' ), 'slug', __( 'ID do termo pai', 'repolens-analytics-for-tainacan' ), __( 'Descrição', 'repolens-analytics-for-tainacan' ), __( 'Situação na revisão', 'repolens-analytics-for-tainacan' ) ) );
		foreach ( $plan['delete'] as $id => $t ) {
			$wp_term = get_term( $id, 'tnc_tax_' . $tid );
			$rows[]  = array( $id, $t['name'], $t['path'], $wp_term && ! is_wp_error( $wp_term ) ? $wp_term->slug : '', $t['parent'], $t['description'], __( 'será excluído', 'repolens-analytics-for-tainacan' ) );
		}
		foreach ( $plan['blocked'] as $id => $b ) {
			$rows[] = array( $id, $b[0]['name'], $b[0]['path'], '', $b[0]['parent'] ?? '', $b[0]['description'] ?? '', __( 'não será excluído:', 'repolens-analytics-for-tainacan' ) . ' ' . $b[1] );
		}
		self::send_csv( $rows, 'backup-termos-' . sanitize_title( get_the_title( $tid ) ) . '-' . gmdate( 'Y-m-d-His' ) . '.csv' );
	}

	/**
	 * CSV do histórico de exclusões de uma taxonomia.
	 */
	public static function handle_log() {
		check_admin_referer( 'aftn_terms_log' );
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		$tid  = isset( $_GET['taxonomy'] ) ? absint( $_GET['taxonomy'] ) : 0;
		$rows = array( array( __( 'Data', 'repolens-analytics-for-tainacan' ), __( 'Usuário', 'repolens-analytics-for-tainacan' ), __( 'Taxonomia', 'repolens-analytics-for-tainacan' ), 'term_id', __( 'Termo', 'repolens-analytics-for-tainacan' ), __( 'Caminho', 'repolens-analytics-for-tainacan' ), 'slug', __( 'ID do termo pai', 'repolens-analytics-for-tainacan' ), __( 'Descrição', 'repolens-analytics-for-tainacan' ) ) );
		foreach ( self::history( $tid ) as $op ) {
			foreach ( $op['terms'] as $t ) {
				$rows[] = array( wp_date( 'Y-m-d H:i', $op['time'] ), $op['user'], $op['name'], $t['id'], $t['name'], $t['path'], $t['slug'], $t['parent'], $t['description'] );
			}
		}
		self::send_csv( $rows, 'historico-exclusoes-' . sanitize_title( get_the_title( $tid ) ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
	}

	/**
	 * Operações registradas para uma taxonomia (mais recente primeiro).
	 *
	 * @param int $tid Taxonomia.
	 * @return array
	 */
	public static function history( $tid ) {
		$ops = array_filter(
			(array) get_option( self::LOG, array() ),
			function ( $op ) use ( $tid ) {
				return (int) ( $op['taxonomy'] ?? 0 ) === (int) $tid;
			}
		);
		return array_reverse( array_values( $ops ) );
	}

	/**
	 * Envia CSV (ponto e vírgula, UTF-8 com BOM).
	 *
	 * @param array  $rows Linhas.
	 * @param string $name Nome do arquivo.
	 */
	private static function send_csv( array $rows, $name ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		$fp = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fwrite( $fp, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		foreach ( $rows as $r ) {
			fputcsv( $fp, $r, ';', '"', '' );
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		exit;
	}
}
