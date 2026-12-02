<?php
/**
 * Atributos de variação definidos pelo cliente: cores e tamanhos.
 *
 * As tabelas estão em catalog/atributos/cores.csv e tamanhos.csv e são aplicadas com `wp cdf attributes`.
 * Cada grupo da tabela de tamanhos é um atributo próprio do WooCommerce, para que ao criar um produto
 * se escolha o grupo certo (ex.: «Tamanho: Calçado EU») e «Selecionar tudo» traga só esses valores.
 * Na loja todos aparecem simplesmente como «Tamanho».
 */

defined( 'ABSPATH' ) || exit;

/**
 * Grupos da tabela de tamanhos ⇒ atributo.
 *
 * @return array<string, array{slug:string, filter:string}> chave = nome do grupo na tabela.
 */
function cdf_size_groups(): array {
	return array(
		'Vestuário adulto (letras)'      => array( 'slug' => 'tamanho', 'filter' => 'Tamanho' ),
		'Vestuário adulto (EU numérico)' => array( 'slug' => 'tamanho-eu', 'filter' => 'Tamanho (EU)' ),
		'Vestuário / calças (numérico)'  => array( 'slug' => 'tamanho-calcas', 'filter' => 'Tamanho de calças' ),
		'Calçado EU'                     => array( 'slug' => 'tamanho-calcado', 'filter' => 'Tamanho de calçado' ),
		'Infantil (altura/idade)'        => array( 'slug' => 'tamanho-infantil', 'filter' => 'Tamanho infantil' ),
		'Unisize / único'                => array( 'slug' => 'tamanho-unico', 'filter' => 'Tamanho único' ),
		'Bonés / cabeça'                 => array( 'slug' => 'tamanho-bones', 'filter' => 'Tamanho de bonés' ),
		'Luvas'                          => array( 'slug' => 'tamanho-luvas', 'filter' => 'Tamanho de luvas' ),
	);
}

/**
 * Taxonomias de tamanho (pa_…) ⇒ rótulo do filtro.
 */
function cdf_size_taxonomies(): array {
	$out = array();
	foreach ( cdf_size_groups() as $group ) {
		$out[ 'pa_' . $group['slug'] ] = $group['filter'];
	}
	return $out;
}

function cdf_is_size_taxonomy( string $taxonomy ): bool {
	return isset( cdf_size_taxonomies()[ $taxonomy ] );
}

/**
 * Pedido feito a partir do backoffice: páginas wp-admin, AJAX/REST chamados de dentro do wp-admin,
 * WP-CLI. Os pedidos AJAX da loja usam /?wc-ajax= (não passam por is_admin()).
 */
function cdf_is_backoffice_request(): bool {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return true;
	}
	if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	if ( ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return true;
	}
	$referer = (string) wp_get_raw_referer();
	return '' === $referer || str_contains( $referer, '/wp-admin/' );
}

/**
 * Editor de produtos: a lista de valores carrega todos os termos de uma vez (por omissão o WooCommerce
 * mostra 50 e obriga a pesquisar/rolar quando há mais — as 266 cores comportavam-se diferente dos tamanhos).
 */
add_filter( 'woocommerce_admin_terms_metabox_datalimit', static fn() => 1000 );

/**
 * Sem limites práticos no número de variações:
 * - «Gerar variações» cria no máximo 50 de cada vez (WC_MAX_LINKED_VARIATIONS): num produto com 10 cores ×
 *   15 tamanhos ficavam 100 combinações por criar e essas cores não apareciam na loja.
 * - Acima de 30 variações a ficha não recebe as combinações e as listas mostram opções que não existem.
 */
if ( ! defined( 'WC_MAX_LINKED_VARIATIONS' ) ) {
	define( 'WC_MAX_LINKED_VARIATIONS', 1000 );
}
add_filter( 'woocommerce_ajax_variation_threshold', static fn() => 1000 );
add_action(
	'wp_ajax_woocommerce_link_all_variations',
	static function () {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- alguns alojamentos não permitem.
		}
	},
	1
);

/**
 * Junta um tamanho noutro: os produtos e variações que usam $from passam a usar $to e $from é apagado.
 */
function cdf_merge_size_term( string $taxonomy, string $from, string $to ): void {
	$old = get_term_by( 'slug', $from, $taxonomy );
	if ( ! $old ) {
		return;
	}
	$new = get_term_by( 'slug', $to, $taxonomy );
	if ( ! $new ) {
		wp_update_term( $old->term_id, $taxonomy, array( 'name' => strtoupper( $to ), 'slug' => $to ) );
		return;
	}
	global $wpdb;
	$objects = array_map( 'intval', (array) get_objects_in_term( $old->term_id, $taxonomy ) );
	foreach ( $objects as $object_id ) {
		wp_set_object_terms( $object_id, (int) $new->term_id, $taxonomy, true );
		wp_remove_object_terms( $object_id, (int) $old->term_id, $taxonomy );
	}
	$variation_parents = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.post_parent FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s", 'attribute_' . $taxonomy, $from ) );
	$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $to ), array( 'meta_key' => 'attribute_' . $taxonomy, 'meta_value' => $from ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	wp_delete_term( $old->term_id, $taxonomy );
	foreach ( array_unique( array_merge( $objects, array_map( 'intval', $variation_parents ) ) ) as $product_id ) {
		wc_delete_product_transients( $product_id );
		clean_post_cache( $product_id );
	}
}

/**
 * Atualização única dos tamanhos já criados (02/12/2026): ficam só XXS/XXL. O 2XS e o 2XL são juntados no
 * XXS/XXL (os produtos que já os usavam passam para o novo) e nas luvas o 2XL passa a XXL. Corre uma vez no
 * primeiro pedido ao wp-admin, para que baste substituir o plugin no servidor.
 */
