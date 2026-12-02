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
add_filter( 'woocommerce_admin_terms_metabox_datalimit', static fn() => 500 );

/**
 * Atualização única dos tamanhos já criados (02/12/2026): ficam só XXS/XXL — sai o 2XS e o 2XL das letras
 * (se nenhum produto os usar) e o 2XL das luvas passa a XXL. Corre uma vez no primeiro pedido ao wp-admin,
 * para que basta substituir o plugin no servidor.
 */
add_action(
	'admin_init',
	static function () {
		if ( get_option( 'cdf_sizes_rev' ) >= 2 || ! taxonomy_exists( 'pa_tamanho' ) ) {
			return;
		}
		foreach ( array( '2xs', '2xl' ) as $slug ) {
			$term = get_term_by( 'slug', $slug, 'pa_tamanho' );
			if ( $term && 0 === (int) $term->count ) {
				wp_delete_term( $term->term_id, 'pa_tamanho' );
			}
		}
		if ( taxonomy_exists( 'pa_tamanho-luvas' ) && ! get_term_by( 'slug', 'xxl', 'pa_tamanho-luvas' ) ) {
			$term = get_term_by( 'slug', '2xl', 'pa_tamanho-luvas' );
			if ( $term ) {
				wp_update_term( $term->term_id, 'pa_tamanho-luvas', array( 'name' => 'XXL', 'slug' => 'xxl' ) );
			}
		}
		update_option( 'cdf_sizes_rev', 2, false );
	}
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
