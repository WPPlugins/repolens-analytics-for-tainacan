<?php
/**
 * País de origem dos acessos, sem guardar o IP.
 *
 * @package RepoLens
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Descobre o país do visitante consultando uma base local de faixas de IP
 * (DB-IP "IP to Country Lite", CC BY 4.0) ou o cabeçalho CF-IPCountry da
 * Cloudflare. O IP é usado só durante a requisição: não é gravado no banco
 * nem em log. O plugin grava apenas o código do país.
 */
class AFTN_Geo {

	const URL      = 'https://download.db-ip.com/free/dbip-country-lite-%s.csv.gz';
	const INFO     = 'aftn_geo_info';
	const SETTINGS = 'aftn_geo_settings';
	const CRON     = 'aftn_geo_update';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( 'admin_post_aftn_geo', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Tabela das faixas.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aftn_geo';
	}

	/**
	 * Ajustes: ip (remote|xff|cf), cf_country (bool), auto (bool).
	 *
	 * @return array
	 */
	public static function settings() {
		return wp_parse_args(
			(array) get_option( self::SETTINGS, array() ),
			array(
				'ip'         => 'remote',
				'cf_country' => false,
				'auto'       => false,
			)
		);
	}

	/**
	 * Situação da base: rows, month, imported, source.
	 *
	 * @return array
	 */
	public static function info() {
		return (array) get_option( self::INFO, array() );
	}

	/**
	 * Há como descobrir o país (base importada ou cabeçalho da Cloudflare)?
	 *
	 * @return bool
	 */
	public static function available() {
		return ! empty( self::info()['rows'] ) || ! empty( self::settings()['cf_country'] );
	}

