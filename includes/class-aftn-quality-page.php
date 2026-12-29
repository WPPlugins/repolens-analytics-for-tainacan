<?php
/**
 * Tela interna "Qualidade dos dados" e exportações em CSV.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderiza o relatório de AFTN_Quality no admin.
 */
class AFTN_Quality_Page {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_aftn_quality_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_post_aftn_taxonomy_csv', array( __CLASS__, 'taxonomy_csv' ) );
	}

	/**
	 * URL da aba.
	 *
	 * @param array $args Parâmetros.
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => AFTN_Admin::PAGE,
					'tab'  => 'quality',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * URL de exportação.
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @param string $type  fields|pending|missing.
	 * @param int    $mid   Metadado (para missing).
	 * @return string
	 */
	private static function csv_url( $cid, $scope, $type, $mid = 0 ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'     => 'aftn_quality_csv',
					'collection' => $cid,
					'scope'      => $scope,
					'type'       => $type,
					'meta'       => $mid,
				),
				admin_url( 'admin-post.php' )
			),
			'aftn_quality_csv'
		);
	}

	/**
	 * Número formatado.
	 *
	 * @param int|float $n        Número.
	 * @param int       $decimals Casas.
	 * @return string
	 */
	private static function n( $n, $decimals = 0 ) {
		return number_format_i18n( $n, $decimals );
	}

	/**
	 * Torna visíveis espaços nas pontas, espaços repetidos e quebras de linha.
	 *
	 * @param string $v Valor.
	 * @return string
	 */
	private static function visible( $v ) {
		$v = str_replace( array( "\r\n", "\r", "\n" ), '↵', $v );
		$v = preg_replace_callback(
			'/^ +| +$| {2,}/u',
			function ( $m ) {
				return str_repeat( '·', strlen( $m[0] ) );
			},
			$v
		);
		return (string) $v;
	}

	/**
	 * Classe de cor pela porcentagem.
	 *
	 * @param float $pct Porcentagem.
	 * @return string
	 */
	private static function level( $pct ) {
		return $pct >= 90 ? 'good' : ( $pct >= 50 ? 'warn' : 'bad' );
	}

	/**
	 * Página.
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
		$cols    = AFTN_Quality::collections();
		$cid     = isset( $_GET['collection'] ) ? absint( $_GET['collection'] ) : 0;
		$scope   = AFTN_Quality::scope( isset( $_GET['scope'] ) ? sanitize_key( $_GET['scope'] ) : 'internal' );
		$missing = isset( $_GET['missing'] ) ? absint( $_GET['missing'] ) : 0;
		$refresh = false;
		if ( isset( $_GET['refresh'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'aftn_quality_refresh' ) ) {
			$refresh = true;
		}
		// phpcs:enable

		$view = isset( $_GET['view'] ) && 'taxonomies' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'taxonomies' : 'metadata'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe a subaba exibida.
		AFTN_Admin::header( __( 'Qualidade dos dados', 'repolens-analytics-for-tainacan' ), __( 'Encontre o que precisa de atenção: metadados vazios, grafias diferentes, datas inválidas, termos duplicados ou sem uso. Esta tela é interna e também mostra metadados privados.', 'repolens-analytics-for-tainacan' ) );
		echo '<nav class="aftn-q-subtabs">';
		foreach ( array(
			'metadata'   => __( 'Metadados de uma coleção', 'repolens-analytics-for-tainacan' ),
			'taxonomies' => __( 'Taxonomias (vocabulários)', 'repolens-analytics-for-tainacan' ),
		) as $k => $label ) {
			echo '<a class="' . ( $view === $k ? 'active' : '' ) . '" href="' . esc_url(
				self::url(
					array(
						'view'  => $k,
						'scope' => $scope,
					)
				)
			) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'taxonomies' === $view ) {
			self::taxonomy_view( $scope, $refresh );
			return;
		}

		echo '<div class="aftn-box aftn-source"><form method="get" class="aftn-q-form"><input type="hidden" name="page" value="' . esc_attr( AFTN_Admin::PAGE ) . '"><input type="hidden" name="tab" value="quality"><label>' . esc_html__( 'Coleção', 'repolens-analytics-for-tainacan' ) . '<select name="collection"><option value="0">' . esc_html__( 'Selecione uma coleção', 'repolens-analytics-for-tainacan' ) . '</option>';
		foreach ( $cols as $id => $name ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $cid, $id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label><label>' . esc_html__( 'Itens considerados', 'repolens-analytics-for-tainacan' ) . '<select name="scope">';
		foreach ( AFTN_Quality::scopes() as $k => $s ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $scope, $k, false ) . '>' . esc_html( $s[0] ) . '</option>';
		}
		echo '</select></label><button class="button aftn-primary">' . esc_html__( 'Analisar', 'repolens-analytics-for-tainacan' ) . '</button></form></div>';

		if ( ! isset( $cols[ $cid ] ) ) {
			echo '<div class="aftn-help"><strong>' . esc_html__( 'O que esta análise mostra', 'repolens-analytics-for-tainacan' ) . '</strong><ul class="aftn-q-steps"><li>' . esc_html__( 'Quanto cada metadado está preenchido, com planilha dos itens que faltam.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'Valores escritos de jeitos diferentes (acentos, maiúsculas, espaços) e a forma sugerida para padronizar.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'Datas, links, e-mails e números em formato inválido.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'Uma planilha só com os itens a corrigir, pronta para reimportar.', 'repolens-analytics-for-tainacan' ) . '</li></ul><p>' . esc_html__( 'Escolha a coleção acima e clique em Analisar. Em "Itens considerados", escolha se entram também rascunhos e itens privados.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		if ( $missing ) {
			self::missing_view( $cid, $scope, $missing );
			return;
		}
		try {
			$r = AFTN_Quality::report( $cid, $scope, $refresh );
		} catch ( \Throwable $e ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
			return;
		}
		self::report( $r );
	}

	/**
	 * Relatório.
	 *
	 * @param array $r Relatório.
	 */
	private static function report( array $r ) {
		$cid   = $r['collection'];
		$scope = $r['scope'];
		$total = max( 1, $r['total'] );

		/* translators: 1: data, 2: segundos, 3: escopo */
		$when = sprintf( __( 'Calculado em %1$s (%2$s s) · %3$s', 'repolens-analytics-for-tainacan' ), wp_date( 'd/m/Y H:i', $r['generated'] ), self::n( $r['seconds'], 2 ), AFTN_Quality::scopes()[ $scope ][0] );
		echo '<div class="aftn-q-bar"><span>' . esc_html( $when ) . '</span><span class="aftn-q-actions"><a class="button" href="' . esc_url(
			wp_nonce_url(
				self::url(
					array(
						'collection' => $cid,
						'scope'      => $scope,
						'refresh'    => 1,
					)
				),
				'aftn_quality_refresh'
			)
		) . '">' . esc_html__( 'Recalcular agora', 'repolens-analytics-for-tainacan' ) . '</a><a class="button" href="' . esc_url( self::csv_url( $cid, $scope, 'fields' ) ) . '">' . esc_html__( 'CSV por metadado', 'repolens-analytics-for-tainacan' ) . '</a><a class="button" href="' . esc_url( self::csv_url( $cid, $scope, 'pending' ) ) . '">' . esc_html__( 'CSV de pendências por item', 'repolens-analytics-for-tainacan' ) . '</a></span></div>';

		if ( ! $r['total'] ) {
			echo '<div class="aftn-empty">' . esc_html__( 'Nenhum item neste escopo.', 'repolens-analytics-for-tainacan' ) . '</div>';
			return;
		}

		// Indicadores.
		$kpis = array(
			array( __( 'Itens analisados', 'repolens-analytics-for-tainacan' ), self::n( $r['total'] ), '' ),
			/* translators: %d: número de metadados */
			array( __( 'Completude média', 'repolens-analytics-for-tainacan' ), self::n( $r['avg'], 1 ) . '%', sprintf( __( 'sobre %d metadados', 'repolens-analytics-for-tainacan' ), $r['evaluated'] ), self::level( $r['avg'] ) ),
			array( __( 'Itens 100% preenchidos', 'repolens-analytics-for-tainacan' ), self::n( $r['complete'] ), self::n( 100 * $r['complete'] / $total, 1 ) . '%' ),
			/* translators: %d: número de metadados obrigatórios */
			array( __( 'Com obrigatório vazio', 'repolens-analytics-for-tainacan' ), self::n( $r['req_items'] ), $r['required'] ? sprintf( _n( '%d metadado obrigatório', '%d metadados obrigatórios', $r['required'], 'repolens-analytics-for-tainacan' ), $r['required'] ) : __( 'nenhum metadado obrigatório', 'repolens-analytics-for-tainacan' ), $r['req_items'] ? 'bad' : 'good' ),
			array( __( 'Sem documento', 'repolens-analytics-for-tainacan' ), self::n( $r['no_doc'] ), self::n( 100 * $r['no_doc'] / $total, 1 ) . '%', $r['no_doc'] ? 'warn' : 'good' ),
			array( __( 'Sem miniatura', 'repolens-analytics-for-tainacan' ), self::n( $r['no_thumb'] ), self::n( 100 * $r['no_thumb'] / $total, 1 ) . '%', $r['no_thumb'] ? 'warn' : 'good' ),
			array( __( 'Ocorrências de inconsistência', 'repolens-analytics-for-tainacan' ), self::n( $r['issues'] ), __( 'nos valores (detalhes abaixo)', 'repolens-analytics-for-tainacan' ), $r['issues'] ? 'warn' : 'good' ),
		);
		echo '<div class="aftn-q-kpis">';
		foreach ( $kpis as $k ) {
			echo '<div class="aftn-q-kpi aftn-q-' . esc_attr( $k[3] ?? '' ) . '"><span>' . esc_html( $k[0] ) . '</span><b>' . esc_html( $k[1] ) . '</b><small>' . esc_html( $k[2] ) . '</small></div>';
		}
		echo '</div>';

		echo wp_kses( '<div class="aftn-q-grid"><div class="aftn-box"><h2>' . esc_html__( 'Itens por status (todos)', 'repolens-analytics-for-tainacan' ) . '</h2>' . AFTN_Charts::render( $r['status'], 'bar', '#526c91' ) . '</div>', AFTN_Kses::allowed() );
		echo wp_kses( '<div class="aftn-box"><h2>' . esc_html__( 'Distribuição da completude', 'repolens-analytics-for-tainacan' ) . '</h2>' . AFTN_Charts::render( $r['hist'], 'bar', '#287d80' ) . '</div></div>', AFTN_Kses::allowed() );

		self::fields_table( $r );
		self::issues( $r );
		self::collection_taxonomies( $r );
		self::worst( $r );
	}

	/**
	 * Tabela de completude por metadado.
	 *
	 * @param array $r Relatório.
	 */
	private static function fields_table( array $r ) {
		$fields = $r['fields'];
		uasort(
			$fields,
			function ( $a, $b ) {
				return array( $b['required'] && $b['pct'] < 100, $a['pct'] ) <=> array( $a['required'] && $a['pct'] < 100, $b['pct'] );
			}
		);
		// Todos os metadados da tabela, na ordem da coleção, para o CSV de valores.
		$exportable = array_values( array_intersect( array_keys( AFTN_Export::exportable( $r['collection'] ) ), array_keys( $r['fields'] ) ) );
		$all_url    = $exportable ? AFTN_Export::url( $r['collection'], $r['scope'], $exportable ) : '';
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Preenchimento por metadado', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Obrigatórios com lacunas primeiro; depois, do menos ao mais preenchido. Metadados de compostos contam como preenchidos quando algum filho tem valor. "CSV" baixa os valores de todos os itens do escopo (special_item_id, título, URL e o metadado), no formato do importador do Tainacan.', 'repolens-analytics-for-tainacan' ) . '</p></div>' . ( $all_url ? '<div class="aftn-q-actions"><a class="button aftn-primary" href="' . esc_url( $all_url ) . '">' . esc_html__( 'CSV com todos os metadados', 'repolens-analytics-for-tainacan' ) . '</a><a class="button" href="' . esc_url( self::csv_url( $r['collection'], $r['scope'], 'fields' ) ) . '">' . esc_html__( 'CSV desta tabela (resumo)', 'repolens-analytics-for-tainacan' ) . '</a></div>' : '' ) . '</div>';
		echo '<div class="aftn-scroll"><table class="aftn-q-table"><thead><tr><th>' . esc_html__( 'Metadado', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Tipo', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Preenchidos', 'repolens-analytics-for-tainacan' ) . '</th><th class="aftn-q-wide">' . esc_html__( 'Completude', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Valores distintos', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Inconsistências', 'repolens-analytics-for-tainacan' ) . '</th><th></th></tr></thead><tbody>';
		$labels = AFTN_Quality::issue_short();
		foreach ( $fields as $mid => $f ) {
			$mid    = (int) $mid;
			$badges = ( $f['required'] ? '<em class="aftn-q-badge aftn-q-req">' . esc_html__( 'obrigatório', 'repolens-analytics-for-tainacan' ) . '</em>' : '' ) . ( $f['public'] ? '' : '<em class="aftn-q-badge">' . esc_html__( 'privado', 'repolens-analytics-for-tainacan' ) . '</em>' );
			$issues = array();
			foreach ( $f['issues'] as $type => $i ) {
				$base     = strtok( $type, ':' );
				$issues[] = esc_html( ( $labels[ $base ] ?? $base ) . ': ' . self::n( $i['items'] ) );
			}
			$gap = $r['total'] - $f['filled'];
			echo wp_kses( '<tr><td><strong>' . esc_html( $f['name'] ) . '</strong> ' . $badges . '</td><td>' . esc_html( $f['type'] ) . '</td><td>' . esc_html( self::n( $f['filled'] ) . ' / ' . self::n( $r['total'] ) ) . '</td>', AFTN_Kses::allowed() );
			echo '<td class="aftn-q-nowrap"><div class="aftn-q-pct aftn-q-' . esc_attr( self::level( $f['pct'] ) ) . '"><span style="width:' . esc_attr( $f['pct'] ) . '%"></span></div><b>' . esc_html( self::n( $f['pct'], 1 ) ) . '%</b></td>';
			echo wp_kses( '<td>' . ( null === $f['distinct'] ? '—' : esc_html( self::n( $f['distinct'] ) . ( ! empty( $f['partial'] ) ? '+' : '' ) ) ) . '</td><td class="aftn-q-issues">' . ( $issues ? implode( '<br>', $issues ) : '<span class="aftn-q-ok">✓</span>' ) . '</td>', AFTN_Kses::allowed() );
			$csv      = in_array( $mid, $exportable, true ) ? '<a href="' . esc_url( AFTN_Export::url( $r['collection'], $r['scope'], array( $mid ) ) ) . '" title="' . esc_attr__( 'Valores de todos os itens (special_item_id, título, URL e o metadado)', 'repolens-analytics-for-tainacan' ) . '">CSV</a>' : '';
			$gap_link = $gap > 0 ? '<a href="' . esc_url(
				self::url(
					array(
						'collection' => $r['collection'],
						'scope'      => $r['scope'],
						'missing'    => $mid,
					)
				)
			) . '">' . esc_html( sprintf( /* translators: %s: número */ __( '%s sem valor', 'repolens-analytics-for-tainacan' ), self::n( $gap ) ) ) . '</a>' : '';
			echo wp_kses( '<td class="aftn-q-nowrap aftn-q-links">' . $csv . ( $csv && $gap_link ? ' · ' : '' ) . $gap_link . '</td></tr>', AFTN_Kses::allowed() );
		}
		echo '</tbody></table></div></div>';
	}

	/**
	 * Problemas nos valores.
	 *
	 * @param array $r Relatório.
	 */
	private static function issues( array $r ) {
		$labels = AFTN_Quality::issue_labels();
		$cards  = '';
		foreach ( $r['fields'] as $mid => $f ) {
			if ( ! $f['issues'] ) {
				continue;
			}
			$fixable = self::fixable_issues( $f );
			$cards  .= '<article class="aftn-q-issue"><h3>' . esc_html( $f['name'] ) . ( $fixable ? ' <a class="aftn-q-fix-link" href="' . esc_url( self::fix_url( $r['collection'], $r['scope'], $mid ) ) . '">' . esc_html__( 'CSV para correção', 'repolens-analytics-for-tainacan' ) . '</a>' : '' ) . '</h3>';
			foreach ( $f['issues'] as $type => $i ) {
				$base  = strtok( $type, ':' );
				$title = ( $labels[ $base ] ?? $base ) . ( isset( $i['child'] ) ? ' — ' . $i['child'] : '' );
				/* translators: %s: número de itens */
				$count = sprintf( _n( '%s item', '%s itens', $i['items'], 'repolens-analytics-for-tainacan' ), self::n( $i['items'] ) ) . ', ';
				/* translators: %s: número de valores */
				$count .= sprintf( _n( '%s valor distinto', '%s valores distintos', $i['values'], 'repolens-analytics-for-tainacan' ), self::n( $i['values'] ) );
				$cards .= '<div class="aftn-q-issue-row"><p><strong>' . esc_html( $title ) . '</strong> · ' . esc_html( $count ) . '</p>';
				if ( 'variants' === $base ) {
					$cards .= '<ul>';
					foreach ( $i['list'] as $g ) {
						$parts = array();
						foreach ( $g as $v => $n ) {
							$parts[] = '<code>' . esc_html( self::visible( (string) $v ) ) . '</code> (' . esc_html( self::n( $n ) ) . ')';
						}
						$cards .= '<li>' . implode( ' · ', $parts ) . '</li>';
					}
					$cards .= '</ul>';
					if ( $i['groups'] > count( $i['list'] ) ) {
						/* translators: %s: número de grupos */
						$cards .= '<p class="description">' . esc_html( sprintf( __( 'Mais %s grupos no CSV por metadado.', 'repolens-analytics-for-tainacan' ), self::n( $i['groups'] - count( $i['list'] ) ) ) ) . '</p>';
					}
				} else {
					$parts = array();
					foreach ( $i['examples'] as $e ) {
						$parts[] = '<code>' . esc_html( self::visible( $e[0] ) ) . '</code> (' . esc_html( self::n( $e[1] ) ) . ')';
					}
					$cards .= '<p class="aftn-q-examples">' . esc_html__( 'Exemplos:', 'repolens-analytics-for-tainacan' ) . ' ' . implode( ' · ', $parts ) . '</p>';
				}
				$cards .= '</div>';
			}
			$cards .= '</article>';
		}
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Inconsistências nos valores', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Variantes agrupam valores que ficam iguais ao ignorar maiúsculas, acentos, pontuação e espaços — candidatas a padronização.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		if ( $cards ) {
			self::fix_form( $r );
		}
		echo wp_kses( $cards ? '<div class="aftn-q-issues-grid">' . $cards . '</div>' : '<p class="aftn-q-ok">' . esc_html__( 'Nenhuma inconsistência encontrada nos valores.', 'repolens-analytics-for-tainacan' ) . '</p>', AFTN_Kses::allowed() );

		if ( $r['titles']['groups'] ) {
			/* translators: %s: número de grupos */
			echo '<h3>' . esc_html( sprintf( _n( 'Títulos repetidos (%s grupo) — possíveis itens duplicados', 'Títulos repetidos (%s grupos) — possíveis itens duplicados', $r['titles']['groups'], 'repolens-analytics-for-tainacan' ), self::n( $r['titles']['groups'] ) ) ) . '</h3><ul class="aftn-q-list">';
			foreach ( $r['titles']['list'] as $t ) {
				echo '<li>' . esc_html( $t[0] ) . ' <span>(' . esc_html( self::n( $t[1] ) ) . ')</span></li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	/**
	 * O metadado tem problemas que a planilha de correção cobre (não conta
	 * os de filhos de compostos nem os de taxonomia).
	 *
	 * @param array $f Linha do relatório.
	 * @return bool
	 */
	private static function fixable_issues( array $f ) {
		foreach ( array_keys( $f['issues'] ) as $type ) {
			if ( false === strpos( (string) $type, ':' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * URL da planilha de correção.
	 *
	 * @param int    $cid     Coleção.
	 * @param string $scope   Escopo.
	 * @param int    $mid     Metadado (0 = todos).
	 * @param bool   $suggest Aplica sugestões.
	 * @param string $sep     Separador.
	 * @return string
	 */
	private static function fix_url( $cid, $scope, $mid = 0, $suggest = true, $sep = ';' ) {
		return add_query_arg(
			array(
				'suggest' => $suggest ? 1 : 0,
				'sep'     => $sep,
			),
			self::csv_url( $cid, $scope, 'fix', $mid )
		);
	}

	/**
	 * Formulário da planilha de correção e instruções de reimportação.
	 *
	 * @param array $r Relatório.
	 */
	private static function fix_form( array $r ) {
		$opts = array( 0 => __( 'Todos os metadados com inconsistências', 'repolens-analytics-for-tainacan' ) );
		foreach ( $r['fields'] as $mid => $f ) {
			if ( $f['issues'] && self::fixable_issues( $f ) ) {
				$opts[ $mid ] = $f['name'];
			}
		}
		echo '<div class="aftn-q-fix"><form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_quality_csv"><input type="hidden" name="type" value="fix"><input type="hidden" name="collection" value="' . esc_attr( $r['collection'] ) . '"><input type="hidden" name="scope" value="' . esc_attr( $r['scope'] ) . '">';
		wp_nonce_field( 'aftn_quality_csv', '_wpnonce', false );
		echo '<strong>' . esc_html__( 'Planilha para correção e reimportação', 'repolens-analytics-for-tainacan' ) . '</strong><div class="aftn-q-fix-fields"><label>' . esc_html__( 'Metadados', 'repolens-analytics-for-tainacan' ) . '<select name="meta">';
		foreach ( $opts as $k => $v ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $v ) . '</option>';
		}
		echo '</select></label><label>' . esc_html__( 'Colunas de importação', 'repolens-analytics-for-tainacan' ) . '<select name="suggest"><option value="1">' . esc_html__( 'Com as sugestões aplicadas', 'repolens-analytics-for-tainacan' ) . '</option><option value="0">' . esc_html__( 'Com os valores atuais', 'repolens-analytics-for-tainacan' ) . '</option></select></label><label>' . esc_html__( 'Separador', 'repolens-analytics-for-tainacan' ) . '<select name="sep"><option value=";">' . esc_html__( 'Ponto e vírgula (Excel em português)', 'repolens-analytics-for-tainacan' ) . '</option><option value=",">' . esc_html__( 'Vírgula (padrão do Tainacan)', 'repolens-analytics-for-tainacan' ) . '</option></select></label><button class="button aftn-primary">' . esc_html__( 'Baixar CSV para correção', 'repolens-analytics-for-tainacan' ) . '</button></div></form>';
		echo '<p class="description">' . esc_html__( 'Só entram os itens com valores a corrigir. Cada coluna de metadado traz todos os valores do item (o importador substitui o conjunto), com || entre valores múltiplos. As colunas [referência] (título, URL e status), [original] e [problemas] servem só para conferência.', 'repolens-analytics-for-tainacan' ) . '</p>';
		echo '<details class="aftn-q-details"><summary>' . esc_html__( 'Como reimportar no Tainacan', 'repolens-analytics-for-tainacan' ) . '</summary><ol class="aftn-q-steps">'
			. '<li>' . esc_html__( 'Revise a planilha. Edite só as colunas com o nome do metadado; não altere special_item_id. Para remover um valor, apague-o da célula (mantendo os demais separados por ||).', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'Salve como CSV UTF-8 com o mesmo separador. No Excel, formate antes as colunas de data como Texto, para que 2019-03-15 não vire 15/03/2019.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'No Tainacan: Importadores > CSV, escolha a mesma coleção. Em opções: delimitador igual ao da planilha, delimitador de múltiplos valores ||, e item repetido: Atualizar.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'No mapeamento, associe só as colunas com nome de metadado. Deixe [referência], [original] e [problemas] sem metadado (não use "criar metadado" para elas).', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '<li>' . esc_html__( 'Depois da importação, recalcule este relatório para conferir. Valores que continuarem inválidos (data, lista de seleção, obrigatório vazio) são recusados pelo Tainacan e aparecem no log da importação.', 'repolens-analytics-for-tainacan' ) . '</li>'
			. '</ol></details></div>';
	}

	/**
	 * Taxonomias usadas pela coleção, com link para a subaba Taxonomias.
	 *
	 * @param array $r Relatório.
	 */
	private static function collection_taxonomies( array $r ) {
		if ( empty( $r['taxonomies'] ) ) {
			return;
		}
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Taxonomias desta coleção', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'O diagnóstico de termos e o CSV de itens vinculados (em todas as coleções) ficam na subaba Taxonomias.', 'repolens-analytics-for-tainacan' ) . '</p></div></div><ul class="aftn-q-list">';
		foreach ( $r['taxonomies'] as $t ) {
			echo '<li><a href="' . esc_url(
				self::url(
					array(
						'view'     => 'taxonomies',
						'taxonomy' => $t['taxonomy_id'],
						'scope'    => $r['scope'],
					)
				)
			) . '">' . esc_html( $t['taxonomy'] ) . '</a> <span>(' . esc_html( sprintf( /* translators: %s: metadado */ __( 'metadado "%s"', 'repolens-analytics-for-tainacan' ), $t['name'] ) ) . ')</span></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Diagnóstico de uma taxonomia (indicadores, gráficos e listas).
	 *
	 * @param array $t     Resultado de taxonomy_report.
	 * @param int   $total Itens considerados (para o percentual de indexados).
	 */
	private static function taxonomy_block( array $t, $total ) {
		$chips = array(
			array( __( 'Termos', 'repolens-analytics-for-tainacan' ), self::n( $t['terms'] ), '' ),
			array( __( 'Níveis', 'repolens-analytics-for-tainacan' ), self::n( $t['depth'] ), '' ),
			array( __( 'Sem uso nos itens considerados', 'repolens-analytics-for-tainacan' ), self::n( $t['unused_n'] ), $t['unused_n'] ? 'warn' : 'good' ),
			array( __( 'Sem uso em nenhum item', 'repolens-analytics-for-tainacan' ), self::n( $t['unused_all'] ), $t['unused_all'] ? 'warn' : 'good' ),
			array( __( 'Possíveis duplicatas', 'repolens-analytics-for-tainacan' ), self::n( count( $t['duplicates'] ) ), $t['duplicates'] ? 'bad' : 'good' ),
			array( __( 'Sem descrição', 'repolens-analytics-for-tainacan' ), self::n( $t['no_desc'] ), '' ),
			array( __( 'Itens vinculados', 'repolens-analytics-for-tainacan' ), self::n( $t['indexed'] ), $total ? self::n( 100 * $t['indexed'] / max( 1, $total ), 1 ) . '%' : '' ),
			array( __( 'Termos por item (média)', 'repolens-analytics-for-tainacan' ), self::n( $t['avg_terms'], 1 ), '' ),
		);
		if ( $t['hierarchical'] ) {
			$chips[] = array( __( 'Itens com termo e ancestral', 'repolens-analytics-for-tainacan' ), self::n( $t['redundant'] ), $t['redundant'] ? 'warn' : 'good' );
			$chips[] = array( __( 'Itens só com termos genéricos', 'repolens-analytics-for-tainacan' ), self::n( $t['generic'] ), $t['generic'] ? 'warn' : 'good' );
		}
		echo '<div class="aftn-q-chips">';
		foreach ( $chips as $c ) {
			echo '<div class="aftn-q-chip aftn-q-' . esc_attr( $c[2] ) . '"><b>' . esc_html( $c[1] ) . '</b><span>' . esc_html( $c[0] ) . '</span></div>';
		}
		echo '</div><div class="aftn-q-grid">';
		echo wp_kses( '<div><h3>' . esc_html__( 'Termos mais usados', 'repolens-analytics-for-tainacan' ) . '</h3>' . AFTN_Charts::render( $t['top'], 'bar', '#287d80' ) . '</div>', AFTN_Kses::allowed() );
		echo wp_kses( '<div><h3>' . esc_html__( 'Termos por nível', 'repolens-analytics-for-tainacan' ) . '</h3>' . AFTN_Charts::render( $t['levels'], 'bar', '#526c91' ) . '</div></div>', AFTN_Kses::allowed() );

		if ( $t['duplicates'] ) {
			echo '<h3>' . esc_html__( 'Possíveis duplicatas (mesmo nome ao ignorar maiúsculas, acentos e pontuação)', 'repolens-analytics-for-tainacan' ) . '</h3><ul class="aftn-q-list">';
			foreach ( $t['duplicates'] as $group ) {
				$parts = array();
				foreach ( $group as $d ) {
					/* translators: %s: número de itens */
					$parts[] = '<code>' . esc_html( str_replace( ' › ', '>>', $d[0] ) ) . '</code> (' . esc_html( sprintf( _n( '%s item', '%s itens', $d[1], 'repolens-analytics-for-tainacan' ), self::n( $d[1] ) ) ) . ')';
				}
				echo wp_kses( '<li>' . implode( ' · ', $parts ) . '</li>', AFTN_Kses::allowed() );
			}
			echo '</ul>';
		}
		if ( $t['hierarchical'] && ( $t['redundant'] || $t['generic'] ) ) {
			echo '<p class="description">' . esc_html__( '"Termo e ancestral": o item tem um termo e também um termo acima dele no mesmo ramo (ex.: História e Ciências Humanas), o que costuma ser redundante. "Só termos genéricos": o item foi indexado apenas em termos que têm subdivisões.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		foreach ( array(
			'spacing' => __( 'Nomes com espaços extras', 'repolens-analytics-for-tainacan' ),
			'orphans' => __( 'Termos órfãos (pai inexistente)', 'repolens-analytics-for-tainacan' ),
		) as $key => $label ) {
			if ( $t[ $key ] ) {
				echo '<h3>' . esc_html( $label ) . '</h3><ul class="aftn-q-list">';
				foreach ( $t[ $key ] as $v ) {
					echo '<li><code>' . esc_html( self::visible( str_replace( ' › ', '>>', $v ) ) ) . '</code></li>';
				}
				echo '</ul>';
			}
		}
	}

	/**
	 * URL de CSV da subaba Taxonomias.
	 *
	 * @param array $args Parâmetros (taxonomy, scope, type, term, children, sep, collection).
	 * @return string
	 */
	private static function tax_csv_url( array $args ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'aftn_taxonomy_csv' ), $args ), admin_url( 'admin-post.php' ) ), 'aftn_taxonomy_csv' );
	}

	/**
	 * Subaba Taxonomias.
	 *
	 * @param string $scope   Escopo.
	 * @param bool   $refresh Recalcula.
	 */
	private static function taxonomy_view( $scope, $refresh ) {
		$list = AFTN_Quality::taxonomies_list();
		$tid  = isset( $_GET['taxonomy'] ) ? absint( $_GET['taxonomy'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.

		echo '<div class="aftn-box aftn-source"><form method="get" class="aftn-q-form"><input type="hidden" name="page" value="' . esc_attr( AFTN_Admin::PAGE ) . '"><input type="hidden" name="tab" value="quality"><input type="hidden" name="view" value="taxonomies"><label>' . esc_html__( 'Taxonomia', 'repolens-analytics-for-tainacan' ) . '<select name="taxonomy"><option value="0">' . esc_html__( 'Visão geral de todas', 'repolens-analytics-for-tainacan' ) . '</option>';
		foreach ( $list as $id => $name ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $tid, $id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label><label>' . esc_html__( 'Itens considerados', 'repolens-analytics-for-tainacan' ) . '<select name="scope">';
		foreach ( AFTN_Quality::scopes() as $k => $sc ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $scope, $k, false ) . '>' . esc_html( $sc[0] ) . '</option>';
		}
		echo '</select></label><button class="button aftn-primary">' . esc_html__( 'Analisar', 'repolens-analytics-for-tainacan' ) . '</button></form></div>';

		if ( ! isset( $list[ $tid ] ) ) {
			self::taxonomies_overview( $scope );
			return;
		}
		// Revisão da exclusão em lote (formulário enviado pela lista de termos sem itens).
		if ( isset( $_GET['step'] ) && 'review' === $_GET['step'] && isset( $_POST['_aftn_review'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_aftn_review'] ) ), 'aftn_terms_review' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
			self::review_deletion( $tid, $scope, $list[ $tid ] );
			return;
		}
		try {
			$t = AFTN_Quality::taxonomy_global( $tid, $scope, $refresh );
		} catch ( \Throwable $e ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
			return;
		}

		/* translators: 1: data, 2: segundos, 3: escopo */
		$when = sprintf( __( 'Calculado em %1$s (%2$s s) · %3$s · todas as coleções', 'repolens-analytics-for-tainacan' ), wp_date( 'd/m/Y H:i', $t['generated'] ), self::n( $t['seconds'], 2 ), AFTN_Quality::scopes()[ $scope ][0] );
		echo '<div class="aftn-q-bar"><span>' . esc_html( $when ) . '</span><span class="aftn-q-actions"><a class="button" href="' . esc_url(
			wp_nonce_url(
				self::url(
					array(
						'view'     => 'taxonomies',
						'taxonomy' => $tid,
						'scope'    => $scope,
						'refresh'  => 1,
					)
				),
				'aftn_quality_refresh'
			)
		) . '">' . esc_html__( 'Recalcular agora', 'repolens-analytics-for-tainacan' ) . '</a><a class="button" href="' . esc_url( AFTN_Quality::taxonomy_url( $tid ) ) . '">' . esc_html__( 'Abrir no Tainacan', 'repolens-analytics-for-tainacan' ) . '</a></span></div>';

		// Exportação.
		$terms = AFTN_Quality::taxonomy_terms( $tid );
		$usage = AFTN_Quality::term_usage( $tid, $scope );
		echo '<div class="aftn-box"><h2>' . esc_html( sprintf( /* translators: %s: taxonomia */ __( 'Exportar: %s', 'repolens-analytics-for-tainacan' ), $list[ $tid ] ) ) . '</h2><div class="aftn-q-fix"><form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_taxonomy_csv"><input type="hidden" name="taxonomy" value="' . esc_attr( $tid ) . '"><input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
		wp_nonce_field( 'aftn_taxonomy_csv', '_wpnonce', false );
		echo '<strong>' . esc_html__( 'Itens vinculados à taxonomia, em todas as coleções', 'repolens-analytics-for-tainacan' ) . '</strong><div class="aftn-q-fix-fields"><label>' . esc_html__( 'Termo', 'repolens-analytics-for-tainacan' ) . '<select name="term"><option value="0">' . esc_html__( 'Qualquer termo da taxonomia', 'repolens-analytics-for-tainacan' ) . '</option>';
		foreach ( $terms as $id => $term ) {
			echo '<option value="' . esc_attr( $id ) . '">' . esc_html( str_repeat( '— ', $term['level'] - 1 ) . $term['name'] . ' (' . self::n( $usage[ $id ]['total'] ?? 0 ) . ')' ) . '</option>';
		}
		echo '</select></label><label>' . esc_html__( 'Separador', 'repolens-analytics-for-tainacan' ) . '<select name="sep"><option value=";">' . esc_html__( 'Ponto e vírgula (Excel em português)', 'repolens-analytics-for-tainacan' ) . '</option><option value=",">' . esc_html__( 'Vírgula (padrão do Tainacan)', 'repolens-analytics-for-tainacan' ) . '</option></select></label><input type="hidden" name="type" value="items"><button class="button aftn-primary">' . esc_html__( 'Baixar CSV dos itens', 'repolens-analytics-for-tainacan' ) . '</button></div>';
		echo '<p><label><input type="checkbox" name="children" value="1" checked> ' . esc_html__( 'Ao escolher um termo, incluir os itens dos subtermos', 'repolens-analytics-for-tainacan' ) . '</label></p></form>';
		echo '<p class="description">' . esc_html__( 'Colunas: special_item_id, título, URL, coleção, status, metadado da coleção, termos do item nesta taxonomia (caminho completo com >>, vários separados por ||) e IDs dos termos. Para reimportar numa coleção, filtre as linhas dessa coleção e mapeie a coluna de termos para o metadado indicado.', 'repolens-analytics-for-tainacan' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url(
			self::tax_csv_url(
				array(
					'taxonomy' => $tid,
					'scope'    => $scope,
					'type'     => 'terms',
					'sep'      => ';',
				)
			)
		) . '">' . esc_html__( 'Baixar CSV dos termos', 'repolens-analytics-for-tainacan' ) . '</a> <span class="description">' . esc_html__( 'Um termo por linha: caminho, nível, itens vinculados (total e por coleção), sem uso, possível duplicata, sem descrição.', 'repolens-analytics-for-tainacan' ) . '</span></p></div></div>';

		// Uso por coleção.
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Uso por coleção', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Coleções com metadado ligado a esta taxonomia ou com itens vinculados a ela.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		if ( ! $t['by_collection'] ) {
			echo '<p>' . esc_html__( 'Nenhuma coleção usa esta taxonomia.', 'repolens-analytics-for-tainacan' ) . '</p>';
		} else {
			echo '<div class="aftn-scroll"><table class="aftn-q-table"><thead><tr><th>' . esc_html__( 'Coleção', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Metadado', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Itens vinculados', 'repolens-analytics-for-tainacan' ) . '</th><th class="aftn-q-wide">' . esc_html__( 'Itens da coleção com termo', 'repolens-analytics-for-tainacan' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $t['by_collection'] as $cid => $c ) {
				$csv = $c['linked'] ? '<a href="' . esc_url(
					self::tax_csv_url(
						array(
							'taxonomy'   => $tid,
							'scope'      => $scope,
							'type'       => 'items',
							'collection' => $cid,
							'sep'        => ';',
						)
					)
				) . '">CSV</a>' : '';
				echo wp_kses( '<tr><td><strong>' . esc_html( $c['collection'] ) . '</strong></td><td>' . ( '' !== $c['metadatum'] ? esc_html( $c['metadatum'] ) : '<em>' . esc_html__( 'sem metadado (vínculo órfão)', 'repolens-analytics-for-tainacan' ) . '</em>' ) . '</td><td>' . esc_html( self::n( $c['linked'] ) . ' / ' . self::n( $c['total'] ) ) . '</td><td class="aftn-q-nowrap"><div class="aftn-q-pct aftn-q-' . esc_attr( self::level( $c['pct'] ) ) . '"><span style="width:' . esc_attr( $c['pct'] ) . '%"></span></div><b>' . esc_html( self::n( $c['pct'], 1 ) ) . '%</b></td><td>' . $csv . '</td></tr>', AFTN_Kses::allowed() );
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';

		self::unused_section( $tid, $scope );

		// Diagnóstico.
		$total = array_sum( array_column( $t['by_collection'], 'total' ) );
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Diagnóstico dos termos', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html( $t['hierarchical'] ? __( 'Taxonomia hierárquica', 'repolens-analytics-for-tainacan' ) : __( 'Lista plana', 'repolens-analytics-for-tainacan' ) ) . ' · ' . esc_html__( 'contagens sobre os itens de todas as coleções que usam a taxonomia', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		self::taxonomy_block( $t, $total );
		echo '</div>';
	}

	/**
	 * Relatório de termos sem itens vinculados.
	 *
	 * @param int    $tid   Taxonomia.
	 * @param string $scope Escopo.
	 */
	private static function unused_section( $tid, $scope ) {
		$filter = isset( $_GET['unused'] ) && 'all' === $_GET['unused'] ? 'all' : 'empty'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- parâmetros de navegação, só para leitura e exibição.
		$rows   = AFTN_Quality::unused_terms( $tid, $scope );
		$labels = AFTN_Quality::unused_labels();
		$count  = array_count_values( array_column( $rows, 'type' ) );
		$shown  = 'all' === $filter ? $rows : array_values(
			array_filter(
				$rows,
				function ( $r ) {
					return 'parent' !== $r['type'];
				}
			)
		);
		$can    = AFTN_Term_Cleanup::can_delete( $tid );
		$result = AFTN_Term_Cleanup::pop_result();
		echo '<div class="aftn-box" id="aftn-unused">';
		if ( $result ) {
			self::deletion_result( $result );
		}
		echo '<div class="aftn-section-head"><div><h2>' . esc_html__( 'Termos sem itens vinculados', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: escopo */ __( 'Considerando os itens: %s, em todas as coleções.', 'repolens-analytics-for-tainacan' ), AFTN_Quality::scopes()[ $scope ][0] ) ) . '</p></div><a class="button aftn-primary" href="' . esc_url(
			self::tax_csv_url(
				array(
					'taxonomy' => $tid,
					'scope'    => $scope,
					'type'     => 'unused',
					'unused'   => $filter,
					'sep'      => ';',
				)
			)
		) . '">' . esc_html__( 'Baixar CSV destes termos', 'repolens-analytics-for-tainacan' ) . '</a></div>';
		$chips = array(
			array( $labels['leaf'], $count['leaf'] ?? 0, ( $count['leaf'] ?? 0 ) ? 'warn' : 'good' ),
			array( $labels['branch'], $count['branch'] ?? 0, ( $count['branch'] ?? 0 ) ? 'warn' : 'good' ),
			array( $labels['parent'], $count['parent'] ?? 0, '' ),
		);
		echo '<div class="aftn-q-chips">';
		foreach ( $chips as $c ) {
			echo '<div class="aftn-q-chip aftn-q-' . esc_attr( $c[2] ) . '"><b>' . esc_html( self::n( $c[1] ) ) . '</b><span>' . esc_html( $c[0] ) . '</span></div>';
		}
		echo '</div>';
		$base = array(
			'view'     => 'taxonomies',
			'taxonomy' => $tid,
			'scope'    => $scope,
		);
		echo '<p class="aftn-q-filter">' . esc_html__( 'Mostrar:', 'repolens-analytics-for-tainacan' ) . ' ';
		foreach ( array(
			'empty' => __( 'termos sem itens no próprio termo nem nos subtermos', 'repolens-analytics-for-tainacan' ),
			'all'   => __( 'todos os termos sem itens diretos (inclui termos pais cujos subtermos são usados)', 'repolens-analytics-for-tainacan' ),
		) as $k => $label ) {
			echo wp_kses( $filter === $k ? '<strong>' . esc_html( $label ) . '</strong>' : '<a href="' . esc_url( self::url( array_merge( $base, array( 'unused' => $k ) ) ) . '#aftn-unused' ) . '">' . esc_html( $label ) . '</a>', AFTN_Kses::allowed() );
			echo 'empty' === $k ? ' · ' : '';
		}
		echo '</p>';
		if ( ! $shown ) {
			echo '<p class="aftn-q-ok">' . esc_html__( 'Todos os termos têm itens vinculados.', 'repolens-analytics-for-tainacan' ) . '</p>';
			self::deletion_history( $tid );
			echo '</div>';
			return;
		}
		if ( $can ) {
			$review = self::url(
				array(
					'view'     => 'taxonomies',
					'taxonomy' => $tid,
					'scope'    => $scope,
					'step'     => 'review',
				)
			);
			echo '<form method="post" action="' . esc_url( $review ) . '" class="aftn-terms-form">';
			wp_nonce_field( 'aftn_terms_review', '_aftn_review', false );
			echo '<div class="aftn-q-actions aftn-terms-actions"><button type="button" class="button" data-aftn-check-terms="all">' . esc_html__( 'Selecionar todos os elegíveis', 'repolens-analytics-for-tainacan' ) . '</button><button type="button" class="button" data-aftn-check-terms="none">' . esc_html__( 'Limpar seleção', 'repolens-analytics-for-tainacan' ) . '</button><button class="button aftn-danger">' . esc_html__( 'Revisar exclusão dos selecionados', 'repolens-analytics-for-tainacan' ) . '</button><span class="description">' . esc_html__( 'Nada é excluído nesta etapa: a próxima tela mostra a lista final para confirmação.', 'repolens-analytics-for-tainacan' ) . '</span></div>';
		}
		echo '<div class="aftn-scroll"><table class="aftn-q-table"><thead><tr>' . ( $can ? '<th class="aftn-q-check"></th>' : '' ) . '<th>' . esc_html__( 'Termo (caminho)', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Situação', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Subtermos', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Itens fora do escopo', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Possível duplicata de', 'repolens-analytics-for-tainacan' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $shown, 0, 500 ) as $r ) {
			$dups = array();
			foreach ( $r['duplicates'] as $d ) {
				/* translators: %s: número de itens */
				$dups[] = esc_html( $d[0] ) . ' <span class="aftn-q-id">(' . esc_html( sprintf( _n( '%s item', '%s itens', $d[1], 'repolens-analytics-for-tainacan' ), self::n( $d[1] ) ) ) . ')</span>';
			}
			$notes = $r['orphan'] ? ' <em class="aftn-q-badge">' . esc_html__( 'órfão', 'repolens-analytics-for-tainacan' ) . '</em>' : '';
			$check = '';
			if ( $can ) {
				$why   = 'parent' === $r['type'] ? __( 'Subtermos têm itens: este termo organiza a hierarquia em uso.', 'repolens-analytics-for-tainacan' ) : ( $r['outside'] ? __( 'Há itens fora do escopo vinculados a este termo.', 'repolens-analytics-for-tainacan' ) : '' );
				$check = '<td class="aftn-q-check"><input type="checkbox" name="terms[]" value="' . esc_attr( $r['id'] ) . '"' . ( $why ? ' disabled title="' . esc_attr( $why ) . '"' : '' ) . ' aria-label="' . esc_attr( $r['path'] ) . '"></td>';
			}
			echo wp_kses( '<tr>' . $check . '<td><code>' . esc_html( self::visible( $r['path'] ) ) . '</code>' . $notes . ' <span class="aftn-q-id">#' . esc_html( $r['id'] ) . '</span></td><td>' . esc_html( $labels[ $r['type'] ] ) . '</td><td>' . esc_html( $r['children'] ? self::n( $r['children'] ) : '—' ) . '</td><td>' . ( $r['outside'] ? '<span class="aftn-q-issues">' . esc_html( self::n( $r['outside'] ) ) . '</span>' : '0' ) . '</td><td>' . ( $dups ? implode( '<br>', $dups ) : '—' ) . '</td></tr>', AFTN_Kses::allowed() );
		}
		echo '</tbody></table></div>';
		if ( $can ) {
			echo '</form>';
		}
		if ( count( $shown ) > 500 ) {
			echo '<p class="description">' . esc_html__( 'Tela limitada a 500 termos; o CSV traz todos. Para excluir mais de 500, faça em etapas.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( '"Itens fora do escopo": itens vinculados ao termo que não entram nos itens considerados (por exemplo, rascunhos, privados ou na lixeira). Antes de excluir um termo, confira as possíveis duplicatas: um termo vazio pode ser a grafia alternativa de outro termo em uso. A exclusão em lote só remove termos sem nenhum vínculo (inclusive rascunhos e lixeira) e nunca deixa um subtermo sem o seu termo pai.', 'repolens-analytics-for-tainacan' ) . '</p>';
		self::deletion_history( $tid );
		echo '</div>';
	}

	/**
	 * Página de revisão da exclusão em lote.
	 *
	 * @param int    $tid   Taxonomia.
	 * @param string $scope Escopo.
	 * @param string $name  Nome da taxonomia.
	 */
	private static function review_deletion( $tid, $scope, $name ) {
		$back = self::url(
			array(
				'view'     => 'taxonomies',
				'taxonomy' => $tid,
				'scope'    => $scope,
			)
		) . '#aftn-unused';
		echo '<p><a href="' . esc_url( $back ) . '">← ' . esc_html__( 'Voltar sem excluir', 'repolens-analytics-for-tainacan' ) . '</a></p>';
		if ( ! AFTN_Term_Cleanup::can_delete( $tid ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Seu usuário não pode editar esta taxonomia no Tainacan, então não pode excluir termos.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		$ids  = AFTN_Term_Cleanup::posted_ids();
		$plan = AFTN_Term_Cleanup::plan( $tid, $ids );
		echo '<div class="aftn-box aftn-q-review"><h2>' . esc_html( sprintf( /* translators: %s: taxonomia */ __( 'Revisar exclusão de termos — %s', 'repolens-analytics-for-tainacan' ), $name ) ) . '</h2>';
		if ( ! $ids ) {
			echo '<p>' . esc_html__( 'Nenhum termo selecionado.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		/* translators: 1: a excluir, 2: barrados */
		echo '<p><strong>' . esc_html( sprintf( __( '%1$s termo(s) serão excluídos; %2$s não serão.', 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $plan['delete'] ) ), number_format_i18n( count( $plan['blocked'] ) ) ) ) . '</strong> ' . esc_html__( 'A exclusão é permanente: o Tainacan não tem lixeira para termos.', 'repolens-analytics-for-tainacan' ) . '</p>';
		if ( $plan['delete'] ) {
			echo '<h3>' . esc_html__( 'Serão excluídos', 'repolens-analytics-for-tainacan' ) . '</h3><ul class="aftn-q-list">';
			foreach ( $plan['delete'] as $id => $t ) {
				echo '<li><code>' . esc_html( self::visible( $t['path'] ) ) . '</code> <span class="aftn-q-id">#' . esc_html( $id ) . '</span></li>';
			}
			echo '</ul>';
		}
		if ( $plan['blocked'] ) {
			echo '<h3>' . esc_html__( 'Não serão excluídos', 'repolens-analytics-for-tainacan' ) . '</h3><ul class="aftn-q-list">';
			foreach ( $plan['blocked'] as $id => $b ) {
				echo '<li><code>' . esc_html( self::visible( $b[0]['path'] ) ) . '</code> — ' . esc_html( $b[1] ) . '</li>';
			}
			echo '</ul>';
		}
		$hidden = '';
		foreach ( $ids as $id ) {
			$hidden .= '<input type="hidden" name="terms[]" value="' . esc_attr( $id ) . '">';
		}
		$hidden .= '<input type="hidden" name="taxonomy" value="' . esc_attr( $tid ) . '"><input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
		echo wp_kses( '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aftn-geo-form"><input type="hidden" name="action" value="aftn_terms_backup">' . $hidden, AFTN_Kses::allowed() );
		wp_nonce_field( 'aftn_terms_backup' );
		echo '<button class="button">' . esc_html__( '1. Baixar CSV de backup desta seleção', 'repolens-analytics-for-tainacan' ) . '</button> <span class="description">' . esc_html__( 'Guarde o arquivo: ele tem nome, caminho, slug, termo pai e descrição de cada termo, caso seja preciso recriar algum.', 'repolens-analytics-for-tainacan' ) . '</span></form>';
		if ( $plan['delete'] ) {
			echo wp_kses( '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aftn-geo-form"><input type="hidden" name="action" value="aftn_delete_terms">' . $hidden, AFTN_Kses::allowed() );
			wp_nonce_field( 'aftn_delete_terms' );
			echo '<p><label><input type="checkbox" name="confirm" value="1" required> ' . esc_html( sprintf( /* translators: %s: número */ __( 'Entendo que os %s termos listados acima serão excluídos permanentemente.', 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $plan['delete'] ) ) ) ) . '</label></p><button class="button aftn-danger">' . esc_html__( '2. Excluir termos', 'repolens-analytics-for-tainacan' ) . '</button> <a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancelar', 'repolens-analytics-for-tainacan' ) . '</a></form>';
			echo '<p class="description">' . esc_html__( 'No momento da exclusão, cada termo é verificado de novo: se ganhou algum vínculo nesse meio-tempo, ele não é excluído.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Resultado da última exclusão.
	 *
	 * @param array $r Resultado.
	 */
	private static function deletion_result( array $r ) {
		if ( $r['deleted'] ) {
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html( sprintf( /* translators: %s: número */ _n( '%s termo excluído.', '%s termos excluídos.', count( $r['deleted'] ), 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $r['deleted'] ) ) ) ) . '</strong> ' . esc_html( implode( ' · ', array_column( $r['deleted'], 'path' ) ) ) . '</p></div>';
		}
		$problems = array();
		foreach ( $r['failed'] as $f ) {
			$problems[] = $f[0]['path'] . ' — ' . $f[1];
		}
		foreach ( $r['blocked'] as $b ) {
			$problems[] = $b[0]['path'] . ' — ' . $b[1];
		}
		if ( $problems ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Não excluídos:', 'repolens-analytics-for-tainacan' ) . '</strong></p><ul class="aftn-q-list">';
			foreach ( $problems as $p ) {
				echo '<li>' . esc_html( $p ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

	/**
	 * Histórico de exclusões da taxonomia.
	 *
	 * @param int $tid Taxonomia.
	 */
	private static function deletion_history( $tid ) {
		$ops = AFTN_Term_Cleanup::history( $tid );
		if ( ! $ops ) {
			return;
		}
		$csv = wp_nonce_url( admin_url( 'admin-post.php?action=aftn_terms_log&taxonomy=' . absint( $tid ) ), 'aftn_terms_log' );
		echo '<details class="aftn-q-details"><summary>' . esc_html( sprintf( /* translators: %s: número */ __( 'Histórico de exclusões nesta taxonomia (%s)', 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $ops ) ) ) ) . '</summary><ul class="aftn-q-list">';
		foreach ( $ops as $op ) {
			/* translators: 1: data, 2: usuário, 3: número de termos */
			echo '<li>' . esc_html( sprintf( __( '%1$s — %2$s excluiu %3$s termo(s):', 'repolens-analytics-for-tainacan' ), wp_date( 'd/m/Y H:i', $op['time'] ), $op['user'], number_format_i18n( count( $op['terms'] ) ) ) ) . ' <span>' . esc_html( implode( ' · ', array_column( $op['terms'], 'path' ) ) ) . '</span></li>';
		}
		echo '</ul><p><a class="button" href="' . esc_url( $csv ) . '">' . esc_html__( 'Baixar histórico em CSV', 'repolens-analytics-for-tainacan' ) . '</a></p></details>';
	}

	/**
	 * Tabela com todas as taxonomias.
	 *
	 * @param string $scope Escopo.
	 */
	private static function taxonomies_overview( $scope ) {
		$rows = AFTN_Quality::taxonomies_overview( $scope );
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Todas as taxonomias', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Escolha uma taxonomia para ver o diagnóstico completo e exportar os itens vinculados.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nenhuma taxonomia encontrada.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		echo '<div class="aftn-scroll"><table class="aftn-q-table"><thead><tr><th>' . esc_html__( 'Taxonomia', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Termos', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Termos sem uso', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Itens vinculados', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Coleções', 'repolens-analytics-for-tainacan' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $tid => $t ) {
			$open = self::url(
				array(
					'view'     => 'taxonomies',
					'taxonomy' => $tid,
					'scope'    => $scope,
				)
			);
			$csv  = $t['items'] ? '<a href="' . esc_url(
				self::tax_csv_url(
					array(
						'taxonomy' => $tid,
						'scope'    => $scope,
						'type'     => 'items',
						'sep'      => ';',
					)
				)
			) . '">CSV dos itens</a>' : '';
			echo wp_kses(
				'<tr><td><a href="' . esc_url( $open ) . '"><strong>' . esc_html( $t['name'] ) . '</strong></a></td><td>' . esc_html( self::n( $t['terms'] ) ) . '</td><td>' . ( $t['unused'] ? '<span class="aftn-q-issues">' . esc_html( self::n( $t['unused'] ) ) . '</span>' : '0' ) . '</td><td>' . esc_html( self::n( $t['items'] ) ) . '</td><td>' . esc_html(
					$t['collections'] ? implode(
						', ',
						array_map(
							function ( $cid ) {
								$c = AFTN_Quality::collections();
								return $c[ $cid ] ?? '#' . $cid;
							},
							array_keys( $t['collections'] )
						)
					) : '—'
				) . '</td><td class="aftn-q-nowrap">' . $csv . '</td></tr>',
				AFTN_Kses::allowed()
			);
		}
		echo '</tbody></table></div></div>';
	}

	/**
	 * Itens com mais pendências.
	 *
	 * @param array $r Relatório.
	 */
	private static function worst( array $r ) {
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html__( 'Itens com mais pendências', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Até 50 itens; obrigatórios vazios primeiro. A lista completa está no CSV de pendências por item.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		if ( ! $r['worst'] ) {
			echo '<p class="aftn-q-ok">' . esc_html__( 'Todos os itens têm todos os metadados preenchidos.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		echo '<div class="aftn-scroll"><table class="aftn-q-table"><thead><tr><th>' . esc_html__( 'Item', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Status', 'repolens-analytics-for-tainacan' ) . '</th><th class="aftn-q-wide">' . esc_html__( 'Completude', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Vazios', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Obrigatórios vazios', 'repolens-analytics-for-tainacan' ) . '</th></tr></thead><tbody>';
		foreach ( $r['worst'] as $w ) {
			echo wp_kses( '<tr><td><a href="' . esc_url( AFTN_Quality::edit_url( $r['collection'], $w['id'] ) ) . '">' . esc_html( '' !== $w['title'] ? $w['title'] : __( '(sem título)', 'repolens-analytics-for-tainacan' ) ) . '</a> <span class="aftn-q-id">#' . esc_html( $w['id'] ) . '</span></td><td>' . esc_html( $w['status'] ) . '</td><td class="aftn-q-nowrap"><div class="aftn-q-pct aftn-q-' . esc_attr( self::level( $w['pct'] ) ) . '"><span style="width:' . esc_attr( $w['pct'] ) . '%"></span></div><b>' . esc_html( $w['pct'] ) . '%</b></td><td>' . esc_html( self::n( $w['missing'] ) ) . '</td><td>' . ( $w['req'] ? '<strong class="aftn-q-bad-text">' . esc_html( self::n( $w['req'] ) ) . '</strong>' : '0' ) . '</td></tr>', AFTN_Kses::allowed() );
		}
		echo '</tbody></table></div></div>';
	}

	/**
	 * Lista de itens sem valor em um metadado.
	 *
	 * @param int    $cid   Coleção.
	 * @param string $scope Escopo.
	 * @param int    $mid   Metadado.
	 */
	private static function missing_view( $cid, $scope, $mid ) {
		$meta = AFTN_Quality::metadata( $cid );
		echo '<p><a href="' . esc_url(
			self::url(
				array(
					'collection' => $cid,
					'scope'      => $scope,
				)
			)
		) . '">← ' . esc_html__( 'Voltar ao relatório', 'repolens-analytics-for-tainacan' ) . '</a></p>';
		if ( ! isset( $meta[ $mid ] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Metadado inválido.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}
		try {
			$items = AFTN_Quality::missing( $cid, $scope, $mid );
		} catch ( \Throwable $e ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
			return;
		}
		$labels = AFTN_Quality::status_labels();
		echo '<div class="aftn-box"><div class="aftn-section-head"><div><h2>' . esc_html( sprintf( /* translators: 1: metadado, 2: número */ __( 'Itens sem "%1$s" (%2$s)', 'repolens-analytics-for-tainacan' ), $meta[ $mid ]['name'], self::n( count( $items ) ) ) ) . '</h2><p>' . esc_html__( 'Até 500 itens na tela; todos no CSV.', 'repolens-analytics-for-tainacan' ) . '</p></div><a class="button" href="' . esc_url( self::csv_url( $cid, $scope, 'missing', $mid ) ) . '">CSV</a></div>';
		echo '<div class="aftn-scroll"><table class="aftn-q-table"><thead><tr><th>ID</th><th>' . esc_html__( 'Item', 'repolens-analytics-for-tainacan' ) . '</th><th>' . esc_html__( 'Status', 'repolens-analytics-for-tainacan' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $items, 0, 500, true ) as $id => $it ) {
			echo '<tr><td>' . esc_html( $id ) . '</td><td><a href="' . esc_url( AFTN_Quality::edit_url( $cid, $id ) ) . '">' . esc_html( '' !== $it[0] ? $it[0] : __( '(sem título)', 'repolens-analytics-for-tainacan' ) ) . '</a></td><td>' . esc_html( $labels[ $it[1] ] ?? $it[1] ) . '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	/**
	 * Exportações CSV.
	 */
	public static function csv() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_quality_csv' );
		$cid   = isset( $_GET['collection'] ) ? absint( $_GET['collection'] ) : 0;
		$scope = AFTN_Quality::scope( isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '' );
		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$mid   = isset( $_GET['meta'] ) ? absint( $_GET['meta'] ) : 0;
		$cols  = AFTN_Quality::collections();
		if ( ! isset( $cols[ $cid ] ) ) {
			wp_die( esc_html__( 'Coleção inválida', 'repolens-analytics-for-tainacan' ) );
		}
		$rows = array();
		try {
			if ( 'fix' === $type ) {
				$apply = ! isset( $_GET['suggest'] ) || '0' !== sanitize_key( wp_unslash( $_GET['suggest'] ) );
				$fix   = AFTN_Quality::correction( $cid, $scope, $mid ? array( $mid ) : array(), $apply );
				$fcols = $fix['columns'];
				$head  = array( 'special_item_id' );
				$named = array();
				foreach ( $fcols as $c => $name ) {
					$named[ $c ] = array( 'name' => $name );
				}
				$head[] = __( '[referência] Título', 'repolens-analytics-for-tainacan' );
				$head[] = __( '[referência] URL', 'repolens-analytics-for-tainacan' );
				foreach ( array_keys( $fcols ) as $c ) {
					$head[] = AFTN_Export::column_name( $c, $named, array_keys( $fcols ) );
				}
				$head[] = __( '[referência] Status', 'repolens-analytics-for-tainacan' );
				foreach ( $fcols as $name ) {
					/* translators: %s: metadado */
					$head[] = sprintf( __( '[original] %s', 'repolens-analytics-for-tainacan' ), $name );
				}
				$head[] = __( '[problemas]', 'repolens-analytics-for-tainacan' );
				$rows[] = $head;
				$urls   = AFTN_Quality::urls( array_column( $fix['rows'], 'id' ) );
				foreach ( $fix['rows'] as $r ) {
					$line  = array( $r['id'], $r['title'], $urls[ $r['id'] ] ?? '' );
					$orig  = array();
					$notes = array();
					foreach ( $fcols as $c => $name ) {
						$cell   = $r['cells'][ $c ] ?? array(
							'value'    => array(),
							'original' => array(),
							'notes'    => array(),
						);
						$line[] = implode( '||', $cell['value'] );
						// Referência em uma linha só (quebras viram ↵).
						$orig[] = str_replace( array( "\r\n", "\r", "\n" ), '↵', implode( '||', $cell['original'] ) );
						foreach ( $cell['notes'] as $n ) {
							$notes[] = $name . ': ' . $n;
						}
					}
					$rows[] = array_merge( $line, array( $r['status'] ), $orig, array( implode( ' | ', $notes ) ) );
				}
				$sep = isset( $_GET['sep'] ) && ',' === sanitize_text_field( wp_unslash( $_GET['sep'] ) ) ? ',' : ';'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verificado no início de csv().
				$sfx = $mid && $fcols ? '-' . sanitize_title( reset( $fcols ) ) : '';
				self::output_csv( $rows, sanitize_file_name( 'correcao-' . sanitize_title( $cols[ $cid ] ) . $sfx . '-' . gmdate( 'Y-m-d' ) . '.csv' ), $sep, false );
			}
			if ( 'pending' === $type ) {
				$rows[]  = array( 'ID', __( 'Título', 'repolens-analytics-for-tainacan' ), 'URL', __( 'Status', 'repolens-analytics-for-tainacan' ), __( 'Completude (%)', 'repolens-analytics-for-tainacan' ), __( 'Obrigatórios vazios', 'repolens-analytics-for-tainacan' ), __( 'Outros vazios', 'repolens-analytics-for-tainacan' ), __( 'Link de edição', 'repolens-analytics-for-tainacan' ) );
				$pending = AFTN_Quality::pending_by_item( $cid, $scope );
				$urls    = AFTN_Quality::urls( array_column( $pending, 'id' ) );
				foreach ( $pending as $p ) {
					$rows[] = array( $p['id'], $p['title'], $urls[ $p['id'] ] ?? '', $p['status'], $p['pct'], implode( ' | ', $p['required'] ), implode( ' | ', $p['optional'] ), AFTN_Quality::edit_url( $cid, $p['id'] ) );
				}
			} elseif ( 'missing' === $type ) {
				$rows[]  = array( 'ID', __( 'Título', 'repolens-analytics-for-tainacan' ), 'URL', __( 'Status', 'repolens-analytics-for-tainacan' ), __( 'Link de edição', 'repolens-analytics-for-tainacan' ) );
				$labels  = AFTN_Quality::status_labels();
				$missing = AFTN_Quality::missing( $cid, $scope, $mid );
				$urls    = AFTN_Quality::urls( array_keys( $missing ) );
				foreach ( $missing as $id => $it ) {
					$rows[] = array( $id, $it[0], $urls[ $id ] ?? '', $labels[ $it[1] ] ?? $it[1], AFTN_Quality::edit_url( $cid, $id ) );
				}
			} else {
				$r      = AFTN_Quality::report( $cid, $scope );
				$issue  = AFTN_Quality::issue_labels();
				$rows[] = array( __( 'Metadado', 'repolens-analytics-for-tainacan' ), __( 'Tipo', 'repolens-analytics-for-tainacan' ), __( 'Obrigatório', 'repolens-analytics-for-tainacan' ), __( 'Público', 'repolens-analytics-for-tainacan' ), __( 'Preenchidos', 'repolens-analytics-for-tainacan' ), __( 'Itens', 'repolens-analytics-for-tainacan' ), __( 'Completude (%)', 'repolens-analytics-for-tainacan' ), __( 'Valores distintos', 'repolens-analytics-for-tainacan' ), __( 'Inconsistência', 'repolens-analytics-for-tainacan' ), __( 'Itens afetados', 'repolens-analytics-for-tainacan' ), __( 'Detalhe', 'repolens-analytics-for-tainacan' ) );
				$yes    = __( 'sim', 'repolens-analytics-for-tainacan' );
				$no     = __( 'não', 'repolens-analytics-for-tainacan' );
				foreach ( $r['fields'] as $f ) {
					$base = array( $f['name'], $f['type'], $f['required'] ? $yes : $no, $f['public'] ? $yes : $no, $f['filled'], $r['total'], $f['pct'], $f['distinct'] ?? '' );
					if ( ! $f['issues'] ) {
						$rows[] = array_merge( $base, array( '', '', '' ) );
					}
					foreach ( $f['issues'] as $type_key => $i ) {
						$label = ( $issue[ strtok( $type_key, ':' ) ] ?? $type_key ) . ( isset( $i['child'] ) ? ' — ' . $i['child'] : '' );
						if ( isset( $i['list'] ) ) {
							foreach ( $i['list'] as $g ) {
								$parts = array();
								foreach ( $g as $v => $n ) {
									$parts[] = $v . ' (' . $n . ')';
								}
								$rows[] = array_merge( $base, array( $label, array_sum( $g ), implode( ' | ', $parts ) ) );
							}
						} else {
							$parts = array();
							foreach ( $i['examples'] as $e ) {
								$parts[] = $e[0] . ' (' . $e[1] . ')';
							}
							$rows[] = array_merge( $base, array( $label, $i['items'], implode( ' | ', $parts ) ) );
						}
					}
				}
				foreach ( $r['taxonomies'] as $t ) {
					foreach ( $t['duplicates'] as $g ) {
						$rows[] = array( $t['name'], __( 'Taxonomia', 'repolens-analytics-for-tainacan' ), '', '', '', '', '', '', __( 'Possível termo duplicado', 'repolens-analytics-for-tainacan' ), array_sum( array_column( $g, 1 ) ), implode( ' | ', array_column( $g, 0 ) ) );
					}
					foreach ( $t['unused'] as $u ) {
						$rows[] = array( $t['name'], __( 'Taxonomia', 'repolens-analytics-for-tainacan' ), '', '', '', '', '', '', __( 'Termo sem uso nesta coleção', 'repolens-analytics-for-tainacan' ), 0, $u[0] );
					}
				}
			}
		} catch ( \Throwable $e ) {
			$rows[] = array( __( 'Erro', 'repolens-analytics-for-tainacan' ), $e->getMessage() );
		}
		self::output_csv( $rows, sanitize_file_name( 'qualidade-' . sanitize_title( $cols[ $cid ] ) . '-' . $type . '-' . gmdate( 'Y-m-d' ) . '.csv' ), ';', true );
	}

	/**
	 * CSVs da subaba Taxonomias: itens vinculados e termos.
	 */
	public static function taxonomy_csv() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_taxonomy_csv' );
		$tid      = isset( $_GET['taxonomy'] ) ? absint( $_GET['taxonomy'] ) : 0;
		$scope    = AFTN_Quality::scope( isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '' );
		$type     = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$type     = in_array( $type, array( 'terms', 'unused' ), true ) ? $type : 'items';
		$term     = isset( $_GET['term'] ) ? absint( $_GET['term'] ) : 0;
		$children = ! empty( $_GET['children'] ) || ! isset( $_GET['term'] );
		$only     = isset( $_GET['collection'] ) ? absint( $_GET['collection'] ) : 0;
		$sep      = isset( $_GET['sep'] ) && ',' === sanitize_text_field( wp_unslash( $_GET['sep'] ) ) ? ',' : ';';
		$list     = AFTN_Quality::taxonomies_list();
		if ( ! isset( $list[ $tid ] ) ) {
			wp_die( esc_html__( 'Taxonomia inválida', 'repolens-analytics-for-tainacan' ) );
		}
		$terms = AFTN_Quality::taxonomy_terms( $tid );
		$cols  = AFTN_Quality::collections();
		$map   = AFTN_Quality::taxonomy_usage_map()[ $tid ] ?? array();
		$name  = $list[ $tid ];
		$rows  = array();

		if ( 'unused' === $type ) {
			$labels = AFTN_Quality::unused_labels();
			$all    = isset( $_GET['unused'] ) && 'all' === sanitize_key( wp_unslash( $_GET['unused'] ) );
			$yes    = __( 'sim', 'repolens-analytics-for-tainacan' );
			$no     = __( 'não', 'repolens-analytics-for-tainacan' );
			$rows[] = array( 'term_id', __( 'Termo', 'repolens-analytics-for-tainacan' ), __( 'Caminho', 'repolens-analytics-for-tainacan' ), __( 'Nível', 'repolens-analytics-for-tainacan' ), __( 'ID do termo pai', 'repolens-analytics-for-tainacan' ), __( 'Situação', 'repolens-analytics-for-tainacan' ), __( 'Subtermos', 'repolens-analytics-for-tainacan' ), __( 'Itens nos subtermos', 'repolens-analytics-for-tainacan' ), __( 'Itens fora do escopo', 'repolens-analytics-for-tainacan' ), __( 'Possível duplicata de', 'repolens-analytics-for-tainacan' ), __( 'Tem descrição', 'repolens-analytics-for-tainacan' ), __( 'Órfão', 'repolens-analytics-for-tainacan' ), __( 'Taxonomia no Tainacan', 'repolens-analytics-for-tainacan' ) );
			foreach ( AFTN_Quality::unused_terms( $tid, $scope ) as $r ) {
				if ( ! $all && 'parent' === $r['type'] ) {
					continue;
				}
				$dups = array();
				foreach ( $r['duplicates'] as $d ) {
					$dups[] = $d[0] . ' (' . $d[1] . ')';
				}
				$rows[] = array( $r['id'], $r['name'], $r['path'], $r['level'], $r['parent'], $labels[ $r['type'] ], $r['children'], $r['branch'], $r['outside'], implode( ' | ', $dups ), $r['description'] ? $yes : $no, $r['orphan'] ? $yes : $no, AFTN_Quality::taxonomy_url( $tid ) );
			}
			$file = 'termos-sem-itens-' . sanitize_title( $name );
		} elseif ( 'terms' === $type ) {
			$usage = AFTN_Quality::term_usage( $tid, $scope );
			$norm  = array();
			$kids  = array();
			foreach ( $terms as $id => $t ) {
				$norm[ AFTN_Quality::norm_key( $t['name'] ) ][] = $t['path'];
				$kids[ $t['parent'] ]                           = true;
			}
			$rows[] = array( 'term_id', __( 'Termo', 'repolens-analytics-for-tainacan' ), __( 'Caminho', 'repolens-analytics-for-tainacan' ), __( 'Nível', 'repolens-analytics-for-tainacan' ), __( 'ID do termo pai', 'repolens-analytics-for-tainacan' ), __( 'Tem subtermos', 'repolens-analytics-for-tainacan' ), __( 'Itens vinculados', 'repolens-analytics-for-tainacan' ), __( 'Itens por coleção', 'repolens-analytics-for-tainacan' ), __( 'Sem uso', 'repolens-analytics-for-tainacan' ), __( 'Possível duplicata de', 'repolens-analytics-for-tainacan' ), __( 'Sem descrição', 'repolens-analytics-for-tainacan' ), __( 'Espaços extras no nome', 'repolens-analytics-for-tainacan' ), __( 'Órfão', 'repolens-analytics-for-tainacan' ) );
			$yes    = __( 'sim', 'repolens-analytics-for-tainacan' );
			$no     = __( 'não', 'repolens-analytics-for-tainacan' );
			foreach ( $terms as $id => $t ) {
				$per = array();
				foreach ( $usage[ $id ]['by_collection'] ?? array() as $cid => $n ) {
					$per[] = ( $cols[ $cid ] ?? '#' . $cid ) . ' (' . $n . ')';
				}
				$dups   = array_values( array_diff( $norm[ AFTN_Quality::norm_key( $t['name'] ) ], array( $t['path'] ) ) );
				$total  = (int) ( $usage[ $id ]['total'] ?? 0 );
				$rows[] = array( $id, $t['name'], $t['path'], $t['level'], $t['parent'], isset( $kids[ $id ] ) ? $yes : $no, $total, implode( ' | ', $per ), $total ? $no : $yes, implode( ' | ', $dups ), '' === trim( $t['description'] ) ? $yes : $no, AFTN_Quality::clean_spaces( $t['name'] ) !== $t['name'] ? $yes : $no, $t['orphan'] ? $yes : $no );
			}
			$file = 'termos-' . sanitize_title( $name );
		} else {
			$items = AFTN_Quality::taxonomy_items( $tid, $scope, $term, $children );
			if ( $only ) {
				$items = array_values(
					array_filter(
						$items,
						function ( $it ) use ( $only ) {
							return $it['collection'] === $only;
						}
					)
				);
			}
			$urls   = AFTN_Quality::urls( array_column( $items, 'id' ) );
			$labels = AFTN_Quality::status_labels();
			$rows[] = array( 'special_item_id', __( '[referência] Título', 'repolens-analytics-for-tainacan' ), __( '[referência] URL', 'repolens-analytics-for-tainacan' ), __( '[referência] Coleção', 'repolens-analytics-for-tainacan' ), __( '[referência] ID da coleção', 'repolens-analytics-for-tainacan' ), __( '[referência] Status', 'repolens-analytics-for-tainacan' ), __( '[referência] Metadado', 'repolens-analytics-for-tainacan' ), $name, __( '[referência] IDs dos termos', 'repolens-analytics-for-tainacan' ) );
			foreach ( $items as $it ) {
				$paths = array();
				foreach ( $it['terms'] as $id ) {
					if ( isset( $terms[ $id ] ) ) {
						$paths[] = $terms[ $id ]['path'];
					}
				}
				$rows[] = array( $it['id'], $it['title'], $urls[ $it['id'] ] ?? '', $cols[ $it['collection'] ] ?? '#' . $it['collection'], $it['collection'], $labels[ $it['status'] ] ?? $it['status'], $map[ $it['collection'] ] ?? '', implode( '||', $paths ), implode( '||', $it['terms'] ) );
			}
			$file = 'itens-' . sanitize_title( $name ) . ( $term && isset( $terms[ $term ] ) ? '-' . sanitize_title( $terms[ $term ]['name'] ) : '' ) . ( $only ? '-' . sanitize_title( $cols[ $only ] ?? (string) $only ) : '' );
		}
		self::output_csv( $rows, sanitize_file_name( $file . '-' . gmdate( 'Y-m-d' ) . '.csv' ), $sep, false );
	}

	/**
	 * Envia um CSV em UTF-8 com BOM.
	 *
	 * @param array  $rows    Linhas.
	 * @param string $name    Nome do arquivo.
	 * @param string $sep     Separador.
	 * @param bool   $protect Protege contra fórmulas (planilhas de leitura). Na
	 *                        planilha de correção os valores vão de volta ao
	 *                        Tainacan, então não são alterados.
	 */
	private static function output_csv( array $rows, $name, $sep, $protect ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$fp = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fwrite( $fp, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		foreach ( $rows as $row ) {
			if ( $protect ) {
				$row = array_map(
					function ( $v ) {
						return is_string( $v ) && preg_match( '/^[=+@\-\t\r]/', $v ) ? "'" . $v : $v;
					},
					$row
				);
			}
			fputcsv( $fp, $row, $sep, '"', '' );
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		exit;
	}
}
