<?php
/**
 * Aplica as tabelas de cores e tamanhos do cliente aos atributos globais do WooCommerce.
 *
 * - Cores: atributo «Cor» (pa_cor). Cada termo guarda o código da tabela (COR001, BIC001…) na descrição
 *   e em `_cdf_code`, para poder ser renomeado sem perder a ligação.
 * - Tamanhos: um atributo por grupo (ver cdf_size_groups()).
 * - A ordem dos termos segue a tabela (ordenação «personalizada» do WooCommerce).
 * - Termos que já não estão na tabela são apagados só se nenhum produto os usar; caso contrário ficam e
 *   são indicados no relatório.
 * - Atributos antigos da importação (pa_tom, pa_medida) são removidos quando já não têm produtos.
 * - Idempotente: correr de novo não altera nada se as tabelas não mudaram.
 */

defined( 'ABSPATH' ) || exit;

class CDF_Attributes {

	const OBSOLETE = array( 'tom', 'medida' );

	private string $dir;
	private bool $dry;
	private array $report = array();

	public function __construct( string $dir, bool $dry = false ) {
		$this->dir = rtrim( $dir, '/' );
		$this->dry = $dry;
	}

	/**
	 * @return array<string, array{name:string, values:array<int, array{name:string, code:string}>}> slug ⇒ definição.
	 */
	public function definitions(): array {
		$defs   = array();
		$colors = $this->csv( 'cores.csv' );
		$defs['cor'] = array(
			'name'   => 'Cor',
			'values' => array_map( static fn( $r ) => array( 'name' => $r[1], 'code' => $r[0] ), $colors ),
		);
		$groups = cdf_size_groups();
		foreach ( $this->csv( 'tamanhos.csv' ) as $r ) {
			list( $group, $size ) = $r;
			if ( ! isset( $groups[ $group ] ) ) {
				throw new RuntimeException( "Grupo de tamanhos desconhecido: «{$group}». Acrescente-o em cdf_size_groups()." );
			}
			$slug = $groups[ $group ]['slug'];
			if ( ! isset( $defs[ $slug ] ) ) {
				$defs[ $slug ] = array( 'name' => 'Tamanho: ' . $group, 'values' => array() );
			}
			$defs[ $slug ]['values'][] = array( 'name' => $size, 'code' => '' );
		}
		return $defs;
	}

	private function csv( string $file ): array {
		$path = $this->dir . '/' . $file;
		$fh   = is_readable( $path ) ? fopen( $path, 'r' ) : false;
		if ( ! $fh ) {
			throw new RuntimeException( "Não foi possível ler {$path}" );
		}
		fgetcsv( $fh ); // cabeçalho
		$rows = array();
		while ( ( $row = fgetcsv( $fh ) ) !== false ) {
			$row = array_map( 'trim', $row );
			if ( count( $row ) >= 2 && '' !== $row[0] && '' !== $row[1] ) {
				$rows[] = array( $row[0], $row[1] );
			}
		}
		fclose( $fh );
		return $rows;
	}

	public function sync(): array {
		foreach ( $this->definitions() as $slug => $def ) {
			$this->sync_attribute( $slug, $def );
		}
		foreach ( self::OBSOLETE as $slug ) {
			$this->remove_obsolete( $slug );
		}
		if ( ! $this->dry ) {
			delete_transient( 'wc_attribute_taxonomies' );
			WC_Cache_Helper::invalidate_cache_group( 'woocommerce-attributes' );
		}
		return $this->report;
	}

