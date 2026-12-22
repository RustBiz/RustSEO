<?php
namespace RustSEO\Addons;

use RustSEO\Core\{Context, Module};
use RustSEO\Indexables\Repository;
use RustSEO\Schema\Owner;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce: one clean product schema, prices on share cards, and
 * %%price%%, %%sku%% and %%brand%% tags.
 *
 * WooCommerce already writes product schema, with prices and stock that are
 * right at that moment. We build on it instead of replacing it.
 */
class Woo extends Module {

	private static function active() {
		return function_exists( 'WC' );
	}

	private static function product( $post ) {
		return self::active() && $post && 'product' === $post->post_type ? wc_get_product( $post->ID ) : null;
	}

	private static function brand( $product ) {
		foreach ( array( 'product_brand', 'pa_brand' ) as $tax ) {
			$terms = taxonomy_exists( $tax ) ? get_the_terms( $product->get_id(), $tax ) : false;
			if ( is_array( $terms ) && $terms ) {
				return html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		return '';
	}

	public function hooks() {
		add_filter( 'rustseo_variable_labels', static fn( $l ) => $l + array( 'price' => __( 'Product price', 'rustseo' ), 'sku' => __( 'Product SKU', 'rustseo' ), 'brand' => __( 'Product brand', 'rustseo' ) ) );
		add_filter( 'rustseo_variables', array( $this, 'variables' ), 10, 2 );
		// Price and stock can change without the post being saved.
		foreach ( array( 'woocommerce_update_product', 'woocommerce_product_set_stock_status' ) as $hook ) {
			add_action( $hook, static fn( $id ) => Repository::forget( 'post', $id ) );
		}
	}

	public function front_hooks() {
		add_filter( 'woocommerce_structured_data_product', array( $this, 'schema' ), 20, 2 );
		// Our graph already has the site and the breadcrumbs.
		add_filter( 'woocommerce_structured_data_type_for_page', static fn( $types ) => array_diff( $types, array( 'website', 'breadcrumblist' ) ), 20 );
		add_action( 'wp_head', array( $this, 'share_tags' ), 4 );
		add_filter( 'rustseo_og_tags', array( $this, 'og_type' ), 10, 2 );
	}

	public function schema( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $markup || ! is_singular( 'product' ) ) {
			return $markup;
		}
		$url                        = get_permalink( $product->get_id() );
		$markup['mainEntityOfPage'] = array( '@id' => $url . '#webpage' );
		$brand                      = self::brand( $product );
		if ( $brand && empty( $markup['brand'] ) ) {
			$markup['brand'] = array( '@type' => 'Brand', 'name' => $brand );
		}
		// Point every offer's seller at the organization in our graph.
		foreach ( $markup['offers'] ?? array() as $i => $offer ) {
			if ( is_array( $offer ) && isset( $offer['seller'] ) ) {
				$markup['offers'][ $i ]['seller'] = array( '@id' => Owner::id() );
			}
		}
		return $markup;
	}

	public function og_type( $tags, Context $ctx ) {
		if ( 'post' === $ctx->kind && self::product( $ctx->object ) ) {
			$tags['og:type'] = 'product';
		}
		return $tags;
	}

	/** Printed fresh on each view, never stored, so a sale price is never out of date. */
	public function share_tags() {
		$product = is_singular( 'product' ) ? self::product( get_queried_object() ) : null;
		if ( ! $product || '' === (string) $product->get_price() ) {
			return;
		}
		$price = wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() );
		$stock = $product->is_in_stock() ? ( $product->is_on_backorder() ? 'backorder' : 'in stock' ) : 'out of stock';
		$tags  = array(
			array( 'property', 'product:price:amount', $price ),
			array( 'property', 'product:price:currency', get_woocommerce_currency() ),
			array( 'property', 'product:availability', $stock ),
			array( 'property', 'product:brand', self::brand( $product ) ),
			array( 'property', 'product:retailer_item_id', $product->get_sku() ),
			array( 'name', 'twitter:label1', __( 'Price', 'rustseo' ) ),
			array( 'name', 'twitter:data1', html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' ) ),
			array( 'name', 'twitter:label2', __( 'Availability', 'rustseo' ) ),
			array( 'name', 'twitter:data2', $product->is_in_stock() ? __( 'In stock', 'rustseo' ) : __( 'Out of stock', 'rustseo' ) ),
		);
		foreach ( $tags as $tag ) {
			if ( '' !== (string) $tag[2] ) {
				printf( "<meta %s=\"%s\" content=\"%s\">\n", esc_attr( $tag[0] ), esc_attr( $tag[1] ), esc_attr( $tag[2] ) );
			}
		}
	}

	public function variables( $values, $context ) {
		$product = self::product( $context['post'] ?? null );
		if ( $product ) {
			$values['price'] = static fn() => html_entity_decode( wp_strip_all_tags( wc_price( wc_get_price_to_display( $product ) ) ), ENT_QUOTES, 'UTF-8' );
			$values['sku']   = static fn() => $product->get_sku();
			$values['brand'] = static fn() => self::brand( $product );
		}
		return $values;
	}
}
