<?php
/**
 * Telas administrativas: início, painéis, criador de painéis, exportação e ajustes.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin do plugin.
 */
class AFTN_Admin {

	const PAGE = 'repolens-analytics-for-tainacan';

	/**
	 * Hooks do admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_aftn_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_aftn_delete_panel', array( __CLASS__, 'delete_panel' ) );
		add_action( 'admin_post_aftn_duplicate', array( __CLASS__, 'duplicate' ) );
		add_action( 'admin_post_aftn_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_aftn_clear_cache', array( __CLASS__, 'clear_cache' ) );
		add_action( 'wp_ajax_aftn_target_fields', array( __CLASS__, 'target_fields' ) );
		add_action( 'wp_ajax_aftn_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_aftn_categories', array( __CLASS__, 'ajax_categories' ) );
		add_action( 'wp_ajax_aftn_group', array( __CLASS__, 'ajax_group' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page( 'RepoLens – Analytics for Tainacan', 'RepoLens', AFTN_Analytics::capability(), self::PAGE, array( __CLASS__, 'page' ), 'dashicons-chart-bar', 31 );
	}

	/**
	 * Arquivos do admin.
	 *
	 * @param string $hook Página atual.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		AFTN_Analytics::enqueue_public_assets();
		wp_enqueue_style( 'aftn-admin', plugins_url( 'assets/admin.css', AFTN_FILE ), array( 'aftn-dashboard' ), AFTN_VERSION );
		wp_enqueue_script( 'aftn-admin', plugins_url( 'assets/admin.js', AFTN_FILE ), array(), AFTN_VERSION, true );
		wp_localize_script(
			'aftn-admin',
			'aftnAdmin',
			array(
				'copied'         => __( 'Copiado!', 'repolens-analytics-for-tainacan' ),
				'copyPrompt'     => __( 'Copie o código:', 'repolens-analytics-for-tainacan' ),
				'needCollection' => __( 'Escolha pelo menos uma coleção.', 'repolens-analytics-for-tainacan' ),
			)
		);
	}

	/**
	 * URL da página.
	 *
	 * @param array $args Parâmetros.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/**
	 * Itens do menu lateral: chave => [ícone, rótulo, descrição].
	 *
	 * @return array
	 */
	private static function nav() {
		return array(
			'home'     => array( 'admin-home', __( 'Início', 'repolens-analytics-for-tainacan' ) ),
			'list'     => array( 'chart-bar', __( 'Meus painéis', 'repolens-analytics-for-tainacan' ) ),
			'builder'  => array( 'plus-alt', __( 'Criar painel', 'repolens-analytics-for-tainacan' ) ),
			'quality'  => array( 'yes-alt', __( 'Qualidade dos dados', 'repolens-analytics-for-tainacan' ) ),
			'export'   => array( 'media-spreadsheet', __( 'Exportar planilhas', 'repolens-analytics-for-tainacan' ) ),
			'traffic'  => array( 'visibility', __( 'Acessos ao site', 'repolens-analytics-for-tainacan' ) ),
			'settings' => array( 'admin-generic', __( 'Configurações', 'repolens-analytics-for-tainacan' ) ),
		);
	}

	/**
	 * Página principal.
	 */
	public static function page() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
		$panels = AFTN_Analytics::panels();
		$edit   = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ( $edit || isset( $_GET['collection'] ) ? 'builder' : 'home' );
		$notice = '';
		if ( isset( $_GET['saved'] ) ) {
			$notice = __( 'Tudo certo: alterações salvas.', 'repolens-analytics-for-tainacan' );
		} elseif ( isset( $_GET['cleared'] ) ) {
			$notice = __( 'Cache dos painéis limpo.', 'repolens-analytics-for-tainacan' );
		} elseif ( isset( $_GET['deleted'] ) ) {
			$notice = __( 'Painel excluído.', 'repolens-analytics-for-tainacan' );
		} elseif ( isset( $_GET['duplicated'] ) ) {
			$notice = __( 'Cópia criada. Você está editando a cópia.', 'repolens-analytics-for-tainacan' );
		}
		// phpcs:enable
		$nav = self::nav();
		if ( ! isset( $nav[ $tab ] ) ) {
			$tab = 'home';
		}

		echo '<div class="wrap aftn-admin"><h1 class="screen-reader-text">RepoLens – Analytics for Tainacan</h1><div class="aftn-shell"><aside class="aftn-sidebar"><a class="aftn-brand" href="' . esc_url( self::url() ) . '"><span class="aftn-brand-mark" aria-hidden="true"><span class="dashicons dashicons-chart-area"></span></span><span><strong>RepoLens</strong><small>Analytics for Tainacan</small></span></a><nav>';
		foreach ( $nav as $k => $v ) {
			$active = $tab === $k || ( 'builder' === $tab && 'builder' === $k );
			echo '<a class="aftn-nav' . ( $active ? ' active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $k ) ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '><span class="dashicons dashicons-' . esc_attr( $v[0] ) . '" aria-hidden="true"></span>' . esc_html( $v[1] ) . '</a>';
		}
		echo '</nav><div class="aftn-side-foot">' . esc_html( sprintf( /* translators: %s: versão */ __( 'Versão %s', 'repolens-analytics-for-tainacan' ), AFTN_VERSION ) ) . '<br>' . esc_html__( 'Dados do Tainacan, guardados neste site.', 'repolens-analytics-for-tainacan' ) . '</div></aside><main class="aftn-main">';
		if ( $notice ) {
			echo '<div class="aftn-toast" role="status"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html( $notice ) . '</div>';
		}

		switch ( $tab ) {
			case 'traffic':
				self::header( __( 'Acessos ao site', 'repolens-analytics-for-tainacan' ), __( 'Quantas visitas o repositório recebe, de onde vêm e quais páginas são mais vistas.', 'repolens-analytics-for-tainacan' ) );
				AFTN_Tracking::report();
				break;
			case 'settings':
				self::settings();
				break;
			case 'quality':
				AFTN_Quality_Page::render();
				break;
			case 'export':
				AFTN_Export::render();
				break;
			case 'builder':
				self::builder( $edit, $panels );
				break;
			case 'list':
				self::listing( $panels );
				break;
			default:
				self::home( $panels );
		}
		echo '</main></div></div>';
	}

	/**
	 * Cabeçalho padrão de cada tela.
	 *
	 * @param string $title   Título.
	 * @param string $intro   Frase de explicação.
	 * @param string $actions HTML dos botões à direita.
	 */
	public static function header( $title, $intro = '', $actions = '' ) {
		echo wp_kses( '<header class="aftn-heading"><div><h1>' . esc_html( $title ) . '</h1>' . ( $intro ? '<p>' . esc_html( $intro ) . '</p>' : '' ) . '</div>' . ( $actions ? '<div class="aftn-heading-actions">' . $actions . '</div>' : '' ) . '</header>', AFTN_Kses::allowed() );
	}

