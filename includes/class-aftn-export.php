<?php
/**
 * Exportação de CSV por metadados escolhidos, no formato do importador CSV
 * do Tainacan (para editar fora e reimportar).
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aba "Exportar CSV".
 *
 * Formato (o mesmo do importador CSV do Tainacan):
 * - special_item_id identifica o item (reimportar com "Item repetido: Atualizar");
 * - uma coluna por metadado, com o nome do metadado;
 * - valores múltiplos separados por ||;
 * - taxonomias com a hierarquia em Pai>>Filho;
 * - relacionamentos com os IDs dos itens relacionados;
 * - compostos com cabeçalho "Nome|compound(Filho1;Filho2)" e cada ocorrência
 *   como "valor1;valor2" (usando o separador do arquivo).
 */
class AFTN_Export {

	/**
	 * Marcador de valor vazio do importador CSV do Tainacan (opção
	 * "escape_empty_value", padrão "[empty value]").
	 */
	const EMPTY_MARK = '[empty value]';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_aftn_export_metadata', array( __CLASS__, 'download' ) );
	}

	/**
	 * Metadados exportáveis da coleção (sem os de controle e sem os filhos de
	 * compostos, que vão dentro do composto).
	 *
	 * @param int $cid Coleção.
	 * @return array
	 */
	public static function exportable( $cid ) {
		$meta = AFTN_Quality::metadata( $cid );
		return array_filter(
			$meta,
			function ( $m ) use ( $meta ) {
				return 'control' !== $m['kind'] && ! ( $m['parent'] && isset( $meta[ $m['parent'] ] ) );
			}
		);
	}

	/**
	 * Filtros de itens.
	 *
	 * @return array
	 */
	public static function item_filters() {
		return array(
			'all'     => __( 'Todos os itens', 'repolens-analytics-for-tainacan' ),
			'missing' => __( 'Só itens com algum dos metadados escolhidos vazio', 'repolens-analytics-for-tainacan' ),
			'filled'  => __( 'Só itens com todos os metadados escolhidos preenchidos', 'repolens-analytics-for-tainacan' ),
		);
	}

	/**
	 * URL de download do CSV de valores.
	 *
	 * @param int    $cid    Coleção.
	 * @param string $scope  Escopo.
	 * @param int[]  $mids   Metadados.
	 * @param string $filter all|missing|filled.
	 * @param string $sep    Separador.
	 * @return string
	 */
	public static function url( $cid, $scope, array $mids, $filter = 'all', $sep = ';' ) {
		$args = array(
			'action'     => 'aftn_export_metadata',
			'collection' => absint( $cid ),
			'scope'      => $scope,
			'filter'     => $filter,
			'sep'        => $sep,
		);
		$url  = add_query_arg( $args, admin_url( 'admin-post.php' ) );
		foreach ( $mids as $mid ) {
			$url .= '&meta%5B%5D=' . absint( $mid );
		}
		return wp_nonce_url( $url, 'aftn_export_metadata' );
	}

	/**
	 * Tela.
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
		$cols  = AFTN_Quality::collections();
		$cid   = isset( $_GET['collection'] ) ? absint( $_GET['collection'] ) : 0;
		$scope = AFTN_Quality::scope( isset( $_GET['scope'] ) ? sanitize_key( $_GET['scope'] ) : 'internal' );
		// phpcs:enable

		AFTN_Admin::header( __( 'Exportar planilhas', 'repolens-analytics-for-tainacan' ), __( 'Escolha os metadados de uma coleção e baixe uma planilha (CSV) já no formato do importador do Tainacan.', 'repolens-analytics-for-tainacan' ) );
		echo '<details class="aftn-help"' . ( $cid ? '' : ' open' ) . '><summary><span class="dashicons dashicons-editor-help" aria-hidden="true"></span>' . esc_html__( 'Como corrigir dados em lote com a planilha', 'repolens-analytics-for-tainacan' ) . '</summary><ol><li>' . esc_html__( 'Escolha a coleção e marque os metadados que quer revisar.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'Baixe o CSV e edite no Excel, LibreOffice ou Google Planilhas. Não altere a coluna special_item_id: é ela que diz qual item será atualizado.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'As colunas "[referência]" (título e link) servem só para conferência e são ignoradas na importação.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'No Tainacan, use Importar › CSV na mesma coleção, com a opção de atualizar itens repetidos.', 'repolens-analytics-for-tainacan' ) . '</li></ol></details>';

		echo '<div class="aftn-box aftn-source"><form method="get" class="aftn-q-form"><input type="hidden" name="page" value="' . esc_attr( AFTN_Admin::PAGE ) . '"><input type="hidden" name="tab" value="export"><label>' . esc_html__( 'Coleção', 'repolens-analytics-for-tainacan' ) . '<select name="collection" data-aftn-autosubmit="1"><option value="0">' . esc_html__( 'Selecione uma coleção', 'repolens-analytics-for-tainacan' ) . '</option>';
		foreach ( $cols as $id => $name ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $cid, $id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label><noscript><button class="button">' . esc_html__( 'Carregar metadados', 'repolens-analytics-for-tainacan' ) . '</button></noscript></form></div>';

		if ( ! isset( $cols[ $cid ] ) ) {
			return;
		}
		$meta = self::exportable( $cid );
		if ( ! $meta ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Nenhum metadado encontrado nesta coleção.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		$all = AFTN_Quality::metadata( $cid );

		echo '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aftn-export-form"><input type="hidden" name="action" value="aftn_export_metadata"><input type="hidden" name="collection" value="' . esc_attr( $cid ) . '">';
		wp_nonce_field( 'aftn_export_metadata', '_wpnonce', false );
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Metadados', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Selecione um ou mais. A ordem das colunas segue a ordem dos metadados na coleção.', 'repolens-analytics-for-tainacan' ) . '</p></div><div><button type="button" class="button" data-aftn-check="all">' . esc_html__( 'Marcar todos', 'repolens-analytics-for-tainacan' ) . '</button> <button type="button" class="button" data-aftn-check="none">' . esc_html__( 'Desmarcar', 'repolens-analytics-for-tainacan' ) . '</button></div></div><div class="aftn-checks aftn-export-checks">';
		foreach ( $meta as $mid => $m ) {
			$extra = array( AFTN_Quality::type_label( $m['type'] ) );
			if ( 'compound' === $m['kind'] ) {
				$children = array();
				foreach ( $all as $c ) {
					if ( (int) $c['parent'] === (int) $mid ) {
						$children[] = $c['name'];
					}
				}
				$extra[] = implode( ', ', $children );
			}
			if ( $m['required'] ) {
				$extra[] = __( 'obrigatório', 'repolens-analytics-for-tainacan' );
			}
			if ( ! $m['public'] ) {
				$extra[] = __( 'privado', 'repolens-analytics-for-tainacan' );
			}
			echo '<label><input type="checkbox" name="meta[]" value="' . esc_attr( $mid ) . '"> ' . esc_html( $m['name'] ) . ' <small>(' . esc_html( implode( ' · ', $extra ) ) . ')</small></label>';
		}
		echo '</div></div>';

		echo '<div class="aftn-box"><h2>' . esc_html__( 'Opções', 'repolens-analytics-for-tainacan' ) . '</h2><div class="aftn-q-fix-fields"><label>' . esc_html__( 'Itens considerados', 'repolens-analytics-for-tainacan' ) . '<select name="scope">';
		foreach ( AFTN_Quality::scopes() as $k => $s ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $scope, $k, false ) . '>' . esc_html( $s[0] ) . '</option>';
		}
		echo '</select></label><label>' . esc_html__( 'Quais itens', 'repolens-analytics-for-tainacan' ) . '<select name="filter">';
		foreach ( self::item_filters() as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $v ) . '</option>';
		}
		echo '</select></label><label>' . esc_html__( 'Separador', 'repolens-analytics-for-tainacan' ) . '<select name="sep"><option value=";">' . esc_html__( 'Ponto e vírgula (Excel em português)', 'repolens-analytics-for-tainacan' ) . '</option><option value=",">' . esc_html__( 'Vírgula (padrão do Tainacan)', 'repolens-analytics-for-tainacan' ) . '</option></select></label></div>';
		echo '<p class="description">' . esc_html__( 'O arquivo traz também [referência] Título e [referência] URL (página do item), logo após special_item_id. Elas servem para localizar o item e não devem ser mapeadas na importação.', 'repolens-analytics-for-tainacan' ) . '</p>';
		echo '<p><button class="button aftn-primary">' . esc_html__( 'Baixar CSV', 'repolens-analytics-for-tainacan' ) . '</button></p>';
		echo '<details class="aftn-q-details"><summary>' . esc_html__( 'Formato e reimportação', 'repolens-analytics-for-tainacan' ) . '</summary><ul class="aftn-q-list">'
			. '<li>' . esc_html__( 'Valores múltiplos separados por ||. Taxonomias com a hierarquia em Pai>>Filho. Relacionamentos com os IDs dos itens relacionados.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'Compostos: cabeçalho Nome|compound(Filho1;Filho2) e cada ocorrência como valor1;valor2 (com o separador escolhido), ocorrências separadas por ||. Item sem valor no composto vem como [empty value], o marcador de vazio padrão do importador; não altere essa opção na importação.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'Para reimportar: Tainacan > Importadores > CSV, mesma coleção; delimitador igual ao do arquivo, múltiplos valores ||, item repetido: Atualizar; mapeie cada coluna para o metadado de mesmo nome e deixe [referência] Título e [referência] URL sem metadado. A importação substitui todos os valores do metadado no item: célula vazia apaga o valor.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'Metadados com o mesmo nome (ex.: dois "Unidade") saem como "Unidade [ID n]", porque o importador localiza a coluna pelo nome; mapeie cada uma para o metadado do ID indicado.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'No Excel, formate as colunas de data como Texto antes de salvar, para que AAAA-MM-DD não seja convertido.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '</ul></details></div></form>';
	}

	/**
	 * Monta uma linha CSV (sem quebra no fim) — usada dentro das células de
	 * compostos.
	 *
	 * @param array  $values Valores.
	 * @param string $sep    Separador.
	 * @return string
	 */
	private static function csv_line( array $values, $sep ) {
		$fp = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fputcsv( $fp, $values, $sep, '"', '\\' );
		rewind( $fp );
		$line = (string) stream_get_contents( $fp );
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		return rtrim( $line, "\r\n" );
	}

	/**
	 * Valores de um metadado para os itens: ID => célula.
	 *
	 * @param int    $mid   Metadado.
	 * @param array  $all   Todos os metadados da coleção.
	 * @param array  $ids   IDs dos itens.
	 * @param string $sep   Separador (para compostos).
	 * @return array
	 */
	public static function cells( $mid, array $all, array $ids, $sep ) {
		global $wpdb;
		$m   = $all[ $mid ];
		$out = array();
		if ( ! $ids ) {
			return $out;
		}
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$ph = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- só tabelas do $wpdb e placeholders gerados com array_fill(); valores passam por prepare().
			switch ( $m['kind'] ) {
				case 'core_title':
				case 'core_description':
					$col  = 'core_title' === $m['kind'] ? 'post_title' : 'post_content';
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, %i FROM {$wpdb->posts} WHERE ID IN ($ph)", array_merge( array( $col ), $chunk ) ), ARRAY_N );
					foreach ( (array) $rows as $r ) {
						if ( '' !== (string) $r[1] ) {
							$out[ (int) $r[0] ] = (string) $r[1];
						}
					}
					break;

				case 'taxonomy':
					$tid = absint( $m['options']['taxonomy_id'] ?? 0 );
					if ( ! $tid ) {
						break;
					}
					$slug         = 'tnc_tax_' . $tid;
					static $paths = array();
					if ( ! isset( $paths[ $slug ] ) ) {
						$terms          = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, tt.parent FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id=tt.term_id WHERE tt.taxonomy=%s", $slug ), OBJECT_K );
						$paths[ $slug ] = array();
						foreach ( $terms as $id => $t ) {
							$names = array( $t->name );
							$seen  = array( (int) $id => true );
							$p     = (int) $t->parent;
							while ( $p && isset( $terms[ $p ] ) && ! isset( $seen[ $p ] ) ) {
								$seen[ $p ] = true;
								array_unshift( $names, $terms[ $p ]->name );
								$p = (int) $terms[ $p ]->parent;
							}
							$paths[ $slug ][ (int) $id ] = implode( '>>', $names );
						}
					}
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tt.taxonomy=%s AND tr.object_id IN ($ph) ORDER BY tr.object_id, tr.term_order, tt.term_id", array_merge( array( $slug ), $chunk ) ), ARRAY_N );
					$list = array();
					foreach ( (array) $rows as $r ) {
						if ( isset( $paths[ $slug ][ (int) $r[1] ] ) ) {
							$list[ (int) $r[0] ][] = $paths[ $slug ][ (int) $r[1] ];
						}
					}
					foreach ( $list as $id => $v ) {
						$out[ $id ] = implode( '||', $v );
					}
					break;

				case 'compound':
					$children = array();
					foreach ( $all as $cid => $c ) {
						if ( (int) $c['parent'] === (int) $mid ) {
							$children[] = (string) $cid;
						}
					}
					$parents      = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s AND post_id IN ($ph) ORDER BY post_id, meta_id", array_merge( array( (string) $mid ), $chunk ) ), ARRAY_N );
					$child_values = array();
					if ( $children ) {
						$cph = implode( ',', array_fill( 0, count( $children ), '%s' ) );
						// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders gerados com array_fill() para a lista IN.
						$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ($cph) AND post_id IN ($ph)", array_merge( $children, $chunk ) ), ARRAY_N );
						foreach ( (array) $rows as $r ) {
							$child_values[ (int) $r[0] ] = array( (string) $r[1], (string) $r[2] );
						}
					}
					$list = array();
					foreach ( (array) $parents as $r ) {
						$meta_ids = maybe_unserialize( $r[2] );
						if ( ! is_array( $meta_ids ) || ! $meta_ids ) {
							continue;
						}
						$instance = array_fill_keys( $children, '' );
						foreach ( $meta_ids as $child_meta_id ) {
							if ( isset( $child_values[ (int) $child_meta_id ] ) ) {
								list( $key, $value ) = $child_values[ (int) $child_meta_id ];
								if ( isset( $instance[ $key ] ) ) {
									$instance[ $key ] = $value;
								}
							}
						}
						if ( '' !== implode( '', $instance ) ) {
							$list[ (int) $r[0] ][] = self::csv_line( array_values( $instance ), $sep );
						}
					}
					foreach ( $list as $id => $v ) {
						$out[ $id ] = implode( '||', $v );
					}
					break;

				default:
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s AND meta_value<>'' AND post_id IN ($ph) ORDER BY post_id, meta_id", array_merge( array( (string) $mid ), $chunk ) ), ARRAY_N );
					$list = array();
					foreach ( (array) $rows as $r ) {
						if ( ! is_serialized( $r[1] ) ) {
							$list[ (int) $r[0] ][] = (string) $r[1];
						}
					}
					foreach ( $list as $id => $v ) {
						$out[ $id ] = implode( '||', $v );
					}
			}
			// phpcs:enable
		}
		return $out;
	}

	/**
	 * Cabeçalho da coluna de um metadado.
	 *
	 * @param int    $mid Metadado.
	 * @param array  $all Metadados.
	 * @param string $sep  Separador.
	 * @param array  $mids Metadados exportados (para nomes repetidos).
	 * @return string
	 */
	public static function header( $mid, array $all, $sep, array $mids = array() ) {
		$m    = $all[ $mid ];
		$name = self::column_name( $mid, $all, $mids );
		if ( 'compound' !== $m['kind'] ) {
			return $name;
		}
		$children = array();
		foreach ( $all as $c ) {
			if ( (int) $c['parent'] === (int) $mid ) {
				$children[] = $c['name'];
			}
		}
		return $name . '|compound(' . implode( $sep, $children ) . ')';
	}

	/**
	 * Nome da coluna. O importador do Tainacan localiza a coluna pelo nome e
	 * fica com a última de mesmo nome; por isso, quando dois metadados do
	 * arquivo têm o mesmo nome, cada um recebe " [ID n]".
	 *
	 * @param int   $mid  Metadado.
	 * @param array $all  Metadados (ID => descritor com name).
	 * @param int[] $mids Metadados que vão no arquivo.
	 * @return string
	 */
	public static function column_name( $mid, array $all, array $mids ) {
		$name  = $all[ $mid ]['name'];
		$count = 0;
		foreach ( $mids ? $mids : array( $mid ) as $other ) {
			if ( isset( $all[ $other ] ) && mb_strtolower( trim( $all[ $other ]['name'] ) ) === mb_strtolower( trim( $name ) ) ) {
				++$count;
			}
		}
		return $count > 1 ? $name . ' [ID ' . (int) $mid . ']' : $name;
	}

	/**
	 * Gera e envia o CSV.
	 */
	public static function download() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_export_metadata' );
		$cid    = isset( $_GET['collection'] ) ? absint( $_GET['collection'] ) : 0;
		$scope  = AFTN_Quality::scope( isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '' );
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
		$sep    = isset( $_GET['sep'] ) && ',' === sanitize_text_field( wp_unslash( $_GET['sep'] ) ) ? ',' : ';';
		$asked  = isset( $_GET['meta'] ) ? array_map( 'absint', (array) wp_unslash( $_GET['meta'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada valor passa por absint().
		$cols   = AFTN_Quality::collections();
		if ( ! isset( $cols[ $cid ] ) ) {
			wp_die( esc_html__( 'Coleção inválida', 'repolens-analytics-for-tainacan' ) );
		}
		$meta = self::exportable( $cid );
		// Mantém a ordem da coleção.
		$mids = array_values( array_intersect( array_keys( $meta ), $asked ) );
		if ( ! $mids ) {
			wp_die( esc_html__( 'Selecione pelo menos um metadado.', 'repolens-analytics-for-tainacan' ), '', array( 'back_link' => true ) );
		}
		$all = AFTN_Quality::metadata( $cid );
		try {
			$items = AFTN_Quality::items( $cid, $scope );
		} catch ( \Throwable $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'back_link' => true ) );
		}
		$ids   = array_keys( $items );
		$cells = array();
		foreach ( $mids as $mid ) {
			$cells[ $mid ] = self::cells( $mid, $all, $ids, $sep );
		}

		$head = array( 'special_item_id', __( '[referência] Título', 'repolens-analytics-for-tainacan' ), __( '[referência] URL', 'repolens-analytics-for-tainacan' ) );
		foreach ( $mids as $mid ) {
			$head[] = self::header( $mid, $all, $sep, $mids );
		}

		$names = array();
		foreach ( $mids as $mid ) {
			$names[] = sanitize_title( $all[ $mid ]['name'] );
		}
		$suffix = count( $names ) <= 3 ? implode( '-', $names ) : count( $names ) . '-metadados';
		$file   = sanitize_file_name( 'metadados-' . sanitize_title( $cols[ $cid ] ) . '-' . $suffix . '-' . gmdate( 'Y-m-d' ) . '.csv' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		$fp = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fwrite( $fp, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fputcsv( $fp, $head, $sep, '"', '' );
		$urls = AFTN_Quality::urls( $ids );
		foreach ( $items as $id => $it ) {
			$row   = array( $id, $it[0], $urls[ $id ] ?? '' );
			$empty = 0;
			foreach ( $mids as $mid ) {
				$v = $cells[ $mid ][ $id ] ?? '';
				if ( '' === $v ) {
					++$empty;
					// Composto vazio: o importador exige o marcador de vazio;
					// uma célula em branco faz ele recusar a linha inteira.
					if ( 'compound' === $all[ $mid ]['kind'] ) {
						$v = self::EMPTY_MARK;
					}
				}
				$row[] = $v;
			}
			if ( ( 'missing' === $filter && ! $empty ) || ( 'filled' === $filter && $empty ) ) {
				continue;
			}
			fputcsv( $fp, $row, $sep, '"', '' );
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		exit;
	}
}
