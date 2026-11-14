<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class VARGAL_Compatible_Bulky {
	protected static $settings;
	public static $cache = array();

	public function __construct() {
		self::$settings = VARGAL_DATA::get_instance();
		if ( ! self::$settings->get_params( 'enable' ) ) {
			return;
		}
		add_filter( 'bulky_get_product_data', array( $this, 'get_product_data' ), 10, 3 );
		add_filter( 'vi_wbe_set_cell_depend', array( $this, 'set_cell_depend' ), 10, 1 );
		add_action( 'bulky_parse_product_data_to_save', [ $this, 'save_vargal_data' ], 10, 3 );
		add_filter( 'bulky_image_storage', [ $this, 'bulky_image_storage' ], 15, 1 );
	}

	public function bulky_image_storage( $img_storage ) {
		if ( ! is_array( $img_storage ) ) {
			$img_storage = array();
		}
		if ( ! isset( self::$cache['img_storage'] ) ) {
			self::$cache['img_storage'] = array();
		}
		$image_ids = array_unique(
			array_filter(
				array_map(
					'absint',
					array_merge(
						array_keys( $img_storage ),
						(array) self::$cache['img_storage']
					)
				)
			)
		);
		foreach ( $image_ids as $image_id ) {
			if ( ! $image_id || ( ! empty( $img_storage[ $image_id ] ) ) ) {
				continue;
			}
			if ( wp_attachment_is_image( $image_id ) ) {
				$img_storage[ $image_id ] = wp_get_attachment_image_url( $image_id );
			} else {
				$img_storage[ $image_id ] = wp_get_attachment_url( $image_id );
			}
		}
		$img_storage = apply_filters( 'vargal_bulky_image_storage', $img_storage, $image_ids );
		do_action( 'vargal_bulky_image_storage_enriched', $img_storage, $image_ids );

		return $img_storage;
	}

	public function save_vargal_data( \WC_Product $product, $type, $value ) {
		if ( ! $product || ! $product->is_type( 'variation' ) || $type !== 'gallery' ) {
			return;
		}
		$product->set_gallery_image_ids( '' );
		$gallery = VARGAL_DATA::sanitize_gallery_ids( $value );
		$gallery = apply_filters( 'vargal_bulky_save_gallery_ids', $gallery, $product, $type, $value );
		if ( ! empty( $gallery ) ) {
			$product->update_meta_data( 'vargal_params', $gallery );
		} else {
			$product->delete_meta_data( 'vargal_params' );
		}
		$product->save();
		do_action( 'vargal_bulky_gallery_saved', $product, $gallery, $type );
	}

	public function set_cell_depend( $result ) {
		if ( ! wp_script_is( 'vargal-bulky-edit' ) ) {
			self::$settings::enqueue_style(
				array( 'vargal-admin-product', 'villatheme-show-message' ),
				array( 'admin-product', 'villatheme-show-message' )
			);
			self::$settings::enqueue_script( [ 'vargal-bulky-edit', 'villatheme-show-message' ], [ 'bulky-edit', 'villatheme-show-message' ] );
			$arg = [
				'duplicate_img_mes' => __( 'This file is selected before.', 'vargal-additional-variation-gallery-for-woo' ),
				'invalid_type_mes'  => __( 'Please select only images or videos to set the gallery.', 'vargal-additional-variation-gallery-for-woo' ),
				'invalid_video_mes' => __( 'Please select only videos in MP4 or WebM format.', 'vargal-additional-variation-gallery-for-woo' ),
			];
			wp_localize_script( 'vargal-bulky-edit', 'vargal_params', $arg );
		}
		if ( ! isset( $result['variation'] ) || ! is_array( $result['variation'] ) ) {
			return $result;
		}
		$index = array_search( 'gallery', $result['variation'] );
		if ( $index !== false ) {
			unset( $result['variation'][ $index ] );
			$result['variation'] = array_values( $result['variation'] );
		}

		return $result;
	}

	public function get_product_data( $result, \WC_Product $product, $fields ) {
		if ( ! $product || ! $product->is_type( 'variation' ) || ! in_array( 'gallery', $fields, true ) ) {
			return $result;
		}
		$image_ids = $product->get_meta( 'vargal_params' );
		if ( ! empty( $image_ids ) && is_array( $image_ids ) ) {
			$index            = array_search( 'gallery', $fields, true );
			$result[ $index ] = $image_ids;
			if ( ! isset( self::$cache['img_storage'] ) ) {
				self::$cache['img_storage'] = array();
			}
			self::$cache['img_storage'] = array_values(
				array_unique(
					array_merge(
						self::$cache['img_storage'],
						array_map( 'absint', $image_ids )
					)
				)
			);
		}
		$result = apply_filters( 'vargal_bulky_get_product_data', $result, $product, $fields );
		do_action( 'vargal_bulky_product_data_loaded', $result, $product, $fields );

		return $result;
	}
}