	/**
	 * Tela inicial: o que você quer fazer?
	 *
	 * @param array $panels Painéis.
	 */
	private static function home( array $panels ) {
		$cols = AFTN_Source::collection_options();
		self::header( __( 'Olá! O que você quer fazer hoje?', 'repolens-analytics-for-tainacan' ), __( 'O RepoLens transforma os dados das suas coleções em painéis, relatórios de qualidade e planilhas.', 'repolens-analytics-for-tainacan' ) );
		$cards = array(
			array( 'builder', 'plus-alt', __( 'Criar um painel', 'repolens-analytics-for-tainacan' ), __( 'Gráficos com os dados de uma coleção, prontos para publicar numa página do site. Comece com um modelo ou deixe o painel ser gerado automaticamente.', 'repolens-analytics-for-tainacan' ), __( 'Começar', 'repolens-analytics-for-tainacan' ), true ),
			array( 'list', 'chart-bar', __( 'Ver meus painéis', 'repolens-analytics-for-tainacan' ), sprintf( /* translators: %s: número */ _n( 'Você tem %s painel. Edite, duplique ou copie o código para publicar.', 'Você tem %s painéis. Edite, duplique ou copie o código para publicar.', count( $panels ), 'repolens-analytics-for-tainacan' ), number_format_i18n( count( $panels ) ) ), __( 'Abrir', 'repolens-analytics-for-tainacan' ), false ),
			array( 'quality', 'yes-alt', __( 'Conferir a qualidade dos dados', 'repolens-analytics-for-tainacan' ), __( 'Metadados vazios, grafias diferentes, datas inválidas, termos duplicados ou sem uso — com planilha para corrigir.', 'repolens-analytics-for-tainacan' ), __( 'Conferir', 'repolens-analytics-for-tainacan' ), false ),
			array( 'export', 'media-spreadsheet', __( 'Exportar uma planilha', 'repolens-analytics-for-tainacan' ), __( 'Escolha os metadados de uma coleção e baixe um CSV para editar e reimportar no Tainacan.', 'repolens-analytics-for-tainacan' ), __( 'Exportar', 'repolens-analytics-for-tainacan' ), false ),
			array( 'traffic', 'visibility', __( 'Ver os acessos ao site', 'repolens-analytics-for-tainacan' ), get_option( 'aftn_enabled' ) ? __( 'Visitas por dia, páginas mais vistas e países de origem.', 'repolens-analytics-for-tainacan' ) : __( 'A contagem de acessos está desligada. Ligue em Configurações.', 'repolens-analytics-for-tainacan' ), __( 'Ver', 'repolens-analytics-for-tainacan' ), false ),
			array( 'settings', 'admin-generic', __( 'Configurações', 'repolens-analytics-for-tainacan' ), __( 'Contagem de acessos, país de origem, cache e dados do plugin.', 'repolens-analytics-for-tainacan' ), __( 'Ajustar', 'repolens-analytics-for-tainacan' ), false ),
		);
		echo '<div class="aftn-home-grid">';
		foreach ( $cards as $c ) {
			echo '<a class="aftn-home-card' . ( $c[5] ? ' is-main' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $c[0] ) ) ) . '"><span class="aftn-home-icon dashicons dashicons-' . esc_attr( $c[1] ) . '" aria-hidden="true"></span><strong>' . esc_html( $c[2] ) . '</strong><span>' . esc_html( $c[3] ) . '</span><em>' . esc_html( $c[4] ) . ' →</em></a>';
		}
		echo '</div>';
		echo '<div class="aftn-home-stats"><div><b>' . esc_html( number_format_i18n( count( $cols ) ) ) . '</b><span>' . esc_html__( 'coleções públicas', 'repolens-analytics-for-tainacan' ) . '</span></div><div><b>' . esc_html( number_format_i18n( count( $panels ) ) ) . '</b><span>' . esc_html__( 'painéis criados', 'repolens-analytics-for-tainacan' ) . '</span></div><div><b>' . ( get_option( 'aftn_enabled' ) ? esc_html__( 'Ligada', 'repolens-analytics-for-tainacan' ) : esc_html__( 'Desligada', 'repolens-analytics-for-tainacan' ) ) . '</b><span>' . esc_html__( 'contagem de acessos', 'repolens-analytics-for-tainacan' ) . '</span></div></div>';
	}

	/**
	 * Lista de painéis.
	 *
	 * @param array $panels Painéis.
	 */
	private static function listing( array $panels ) {
		$cols = AFTN_Source::collection_options();
		self::header( __( 'Meus painéis', 'repolens-analytics-for-tainacan' ), __( 'Cada painel mostra gráficos de uma coleção e pode ser colocado em qualquer página do site.', 'repolens-analytics-for-tainacan' ), '<a class="button aftn-primary" href="' . esc_url( self::url( array( 'tab' => 'builder' ) ) ) . '"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__( 'Criar painel', 'repolens-analytics-for-tainacan' ) . '</a>' );
		if ( ! $panels ) {
			echo '<div class="aftn-empty-state"><span class="dashicons dashicons-chart-pie" aria-hidden="true"></span><h2>' . esc_html__( 'Você ainda não criou nenhum painel', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Escolha uma coleção e o RepoLens sugere os gráficos. Leva menos de um minuto.', 'repolens-analytics-for-tainacan' ) . '</p><a class="button aftn-primary button-hero" href="' . esc_url( self::url( array( 'tab' => 'builder' ) ) ) . '">' . esc_html__( 'Criar meu primeiro painel', 'repolens-analytics-for-tainacan' ) . '</a></div>';
			return;
		}
		echo '<div class="aftn-toolbar"><label class="aftn-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input id="aftn-search" type="search" placeholder="' . esc_attr__( 'Buscar painel pelo nome ou coleção', 'repolens-analytics-for-tainacan' ) . '" aria-label="' . esc_attr__( 'Buscar painel', 'repolens-analytics-for-tainacan' ) . '"></label></div><div class="aftn-panel-grid">';
		uasort(
			$panels,
			function ( $a, $b ) {
				return ( $b['updated'] ?? 0 ) <=> ( $a['updated'] ?? 0 );
			}
		);
		foreach ( $panels as $id => $v ) {
			$code    = '[repolens id="' . $id . '"]';
			$widgets = AFTN_Analytics::widgets( $v );
			$n       = count( $widgets );
			$icons   = '';
			foreach ( array_slice( $widgets, 0, 6 ) as $w ) {
				$icons .= self::chart_icon( (string) ( $w['chart'] ?? 'bar' ) );
			}
			echo wp_kses(
				'<article class="aftn-panel-card"><a class="aftn-panel-card-main" href="' . esc_url(
					self::url(
						array(
							'tab'  => 'builder',
							'edit' => rawurlencode( $id ),
						)
					)
				) . '"><span class="aftn-panel-card-icons" aria-hidden="true">' . $icons . '</span><h3>' . esc_html( '' !== ( $v['title'] ?? '' ) ? $v['title'] : __( '(sem título)', 'repolens-analytics-for-tainacan' ) ) . '</h3><p>' . esc_html( '' !== AFTN_Source::name( (int) ( $v['collection'] ?? 0 ) ) ? AFTN_Source::name( (int) ( $v['collection'] ?? 0 ) ) : __( 'Coleção indisponível', 'repolens-analytics-for-tainacan' ) ) . ' · ' . esc_html( sprintf( /* translators: %s: número */ _n( '%s gráfico', '%s gráficos', $n, 'repolens-analytics-for-tainacan' ), number_format_i18n( $n ) ) ) . ( ! empty( $v['updated'] ) ? ' · ' . esc_html( sprintf( /* translators: %s: data */ __( 'alterado em %s', 'repolens-analytics-for-tainacan' ), wp_date( 'd/m/Y', $v['updated'] ) ) ) : '' ) . '</p></a>',
				AFTN_Kses::allowed()
			);
			echo '<div class="aftn-panel-card-code"><code>' . esc_html( $code ) . '</code><button type="button" class="button button-small aftn-copy" data-copy="' . esc_attr( $code ) . '">' . esc_html__( 'Copiar código', 'repolens-analytics-for-tainacan' ) . '</button></div>';
			echo '<div class="aftn-panel-card-actions"><a class="button aftn-primary" href="' . esc_url(
				self::url(
					array(
						'tab'  => 'builder',
						'edit' => rawurlencode( $id ),
					)
				)
			) . '">' . esc_html__( 'Editar', 'repolens-analytics-for-tainacan' ) . '</a><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aftn_duplicate&id=' . rawurlencode( $id ) ), 'aftn_duplicate' ) ) . '">' . esc_html__( 'Duplicar', 'repolens-analytics-for-tainacan' ) . '</a><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aftn_export&id=' . rawurlencode( $id ) ), 'aftn_export' ) ) . '" title="' . esc_attr__( 'Baixar os números de todos os gráficos em planilha', 'repolens-analytics-for-tainacan' ) . '">' . esc_html__( 'Planilha', 'repolens-analytics-for-tainacan' ) . '</a></div></article>';
		}
		echo '</div>';
		self::publish_help();
	}

	/**
	 * Explicação de como colocar o painel numa página.
	 */
	private static function publish_help() {
		echo '<details class="aftn-help"><summary><span class="dashicons dashicons-editor-help" aria-hidden="true"></span>' . esc_html__( 'Como colocar um painel numa página do site', 'repolens-analytics-for-tainacan' ) . '</summary><ol><li>' . esc_html__( 'Clique em "Copiar código" no painel desejado.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'No WordPress, abra a página (ou crie uma nova) em Páginas.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'Adicione um bloco "Shortcode" (procure por "shortcode" no botão +) e cole o código.', 'repolens-analytics-for-tainacan' ) . '</li><li>' . esc_html__( 'Publique ou atualize a página. O painel aparece com os dados sempre atualizados da coleção.', 'repolens-analytics-for-tainacan' ) . '</li></ol></details>';
	}

	/**
	 * Ícone simples de cada tipo de gráfico (SVG).
	 *
	 * @param string $chart Gráfico.
	 * @return string
	 */
	public static function chart_icon( $chart ) {
		$paths = array(
			'card'    => '<text x="12" y="17" text-anchor="middle" font-size="13" font-weight="700" fill="currentColor">123</text>',
			'bar'     => '<rect x="3" y="4" width="14" height="3.5" rx="1"/><rect x="3" y="10" width="18" height="3.5" rx="1"/><rect x="3" y="16" width="9" height="3.5" rx="1"/>',
			'column'  => '<rect x="3" y="11" width="4" height="10" rx="1"/><rect x="10" y="5" width="4" height="16" rx="1"/><rect x="17" y="14" width="4" height="7" rx="1"/>',
			'line'    => '<polyline points="3,18 9,11 14,14 21,5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>',
			'donut'   => '<circle cx="12" cy="12" r="7.5" fill="none" stroke="currentColor" stroke-width="4" stroke-dasharray="30 18"/>',
			'table'   => '<rect x="3" y="4" width="18" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 10h18M3 15h18M10 4v16" stroke="currentColor" stroke-width="1.6"/>',
			'tree'    => '<rect x="3" y="3" width="10" height="18" rx="1"/><rect x="14" y="3" width="7" height="10" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'cloud'   => '<text x="12" y="11" text-anchor="middle" font-size="9" font-weight="700" fill="currentColor">Aa</text><text x="12" y="20" text-anchor="middle" font-size="6" fill="currentColor">aa Aa</text>',
			'geo'     => '<path d="M12 21s-6-6.3-6-11a6 6 0 0 1 12 0c0 4.7-6 11-6 11z"/><circle cx="12" cy="10" r="2.2" fill="#fff"/>',
			'stack'   => '<rect x="3" y="12" width="4" height="9"/><rect x="3" y="7" width="4" height="5" opacity=".55"/><rect x="10" y="9" width="4" height="12"/><rect x="10" y="4" width="4" height="5" opacity=".55"/><rect x="17" y="14" width="4" height="7"/><rect x="17" y="10" width="4" height="4" opacity=".55"/>',
			'heat'    => '<rect x="3" y="3" width="5.5" height="5.5"/><rect x="9.25" y="3" width="5.5" height="5.5" opacity=".4"/><rect x="15.5" y="3" width="5.5" height="5.5" opacity=".7"/><rect x="3" y="9.25" width="5.5" height="5.5" opacity=".3"/><rect x="9.25" y="9.25" width="5.5" height="5.5"/><rect x="15.5" y="9.25" width="5.5" height="5.5" opacity=".5"/><rect x="3" y="15.5" width="5.5" height="5.5" opacity=".8"/><rect x="9.25" y="15.5" width="5.5" height="5.5" opacity=".2"/><rect x="15.5" y="15.5" width="5.5" height="5.5"/>',
			'network' => '<path d="M6 6l12 6M6 18l12-6M6 6l12 12" stroke="currentColor" stroke-width="1.6" fill="none"/><circle cx="6" cy="6" r="2.6"/><circle cx="6" cy="18" r="2.6"/><circle cx="18" cy="12" r="2.6"/><circle cx="18" cy="18" r="2.6"/>',
			'fill'    => '<rect x="3" y="4" width="18" height="3.5" rx="1" opacity=".25"/><rect x="3" y="4" width="15" height="3.5" rx="1"/><rect x="3" y="10" width="18" height="3.5" rx="1" opacity=".25"/><rect x="3" y="10" width="9" height="3.5" rx="1"/><rect x="3" y="16" width="18" height="3.5" rx="1" opacity=".25"/><rect x="3" y="16" width="17" height="3.5" rx="1"/>',
		);
		return '<svg class="aftn-chart-icon" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" focusable="false">' . ( $paths[ $chart ] ?? $paths['bar'] ) . '</svg>';
	}

	/**
	 * Fonte escolhida na URL do criador (uma coleção, várias ou taxonomia).
	 *
	 * @return array source, cid (real ou virtual), args (para os links)
	 */
	private static function builder_source() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- parâmetros de navegação, só para leitura e exibição.
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		if ( isset( $_GET['collection'] ) ) {
			$source = 'collection';
		}
		$out = array(
			'source' => $source,
			'cid'    => 0,
			'args'   => array( 'source' => $source ),
		);
		if ( 'collection' === $source && isset( $_GET['collection'] ) ) {
			$cid = absint( $_GET['collection'] );
			if ( AFTN_Source::collection( $cid ) ) {
				$out['cid']  = $cid;
				$out['args'] = array( 'collection' => $cid );
			}
		} elseif ( 'group' === $source && isset( $_GET['cols'] ) ) {
			$raw  = sanitize_text_field( wp_unslash( $_GET['cols'] ) );
			$cols = 'all' === $raw ? 'all' : array_filter( array_map( 'absint', explode( ',', $raw ) ) );
			$cid  = AFTN_Group::register(
				array(
					'source'      => 'group',
					'collections' => $cols,
				)
			);
			if ( $cid ) {
				$out['cid']          = $cid;
				$out['args']['cols'] = is_array( $cols ) ? implode( ',', $cols ) : 'all';
			}
		} elseif ( 'taxonomy' === $source && isset( $_GET['taxonomy'] ) ) {
			$tid = absint( $_GET['taxonomy'] );
			$cid = AFTN_Group::register(
				array(
					'source'   => 'taxonomy',
					'taxonomy' => $tid,
				)
			);
			if ( $cid ) {
				$out['cid']              = $cid;
				$out['args']['taxonomy'] = $tid;
			}
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Criador de painéis: fonte → coleções/taxonomia → como começar → editor.
	 *
	 * @param string $edit   ID do painel em edição.
	 * @param array  $panels Painéis.
	 */
	private static function builder( $edit, array $panels ) {
		$cols  = AFTN_Source::collection_options();
		$panel = $panels[ $edit ] ?? null;
		$src   = self::builder_source();
		$cid   = $panel ? (int) $panel['collection'] : $src['cid'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parâmetro de navegação, só para leitura e exibição.
		$start = isset( $_GET['start'] ) ? sanitize_key( wp_unslash( $_GET['start'] ) ) : '';
		if ( $edit && ! $panel ) {
			self::header( __( 'Painel não encontrado', 'repolens-analytics-for-tainacan' ), __( 'Ele pode ter sido excluído.', 'repolens-analytics-for-tainacan' ) );
			return;
		}
		if ( ! $cols ) {
			self::header( __( 'Criar painel', 'repolens-analytics-for-tainacan' ) );
			echo '<div class="aftn-empty-state"><h2>' . esc_html__( 'Nenhuma coleção pública encontrada', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Publique uma coleção no Tainacan para criar painéis.', 'repolens-analytics-for-tainacan' ) . '</p></div>';
			return;
		}

		// Passo 1a: de onde vêm os dados.
		if ( ! $panel && ! $cid && ! in_array( $src['source'], array( 'collection', 'group', 'taxonomy' ), true ) ) {
			self::steps( 1 );
			self::header( __( 'De onde vêm os dados do painel?', 'repolens-analytics-for-tainacan' ), __( 'Os painéis mostram só itens publicados e metadados públicos, e se atualizam sozinhos quando o acervo muda.', 'repolens-analytics-for-tainacan' ) );
			$opts = array(
				array( 'collection', 'category', __( 'Uma coleção', 'repolens-analytics-for-tainacan' ), __( 'Todos os metadados de uma coleção.', 'repolens-analytics-for-tainacan' ) ),
				array( 'group', 'screenoptions', __( 'Várias coleções', 'repolens-analytics-for-tainacan' ), __( 'Junta as coleções escolhidas e combina os metadados que elas têm em comum (mesma taxonomia, ou mesmo nome e tipo).', 'repolens-analytics-for-tainacan' ) ),
				array( 'taxonomy', 'tag', __( 'Uma taxonomia', 'repolens-analytics-for-tainacan' ), __( 'Os termos de um vocabulário em todas as coleções que o usam, com os outros metadados em comum.', 'repolens-analytics-for-tainacan' ) ),
			);
			echo '<div class="aftn-source-grid">';
			foreach ( $opts as $o ) {
				echo '<a class="aftn-start" href="' . esc_url(
					self::url(
						array(
							'tab'    => 'builder',
							'source' => $o[0],
						)
					)
				) . '"><span class="dashicons dashicons-' . esc_attr( $o[1] ) . '" aria-hidden="true"></span><strong>' . esc_html( $o[2] ) . '</strong><span>' . esc_html( $o[3] ) . '</span></a>';
			}
			echo '</div>';
			return;
		}

		// Passo 1b: escolher a coleção, as coleções ou a taxonomia.
		if ( ! $panel && ! $cid ) {
			self::steps( 1 );
			$back  = '<p><a href="' . esc_url( self::url( array( 'tab' => 'builder' ) ) ) . '">← ' . esc_html__( 'Escolher outra fonte de dados', 'repolens-analytics-for-tainacan' ) . '</a></p>';
			$count = function ( $id ) {
				try {
					return count( AFTN_Source::public_ids( $id ) );
				} catch ( \Throwable $e ) {
					return -1;
				}
			};
			$items = function ( $n ) {
				/* translators: %s: número */
				return $n >= 0 ? sprintf( _n( '%s item publicado', '%s itens publicados', $n, 'repolens-analytics-for-tainacan' ), number_format_i18n( $n ) ) : __( 'Coleção muito grande para esta versão', 'repolens-analytics-for-tainacan' );
			};
			if ( 'group' === $src['source'] ) {
				self::header( __( 'Quais coleções entram no painel?', 'repolens-analytics-for-tainacan' ), __( 'Todas vêm marcadas. Desmarque as que não devem entrar (por exemplo, as que não têm itens). Dá para mudar depois, na aba Coleções do editor.', 'repolens-analytics-for-tainacan' ) );
				echo '<form method="get" class="aftn-cols-form" data-aftn-cols-form="1"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="builder"><input type="hidden" name="source" value="group"><input type="hidden" name="cols" value="">';
				echo '<div class="aftn-toolbar aftn-cols-tools"><button type="button" class="button button-small" data-aftn-cols="all">' . esc_html__( 'Marcar todas', 'repolens-analytics-for-tainacan' ) . '</button> <button type="button" class="button button-small" data-aftn-cols="none">' . esc_html__( 'Desmarcar todas', 'repolens-analytics-for-tainacan' ) . '</button> <button type="button" class="button button-small" data-aftn-cols="filled">' . esc_html__( 'Só as que têm itens', 'repolens-analytics-for-tainacan' ) . '</button></div><div class="aftn-cols-grid">';
				foreach ( $cols as $id => $name ) {
					$n = $count( $id );
					echo '<label class="aftn-col-check"><input type="checkbox" value="' . esc_attr( $id ) . '" data-aftn-items="' . esc_attr( $n ) . '" checked> <strong>' . esc_html( $name ) . '</strong><span>' . esc_html( $items( $n ) ) . '</span></label>';
				}
				echo '</div><p class="aftn-cols-submit"><button class="button aftn-primary button-hero">' . esc_html__( 'Continuar', 'repolens-analytics-for-tainacan' ) . ' →</button></p></form>';
				echo wp_kses( $back, AFTN_Kses::allowed() );
				return;
			}
			if ( 'taxonomy' === $src['source'] ) {
				self::header( __( 'Qual taxonomia?', 'repolens-analytics-for-tainacan' ), __( 'O painel junta as coleções que usam a taxonomia escolhida. Depois você pode tirar ou pôr coleções.', 'repolens-analytics-for-tainacan' ) );
				$usage = AFTN_Quality::taxonomy_usage_map();
				echo '<div class="aftn-toolbar"><label class="aftn-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input id="aftn-search" type="search" placeholder="' . esc_attr__( 'Buscar taxonomia', 'repolens-analytics-for-tainacan' ) . '" aria-label="' . esc_attr__( 'Buscar taxonomia', 'repolens-analytics-for-tainacan' ) . '"></label></div><div class="aftn-choice-grid">';
				foreach ( AFTN_Quality::taxonomies_list() as $tid => $name ) {
					if ( 'publish' !== get_post_status( $tid ) ) {
						continue;
					}
					$n = count( array_intersect_key( (array) ( $usage[ $tid ] ?? array() ), $cols ) );
					/* translators: %s: número de coleções */
					$info = $n ? sprintf( _n( 'Usada em %s coleção', 'Usada em %s coleções', $n, 'repolens-analytics-for-tainacan' ), number_format_i18n( $n ) ) : __( 'Não é usada em coleções públicas', 'repolens-analytics-for-tainacan' );
					if ( ! $n ) {
						echo '<div class="aftn-choice aftn-panel-card is-disabled" aria-disabled="true"><span class="dashicons dashicons-tag" aria-hidden="true"></span><strong>' . esc_html( $name ) . '</strong><span>' . esc_html( $info ) . '</span></div>';
						continue;
					}
					echo '<a class="aftn-choice aftn-panel-card" href="' . esc_url(
						self::url(
							array(
								'tab'      => 'builder',
								'source'   => 'taxonomy',
								'taxonomy' => $tid,
							)
						)
					) . '"><span class="dashicons dashicons-tag" aria-hidden="true"></span><strong>' . esc_html( $name ) . '</strong><span>' . esc_html( $info ) . '</span></a>';
				}
				echo '</div>';
				echo wp_kses( $back, AFTN_Kses::allowed() );
				return;
			}
			self::header( __( 'De qual coleção são os dados?', 'repolens-analytics-for-tainacan' ), __( 'O painel mostra os itens publicados da coleção escolhida e se atualiza sozinho quando a coleção muda.', 'repolens-analytics-for-tainacan' ) );
			echo '<div class="aftn-toolbar"><label class="aftn-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input id="aftn-search" type="search" placeholder="' . esc_attr__( 'Buscar coleção', 'repolens-analytics-for-tainacan' ) . '" aria-label="' . esc_attr__( 'Buscar coleção', 'repolens-analytics-for-tainacan' ) . '"></label></div><div class="aftn-choice-grid">';
			foreach ( $cols as $id => $name ) {
				echo '<a class="aftn-choice aftn-panel-card" href="' . esc_url(
					self::url(
						array(
							'tab'        => 'builder',
							'collection' => $id,
						)
					)
				) . '"><span class="dashicons dashicons-category" aria-hidden="true"></span><strong>' . esc_html( $name ) . '</strong><span>' . esc_html( $items( $count( $id ) ) ) . '</span></a>';
			}
			echo '</div>';
				echo wp_kses( $back, AFTN_Kses::allowed() );
			return;
		}

		// Passo 2: como começar.
		if ( ! $panel && '' === $start ) {
			$link = function ( $key ) use ( $src ) {
				return self::url( array_merge( array( 'tab' => 'builder' ), $src['args'], array( 'start' => $key ) ) );
			};
			$what = AFTN_Group::is_group( $cid ) ? AFTN_Source::name( $cid ) . ' (' . implode( ', ', array_map( array( 'AFTN_Source', 'name' ), array_slice( AFTN_Group::members( $cid ), 0, 6 ) ) ) . ( count( AFTN_Group::members( $cid ) ) > 6 ? '…' : '' ) . ')' : AFTN_Source::name( $cid );
			self::steps( 2 );
			/* translators: %s: coleção ou grupo */
			self::header( __( 'Como você quer começar?', 'repolens-analytics-for-tainacan' ), sprintf( __( 'Dados: %s. Em qualquer opção, você pode mudar tudo depois, e nada é publicado até você salvar.', 'repolens-analytics-for-tainacan' ), $what ) );
			$templates = AFTN_Advisor::templates( $cid );
			$group     = AFTN_Group::get( $cid );
			$auto_txt  = $group && 'taxonomy' === $group['source'] ? __( 'Panorama da taxonomia: termos mais usados, nível superior, distribuição pelas coleções e ao longo do tempo.', 'repolens-analytics-for-tainacan' ) : __( 'O RepoLens olha os metadados e monta um painel com os gráficos mais úteis. Depois é só ajustar.', 'repolens-analytics-for-tainacan' );
			echo '<div class="aftn-start-grid">';
			echo '<a class="aftn-start is-main" href="' . esc_url( $link( 'auto' ) ) . '"><span class="aftn-badge">' . esc_html__( 'Recomendado', 'repolens-analytics-for-tainacan' ) . '</span><span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span><strong>' . esc_html__( 'Gerar automaticamente', 'repolens-analytics-for-tainacan' ) . '</strong><span>' . esc_html( $auto_txt ) . '</span></a>';
			echo '<a class="aftn-start" href="' . esc_url( $link( 'blank' ) ) . '"><span class="dashicons dashicons-welcome-add-page" aria-hidden="true"></span><strong>' . esc_html__( 'Começar do zero', 'repolens-analytics-for-tainacan' ) . '</strong><span>' . esc_html__( 'Um painel vazio. O assistente ajuda a escolher cada gráfico, passo a passo.', 'repolens-analytics-for-tainacan' ) . '</span></a>';
			echo '</div><h2 class="aftn-subtitle">' . esc_html__( 'Ou use um modelo pronto', 'repolens-analytics-for-tainacan' ) . '</h2><div class="aftn-template-grid">';
			foreach ( $templates as $key => $t ) {
				if ( 'auto' === $key ) {
					continue;
				}
				if ( $t[2] ) {
					echo '<a class="aftn-template" href="' . esc_url( $link( $key ) ) . '"><strong>' . esc_html( $t[0] ) . '</strong><span>' . esc_html( $t[1] ) . '</span></a>';
				} else {
					echo '<div class="aftn-template is-disabled" aria-disabled="true"><strong>' . esc_html( $t[0] ) . '</strong><span>' . esc_html( $t[1] ) . '</span><em>' . esc_html( $t[3] ) . '</em></div>';
				}
			}
			echo '</div><p><a href="' . esc_url( self::url( array( 'tab' => 'builder' ) ) ) . '">← ' . esc_html__( 'Escolher outra fonte de dados', 'repolens-analytics-for-tainacan' ) . '</a></p>';
			return;
		}

		// Passo 3: editor.
		if ( ! $panel ) {
			$panel = AFTN_Advisor::build( $cid, in_array( $start, array( 'auto', 'blank', 'time', 'profile', 'quality', 'map', 'cross', 'taxonomy', 'collections' ), true ) ? $start : 'auto' );
		}
		self::editor( $edit, $panel );
	}

	/**
	 * Indicador de passos do criador.
	 *
	 * @param int $current Passo atual.
	 */
	private static function steps( $current ) {
		$steps = array( __( 'Dados', 'repolens-analytics-for-tainacan' ), __( 'Ponto de partida', 'repolens-analytics-for-tainacan' ), __( 'Montar e salvar', 'repolens-analytics-for-tainacan' ) );
		echo '<ol class="aftn-steps" aria-label="' . esc_attr__( 'Etapas', 'repolens-analytics-for-tainacan' ) . '">';
		foreach ( $steps as $i => $label ) {
			$n = $i + 1;
			echo '<li class="' . ( $n < $current ? 'done' : ( $n === $current ? 'current' : '' ) ) . '"' . ( $n === $current ? ' aria-current="step"' : '' ) . '><span>' . (int) $n . '</span>' . esc_html( $label ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Editor do painel (aplicação em JavaScript, com prévia ao vivo).
	 *
	 * @param string $edit  ID (vazio para painel novo).
	 * @param array  $panel Painel.
	 */
	private static function editor( $edit, array $panel ) {
		$cid     = (int) $panel['collection'];
		$cols    = AFTN_Source::collection_options();
		$profile = AFTN_Advisor::profile( $cid );
		$charts  = array();
		foreach ( AFTN_Advisor::charts() as $k => $c ) {
			$charts[ $k ] = array(
				'name' => $c[0],
				'desc' => $c[1],
				'icon' => self::chart_icon( $k ),
			);
		}
		$panel['widgets'] = array_values( AFTN_Analytics::widgets( $panel ) );
		$panel['filters'] = AFTN_Dashboard::filters( $panel, AFTN_Source::fields( $cid ) );
		$panel['style']   = $edit ? AFTN_Style::get( $panel ) : array_merge( AFTN_Style::defaults(), (array) ( $panel['style'] ?? array() ) );
		$palettes         = array();
		foreach ( AFTN_Style::palettes() as $k => $v ) {
			$palettes[ $k ] = array(
				'name'   => $v[0],
				'colors' => $v[1],
			);
		}
		$config = array(
			'id'           => $edit,
			'panel'        => $panel,
			'collection'   => array(
				'id'    => $cid,
				'name'  => AFTN_Source::name( $cid ),
				'total' => $profile['total'],
			),
			'group'        => AFTN_Group::is_group( $cid ) ? AFTN_Group::editor_data( $cid ) : null,
			'fields'       => array_values( $profile['fields'] ),
			'charts'       => $charts,
			'matrix'       => AFTN_Engine::matrix_charts(),
			'palettes'     => $palettes,
			'styleChoices' => AFTN_Style::choices(),
			'collections'  => $cols,
			'ajax'         => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'aftn_builder' ),
			'targetNonce'  => wp_create_nonce( 'aftn_target_fields' ),
			'code'         => $edit ? '[repolens id="' . $edit . '"]' : '',
			'listUrl'      => self::url( array( 'tab' => 'list' ) ),
		);
		if ( ! $edit ) {
			self::steps( 3 );
		}
		echo '<form id="aftn-builder-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_save"><input type="hidden" name="id" value="' . esc_attr( $edit ) . '"><input type="hidden" name="collection" value="' . esc_attr( $cid ) . '"><input type="hidden" name="panel_json" id="aftn-panel-json" value="">';
		wp_nonce_field( 'aftn_save' );
		echo '</form>';
		echo '<div id="aftn-builder" class="aftn-builder"><p class="aftn-loading">' . esc_html__( 'Carregando o editor…', 'repolens-analytics-for-tainacan' ) . '</p></div>';
		if ( $edit ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="aftn-delete-panel"><input type="hidden" name="action" value="aftn_delete_panel"><input type="hidden" name="id" value="' . esc_attr( $edit ) . '">';
			wp_nonce_field( 'aftn_delete_panel' );
			echo '<button class="button-link aftn-danger-link" data-confirm="' . esc_attr__( 'Excluir este painel? Páginas que usam o código dele deixarão de mostrá-lo.', 'repolens-analytics-for-tainacan' ) . '">' . esc_html__( 'Excluir este painel', 'repolens-analytics-for-tainacan' ) . '</button></form>';
		}
		wp_enqueue_script( 'aftn-builder', plugins_url( 'assets/builder.js', AFTN_FILE ), array(), AFTN_VERSION, true );
		wp_localize_script( 'aftn-builder', 'aftnBuilderText', self::builder_text() );
		wp_add_inline_script( 'aftn-builder', 'window.aftnBuilderConfig = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
	}

	/**
	 * Textos do editor (traduzíveis).
	 *
	 * @return array
	 */
	private static function builder_text() {
		return array(
			'title'          => __( 'Título do painel', 'repolens-analytics-for-tainacan' ),
			'titlePh'        => __( 'Ex.: Acervo em números', 'repolens-analytics-for-tainacan' ),
			'description'    => __( 'Texto de apresentação (opcional)', 'repolens-analytics-for-tainacan' ),
			'save'           => __( 'Salvar painel', 'repolens-analytics-for-tainacan' ),
			'saving'         => __( 'Salvando…', 'repolens-analytics-for-tainacan' ),
			'unsaved'        => __( 'Alterações não salvas', 'repolens-analytics-for-tainacan' ),
			'allSaved'       => __( 'Tudo salvo', 'repolens-analytics-for-tainacan' ),
			'newPanel'       => __( 'Painel novo: salve para obter o código de publicação.', 'repolens-analytics-for-tainacan' ),
			'code'           => __( 'Código para publicar', 'repolens-analytics-for-tainacan' ),
			'copy'           => __( 'Copiar', 'repolens-analytics-for-tainacan' ),
			'copied'         => __( 'Copiado!', 'repolens-analytics-for-tainacan' ),
			'charts'         => __( 'Gráficos do painel', 'repolens-analytics-for-tainacan' ),
			'add'            => __( 'Adicionar gráfico', 'repolens-analytics-for-tainacan' ),
			'empty'          => __( 'O painel ainda não tem gráficos. Clique em "Adicionar gráfico".', 'repolens-analytics-for-tainacan' ),
			'preview'        => __( 'Prévia', 'repolens-analytics-for-tainacan' ),
			'previewHint'    => __( 'Assim o painel aparecerá no site. Clique num gráfico para editá-lo.', 'repolens-analytics-for-tainacan' ),
			'updating'       => __( 'Atualizando…', 'repolens-analytics-for-tainacan' ),
			'previewError'   => __( 'Não foi possível atualizar a prévia.', 'repolens-analytics-for-tainacan' ),
			'edit'           => __( 'Editar', 'repolens-analytics-for-tainacan' ),
			'done'           => __( 'Concluir', 'repolens-analytics-for-tainacan' ),
			'duplicate'      => __( 'Duplicar', 'repolens-analytics-for-tainacan' ),
			'remove'         => __( 'Remover', 'repolens-analytics-for-tainacan' ),
			'removeConfirm'  => __( 'Remover este gráfico do painel?', 'repolens-analytics-for-tainacan' ),
			'moveUp'         => __( 'Mover para cima', 'repolens-analytics-for-tainacan' ),
			'moveDown'       => __( 'Mover para baixo', 'repolens-analytics-for-tainacan' ),
			'drag'           => __( 'Arraste para reordenar', 'repolens-analytics-for-tainacan' ),
			'whatShow'       => __( 'O que mostrar', 'repolens-analytics-for-tainacan' ),
			'totalItems'     => __( 'Total de itens da coleção', 'repolens-analytics-for-tainacan' ),
			'fillAll'        => __( 'Preenchimento de todos os metadados', 'repolens-analytics-for-tainacan' ),
			'chartType'      => __( 'Tipo de gráfico', 'repolens-analytics-for-tainacan' ),
			'suggested'      => __( 'Sugerido', 'repolens-analytics-for-tainacan' ),
			'recommended'    => __( 'Recomendado', 'repolens-analytics-for-tainacan' ),
			'otherTypes'     => __( 'Outros tipos', 'repolens-analytics-for-tainacan' ),
			'chartTitle'     => __( 'Título do gráfico', 'repolens-analytics-for-tainacan' ),
			'size'           => __( 'Largura no painel', 'repolens-analytics-for-tainacan' ),
			'sizes'          => array(
				'quarter' => __( '1/4', 'repolens-analytics-for-tainacan' ),
				'third'   => __( '1/3', 'repolens-analytics-for-tainacan' ),
				'half'    => __( '1/2', 'repolens-analytics-for-tainacan' ),
				'wide'    => __( '2/3', 'repolens-analytics-for-tainacan' ),
				'full'    => __( 'Inteira', 'repolens-analytics-for-tainacan' ),
			),
			'moveBefore'     => __( 'Mover para antes', 'repolens-analytics-for-tainacan' ),
			'moveAfter'      => __( 'Mover para depois', 'repolens-analytics-for-tainacan' ),
			'organize'       => __( 'Organizar automaticamente', 'repolens-analytics-for-tainacan' ),
			'organizeHint'   => __( 'Números em destaque no topo, gráficos ao longo do tempo em largura inteira, os pequenos lado a lado. Ajusta as larguras para cada linha ficar completa.', 'repolens-analytics-for-tainacan' ),
			'dragHint'       => __( 'Para mudar a ordem, arraste os cartões aqui ou direto na prévia.', 'repolens-analytics-for-tainacan' ),
			'layoutTitle'    => __( 'Organização dos cartões', 'repolens-analytics-for-tainacan' ),
			'calc'           => __( 'O que calcular', 'repolens-analytics-for-tainacan' ),
			'ops'            => array(
				'count'    => __( 'Quantidade de itens', 'repolens-analytics-for-tainacan' ),
				'distinct' => __( 'Quantidade de valores diferentes', 'repolens-analytics-for-tainacan' ),
				'sum'      => __( 'Soma (metadados numéricos)', 'repolens-analytics-for-tainacan' ),
				'avg'      => __( 'Média (metadados numéricos)', 'repolens-analytics-for-tainacan' ),
				'min'      => __( 'Menor valor (metadados numéricos)', 'repolens-analytics-for-tainacan' ),
				'max'      => __( 'Maior valor (metadados numéricos)', 'repolens-analytics-for-tainacan' ),
			),
			'groupBy'        => __( 'Agrupar datas por', 'repolens-analytics-for-tainacan' ),
			'bins'           => array(
				'year'   => __( 'Ano', 'repolens-analytics-for-tainacan' ),
				'decade' => __( 'Década', 'repolens-analytics-for-tainacan' ),
				'month'  => __( 'Mês', 'repolens-analytics-for-tainacan' ),
				''       => __( 'Data exata', 'repolens-analytics-for-tainacan' ),
			),
			'rootTerms'      => __( 'Agrupar pelos termos de nível superior da taxonomia', 'repolens-analytics-for-tainacan' ),
			'compareWith'    => __( 'Comparar com', 'repolens-analytics-for-tainacan' ),
			'compareHint'    => __( 'Este tipo de gráfico cruza dois metadados.', 'repolens-analytics-for-tainacan' ),
			'choose'         => __( 'Escolha…', 'repolens-analytics-for-tainacan' ),
			'more'           => __( 'Mais opções', 'repolens-analytics-for-tainacan' ),
			'sort'           => __( 'Ordem', 'repolens-analytics-for-tainacan' ),
			'sorts'          => array(
				'auto'    => __( 'Automática', 'repolens-analytics-for-tainacan' ),
				'desc'    => __( 'Do maior para o menor', 'repolens-analytics-for-tainacan' ),
				'asc'     => __( 'Do menor para o maior', 'repolens-analytics-for-tainacan' ),
				'name'    => __( 'Alfabética / cronológica', 'repolens-analytics-for-tainacan' ),
				'reverse' => __( 'Alfabética invertida / mais recente primeiro', 'repolens-analytics-for-tainacan' ),
			),
			'limit'          => __( 'Máximo de categorias', 'repolens-analytics-for-tainacan' ),
			'color'          => __( 'Cor', 'repolens-analytics-for-tainacan' ),
			'height'         => __( 'Altura mínima', 'repolens-analytics-for-tainacan' ),
			'heights'        => array(
				'auto'    => __( 'Automática', 'repolens-analytics-for-tainacan' ),
				'compact' => __( 'Baixa', 'repolens-analytics-for-tainacan' ),
				'medium'  => __( 'Média', 'repolens-analytics-for-tainacan' ),
				'large'   => __( 'Alta', 'repolens-analytics-for-tainacan' ),
			),
			'onlyItems'      => __( 'Considerar só os itens em que…', 'repolens-analytics-for-tainacan' ),
			'onlyAll'        => __( 'todos os itens', 'repolens-analytics-for-tainacan' ),
			'onlyValue'      => __( 'tem exatamente o valor', 'repolens-analytics-for-tainacan' ),
			'related'        => __( 'Mostrar dados da coleção relacionada', 'repolens-analytics-for-tainacan' ),
			'relatedNone'    => __( 'Não', 'repolens-analytics-for-tainacan' ),
			'relatedField'   => __( 'Metadado da coleção relacionada', 'repolens-analytics-for-tainacan' ),
			'relatedTitle'   => __( 'Título do item relacionado', 'repolens-analytics-for-tainacan' ),
			'relatedHint'    => __( 'Para metadados do tipo Relacionamento: conta os itens desta coleção pelos dados dos itens ligados.', 'repolens-analytics-for-tainacan' ),
			'filters'        => __( 'Filtros para os visitantes', 'repolens-analytics-for-tainacan' ),
			'filtersHint'    => __( 'Escolha até 8 metadados. Quem visitar o painel poderá filtrar todos os gráficos por eles.', 'repolens-analytics-for-tainacan' ),
			'crossfilter'    => __( 'Permitir clicar numa categoria do gráfico para filtrar o painel', 'repolens-analytics-for-tainacan' ),
			'maxFilters'     => __( 'Escolha no máximo 8 filtros.', 'repolens-analytics-for-tainacan' ),
			'assistant'      => __( 'Adicionar gráfico', 'repolens-analytics-for-tainacan' ),
			'step1'          => __( 'O que você quer mostrar?', 'repolens-analytics-for-tainacan' ),
			'step1Hint'      => __( 'Escolha um metadado da coleção. Os números ajudam a decidir: muitos valores diferentes ficam melhor em tabela.', 'repolens-analytics-for-tainacan' ),
			'step2'          => __( 'Como mostrar?', 'repolens-analytics-for-tainacan' ),
			'step2Hint'      => __( 'Os primeiros tipos são os mais indicados para este metadado.', 'repolens-analytics-for-tainacan' ),
			'step3'          => __( 'Últimos detalhes', 'repolens-analytics-for-tainacan' ),
			'search'         => __( 'Buscar metadado', 'repolens-analytics-for-tainacan' ),
			'values'         => __( 'valores diferentes', 'repolens-analytics-for-tainacan' ),
			'filled'         => __( 'preenchido', 'repolens-analytics-for-tainacan' ),
			'notSupported'   => __( 'não disponível em gráficos', 'repolens-analytics-for-tainacan' ),
			'back'           => __( 'Voltar', 'repolens-analytics-for-tainacan' ),
			'next'           => __( 'Continuar', 'repolens-analytics-for-tainacan' ),
			'addToPanel'     => __( 'Adicionar ao painel', 'repolens-analytics-for-tainacan' ),
			'cancel'         => __( 'Cancelar', 'repolens-analytics-for-tainacan' ),
			'close'          => __( 'Fechar', 'repolens-analytics-for-tainacan' ),
			'items'          => __( 'itens', 'repolens-analytics-for-tainacan' ),
			'leave'          => __( 'Há alterações não salvas. Sair mesmo assim?', 'repolens-analytics-for-tainacan' ),
			'needTitle'      => __( 'Dê um título ao painel antes de salvar.', 'repolens-analytics-for-tainacan' ),
			'needWidget'     => __( 'Adicione pelo menos um gráfico antes de salvar.', 'repolens-analytics-for-tainacan' ),
			'needCompare'    => __( 'Escolha com qual metadado comparar.', 'repolens-analytics-for-tainacan' ),
			'maxWidgets'     => __( 'Limite de 30 gráficos por painel.', 'repolens-analytics-for-tainacan' ),
			'tabCharts'      => __( 'Gráficos', 'repolens-analytics-for-tainacan' ),
			'tabCollections' => __( 'Coleções', 'repolens-analytics-for-tainacan' ),
			/* translators: 1: coleções escolhidas, 2: total de coleções */
			'colsTitle'      => __( 'Coleções no painel (%1$s de %2$s)', 'repolens-analytics-for-tainacan' ),
			'taxColsHint'    => __( 'Vêm marcadas as coleções que usam a taxonomia. Você pode tirar ou pôr outras.', 'repolens-analytics-for-tainacan' ),
			'allCols'        => __( 'Todas', 'repolens-analytics-for-tainacan' ),
			'filledCols'     => __( 'Só as que têm itens', 'repolens-analytics-for-tainacan' ),
			'needCollection' => __( 'O painel precisa de pelo menos uma coleção.', 'repolens-analytics-for-tainacan' ),
			'combTitle'      => __( 'Metadados combinados', 'repolens-analytics-for-tainacan' ),
			'combHint'       => __( 'Metadados que existem em mais de uma coleção: mesma taxonomia, ou mesmo nome e tipo. Abra um deles para escolher, em cada coleção, qual metadado entra.', 'repolens-analytics-for-tainacan' ),
			'combEmpty'      => __( 'As coleções escolhidas não têm metadados em comum.', 'repolens-analytics-for-tainacan' ),
			/* translators: 1: coleções com o metadado, 2: coleções no painel */
			'coverage'       => __( 'em %1$s de %2$s coleções', 'repolens-analytics-for-tainacan' ),
			'adjusted'       => __( 'ajustado', 'repolens-analytics-for-tainacan' ),
			'notUse'         => __( '— não usar nesta coleção —', 'repolens-analytics-for-tainacan' ),
			'resetMapping'   => __( 'Voltar à sugestão automática', 'repolens-analytics-for-tainacan' ),
			'mergeTitle'     => __( 'Juntar com outros metadados', 'repolens-analytics-for-tainacan' ),
			'mergeHint'      => __( 'Os valores dos metadados marcados entram no mesmo gráfico, como se fossem um só (ex.: taxonomia Assunto + Palavras-chave). Um item com o mesmo valor nos dois conta uma vez.', 'repolens-analytics-for-tainacan' ),
			'tabLook'        => __( 'Aparência', 'repolens-analytics-for-tainacan' ),
			'tabFilters'     => __( 'Filtros', 'repolens-analytics-for-tainacan' ),
			'tabPublish'     => __( 'Publicar', 'repolens-analytics-for-tainacan' ),
			'publishSteps'   => array(
				__( 'Salve o painel e copie o código acima.', 'repolens-analytics-for-tainacan' ),
				__( 'Em Páginas, abra ou crie a página onde o painel vai aparecer.', 'repolens-analytics-for-tainacan' ),
				__( 'Adicione um bloco "Shortcode" e cole o código.', 'repolens-analytics-for-tainacan' ),
				__( 'Publique a página. Os dados se atualizam sozinhos.', 'repolens-analytics-for-tainacan' ),
			),
			'palette'        => __( 'Paleta de cores', 'repolens-analytics-for-tainacan' ),
			'paletteHint'    => __( 'Vale para todos os gráficos que usam a cor automática e para as categorias de roscas, blocos e cruzamentos.', 'repolens-analytics-for-tainacan' ),
			'customColors'   => __( 'Suas cores, na ordem de uso', 'repolens-analytics-for-tainacan' ),
			'colorN'         => __( 'Cor', 'repolens-analytics-for-tainacan' ),
			'addColor'       => __( 'cor', 'repolens-analytics-for-tainacan' ),
			/* translators: %s: número de gráficos */
			'ownColors'      => __( '%s gráfico(s) têm cor própria e não seguem a paleta.', 'repolens-analytics-for-tainacan' ),
			'applyPalette'   => __( 'Usar a paleta em todos os gráficos', 'repolens-analytics-for-tainacan' ),
			'cardsLook'      => __( 'Cartões e textos', 'repolens-analytics-for-tainacan' ),
			'cards'          => __( 'Estilo dos cartões', 'repolens-analytics-for-tainacan' ),
			'corners'        => __( 'Cantos', 'repolens-analytics-for-tainacan' ),
			'gap'            => __( 'Espaço entre os gráficos', 'repolens-analytics-for-tainacan' ),
			'kpiSize'        => __( 'Tamanho dos números em destaque', 'repolens-analytics-for-tainacan' ),
			'titleColor'     => __( 'Cor dos títulos', 'repolens-analytics-for-tainacan' ),
			'default'        => __( 'Padrão', 'repolens-analytics-for-tainacan' ),
			'own'            => __( 'Escolher', 'repolens-analytics-for-tainacan' ),
			'showTitle'      => __( 'Mostrar no painel', 'repolens-analytics-for-tainacan' ),
			'shows'          => array(
				'show_title'    => __( 'Título do painel', 'repolens-analytics-for-tainacan' ),
				'show_count'    => __( 'Número de itens publicados', 'repolens-analytics-for-tainacan' ),
				'show_data'     => __( '"Ver dados" (tabela) abaixo dos gráficos', 'repolens-analytics-for-tainacan' ),
				'show_png'      => __( 'Botão "Baixar gráfico PNG"', 'repolens-analytics-for-tainacan' ),
				'show_print'    => __( 'Botão "Imprimir / PDF"', 'repolens-analytics-for-tainacan' ),
				'show_footnote' => __( 'Nota explicativa no rodapé', 'repolens-analytics-for-tainacan' ),
			),
			'autoColor'      => __( 'Automática (primeira cor da paleta)', 'repolens-analytics-for-tainacan' ),
			'otherColor'     => __( 'Outra cor', 'repolens-analytics-for-tainacan' ),
			'mainColor'      => __( 'Primeira cor', 'repolens-analytics-for-tainacan' ),
			'multi'          => __( 'Uma cor para cada categoria', 'repolens-analytics-for-tainacan' ),
			'labels'         => __( 'Mostrar os números sobre as colunas', 'repolens-analytics-for-tainacan' ),
			'legend'         => __( 'Na legenda, mostrar', 'repolens-analytics-for-tainacan' ),
			'legends'        => array(
				'pct'   => __( 'Porcentagem', 'repolens-analytics-for-tainacan' ),
				'value' => __( 'Quantidade', 'repolens-analytics-for-tainacan' ),
				'both'  => __( 'As duas', 'repolens-analytics-for-tainacan' ),
			),
			'catColors'      => __( 'Escolher a cor de cada categoria', 'repolens-analytics-for-tainacan' ),
			'catColorsHint'  => __( 'Ex.: "Estudantes" sempre em azul. A cor vale também quando o visitante filtra o painel.', 'repolens-analytics-for-tainacan' ),
			'resetColor'     => __( 'Voltar à cor automática', 'repolens-analytics-for-tainacan' ),
			'noCats'         => __( 'Este gráfico não tem categorias.', 'repolens-analytics-for-tainacan' ),
			'loading'        => __( 'Carregando…', 'repolens-analytics-for-tainacan' ),
			'quick'          => __( 'Ajustes rápidos', 'repolens-analytics-for-tainacan' ),
			'titleTemplates' => array(
				/* translators: %s: nome do metadado */
				'byField'  => __( 'Itens por %s', 'repolens-analytics-for-tainacan' ),
				/* translators: %s: nome do metadado */
				'byYear'   => __( 'Itens por ano (%s)', 'repolens-analytics-for-tainacan' ),
				/* translators: %s: nome do metadado */
				'byDecade' => __( 'Itens por década (%s)', 'repolens-analytics-for-tainacan' ),
				/* translators: %s: nome do metadado */
				'byMonth'  => __( 'Itens por mês (%s)', 'repolens-analytics-for-tainacan' ),
				/* translators: %s: nome do metadado */
				'map'      => __( 'Mapa: %s', 'repolens-analytics-for-tainacan' ),
				/* translators: %s: nome do metadado */
				'distinct' => __( '%s diferentes', 'repolens-analytics-for-tainacan' ),
				/* translators: %s: nome do metadado */
				'sum'      => __( 'Total de %s', 'repolens-analytics-for-tainacan' ),
				/* translators: 1: primeiro metadado, 2: segundo metadado */
				'cross'    => __( '%1$s × %2$s', 'repolens-analytics-for-tainacan' ),
			),
		);
	}

	/**
	 * Lê um campo JSON enviado pelo editor (POST), já higienizado.
	 *
	 * O texto é decodificado e cada chave e cada valor de texto passa por
	 * sanitize_text_field() / sanitize_textarea_field(); números e booleanos
	 * são mantidos. Há limites de tamanho, profundidade e quantidade de itens.
	 * Depois disso, sanitize_panel() e AFTN_Group::definition() ainda validam
	 * cada campo contra o que é permitido. O nonce e a permissão são
	 * verificados por quem chama.
	 *
	 * @param string $key Nome do campo.
	 * @return array|null Dados higienizados, ou null se ausentes/inválidos.
	 */
	private static function json_post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce e permissão verificados por quem chama (check_ajax_referer / check_admin_referer).
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- texto JSON: higienizado item a item em sanitize_json() logo abaixo.
		$json = wp_unslash( $_POST[ $key ] );
		if ( strlen( $json ) > 512000 ) {
			return null;
		}
		$data = json_decode( $json, true, 12 );
		return is_array( $data ) ? self::sanitize_json( $data ) : null;
	}

	/**
	 * Higieniza recursivamente dados decodificados de JSON.
	 *
	 * @param array $data  Dados.
	 * @param int   $depth Profundidade atual.
	 * @return array
	 */
	private static function sanitize_json( array $data, $depth = 0 ) {
		$out = array();
		if ( $depth > 8 ) {
			return $out;
		}
		foreach ( array_slice( $data, 0, 2000, true ) as $k => $v ) {
			if ( is_string( $k ) ) {
				$k = sanitize_text_field( $k );
				if ( '' === $k ) {
					continue;
				}
			}
			if ( is_array( $v ) ) {
				$out[ $k ] = self::sanitize_json( $v, $depth + 1 );
			} elseif ( is_string( $v ) ) {
				$out[ $k ] = sanitize_textarea_field( mb_substr( $v, 0, 5000 ) );
			} elseif ( is_int( $v ) || is_float( $v ) || is_bool( $v ) || null === $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Valida um painel vindo do editor (JSON) ou do formulário antigo.
	 *
	 * @param array $raw Painel bruto.
	 * @param int   $c   Coleção.
	 * @return array|\WP_Error
	 */
	public static function sanitize_panel( array $raw, $c ) {
		$gdef = null;
		if ( AFTN_Group::is_group_panel( $raw ) ) {
			$c = AFTN_Group::register( $raw );
			if ( ! $c ) {
				return new \WP_Error( 'aftn_group', __( 'Escolha pelo menos uma coleção pública.', 'repolens-analytics-for-tainacan' ) );
			}
			$gdef = AFTN_Group::get( $c );
		}
		if ( ! AFTN_Source::collection( $c ) ) {
			return new \WP_Error( 'aftn_collection', __( 'Coleção inválida', 'repolens-analytics-for-tainacan' ) );
		}
		$fields  = AFTN_Source::fields( $c );
		$widgets = array();
		$charts  = array_keys( AFTN_Engine::chart_types() );
		$bins    = array_keys( AFTN_Engine::bins() );
		$pick    = function ( $v, array $allowed, $fallback ) {
			$v = (string) $v;
			return in_array( $v, array_map( 'strval', $allowed ), true ) ? $v : $fallback;
		};
		$field   = function ( $v ) use ( $fields ) {
			$v = absint( $v );
			return isset( $fields[ $v ] ) ? $v : 0;
		};
		foreach ( array_slice( (array) ( $raw['widgets'] ?? array() ), 0, 30 ) as $w ) {
			if ( ! is_array( $w ) ) {
				continue;
			}
			$f = absint( $w['field'] ?? 0 );
			if ( $f && ! isset( $fields[ $f ] ) ) {
				continue;
			}
			$chart  = $pick( $w['chart'] ?? 'bar', $charts, 'bar' );
			$target = $gdef ? 0 : absint( $w['target'] ?? 0 );
			if ( $target && ( ! AFTN_Source::collection( $target ) || 'relationship' !== AFTN_Source::kind( $f ) ) ) {
				$target = 0;
			}
			$tf = absint( $w['target_field'] ?? 0 );
			if ( ! $target || ! isset( AFTN_Source::fields( $target )[ $tf ] ) ) {
				$tf = 0;
			}
			$group     = $field( $w['group'] ?? 0 );
			$bin       = $pick( $w['bin'] ?? '', $bins, '' );
			$gbin      = $pick( $w['gbin'] ?? '', $bins, '' );
			$main_kind = $target && $tf ? AFTN_Source::kind( $tf ) : AFTN_Source::kind( $f );
			if ( 'root' === $bin && 'taxonomy' !== $main_kind ) {
				$bin = '';
			}
			if ( 'root' === $gbin && 'taxonomy' !== AFTN_Source::kind( $group ) ) {
				$gbin = '';
			}
			$color      = sanitize_hex_color( (string) ( $w['color'] ?? '' ) );
			$cat_colors = array();
			foreach ( array_slice( (array) ( $w['cat_colors'] ?? array() ), 0, 60, true ) as $k => $cc ) {
				$cc = sanitize_hex_color( (string) $cc );
				$k  = AFTN_Source::normalize( (string) $k );
				if ( $cc && '' !== $k && strlen( $k ) <= 300 ) {
					$cat_colors[ $k ] = $cc;
				}
			}
			$widgets[] = array(
				'field'        => 'fill' === $chart ? 0 : $f,
				'title'        => sanitize_text_field( (string) ( $w['title'] ?? '' ) ),
				'chart'        => $chart,
				'op'           => $pick( $w['op'] ?? 'count', array_keys( AFTN_Engine::operations() ), 'count' ),
				'sort'         => $pick( $w['sort'] ?? 'auto', array( 'auto', 'desc', 'asc', 'name', 'reverse' ), 'auto' ),
				'limit'        => max( 5, min( 100, absint( $w['limit'] ?? 15 ) ) ),
				'width'        => $pick( $w['width'] ?? 'half', array( 'quarter', 'third', 'half', 'wide', 'full' ), 'half' ),
				'height'       => $pick( $w['height'] ?? 'auto', array( 'auto', 'compact', 'medium', 'large' ), 'auto' ),
				'color'        => $color ? $color : '',
				'multi'        => ! empty( $w['multi'] ),
				'labels'       => ! empty( $w['labels'] ),
				'legend'       => $pick( $w['legend'] ?? 'pct', array( 'pct', 'value', 'both' ), 'pct' ),
				'cat_colors'   => $cat_colors,
				'merge'        => AFTN_Engine::merge_ids(
					array(
						'field' => 'fill' === $chart ? 0 : $f,
						'merge' => (array) ( $w['merge'] ?? array() ),
					),
					$fields
				),
				'group'        => $group,
				'local'        => $field( $w['local'] ?? 0 ),
				'local_value'  => sanitize_text_field( (string) ( $w['local_value'] ?? '' ) ),
				'target'       => $target,
				'target_field' => $tf,
				'bin'          => $bin,
				'gbin'         => $gbin,
			);
		}
		if ( ! $widgets ) {
			return new \WP_Error( 'aftn_widgets', __( 'Adicione pelo menos um gráfico.', 'repolens-analytics-for-tainacan' ) );
		}
		$filters = array_slice( array_values( array_intersect( array_map( 'absint', (array) ( $raw['filters'] ?? array() ) ), array_keys( $fields ) ) ), 0, 8 );
		$out     = array(
			'collection'  => (int) $c,
			'title'       => sanitize_text_field( (string) ( $raw['title'] ?? '' ) ),
			'description' => sanitize_textarea_field( (string) ( $raw['description'] ?? '' ) ),
			'filter'      => $filters[0] ?? 0,
			'filters'     => $filters,
			'crossfilter' => ! empty( $raw['crossfilter'] ),
			'style'       => AFTN_Style::sanitize( $raw['style'] ?? array() ),
			'widgets'     => $widgets,
		);
		if ( $gdef ) {
			$out['source']      = $gdef['source'];
			$out['collections'] = $gdef['collections'];
			$out['taxonomy']    = $gdef['taxonomy'];
			$out['mapping']     = $gdef['mapping'];
		}
		return $out;
	}

	/**
	 * Categorias exibidas por um gráfico (AJAX), para escolher cores por categoria.
	 */
	public static function ajax_categories() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'aftn_builder' );
		$cid = isset( $_POST['collection'] ) ? absint( $_POST['collection'] ) : 0;
		$raw = self::json_post( 'widget' );
		$src = self::json_post( 'source' );
		if ( ! is_array( $raw ) ) {
			wp_send_json_error();
		}
		$panel = array( 'widgets' => array( $raw ) );
		if ( is_array( $src ) ) {
			$panel += array_intersect_key( $src, array_flip( array( 'source', 'collections', 'taxonomy', 'mapping' ) ) );
		}
		$p = self::sanitize_panel( $panel, $cid );
		if ( is_wp_error( $p ) ) {
			wp_send_json_success( array() );
		}
		$cid = (int) $p['collection'];
		$w   = $p['widgets'][0];
		try {
			$r = AFTN_Engine::widget_result( $cid, $w, AFTN_Source::public_ids( $cid ), AFTN_Source::fields( $cid ) );
		} catch ( \Throwable $e ) {
			wp_send_json_success( array() );
		}
		$list = in_array( $w['chart'], AFTN_Engine::matrix_charts(), true ) && ! empty( $r['matrix']['cols'] ) ? array_values( $r['matrix']['cols'] ) : array_map( 'strval', array_keys( $r['shown'] ) );
		wp_send_json_success( array_slice( $list, 0, 40 ) );
	}

	/**
	 * Dados de um grupo de coleções (AJAX): usado quando a pessoa muda as
	 * coleções ou os metadados combinados no editor.
	 */
	public static function ajax_group() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'aftn_builder' );
		$src = self::json_post( 'source' );
		$cid = is_array( $src ) ? AFTN_Group::register( $src ) : 0;
		if ( ! $cid ) {
			wp_send_json_error( array( 'message' => __( 'Escolha pelo menos uma coleção pública.', 'repolens-analytics-for-tainacan' ) ) );
		}
		$profile = AFTN_Advisor::profile( $cid );
		wp_send_json_success(
			array(
				'collection' => array(
					'id'    => $cid,
					'name'  => AFTN_Source::name( $cid ),
					'total' => $profile['total'],
				),
				'fields'     => array_values( $profile['fields'] ),
				'group'      => AFTN_Group::editor_data( $cid ),
			)
		);
	}

	/**
	 * Prévia ao vivo (AJAX): renderiza o painel em edição sem salvar.
	 */
	public static function ajax_preview() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'aftn_builder' );
		$raw = self::json_post( 'panel' );
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Dados inválidos.', 'repolens-analytics-for-tainacan' ) ) );
		}
		$p = self::sanitize_panel( $raw, absint( $raw['collection'] ?? 0 ) );
		if ( is_wp_error( $p ) ) {
			wp_send_json_success( array( 'html' => '<div class="aftn-preview-empty">' . esc_html( $p->get_error_message() ) . '</div>' ) );
		}
		try {
			$html = AFTN_Dashboard::render( $p, true );
		} catch ( \Throwable $e ) {
			$html = '<div class="aftn-preview-empty">' . esc_html( $e->getMessage() ) . '</div>';
		}
		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Salva o painel.
	 */
	public static function save() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_save' );
		// Ajustes (contagem de acessos e dados do plugin).
		if ( isset( $_POST['settings'] ) ) {
			update_option( 'aftn_enabled', isset( $_POST['enabled'] ) ? 1 : 0 );
			$back = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : 'settings';
			if ( current_user_can( 'manage_options' ) && 'settings' === $back ) {
				update_option( 'aftn_remove_data', isset( $_POST['remove_data'] ) ? 1 : 0, false );
			}
			if ( isset( $_POST['item_stats'] ) && 'settings' === $back ) {
				AFTN_Item_Stats::save(
					array(
						'enabled'   => isset( $_POST['item_stats_enabled'] ),
						'countries' => isset( $_POST['item_stats_countries'] ),
						'period'    => isset( $_POST['item_stats_period'] ) ? sanitize_key( wp_unslash( $_POST['item_stats_period'] ) ) : 'all',
						'limit'     => isset( $_POST['item_stats_limit'] ) ? absint( $_POST['item_stats_limit'] ) : 10,
						'cols'      => isset( $_POST['item_stats_cols'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['item_stats_cols'] ) ) : array(),
					)
				);
			}
			wp_safe_redirect(
				self::url(
					array(
						'tab'   => in_array( $back, array( 'traffic', 'settings' ), true ) ? $back : 'settings',
						'saved' => 1,
					)
				)
			);
			exit;
		}

		$id     = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$panels = AFTN_Analytics::panels();
		$c      = isset( $_POST['collection'] ) ? absint( $_POST['collection'] ) : 0;
		$raw    = self::json_post( 'panel_json' );
		if ( ! is_array( $raw ) ) {
			wp_die( esc_html__( 'Dados do painel inválidos.', 'repolens-analytics-for-tainacan' ), '', array( 'back_link' => true ) );
		}
		$p = self::sanitize_panel( $raw, $c );
		if ( is_wp_error( $p ) ) {
			wp_die( esc_html( $p->get_error_message() ), '', array( 'back_link' => true ) );
		}
		$id            = isset( $panels[ $id ] ) ? $id : wp_generate_uuid4();
		$p['created']  = $panels[ $id ]['created'] ?? time();
		$p['updated']  = time();
		$panels[ $id ] = $p;
		update_option( 'aftn_panels', $panels, false );
		wp_safe_redirect(
			self::url(
				array(
					'tab'   => 'builder',
					'edit'  => rawurlencode( $id ),
					'saved' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Exclui um painel.
	 */
	public static function delete_panel() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_delete_panel' );
		$id     = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$panels = AFTN_Analytics::panels();
		unset( $panels[ $id ] );
		update_option( 'aftn_panels', $panels, false );
		wp_safe_redirect(
			self::url(
				array(
					'tab'     => 'list',
					'deleted' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Duplica um painel.
	 */
	public static function duplicate() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_duplicate' );
		$id     = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$panels = AFTN_Analytics::panels();
		if ( ! isset( $panels[ $id ] ) ) {
			wp_die( esc_html__( 'Painel não encontrado', 'repolens-analytics-for-tainacan' ) );
		}
		$copy            = $panels[ $id ];
		$copy['title']   = sprintf( /* translators: %s: título */ __( '%s (cópia)', 'repolens-analytics-for-tainacan' ), $copy['title'] ?? '' );
		$copy['created'] = time();
		$copy['updated'] = time();
		$new             = wp_generate_uuid4();
		$panels[ $new ]  = $copy;
		update_option( 'aftn_panels', $panels, false );
		wp_safe_redirect(
			self::url(
				array(
					'tab'        => 'builder',
					'edit'       => rawurlencode( $new ),
					'duplicated' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Ajuda AJAX: metadados da coleção relacionada.
	 */
	public static function target_fields() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'aftn_target_fields' );
		$cid = isset( $_POST['collection'] ) ? absint( $_POST['collection'] ) : 0;
		wp_send_json_success( array( 0 => __( 'Título do item relacionado', 'repolens-analytics-for-tainacan' ) ) + AFTN_Source::fields( $cid ) );
	}

	/**

	/**
	 * Ajustes: coleta de acessos, cache e desinstalação.
	 */
	private static function settings() {
		$versions = (array) get_option( AFTN_Cache::OPTION, array() );
		self::header( __( 'Configurações', 'repolens-analytics-for-tainacan' ), __( 'Contagem de acessos, país de origem, cache e o que acontece com os dados se o plugin for removido.', 'repolens-analytics-for-tainacan' ) );
		echo '<div class="aftn-box"><div class="aftn-box-head"><span class="dashicons dashicons-visibility" aria-hidden="true"></span><div><h2>' . esc_html__( 'Contagem de acessos', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Quando ligada, cada visita às páginas do repositório é contada neste próprio site, sem serviços externos e sem cookies.', 'repolens-analytics-for-tainacan' ) . '</p></div></div><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_save"><input type="hidden" name="settings" value="1"><input type="hidden" name="back" value="settings">';
		wp_nonce_field( 'aftn_save' );
		echo '<label class="aftn-switch"><input type="checkbox" name="enabled" ' . checked( (int) get_option( 'aftn_enabled', 0 ), 1, false ) . '><span aria-hidden="true"></span>' . esc_html__( 'Contar os acessos ao site', 'repolens-analytics-for-tainacan' ) . '</label>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<label class="aftn-switch"><input type="checkbox" name="remove_data" ' . checked( (int) get_option( 'aftn_remove_data', 0 ), 1, false ) . '><span aria-hidden="true"></span>' . esc_html__( 'Se o plugin for excluído, apagar também os painéis e a contagem de acessos', 'repolens-analytics-for-tainacan' ) . '</label><p class="description aftn-switch-help">' . esc_html__( 'Desligado (recomendado), painéis e acessos continuam guardados caso o plugin seja reinstalado.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		echo '<p><button class="button aftn-primary">' . esc_html__( 'Salvar', 'repolens-analytics-for-tainacan' ) . '</button></p></form></div>';

		// Estatísticas na página do item.
		$is = AFTN_Item_Stats::settings();
		echo '<div class="aftn-box"><div class="aftn-box-head"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span><div><h2>' . esc_html__( 'Acessos na página do item', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Mostra, no fim da página de cada item publicado, quantas vezes ele foi visto e de quais países vieram os acessos. Só aparecem totais; nenhum dado de visitante é exibido.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		if ( ! get_option( 'aftn_enabled' ) ) {
			echo '<p class="aftn-note">' . esc_html__( 'Ligue a contagem de acessos acima para que os números apareçam.', 'repolens-analytics-for-tainacan' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_save"><input type="hidden" name="settings" value="1"><input type="hidden" name="item_stats" value="1"><input type="hidden" name="back" value="settings">';
		wp_nonce_field( 'aftn_save' );
		// O formulário também envia a contagem de acessos, para não desligá-la sem querer.
		if ( get_option( 'aftn_enabled' ) ) {
			echo '<input type="hidden" name="enabled" value="1">';
		}
		if ( get_option( 'aftn_remove_data' ) ) {
			echo '<input type="hidden" name="remove_data" value="1">';
		}
		echo '<label class="aftn-switch"><input type="checkbox" name="item_stats_enabled" ' . checked( $is['enabled'], 1, false ) . '><span aria-hidden="true"></span>' . esc_html__( 'Mostrar os acessos na página de cada item', 'repolens-analytics-for-tainacan' ) . '</label>';
		echo '<label class="aftn-switch"><input type="checkbox" name="item_stats_countries" ' . checked( $is['countries'], 1, false ) . '><span aria-hidden="true"></span>' . esc_html__( 'Mostrar também os países de origem (precisa da base de países, abaixo)', 'repolens-analytics-for-tainacan' ) . '</label>';
		$periods = array(
			'all' => __( 'Desde o início da contagem', 'repolens-analytics-for-tainacan' ),
			'365' => __( 'Últimos 12 meses', 'repolens-analytics-for-tainacan' ),
			'30'  => __( 'Últimos 30 dias', 'repolens-analytics-for-tainacan' ),
		);
		echo '<p class="aftn-inline-fields"><label>' . esc_html__( 'Período', 'repolens-analytics-for-tainacan' ) . ' <select name="item_stats_period">';
		foreach ( $periods as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $is['period'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Países listados', 'repolens-analytics-for-tainacan' ) . ' <select name="item_stats_limit">';
		foreach ( array( 5, 10, 20 ) as $n ) {
			echo '<option value="' . esc_attr( (string) $n ) . '" ' . selected( $is['limit'], $n, false ) . '>' . esc_html( number_format_i18n( $n ) ) . '</option>';
		}
		echo '</select></label></p>';
		$cols = AFTN_Source::collection_options();
		if ( count( $cols ) > 1 ) {
			echo '<fieldset class="aftn-item-cols"><legend>' . esc_html__( 'Em quais coleções? (nenhuma marcada = todas)', 'repolens-analytics-for-tainacan' ) . '</legend>';
			foreach ( $cols as $cid => $cname ) {
				echo '<label><input type="checkbox" name="item_stats_cols[]" value="' . esc_attr( (string) $cid ) . '" ' . checked( in_array( (int) $cid, $is['cols'], true ), true, false ) . '> ' . esc_html( $cname ) . '</label>';
			}
			echo '</fieldset>';
		}
		echo '<p class="description">' . wp_kses( __( 'Se o tema do repositório não mostrar o bloco no lugar desejado, desligue a opção acima e use o código <code>[repolens_item_stats]</code> num bloco "Shortcode" do modelo da página do item.', 'repolens-analytics-for-tainacan' ), array( 'code' => array() ) ) . '</p>';
		echo '<p><button class="button aftn-primary">' . esc_html__( 'Salvar', 'repolens-analytics-for-tainacan' ) . '</button></p></form></div>';

		AFTN_Geo::settings_box();

		echo '<div class="aftn-box"><div class="aftn-box-head"><span class="dashicons dashicons-update" aria-hidden="true"></span><div><h2>' . esc_html__( 'Cache dos painéis', 'repolens-analytics-for-tainacan' ) . '</h2><p>' . esc_html__( 'Para abrir rápido, os painéis guardam os números calculados. Eles são refeitos sozinhos quando itens, metadados ou termos mudam no Tainacan. Só use o botão se os dados foram alterados direto no banco ou por outro sistema.', 'repolens-analytics-for-tainacan' ) . '</p></div></div>';
		/* translators: 1: número de horas, 2: sim/não */
		echo '<p class="description">' . esc_html( sprintf( __( 'Validade máxima: %1$s horas. Cache ligado: %2$s.', 'repolens-analytics-for-tainacan' ), number_format_i18n( AFTN_Cache::ttl() / HOUR_IN_SECONDS, 1 ), AFTN_Cache::enabled() ? __( 'sim', 'repolens-analytics-for-tainacan' ) : __( 'não', 'repolens-analytics-for-tainacan' ) ) ) . ' ' . esc_html( sprintf( /* translators: %d: número */ __( 'Coleções com alterações registradas: %d.', 'repolens-analytics-for-tainacan' ), count( array_diff_key( $versions, array( 'global' => 1 ) ) ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="aftn_clear_cache">';
		wp_nonce_field( 'aftn_clear_cache' );
		echo '<button class="button">' . esc_html__( 'Recalcular todos os painéis', 'repolens-analytics-for-tainacan' ) . '</button></form></div>';
	}

	/**
	 * Limpa o cache.
	 */
	public static function clear_cache() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_clear_cache' );
		AFTN_Cache::bump_all();
		AFTN_Cache::delete_transients( AFTN_Cache::PREFIX );
		wp_safe_redirect(
			self::url(
				array(
					'tab'     => 'settings',
					'cleared' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * Exporta os dados do painel em CSV (configuração salva, sem filtros do
	 * visitante). Uma visualização com erro vira uma linha de aviso, sem
	 * interromper o arquivo.
	 */
	public static function export() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_export' );
		$id = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$p  = AFTN_Analytics::panels()[ $id ] ?? null;
		if ( ! $p || ! AFTN_Source::collection( (int) $p['collection'] ) ) {
			wp_die( esc_html__( 'Painel inválido', 'repolens-analytics-for-tainacan' ) );
		}
		$cid    = (int) $p['collection'];
		$fields = AFTN_Source::fields( $cid );
		$rows   = array();
		try {
			$ids = AFTN_Source::public_ids( $cid );
		} catch ( \Throwable $e ) {
			$ids    = array();
			$rows[] = array( __( 'Erro', 'repolens-analytics-for-tainacan' ), $e->getMessage(), '', '' );
		}
		if ( ! $rows ) {
			foreach ( AFTN_Analytics::widgets( $p ) as $w ) {
				$f     = absint( $w['field'] ?? 0 );
				$title = ! empty( $w['title'] ) ? $w['title'] : ( $fields[ $f ] ?? __( 'Total', 'repolens-analytics-for-tainacan' ) );
				try {
					list( $data, $metric, $matrix ) = AFTN_Engine::widget_data( $cid, $w, $ids, $fields );
					AFTN_Engine::sort( $data, (string) ( $w['sort'] ?? 'auto' ), $f ? AFTN_Source::kind( $f ) : 'simple', $fields[ $f ] ?? '', (string) ( $w['bin'] ?? '' ) );
					if ( 'card' === ( $w['chart'] ?? '' ) ) {
						$rows[] = array( $title, __( 'Indicador', 'repolens-analytics-for-tainacan' ), '', $metric );
					} elseif ( $matrix ) {
						foreach ( $matrix as $a => $r ) {
							foreach ( $r as $b => $v ) {
								$rows[] = array( $title, $a, $b, $v );
							}
						}
					} else {
						foreach ( $data as $a => $v ) {
							$rows[] = array( $title, $a, '', $v );
						}
					}
				} catch ( \Throwable $e ) {
					$rows[] = array( $title, __( 'Erro', 'repolens-analytics-for-tainacan' ), $e->getMessage(), '' );
				}
			}
		}
		$name = sanitize_file_name( 'analytics-' . sanitize_title( $p['title'] ?? 'painel' ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$fp = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fwrite( $fp, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		fputcsv( $fp, array( __( 'Visualização', 'repolens-analytics-for-tainacan' ), __( 'Categoria', 'repolens-analytics-for-tainacan' ), __( 'Série', 'repolens-analytics-for-tainacan' ), __( 'Valor', 'repolens-analytics-for-tainacan' ) ), ';', '"', '' );
		foreach ( $rows as $r ) {
			$r = array_map(
				function ( $v ) {
					return is_string( $v ) && preg_match( '/^[=+@\-\t\r]/', $v ) ? "'" . $v : $v;
				},
				$r
			);
			fputcsv( $fp, $r, ';', '"', '' );
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- stream php:// para gerar o CSV ou arquivo local do plugin; WP_Filesystem não se aplica.
		exit;
	}
}
