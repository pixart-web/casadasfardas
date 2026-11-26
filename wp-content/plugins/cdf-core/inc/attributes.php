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
 * Na loja, carrinho e emails ao cliente: «Tamanho» em vez de «Tamanho: Calçado EU».
 */
add_filter(
	'woocommerce_attribute_label',
	static function ( string $label, string $name ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $label;
		}
		$taxonomy = str_starts_with( $name, 'pa_' ) ? $name : 'pa_' . $name;
		return cdf_is_size_taxonomy( $taxonomy ) ? __( 'Tamanho', 'cdf-core' ) : $label;
	},
	10,
	2
);
