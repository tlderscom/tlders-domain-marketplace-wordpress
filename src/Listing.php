<?php
namespace TLDers\Marketplace;

use TLDers\Core\Domain;
use TLDers\Core\Fields;
use TLDers\Core\Http;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Listings (domains for sale) and offers.
 */
final class Listing {

	public const CPT       = 'tlders_listing';
	public const OFFER_CPT = 'tlders_offer';
	public const TAX       = 'tlders_listing_cat';
	public const PREFIX    = '_tlders_mk_';

	public static function statuses(): array {
		return array(
			'available' => __( 'Available', 'tlders-domain-marketplace' ),
			'pending'   => __( 'Sale pending', 'tlders-domain-marketplace' ),
			'sold'      => __( 'Sold', 'tlders-domain-marketplace' ),
		);
	}

	public static function fields(): array {
		return array(
			'price'          => array( 'type' => 'number', 'label' => __( 'Buy-now price', 'tlders-domain-marketplace' ), 'help' => __( 'Empty = offers only.', 'tlders-domain-marketplace' ) ),
			'min_offer'      => array( 'type' => 'number', 'label' => __( 'Minimum offer', 'tlders-domain-marketplace' ), 'help' => __( 'Offers below this are rejected. Empty = any amount.', 'tlders-domain-marketplace' ) ),
			'currency'       => array( 'type' => 'string', 'label' => __( 'Currency', 'tlders-domain-marketplace' ), 'help' => __( 'ISO code. Empty = site default.', 'tlders-domain-marketplace' ) ),
			'accept_offers'  => array( 'type' => 'select', 'label' => __( 'Accept offers', 'tlders-domain-marketplace' ), 'options' => array( 'yes' => __( 'Yes', 'tlders-domain-marketplace' ), 'no' => __( 'No', 'tlders-domain-marketplace' ) ), 'default' => 'yes' ),
			'buy_url'        => array( 'type' => 'url', 'label' => __( 'Buy-now checkout URL', 'tlders-domain-marketplace' ), 'help' => __( 'Escrow.com, Dan, Afternic, Sedo… Empty = the button opens the offer form at the asking price.', 'tlders-domain-marketplace' ) ),
			'status'         => array( 'type' => 'select', 'label' => __( 'Status', 'tlders-domain-marketplace' ), 'options' => self::statuses(), 'default' => 'available' ),
			'registered'     => array( 'type' => 'integer', 'label' => __( 'Registered (year)', 'tlders-domain-marketplace' ) ),
			'seller_name'    => array( 'type' => 'string', 'label' => __( 'Seller name', 'tlders-domain-marketplace' ), 'public' => false ),
			'seller_email'   => array( 'type' => 'email', 'label' => __( 'Seller email', 'tlders-domain-marketplace' ), 'public' => false, 'help' => __( 'Gets a copy of every offer. Never shown publicly.', 'tlders-domain-marketplace' ) ),
		);
	}

	public static function offer_fields(): array {
		return array(
			'name'    => array( 'type' => 'string', 'label' => __( 'Name', 'tlders-domain-marketplace' ), 'public' => false ),
			'email'   => array( 'type' => 'email', 'label' => __( 'Email', 'tlders-domain-marketplace' ), 'public' => false ),
			'amount'  => array( 'type' => 'number', 'label' => __( 'Amount', 'tlders-domain-marketplace' ), 'public' => false ),
			'currency' => array( 'type' => 'string', 'label' => __( 'Currency', 'tlders-domain-marketplace' ), 'public' => false ),
			'message' => array( 'type' => 'textarea', 'label' => __( 'Message', 'tlders-domain-marketplace' ), 'public' => false ),
			'status'  => array( 'type' => 'select', 'label' => __( 'Status', 'tlders-domain-marketplace' ), 'public' => false, 'options' => array( 'new' => __( 'New', 'tlders-domain-marketplace' ), 'countered' => __( 'Countered', 'tlders-domain-marketplace' ), 'accepted' => __( 'Accepted', 'tlders-domain-marketplace' ), 'declined' => __( 'Declined', 'tlders-domain-marketplace' ) ), 'default' => 'new' ),
		);
	}

	/** @param int|WP_Post $post */
	public static function get( $post, string $currency = 'USD' ): ?array {
		$post = get_post( $post );
		if ( ! $post || self::CPT !== $post->post_type ) {
			return null;
		}
		$d = array(
			'id'       => $post->ID,
			'domain'   => $post->post_title,
			'unicode'  => Domain::to_unicode( $post->post_title ),
			'url'      => get_permalink( $post ),
			'excerpt'  => has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 24 ),
			'logo'     => get_the_post_thumbnail_url( $post, 'medium' ) ?: '',
			'date'     => get_post_time( 'U', true, $post ),
			'cats'     => wp_get_post_terms( $post->ID, self::TAX, array( 'fields' => 'slugs' ) ),
			'verified' => (bool) get_post_meta( $post->ID, self::PREFIX . 'verified', true ),
		) + Fields::values( $post->ID, self::PREFIX, self::fields() );

		$d['currency']      = strtoupper( (string) $d['currency'] ) ?: $currency;
		$d['status']        = $d['status'] ?: 'available';
		$d['accept_offers'] = 'no' !== $d['accept_offers'] && 'sold' !== $d['status'];
		$label              = substr( $d['domain'], 0, (int) strrpos( $d['domain'], '.' ) );
		$d['length']        = mb_strlen( Domain::to_unicode( $label ) );
		$d['tld']           = substr( $d['domain'], strrpos( $d['domain'], '.' ) + 1 );
		return $d;
	}

	/** Random token a seller publishes as a DNS TXT record to prove ownership. */
	public static function verification_token( int $id ): string {
		$token = (string) get_post_meta( $id, self::PREFIX . 'verify_token', true );
		if ( '' === $token ) {
			$token = 'tlders-verify=' . wp_generate_password( 24, false );
			update_post_meta( $id, self::PREFIX . 'verify_token', $token );
		}
		return $token;
	}

	/** TXT records of a domain: system resolver first, Google DNS-over-HTTPS as fallback. */
	public static function txt_records( string $domain ): array {
		$records = array();
		foreach ( (array) @dns_get_record( $domain, DNS_TXT ) as $rr ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( isset( $rr['txt'] ) ) {
				$records[] = (string) $rr['txt'];
			}
		}
		if ( ! $records ) {
			$doh = Http::get_json( 'https://dns.google/resolve?type=TXT&name=' . rawurlencode( $domain ), 0, array(), array( 'Answer' ) );
			if ( ! is_wp_error( $doh ) ) {
				foreach ( (array) ( $doh['Answer'] ?? array() ) as $a ) {
					if ( 16 === (int) ( $a['type'] ?? 0 ) ) {
						$records[] = trim( str_replace( '" "', '', (string) $a['data'] ), '"' );
					}
				}
			}
		}
		return $records;
	}

	public static function verify( int $id ): bool {
		$post  = get_post( $id );
		$token = self::verification_token( $id );
		$ok    = $post && in_array( $token, self::txt_records( $post->post_title ), true );
		if ( $ok ) {
			update_post_meta( $id, self::PREFIX . 'verified', gmdate( 'Y-m-d' ) );
		}
		return $ok;
	}

	public static function offers( int $listing_id ): array {
		return get_posts( array( 'post_type' => self::OFFER_CPT, 'post_parent' => $listing_id, 'post_status' => 'private', 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC' ) );
	}
}
