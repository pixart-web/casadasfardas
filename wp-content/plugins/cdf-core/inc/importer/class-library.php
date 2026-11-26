<?php
/**
 * Biblioteca de fotografias do cliente (media/biblioteca/<marca>/*.webp → biblioteca de media do WordPress).
 *
 * As fotografias ficam disponíveis para escolher ao criar produtos. Cada anexo guarda o caminho de origem
 * em `_cdf_source_url` («biblioteca/<pasta>/<ficheiro>»), por isso correr de novo não duplica nada.
 * O título é o nome do ficheiro (pesquisável pela referência) e a marca fica na legenda e na descrição.
 *
 * Também apaga as fotografias da loja antiga (importação de 2026), mantendo as fotografias editoriais
 * fornecidas pelo cliente (setores) e as desta biblioteca.
 */

defined( 'ABSPATH' ) || exit;

class CDF_Library {

	const BRANDS = array(
		'cls'          => 'CLS',
		'valento'      => 'Valento',
		'workteam'     => 'Workteam',
		'toptex'       => 'Toptex',
		'lavoro'       => 'Lavoro',
		'tagi-belcamp' => 'Tagi / Belcamp',
		'folk-ross'    => 'Folk & Ross',
		'payper'       => 'Payper',
	);

	public static function brand_name( string $folder ): string {
		$slug = preg_replace( '/^\d+-/', '', $folder );
		return self::BRANDS[ $slug ] ?? ucwords( str_replace( '-', ' ', $slug ) );
	}

	/**
	 * Imagens em <dir>/<pasta>/ (sem GLOB_BRACE, que não existe em todas as plataformas).
	 */
	public static function files( string $dir ): array {
		$files = array_values(
			array_filter(
				glob( rtrim( $dir, '/' ) . '/*/*' ) ?: array(),
				static fn( $f ) => is_file( $f ) && in_array( strtolower( pathinfo( $f, PATHINFO_EXTENSION ) ), array( 'webp', 'jpg', 'jpeg', 'png' ), true )
			)
		);
		sort( $files );
		return $files;
	}

	/**
	 * @return array{imported:int, existing:int, failed:array}
	 */
	public function import( string $dir, bool $dry = false, ?callable $tick = null ): array {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		global $wpdb;
		$existing = array_flip( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_cdf_source_url' AND meta_value LIKE 'biblioteca/%'" ) );
		$report   = array( 'imported' => 0, 'existing' => 0, 'failed' => array() );
		$files    = self::files( $dir );
		foreach ( $files as $i => $file ) {
			$folder = basename( dirname( $file ) );
			$name   = basename( $file );
			$key    = 'biblioteca/' . $folder . '/' . $name;
			if ( isset( $existing[ $key ] ) ) {
				$report['existing']++;
			} elseif ( $dry ) {
				$report['imported']++;
			} else {
				$brand = self::brand_name( $folder );
				$tmp   = wp_tempnam( $name );
				copy( $file, $tmp );
				$id = media_handle_sideload(
					array( 'name' => $name, 'tmp_name' => $tmp ),
					0,
					pathinfo( $name, PATHINFO_FILENAME ),
					array( 'post_excerpt' => $brand, 'post_content' => 'Marca: ' . $brand )
				);
				if ( is_wp_error( $id ) ) {
					$report['failed'][] = $key . ': ' . $id->get_error_message();
					@unlink( $tmp ); // phpcs:ignore
				} else {
					update_post_meta( $id, '_cdf_source_url', $key );
					update_post_meta( $id, '_cdf_brand', $brand );
					$report['imported']++;
				}
				if ( 0 === $i % 25 ) {
					$wpdb->queries = array();
					wp_cache_flush_runtime();
				}
			}
			if ( $tick ) {
				$tick();
			}
		}
		$report['total'] = count( $files );
		return $report;
	}

	/**
	 * Anexos da loja antiga: fotografias importadas (fora de editorial/ e biblioteca/) e os recortes feitos a partir delas.
	 */
	public function legacy_ids(): array {
		global $wpdb;
		$photos = array_map(
			'intval',
			$wpdb->get_col(
				"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_cdf_source_url'
				  WHERE p.post_type = 'attachment' AND m.meta_value NOT LIKE 'editorial/%' AND m.meta_value NOT LIKE 'biblioteca/%'"
			)
		);
		if ( ! $photos ) {
			return array();
		}
		$in    = implode( ',', $photos );
		$crops = array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_cdf_editorial_of' AND meta_value IN ($in)" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- inteiros.
		return array_values( array_unique( array_merge( $photos, $crops ) ) );
	}

	public function purge_legacy( ?callable $tick = null ): int {
		$ids = $this->legacy_ids();
		foreach ( $ids as $i => $id ) {
			wp_delete_attachment( $id, true );
			if ( $tick ) {
				$tick();
			}
			if ( 0 === $i % 50 ) {
				$GLOBALS['wpdb']->queries = array();
				wp_cache_flush_runtime();
			}
		}
		// Imagens de categoria que apontavam para anexos apagados.
		global $wpdb;
		$wpdb->query( "DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->posts} p ON p.ID = tm.meta_value WHERE tm.meta_key = 'thumbnail_id' AND p.ID IS NULL" );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%cdf\\_term\\_img%' OR option_name LIKE '\\_transient\\_timeout\\_%cdf\\_term\\_img%'" );
		wp_cache_flush();
		return count( $ids );
	}
}