	private function sync_attribute( string $slug, array $def ) {
		$taxonomy = wc_attribute_taxonomy_name( $slug );
		$rep      = array( 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0, 'kept_in_use' => array() );
		$id       = wc_attribute_taxonomy_id_by_name( $slug );
		$args     = array(
			'name'         => $def['name'],
			'slug'         => $slug,
			'type'         => 'select',
			'order_by'     => 'menu_order',
			'has_archives' => false,
		);
		if ( ! $this->dry ) {
			$existing = $id ? wc_get_attribute( $id ) : null;
			if ( ! $existing ) {
				$id = wc_create_attribute( $args );
			} elseif ( $existing->name !== $def['name'] || 'menu_order' !== $existing->order_by ) {
				$id = wc_update_attribute( $id, $args );
			}
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( $slug . ': ' . $id->get_error_message() );
			}
		}
		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy( $taxonomy, array( 'product' ), array( 'hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false ) );
		}

		$existing_terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
		$by_code        = array();
		$by_slug        = array();
		foreach ( is_wp_error( $existing_terms ) ? array() : $existing_terms as $t ) {
			$code = (string) get_term_meta( $t->term_id, '_cdf_code', true );
			if ( $code ) {
				$by_code[ $code ] = $t;
			}
			$by_slug[ $t->slug ] = $t;
		}

		$keep = array();
		foreach ( $def['values'] as $i => $v ) {
			$term_slug = sanitize_title( $v['name'] );
			$term      = ( $v['code'] && isset( $by_code[ $v['code'] ] ) ) ? $by_code[ $v['code'] ] : ( $by_slug[ $term_slug ] ?? null );
			$desc      = $v['code'];
			if ( $this->dry ) {
				$rep[ $term ? 'unchanged' : 'created' ]++;
				if ( $term ) {
					$keep[] = $term->term_id;
				}
				continue;
			}
			if ( ! $term ) {
				$res = wp_insert_term( $v['name'], $taxonomy, array( 'slug' => $term_slug, 'description' => $desc ) );
				if ( is_wp_error( $res ) ) {
					throw new RuntimeException( "{$taxonomy} «{$v['name']}»: " . $res->get_error_message() );
				}
				$term_id = (int) $res['term_id'];
				$rep['created']++;
			} else {
				$term_id = $term->term_id;
				if ( $term->name !== $v['name'] || $term->slug !== $term_slug || $term->description !== $desc ) {
					$res = wp_update_term( $term_id, $taxonomy, array( 'name' => $v['name'], 'slug' => $term_slug, 'description' => $desc ) );
					if ( is_wp_error( $res ) ) {
						throw new RuntimeException( "{$taxonomy} «{$v['name']}»: " . $res->get_error_message() );
					}
					$rep['updated']++;
				} else {
					$rep['unchanged']++;
				}
			}
			if ( (int) get_term_meta( $term_id, 'order', true ) !== $i ) {
				update_term_meta( $term_id, 'order', $i );
			}
			if ( $v['code'] ) {
				update_term_meta( $term_id, '_cdf_code', $v['code'] );
			}
			$keep[] = $term_id;
		}

		foreach ( is_wp_error( $existing_terms ) ? array() : $existing_terms as $t ) {
			if ( in_array( $t->term_id, $keep, true ) ) {
				continue;
			}
			if ( $this->in_use( $t->term_taxonomy_id ) ) {
				$rep['kept_in_use'][] = $t->name;
				continue;
			}
			if ( ! $this->dry ) {
				wp_delete_term( $t->term_id, $taxonomy );
			}
			$rep['deleted']++;
		}
		$rep['kept_in_use']      = count( $rep['kept_in_use'] ) > 20 ? count( $rep['kept_in_use'] ) . ' termos' : $rep['kept_in_use'];
		$rep['total']            = count( $def['values'] );
		$this->report[ $taxonomy ] = $rep;
	}

	private function in_use( int $tt_id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d LIMIT 1", $tt_id ) );
	}

	private function remove_obsolete( string $slug ) {
		$id = wc_attribute_taxonomy_id_by_name( $slug );
		if ( ! $id ) {
			return;
		}
		$taxonomy = wc_attribute_taxonomy_name( $slug );
		global $wpdb;
		$used = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s",
				$taxonomy
			)
		);
		if ( $used ) {
			$this->report[ $taxonomy ] = array( 'removed' => false, 'reason' => "ainda usado por {$used} artigos" );
			return;
		}
		if ( ! $this->dry ) {
			wc_delete_attribute( $id ); // apaga também os termos.
		}
		$this->report[ $taxonomy ] = array( 'removed' => true );
	}
}
