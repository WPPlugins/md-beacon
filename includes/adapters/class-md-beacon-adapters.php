<?php
/**
 * Content adapters for builders, catalogs, and SEO plugins.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapter registry.
 */
class Adapters {
	/**
	 * Enrich extracted HTML or fallback content for a post.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $html Current HTML.
	 * @param bool     $used_rendered Whether rendered HTML was used.
	 * @return string
	 */
	public static function enrich_html( $post, $html, $used_rendered ) {
		$extra = '';

		if ( ! $used_rendered ) {
			$extra .= self::elementor_fallback( $post );
			$extra .= self::acf_public_fallback( $post );
		}

		$extra .= self::woocommerce_public_details( $post, $html );
		$extra .= self::catalog_public_details( $post );

		$html = $html . $extra;

		/**
		 * Filter extracted HTML before Markdown conversion.
		 *
		 * @param string   $html HTML.
		 * @param \WP_Post $post Post.
		 */
		return (string) apply_filters( 'md_beacon_extracted_html', $html, $post );
	}

	/**
	 * SEO title and description.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	public static function seo_fields( $post ) {
		$title = get_the_title( $post );
		$desc  = has_excerpt( $post ) ? $post->post_excerpt : '';

		$rank_math_title = get_post_meta( $post->ID, 'rank_math_title', true );
		$rank_math_desc  = get_post_meta( $post->ID, 'rank_math_description', true );
		if ( is_string( $rank_math_title ) && '' !== $rank_math_title ) {
			$title = wp_strip_all_tags( $rank_math_title );
		}
		if ( is_string( $rank_math_desc ) && '' !== $rank_math_desc ) {
			$desc = wp_strip_all_tags( $rank_math_desc );
		}

		$yoast_title = get_post_meta( $post->ID, '_yoast_wpseo_title', true );
		$yoast_desc  = get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true );
		if ( '' === $rank_math_title && is_string( $yoast_title ) && '' !== $yoast_title ) {
			$title = wp_strip_all_tags( $yoast_title );
		}
		if ( '' === $rank_math_desc && is_string( $yoast_desc ) && '' !== $yoast_desc ) {
			$desc = wp_strip_all_tags( $yoast_desc );
		}

		/**
		 * Filter SEO fields used in Markdown.
		 *
		 * @param array    $fields Fields.
		 * @param \WP_Post $post   Post.
		 */
		return apply_filters(
			'md_beacon_seo_fields',
			array(
				'title'       => $title,
				'description' => $desc,
			),
			$post
		);
	}

	/**
	 * Elementor text fallback when rendered HTML is unavailable.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function elementor_fallback( $post ) {
		$raw = get_post_meta( $post->ID, '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return '';
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$texts = array();
		self::collect_elementor_text( $data, $texts );
		if ( empty( $texts ) ) {
			return '';
		}
		$html = '';
		foreach ( $texts as $text ) {
			$html .= '<p>' . esc_html( $text ) . '</p>';
		}
		return $html;
	}

	/**
	 * Recursively collect public Elementor text.
	 *
	 * @param array $nodes Nodes.
	 * @param array $texts Collected text.
	 * @return void
	 */
	private static function collect_elementor_text( $nodes, &$texts ) {
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if ( ! empty( $node['settings'] ) && is_array( $node['settings'] ) ) {
				foreach ( array( 'title', 'editor', 'text', 'description', 'heading_title', 'blockquote_content', 'html' ) as $key ) {
					if ( ! empty( $node['settings'][ $key ] ) && is_string( $node['settings'][ $key ] ) ) {
						$value = trim( wp_strip_all_tags( $node['settings'][ $key ] ) );
						if ( '' !== $value ) {
							$texts[] = $value;
						}
					}
				}
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				self::collect_elementor_text( $node['elements'], $texts );
			}
		}
	}

	/**
	 * Include only explicitly allowed public ACF fields.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function acf_public_fallback( $post ) {
		if ( ! function_exists( 'get_fields' ) ) {
			return '';
		}

		/**
		 * Allow developers to name public ACF fields that should be included when rendered HTML is unavailable.
		 *
		 * @param array    $fields Field names.
		 * @param \WP_Post $post   Post.
		 */
		$allowed = apply_filters( 'md_beacon_acf_public_fields', array(), $post );
		if ( empty( $allowed ) || ! is_array( $allowed ) ) {
			return '';
		}

		$html = '';
		foreach ( $allowed as $field_name ) {
			$field_name = sanitize_key( $field_name );
			if ( '' === $field_name || ! function_exists( 'get_field' ) ) {
				continue;
			}
			$value = get_field( $field_name, $post->ID );
			if ( is_string( $value ) && '' !== trim( wp_strip_all_tags( $value ) ) ) {
				$html .= '<h2>' . esc_html( $field_name ) . '</h2><p>' . esc_html( wp_strip_all_tags( $value ) ) . '</p>';
			}
		}
		return $html;
	}

	/**
	 * Public WooCommerce product details.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function woocommerce_public_details( $post, $html = '' ) {
		if ( 'product' !== $post->post_type || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return '';
		}
		$sku = (string) $product->get_sku();
		if ( '' !== $sku && false !== stripos( wp_strip_all_tags( (string) $html ), $sku ) ) {
			return '';
		}

		$rows = array();
		if ( $product->get_sku() ) {
			$rows[] = array( __( 'SKU', 'md-beacon' ), $product->get_sku() );
		}
		$price = $product->get_price();
		if ( '' !== $price && null !== $price ) {
			$rows[] = array( __( 'Price', 'md-beacon' ), wp_strip_all_tags( wc_price( $price ) ) );
		}
		$rows[] = array( __( 'Availability', 'md-beacon' ), $product->is_in_stock() ? __( 'In stock', 'md-beacon' ) : __( 'Out of stock', 'md-beacon' ) );

		$attributes = $product->get_attributes();
		if ( is_array( $attributes ) ) {
			foreach ( $attributes as $attribute ) {
				if ( is_object( $attribute ) && method_exists( $attribute, 'get_visible' ) && $attribute->get_visible() ) {
					$label = wc_attribute_label( $attribute->get_name() );
					$value = $product->get_attribute( $attribute->get_name() );
					if ( $value ) {
						$rows[] = array( $label, $value );
					}
				}
			}
		}

		return self::rows_to_table( __( 'Product details', 'md-beacon' ), $rows );
	}

	/**
	 * Public Catazilo or Products Hub details when those APIs exist.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function catalog_public_details( $post ) {
		$rows = array();

		if ( function_exists( 'catazilo_post_type' ) && catazilo_post_type() === $post->post_type ) {
			$rows = self::catalog_terms( $post->ID, 'catazilo_taxonomy' );
		} elseif ( function_exists( 'productshub_post_type' ) && productshub_post_type() === $post->post_type ) {
			$rows = self::catalog_terms( $post->ID, 'productshub_taxonomy' );
		}

		if ( empty( $rows ) ) {
			return '';
		}
		return self::rows_to_table( __( 'Catalog details', 'md-beacon' ), $rows );
	}

	/**
	 * Collect public taxonomy terms through a catalog helper.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $helper  Function name.
	 * @return array
	 */
	private static function catalog_terms( $post_id, $helper ) {
		$rows = array();
		if ( ! function_exists( $helper ) ) {
			return $rows;
		}
		foreach ( array( 'category', 'brand', 'tag' ) as $name ) {
			$taxonomy = call_user_func( $helper, $name );
			if ( ! $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $post_id, $taxonomy );
			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				continue;
			}
			$labels = array();
			foreach ( $terms as $term ) {
				$labels[] = $term->name;
			}
			$rows[] = array( ucfirst( $name ), implode( ', ', $labels ) );
		}
		return $rows;
	}

	/**
	 * Convert rows to an HTML table.
	 *
	 * @param string $heading Heading.
	 * @param array  $rows    Rows.
	 * @return string
	 */
	private static function rows_to_table( $heading, $rows ) {
		if ( empty( $rows ) ) {
			return '';
		}
		$html = '<h2>' . esc_html( $heading ) . '</h2><table><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr><th>' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		return $html;
	}
}