	/**
	 * Intervalo mensal para o WP-Cron.
	 *
	 * @param array $s Intervalos.
	 * @return array
	 */
	public static function schedules( $s ) {
		$s['aftn_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Mensal (RepoLens)', 'repolens-analytics-for-tainacan' ),
		);
		return $s;
	}

	/**
	 * Liga ou desliga a atualização mensal.
	 *
	 * @param bool $on Ligar.
	 */
	public static function schedule( $on ) {
		$next = wp_next_scheduled( self::CRON );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'aftn_monthly', self::CRON );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * Atualização automática.
	 */
	public static function cron() {
		if ( ! empty( self::settings()['auto'] ) ) {
			self::download();
		}
	}

	/**
	 * Chave comparável de um IP: 16 bytes em hexadecimal (IPv4 vira
	 * ::ffff:a.b.c.d), para que a ordem do texto seja a ordem numérica.
	 *
	 * @param string $ip IP.
	 * @return string '' se inválido.
	 */
	public static function key( $ip ) {
		$bin = @inet_pton( trim( (string) $ip ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- inet_pton() emite aviso para texto inválido; o retorno false é tratado.
		if ( false === $bin ) {
			return '';
		}
		if ( 4 === strlen( $bin ) ) {
			$bin = str_repeat( "\0", 10 ) . "\xff\xff" . $bin;
		}
		return 16 === strlen( $bin ) ? bin2hex( $bin ) : '';
	}

	/**
	 * IP do visitante, conforme a origem configurada. Só é usado em memória.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$mode = self::settings()['ip'];
		// Cada candidato só é aceito se for um IP válido (filter_var abaixo).
		$candidates = array();
		if ( 'cf' === $mode && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( 'xff' === $mode && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// O primeiro endereço público da lista é o do visitante.
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) as $ip ) {
				$ip = trim( $ip );
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					$candidates[] = $ip;
					break;
				}
			}
		}
		$candidates[] = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		foreach ( $candidates as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		return '';
	}

	/**
	 * Código do país (ISO 3166-1 alfa-2) para um IP; '' se não encontrado.
	 *
	 * @param string $ip IP.
	 * @return string
	 */
	public static function lookup( $ip ) {
		global $wpdb;
		$key = self::key( $ip );
		if ( '' === $key || empty( self::info()['rows'] ) ) {
			return '';
		}
		$t = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin ou consulta agregada sem API equivalente; resultados em cache pelo AFTN_Cache.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ip_to, cc FROM %i WHERE ip_from <= %s ORDER BY ip_from DESC LIMIT 1', $t, $key ) );
		return ( $row && strcmp( $row->ip_to, $key ) >= 0 ) ? (string) $row->cc : '';
	}

	/**
	 * País do visitante atual: '' quando não há como saber; 'ZZ' quando a base
	 * existe mas o IP não está nela (rede privada, por exemplo).
	 *
	 * @return string
	 */
	public static function country() {
		$s = self::settings();
		if ( ! empty( $s['cf_country'] ) && ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			$cc = strtoupper( substr( sanitize_key( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 2 ) );
			if ( preg_match( '/^[A-Z]{2}$/', $cc ) && ! in_array( $cc, array( 'XX', 'T1' ), true ) ) {
				return $cc;
			}
		}
		if ( empty( self::info()['rows'] ) ) {
			return '';
		}
		$cc = self::lookup( self::client_ip() );
		return '' !== $cc ? $cc : 'ZZ';
	}

	/**
	 * Bandeira do país (SVG do pacote flag-icons, licença MIT). Sem bandeira
	 * (código desconhecido ou "não identificado"), mostra um globo.
	 *
	 * @param string $cc Código ISO de 2 letras.
	 * @return string HTML.
	 */
	public static function flag( $cc ) {
		$cc = strtolower( preg_replace( '/[^A-Za-z]/', '', (string) $cc ) );
		if ( 2 === strlen( $cc ) && 'zz' !== $cc && file_exists( AFTN_DIR . 'assets/flags/' . $cc . '.svg' ) ) {
			return '<img class="aftn-flag" src="' . esc_url( plugins_url( 'assets/flags/' . $cc . '.svg', AFTN_FILE ) ) . '" width="24" height="18" alt="" loading="lazy" decoding="async">';
		}
		return '<span class="aftn-flag aftn-flag-none dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>';
	}

	/**
	 * Nome do país em português.
	 *
	 * @param string $cc Código.
	 * @return string
	 */
	public static function name( $cc ) {
		if ( 'ZZ' === $cc ) {
			return __( 'Não identificado', 'repolens-analytics-for-tainacan' );
		}
		if ( class_exists( 'Locale' ) ) {
			$name = \Locale::getDisplayRegion( '-' . $cc, 'pt_BR' );
			if ( $name && $name !== $cc ) {
				return $name;
			}
		}
		return $cc;
	}

	/**
	 * Importa o CSV da DB-IP (ou outro no formato ip_inicial,ip_final,...,PAÍS),
	 * .csv ou .csv.gz. Importa numa tabela nova e troca no fim, para que a
	 * consulta nunca fique sem base durante a importação.
	 *
	 * @param string $path   Arquivo.
	 * @param string $source Descrição da origem.
	 * @return int|\WP_Error Faixas importadas.
	 */
	public static function import( $path, $source = '' ) {
		global $wpdb;
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- tarefa longa iniciada pelo administrador.
		}
		$fh = gzopen( $path, 'rb' ); // Lê .csv e .csv.gz.
		if ( ! $fh ) {
			return new \WP_Error( 'aftn_geo_open', __( 'Não foi possível abrir o arquivo.', 'repolens-analytics-for-tainacan' ) );
		}
		$t       = self::table();
		$new     = $t . '_new';
		$old     = $t . '_old';
		$charset = $wpdb->get_charset_collate();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabelas próprias do plugin.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $new ) );
		// $charset vem de $wpdb->get_charset_collate() (configuração do próprio WordPress).
		$wpdb->query( $wpdb->prepare( "CREATE TABLE %i (ip_from char(32) NOT NULL, ip_to char(32) NOT NULL, cc char(2) NOT NULL, PRIMARY KEY (ip_from)) $charset", $new ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- só tabelas do $wpdb e placeholders gerados com array_fill(); valores passam por prepare().
		$batch = array();
		$rows  = 0;
		$bad   = 0;
		$flush = function () use ( &$batch, $wpdb, $new ) {
			if ( $batch ) {
				$values = array( $new );
				foreach ( $batch as $row ) {
					array_push( $values, $row[0], $row[1], $row[2] );
				}
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders gerados com array_fill(); valores passados em um array.
				$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (ip_from, ip_to, cc) VALUES ' . implode( ',', array_fill( 0, count( $batch ), '(%s,%s,%s)' ) ), $values ) );
				$batch = array();
			}
		};
		for ( $line = gzgets( $fh ); false !== $line; $line = gzgets( $fh ) ) {
			$cols = str_getcsv( trim( $line ) );
			if ( count( $cols ) < 3 ) {
				continue;
			}
			$from = self::key( $cols[0] );
			$to   = self::key( $cols[1] );
			$cc   = '';
			// O código do país é a coluna de duas letras maiúsculas (a última na DB-IP).
			for ( $i = count( $cols ) - 1; $i >= 2; $i-- ) {
				if ( preg_match( '/^[A-Z]{2}$/', trim( $cols[ $i ] ) ) ) {
					$cc = trim( $cols[ $i ] );
					break;
				}
			}
			if ( '' === $from || '' === $to || '' === $cc ) {
				++$bad;
				continue;
			}
			$batch[] = array( $from, $to, $cc );
			++$rows;
			if ( count( $batch ) >= 2000 ) {
				$flush();
			}
		}
		$flush();
		gzclose( $fh );
		if ( $rows < 1000 ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $new ) );
			/* translators: %d: linhas válidas */
			return new \WP_Error( 'aftn_geo_small', sprintf( __( 'O arquivo não parece ser uma base de IP por país (%d linhas válidas). Use o CSV "IP to Country Lite" da DB-IP.', 'repolens-analytics-for-tainacan' ), $rows ) );
		}
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $old ) );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) ) {
			$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i, %i TO %i', $t, $old, $new, $t ) );
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $old ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $new, $t ) );
		}
		// phpcs:enable
		update_option(
			self::INFO,
			array(
				'rows'     => $rows,
				'skipped'  => $bad,
				'imported' => time(),
				'source'   => $source,
			),
			false
		);
		return $rows;
	}

	/**
	 * Baixa a base do mês (ou do mês anterior) da DB-IP e importa.
	 *
	 * @return int|\WP_Error
	 */
	public static function download() {
		$tries = array( gmdate( 'Y-m' ), gmdate( 'Y-m', strtotime( 'first day of last month' ) ) );
		$error = null;
		foreach ( $tries as $month ) {
			$url = sprintf( self::URL, $month );
			$tmp = wp_tempnam( 'dbip-country.csv.gz' );
			$res = wp_remote_get(
				$url,
				array(
					'timeout'  => 300,
					'stream'   => true,
					'filename' => $tmp,
				)
			);
			if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
				/* translators: %s: mês */
				$out = self::import( $tmp, sprintf( __( 'DB-IP IP to Country Lite %s', 'repolens-analytics-for-tainacan' ), $month ) );
				wp_delete_file( $tmp );
				return $out;
			}
			wp_delete_file( $tmp );
			$error = is_wp_error( $res ) ? $res : new \WP_Error( 'aftn_geo_http', sprintf( 'HTTP %d — %s', (int) wp_remote_retrieve_response_code( $res ), $url ) );
		}
		return $error;
	}

	/**
	 * Formulários de Ajustes (importar, baixar, salvar opções, remover base).
	 */
	public static function handle() {
		if ( ! current_user_can( AFTN_Analytics::capability() ) ) {
			wp_die( esc_html__( 'Sem permissão', 'repolens-analytics-for-tainacan' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'aftn_geo' );
		$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$msg = '';
		$err = '';
		if ( 'save' === $op ) {
			$ip = isset( $_POST['ip'] ) ? sanitize_key( wp_unslash( $_POST['ip'] ) ) : 'remote';
			$s  = array(
				'ip'         => in_array( $ip, array( 'remote', 'xff', 'cf' ), true ) ? $ip : 'remote',
				'cf_country' => ! empty( $_POST['cf_country'] ),
				'auto'       => ! empty( $_POST['auto'] ),
			);
			update_option( self::SETTINGS, $s, false );
			self::schedule( $s['auto'] );
			$msg = __( 'Ajustes de localização salvos.', 'repolens-analytics-for-tainacan' );
		} elseif ( 'download' === $op ) {
			$r = self::download();
			if ( is_wp_error( $r ) ) {
				$err = __( 'Não foi possível baixar a base da DB-IP:', 'repolens-analytics-for-tainacan' ) . ' ' . $r->get_error_message() . ' ' . __( 'Baixe o arquivo .csv.gz no site da DB-IP e envie pelo formulário.', 'repolens-analytics-for-tainacan' );
			} else {
				/* translators: %s: número de faixas */
				$msg = sprintf( __( 'Base importada: %s faixas de IP.', 'repolens-analytics-for-tainacan' ), number_format_i18n( $r ) );
			}
		} elseif ( 'upload' === $op ) {
			// O arquivo é só lido (linha a linha, com validação de cada campo) e nunca
			// é gravado em pasta pública; o PHP apaga o temporário ao fim da requisição.
			$tmp  = isset( $_FILES['geo_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['geo_file']['tmp_name'] ) ) : '';
			$name = isset( $_FILES['geo_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['geo_file']['name'] ) ) : '';
			$fail = isset( $_FILES['geo_file']['error'] ) ? (int) $_FILES['geo_file']['error'] : UPLOAD_ERR_NO_FILE;
			$size = isset( $_FILES['geo_file']['size'] ) ? (int) $_FILES['geo_file']['size'] : 0;
			if ( UPLOAD_ERR_OK !== $fail || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
				$err = __( 'Nenhum arquivo recebido. Verifique o limite de upload do servidor (upload_max_filesize).', 'repolens-analytics-for-tainacan' );
			} elseif ( ! preg_match( '/\.(csv|csv\.gz|gz)$/i', $name ) ) {
				$err = __( 'Envie o arquivo .csv ou .csv.gz da DB-IP.', 'repolens-analytics-for-tainacan' );
			} elseif ( $size > 300 * MB_IN_BYTES ) {
				$err = __( 'Arquivo grande demais para uma base de IP por país.', 'repolens-analytics-for-tainacan' );
			} else {
				$r = self::import( $tmp, $name );
				if ( is_wp_error( $r ) ) {
					$err = $r->get_error_message();
				} else {
					/* translators: %s: número de faixas */
					$msg = sprintf( __( 'Base importada: %s faixas de IP.', 'repolens-analytics-for-tainacan' ), number_format_i18n( $r ) );
				}
			}
		} elseif ( 'remove' === $op ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tabela própria do plugin.
			delete_option( self::INFO );
			$msg = __( 'Base de localização removida.', 'repolens-analytics-for-tainacan' );
		}
		set_transient( 'aftn_geo_notice_' . get_current_user_id(), array( $msg, $err ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AFTN_Admin::PAGE . '&tab=settings#aftn-geo' ) );
		exit;
	}

	/**
	 * Bloco de Ajustes.
	 */
	public static function settings_box() {
		$s      = self::settings();
		$info   = self::info();
		$notice = get_transient( 'aftn_geo_notice_' . get_current_user_id() );
		delete_transient( 'aftn_geo_notice_' . get_current_user_id() );
		echo '<div class="aftn-box" id="aftn-geo"><h2>' . esc_html__( 'País de origem dos acessos', 'repolens-analytics-for-tainacan' ) . '</h2>';
		if ( is_array( $notice ) ) {
			if ( $notice[0] ) {
				echo '<div class="notice notice-success inline"><p>' . esc_html( $notice[0] ) . '</p></div>';
			}
			if ( $notice[1] ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( $notice[1] ) . '</p></div>';
			}
		}
		echo '<p>' . esc_html__( 'O país é descoberto a partir do IP no momento do acesso, consultando uma base local; o IP é descartado em seguida e não é gravado no banco nem em log. Só o código do país é guardado.', 'repolens-analytics-for-tainacan' ) . '</p>';
		if ( ! empty( $info['rows'] ) ) {
			/* translators: 1: faixas, 2: data, 3: origem */
			echo '<p><strong>' . esc_html( sprintf( __( 'Base ativa: %1$s faixas de IP, importada em %2$s (%3$s).', 'repolens-analytics-for-tainacan' ), number_format_i18n( $info['rows'] ), wp_date( 'd/m/Y H:i', $info['imported'] ), $info['source'] ) ) . '</strong></p>';
		} else {
			echo '<p><strong>' . esc_html__( 'Nenhuma base importada: os acessos ainda não são localizados por país.', 'repolens-analytics-for-tainacan' ) . '</strong></p>';
		}

		$form = function ( $op, $inner, $multipart = false ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . ' class="aftn-geo-form"><input type="hidden" name="action" value="aftn_geo"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
			wp_nonce_field( 'aftn_geo' );
			echo wp_kses( $inner . '</form>', AFTN_Kses::allowed() );
		};
		echo '<h3>' . esc_html__( '1. Base de IP por país', 'repolens-analytics-for-tainacan' ) . '</h3><p class="description">' . wp_kses_post( __( 'Base gratuita <a href="https://db-ip.com/db/download/ip-to-country-lite" target="_blank" rel="noopener">IP to Country Lite, da DB-IP</a> (licença CC BY 4.0, atualizada todo mês). O plugin pode baixá-la direto; se o servidor não tiver acesso à internet, baixe o arquivo .csv.gz e envie aqui.', 'repolens-analytics-for-tainacan' ) ) . '</p>';
		$form( 'download', '<button class="button button-primary">' . esc_html__( 'Baixar e importar a base do mês', 'repolens-analytics-for-tainacan' ) . '</button>' );
		$form( 'upload', '<input type="file" name="geo_file" accept=".csv,.gz,.csv.gz" required> <button class="button">' . esc_html__( 'Enviar arquivo e importar', 'repolens-analytics-for-tainacan' ) . '</button>', true );

		$sel = function ( $v ) use ( $s ) {
			return selected( $s['ip'], $v, false );
		};
		echo '<h3>' . esc_html__( '2. Opções', 'repolens-analytics-for-tainacan' ) . '</h3>';
		$form(
			'save',
			'<p><label>' . esc_html__( 'De onde ler o IP do visitante', 'repolens-analytics-for-tainacan' ) . '<br><select name="ip">'
			. '<option value="remote" ' . $sel( 'remote' ) . '>' . esc_html__( 'Conexão direta (REMOTE_ADDR) — padrão', 'repolens-analytics-for-tainacan' ) . '</option>'
			. '<option value="xff" ' . $sel( 'xff' ) . '>' . esc_html__( 'Proxy reverso / balanceador (X-Forwarded-For)', 'repolens-analytics-for-tainacan' ) . '</option>'
			. '<option value="cf" ' . $sel( 'cf' ) . '>' . esc_html__( 'Cloudflare (CF-Connecting-IP)', 'repolens-analytics-for-tainacan' ) . '</option>'
			. '</select></label><br><span class="description">' . esc_html__( 'Se o site fica atrás de um proxy, todos os acessos parecem vir do IP do proxy; nesse caso, escolha a opção do proxy. Na dúvida, confira com a equipe de infraestrutura.', 'repolens-analytics-for-tainacan' ) . '</span></p>'
			. '<p><label><input type="checkbox" name="cf_country" value="1" ' . checked( $s['cf_country'], true, false ) . '> ' . esc_html__( 'Usar o país informado pela Cloudflare (CF-IPCountry), quando houver', 'repolens-analytics-for-tainacan' ) . '</label></p>'
			. '<p><label><input type="checkbox" name="auto" value="1" ' . checked( $s['auto'], true, false ) . '> ' . esc_html__( 'Atualizar a base automaticamente uma vez por mês (WP-Cron)', 'repolens-analytics-for-tainacan' ) . '</label></p>'
			. '<button class="button">' . esc_html__( 'Salvar opções', 'repolens-analytics-for-tainacan' ) . '</button>'
		);
		if ( ! empty( $info['rows'] ) ) {
			$form( 'remove', '<p><button class="button-link aftn-danger-link" data-confirm="' . esc_attr__( 'Remover a base? Os acessos deixam de ser localizados até nova importação.', 'repolens-analytics-for-tainacan' ) . '">' . esc_html__( 'Remover a base de localização', 'repolens-analytics-for-tainacan' ) . '</button></p>' );
		}
		echo '<p class="description">' . wp_kses_post( __( '<a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a>', 'repolens-analytics-for-tainacan' ) ) . '</p></div>';
	}
}