add_action(
	'admin_init',
	static function () {
		if ( (int) get_option( 'cdf_sizes_rev' ) >= 3 || ! taxonomy_exists( 'pa_tamanho' ) ) {
			return;
		}
		cdf_merge_size_term( 'pa_tamanho', '2xs', 'xxs' );
		cdf_merge_size_term( 'pa_tamanho', '2xl', 'xxl' );
		if ( taxonomy_exists( 'pa_tamanho-luvas' ) ) {
			cdf_merge_size_term( 'pa_tamanho-luvas', '2xl', 'xxl' );
		}
		update_option( 'cdf_sizes_rev', 3, false );
	}
);

/**
 * Atributos que o cliente escolhe na ficha de orçamento (cor, cor combinada…), com todos os valores atribuídos
 * ao produto — mesmo os que ainda não têm variação criada. Os tamanhos só aparecem nas especificações.
 *
 * @return array<int, array{field:string, label:string, taxonomy:string, options:array<string,string>}>
 *         options = valor enviado ⇒ nome visível.
 */
function cdf_product_choice_attributes( WC_Product $product ): array {
	if ( ! $product->is_type( 'variable' ) ) {
		return array();
	}
	$out = array();
	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_variation() || cdf_is_size_taxonomy( $attribute->get_name() ) ) {
			continue;
		}
		$key     = sanitize_title( $attribute->get_name() );
		$options = array();
		if ( $attribute->is_taxonomy() ) {
			foreach ( wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'all' ) ) as $term ) {
				$options[ $term->slug ] = $term->name;
			}
		} else {
			foreach ( $attribute->get_options() as $option ) {
				$options[ $option ] = $option;
			}
		}
		if ( $options ) {
			$out[] = array(
				'field'    => 'attribute_' . $key,
				'label'    => wc_attribute_label( $attribute->get_name(), $product ),
				'taxonomy' => $attribute->is_taxonomy() ? $attribute->get_name() : '',
				'options'  => $options,
			);
		}
	}
	return $out;
}

/**
 * Na loja, os tamanhos deixam de ser escolhidos na ficha (só aparecem nas especificações): num produto
 * variável que também varia por cor, os atributos de tamanho são tratados como informativos, por isso o
 * cliente escolhe só a cor. Se o produto só variar por tamanho, o tamanho continua a ser pedido (senão não
 * se poderia comprar).
 */
/**
 * O produto varia por tamanho e também por outra coisa (cor…)? Então, na loja, o tamanho não se escolhe.
 *
 * @param array $attributes Atributos tal como estão guardados.
 */
function cdf_size_choice_hidden( array $attributes ): bool {
	$has_other = false;
	$has_size  = false;
	foreach ( $attributes as $attribute ) {
		if ( $attribute instanceof WC_Product_Attribute && $attribute->get_variation() ) {
			if ( cdf_is_size_taxonomy( $attribute->get_name() ) ) {
				$has_size = true;
			} else {
				$has_other = true;
			}
		}
	}
	return $has_size && $has_other;
}

add_filter(
	'woocommerce_product_get_attributes',
	static function ( $attributes, $product ) {
		if ( ! is_array( $attributes ) || ! $product instanceof WC_Product_Variable || cdf_is_backoffice_request() || ! cdf_size_choice_hidden( $attributes ) ) {
			return $attributes;
		}
		foreach ( $attributes as $key => $attribute ) {
			if ( $attribute instanceof WC_Product_Attribute && $attribute->get_variation() && cdf_is_size_taxonomy( $attribute->get_name() ) ) {
				$copy = clone $attribute;
				$copy->set_variation( false );
				$attributes[ $key ] = $copy;
			}
		}
		return $attributes;
	},
	10,
	2
);

/**
 * Nesses produtos o WooCommerce junta cor e tamanho ao nome da variação («T-shirt - Preto, S»), e o tamanho
 * não foi escolhido pelo cliente. Na loja, carrinho e encomendas fica o nome do produto; a cor vem à parte.
 */
add_filter(
	'woocommerce_product_variation_get_name',
	static function ( $name, $variation ) {
		if ( cdf_is_backoffice_request() || ! $variation instanceof WC_Product_Variation ) {
			return $name;
		}
		$parent_id = $variation->get_parent_id();
		$raw       = $parent_id ? get_post_meta( $parent_id, '_product_attributes', true ) : array();
		if ( ! is_array( $raw ) ) {
			return $name;
		}
		$has_size  = false;
		$has_other = false;
		foreach ( $raw as $key => $data ) {
			if ( empty( $data['is_variation'] ) ) {
				continue;
			}
			if ( cdf_is_size_taxonomy( (string) ( $data['name'] ?? $key ) ) ) {
				$has_size = true;
			} else {
				$has_other = true;
			}
		}
		return ( $has_size && $has_other ) ? (string) get_post_field( 'post_title', $parent_id, 'raw' ) : $name;
	},
	10,
	2
);

/**
 * Na loja, carrinho e emails ao cliente: «Tamanho» em vez de «Tamanho: Calçado EU».
 */
add_filter(
	'woocommerce_attribute_label',
	static function ( string $label, string $name ) {
		// No backoffice (incluindo os pedidos AJAX do editor de produtos) cada grupo mantém o nome completo,
		// senão os 8 atributos de tamanho aparecem todos como «Tamanho» e parecem repetidos.
		if ( cdf_is_backoffice_request() ) {
			return $label;
		}
		$taxonomy = str_starts_with( $name, 'pa_' ) ? $name : 'pa_' . $name;
		return cdf_is_size_taxonomy( $taxonomy ) ? __( 'Tamanho', 'cdf-core' ) : $label;
	},
	10,
	2
);
