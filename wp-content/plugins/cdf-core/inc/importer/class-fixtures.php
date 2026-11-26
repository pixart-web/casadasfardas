<?php
/**
 * Produtos de TESTE para os testes automáticos (tools/tests).
 *
 * O catálogo real é criado pelo cliente no backoffice; a loja fica vazia até lá. Para testar fichas,
 * carrinho, checkout, pesquisa e filtros, os testes criam este conjunto no início (`wp cdf fixtures create`)
 * e apagam-no no fim (`wp cdf fixtures delete`). Todos os artigos têm a meta `_cdf_fixture` e referências
 * começadas por «TESTE-», e usam as cores e tamanhos das tabelas do cliente.
 */

defined( 'ABSPATH' ) || exit;

class CDF_Fixtures {

	const META = '_cdf_fixture';

	public function create(): array {
		$this->delete();
		$images = array_map(
			'intval',
			get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 40, 'fields' => 'ids', 'meta_key' => '_cdf_source_url', 'orderby' => 'ID', 'order' => 'ASC' ) ) // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		$img = static fn( int $i ) => $images ? $images[ $i % count( $images ) ] : 0;
		$ids = array();

		// 1. Variável: cor × tamanho, referência e foto por cor.
		$ids[] = $this->variable(
			array(
				'name'  => 'T-shirt de teste',
				'sku'   => 'TESTE-TS',
				'cat'   => 'n:alta-visibilidade/t-shirts',
				'brand' => 'valento',
				'price' => '10.00',
				'image' => $img( 0 ),
				'colors' => array( 'preto' => $img( 1 ), 'azul-marinho' => $img( 2 ) ),
				'sizes'  => array( 'pa_tamanho' => array( 's', 'm', 'l', 'xl' ) ),
			)
		);
		// 2. Sem preço: só orçamento.
		$ids[] = $this->simple( array( 'name' => 'Tampões auditivos de teste', 'sku' => 'TESTE-SEMPRECO', 'cat' => 'n:auditiva/tampoes', 'price' => '', 'image' => $img( 3 ) ) );
		// 3. Simples com preço (carrinho e checkout).
		$ids[] = $this->simple( array( 'name' => 'Bermuda de teste', 'sku' => 'TESTE-BERMUDA', 'cat' => 'n:industria/calcas-e-calcoes', 'brand' => 'roly', 'price' => '23.89', 'image' => $img( 4 ) ) );
		// 4. Pesquisa e sugestões.
		$ids[] = $this->simple( array( 'name' => 'Jaqueta de cozinha de teste', 'sku' => 'TESTE-JAQUETA', 'cat' => 'n:horeca/camisas', 'price' => '19.50', 'image' => $img( 5 ), 'attrs' => array( 'pa_cor' => array( 'branco', 'preto' ), 'pa_tamanho' => array( 'm', 'l' ) ) ) );
		for ( $i = 1; $i <= 6; $i++ ) {
			$ids[] = $this->simple(
				array(
					'name'  => "Bota de segurança de teste {$i}",
					'sku'   => "TESTE-BOTA-{$i}",
					'cat'   => $i % 2 ? 'n:calcado/botas' : 'n:calcado/sapatos',
					'brand' => $i % 2 ? 'cofra' : 'workteam',
					'price' => number_format( 20 + $i * 7.5, 2, '.', '' ),
					'image' => $img( 5 + $i ),
					'attrs' => array( 'pa_tamanho-calcado' => array( '40', '41', '42', '43' ) ),
				)
			);
		}
		// 5. Volume para filtros combinados e paginação (> 24 artigos em Vestuário).
		$cats = array( 'n:alta-visibilidade/coletes', 'n:alta-visibilidade/t-shirts', 'n:industria/polos', 'n:industria/sweats', 'n:industria/blusoes-e-casacos', 'n:horeca/aventais' );
		for ( $i = 1; $i <= 24; $i++ ) {
			$ids[] = $this->simple(
				array(
					'name'  => sprintf( 'Artigo de teste %02d', $i ),
					'sku'   => sprintf( 'TESTE-ART-%02d', $i ),
					'cat'   => $cats[ $i % count( $cats ) ],
					'brand' => $i % 3 ? 'workteam' : 'roly',
					'price' => number_format( 8 + $i * 1.25, 2, '.', '' ),
					'image' => $img( 12 + $i ),
					'attrs' => array(
						'pa_cor'     => $i % 2 ? array( 'amarelo-alta-visibilidade', 'azul-marinho' ) : array( 'laranja-alta-visibilidade' ),
						'pa_tamanho' => $i % 4 ? array( 'm', 'l', 'xl' ) : array( 's', 'm' ),
					),
				)
			);
		}
		wc_recount_all_terms();
		wc_delete_product_transients();
		wp_cache_flush();
		return $ids;
	}

	public function delete(): int {
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => self::META ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			$p ? $p->delete( true ) : wp_delete_post( $id, true );
		}
		if ( $ids ) {
			wc_recount_all_terms();
			wc_delete_product_transients();
			wp_cache_flush();
		}
		return count( $ids );
	}

	private function cat( string $key ): int {
		$term = cdf_term_by_source_key( $key );
		if ( ! $term ) {
			throw new RuntimeException( "Categoria inexistente: {$key}" );
		}
		return $term->term_id;
	}

	private function brand( WC_Product $p, string $slug ) {
		$term = get_term_by( 'slug', $slug, 'product_brand' );
		if ( $term ) {
			$p->save();
			wp_set_object_terms( $p->get_id(), array( $term->term_id ), 'product_brand' );
		}
	}

	private function attribute( string $taxonomy, array $slugs, bool $variation, int $position ): WC_Product_Attribute {
		$a = new WC_Product_Attribute();
		$a->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
		$a->set_name( $taxonomy );
		$ids = array();
		foreach ( $slugs as $slug ) {
			$t = get_term_by( 'slug', $slug, $taxonomy );
			if ( ! $t ) {
				throw new RuntimeException( "Termo inexistente: {$taxonomy} {$slug}" );
			}
			$ids[] = $t->term_id;
		}
		$a->set_options( $ids );
		$a->set_position( $position );
		$a->set_visible( true );
		$a->set_variation( $variation );
		return $a;
	}

	private function base( WC_Product $p, array $d ) {
		$p->set_name( $d['name'] );
		$p->set_status( 'publish' );
		$p->set_sku( $d['sku'] );
		$p->set_category_ids( array( $this->cat( $d['cat'] ) ) );
		$p->set_short_description( 'Artigo de teste criado automaticamente para os testes; é apagado no fim.' );
		if ( ! empty( $d['image'] ) ) {
			$p->set_image_id( $d['image'] );
		}
		$p->update_meta_data( self::META, 1 );
	}

	private function simple( array $d ): int {
		$p = new WC_Product_Simple();
		$this->base( $p, $d );
		$p->set_regular_price( $d['price'] );
		$attrs = array();
		$pos   = 0;
		foreach ( $d['attrs'] ?? array() as $tax => $slugs ) {
			$attrs[] = $this->attribute( $tax, $slugs, false, $pos++ );
		}
		$p->set_attributes( $attrs );
		$id = $p->save();
		if ( ! empty( $d['brand'] ) ) {
			$this->brand( $p, $d['brand'] );
		}
		return $id;
	}

	private function variable( array $d ): int {
		$p = new WC_Product_Variable();
		$this->base( $p, $d );
		$size_tax = array_key_first( $d['sizes'] );
		$p->set_attributes(
			array(
				$this->attribute( 'pa_cor', array_keys( $d['colors'] ), true, 0 ),
				$this->attribute( $size_tax, $d['sizes'][ $size_tax ], true, 1 ),
			)
		);
		$id = $p->save();
		$n  = 0;
		foreach ( $d['colors'] as $color => $image ) {
			$n++;
			foreach ( $d['sizes'][ $size_tax ] as $size ) {
				$v = new WC_Product_Variation();
				$v->set_parent_id( $id );
				$v->set_attributes( array( 'pa_cor' => $color, $size_tax => $size ) );
				$v->set_sku( $d['sku'] . '.' . $n . '-' . strtoupper( $size ) );
				$v->set_regular_price( $d['price'] );
				if ( $image ) {
					$v->set_image_id( $image );
				}
				$v->update_meta_data( self::META, 1 );
				$v->save();
			}
		}
		WC_Product_Variable::sync( $id );
		if ( ! empty( $d['brand'] ) ) {
			$this->brand( $p, $d['brand'] );
		}
		return $id;
	}
}
