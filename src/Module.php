<?php
namespace TLDers\Marketplace;

use TLDers\Core\Features;
use TLDers\Core\Domain;
use TLDers\Core\Fields;
use TLDers\Core\Format;
use TLDers\Core\Module as Base;
use TLDers\Core\Plugin;
use TLDers\Core\RateLimiter;
use WP_Error;
use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Module extends Base {

	public function slug(): string {
		return 'marketplace';
	}

	public function name(): string {
		return 'TLDers Domain Marketplace';
	}

	public function version(): string {
		return '0.2.3';
	}

	public function description(): string {
		return __( 'Buy, sell and list domain names with offers and seller submissions.', 'tlders-domain-marketplace' );
	}

	public function shortcodes(): array {
		return array( 'tlders_marketplace', 'tlders_submit_domain' );
	}

	protected function menu_title(): string {
		return __( 'Marketplace Settings', 'tlders-domain-marketplace' );
	}

	public function free_features(): array {
		return array(
			__( 'Listings with buy-now prices, offers, categories and sold status', 'tlders-domain-marketplace' ),
			__( 'Offer form with email to you, the seller and the buyer', 'tlders-domain-marketplace' ),
			__( 'Seller submissions with moderation', 'tlders-domain-marketplace' ),
			__( 'DNS ownership verification and spam protection without CAPTCHAs', 'tlders-domain-marketplace' ),
		);
	}

	public function pro_features(): array {
		return array(
			'market.dashboard' => array( 'label' => __( 'Seller dashboard', 'tlders-domain-marketplace' ), 'description' => __( 'Sellers sign in with an emailed link to see their listings, views and offers on the front end.', 'tlders-domain-marketplace' ) ),
			'market.counter' => array( 'label' => __( 'Counter-offers and auto-decline', 'tlders-domain-marketplace' ), 'description' => __( 'Send counter-offers from the offer screen, and decline offers below a hidden floor automatically.', 'tlders-domain-marketplace' ) ),
			'market.csv' => array( 'label' => __( 'CSV import of listings', 'tlders-domain-marketplace' ), 'description' => __( 'Add or update many listings at once from a spreadsheet.', 'tlders-domain-marketplace' ) ),
			'market.stats' => array( 'label' => __( 'Listing statistics', 'tlders-domain-marketplace' ), 'description' => __( 'Views, offers and offer rate for every listing.', 'tlders-domain-marketplace' ) ),
			'market.commission' => array( 'label' => __( 'Commission records', 'tlders-domain-marketplace' ), 'description' => __( 'Record the sale price and your commission when a listing sells, with totals and CSV export.', 'tlders-domain-marketplace' ) ),
		);
	}

	public function settings_fields(): array {
		return array(
			'archive_slug' => array( 'type' => 'text', 'label' => __( 'URL slug', 'tlders-domain-marketplace' ), 'default' => 'domains-for-sale' ),
			'currency'     => array( 'type' => 'text', 'label' => __( 'Default currency', 'tlders-domain-marketplace' ), 'default' => 'USD' ),
			'notify_email' => array( 'type' => 'email', 'label' => __( 'Send offers and submissions to', 'tlders-domain-marketplace' ), 'default' => get_option( 'admin_email' ) ),
			'submissions'  => array( 'type' => 'checkbox', 'label' => __( 'Seller submissions', 'tlders-domain-marketplace' ), 'default' => true, 'description' => __( 'Allow [tlders_submit_domain]. Submitted listings wait for your review.', 'tlders-domain-marketplace' ) ),
			'buyer_copy'   => array( 'type' => 'checkbox', 'label' => __( 'Email buyers a confirmation', 'tlders-domain-marketplace' ), 'default' => true ),
			'offer_limit'  => array( 'type' => 'number', 'label' => __( 'Offers per visitor per hour', 'tlders-domain-marketplace' ), 'default' => 5, 'min' => 1 ),
			'buy_text'     => array( 'type' => 'text', 'label' => __( 'Buy button text', 'tlders-domain-marketplace' ), 'default' => __( 'Buy now', 'tlders-domain-marketplace' ) ),
			'offer_text'   => array( 'type' => 'text', 'label' => __( 'Offer button text', 'tlders-domain-marketplace' ), 'default' => __( 'Make an offer', 'tlders-domain-marketplace' ) ),
		);
	}

	protected function after_sanitize( array $clean ): array {
		$clean['archive_slug'] = sanitize_title( $clean['archive_slug'] ) ?: 'domains-for-sale';
		$clean['currency']     = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $clean['currency'] ) ) ?: 'USD';
		if ( $clean['archive_slug'] !== $this->setting( 'archive_slug' ) ) {
			update_option( 'tlders_flush_marketplace', 1 );
		}
		return $clean;
	}

	public function currency(): string {
		return (string) ( $this->setting( 'currency' ) ?: 'USD' );
	}

	protected function hooks(): void {
		add_filter( 'wp_insert_post_data', array( $this, 'normalize_title' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Listing::CPT, array( $this, 'listing_meta_boxes' ) );
		add_action( 'save_post_' . Listing::CPT, array( $this, 'save_listing' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Listing::OFFER_CPT, array( $this, 'offer_meta_box' ) );
		add_action( 'save_post_' . Listing::OFFER_CPT, array( $this, 'save_offer' ), 10, 2 );
		add_filter( 'manage_' . Listing::CPT . '_posts_columns', array( $this, 'listing_columns' ) );
		add_action( 'manage_' . Listing::CPT . '_posts_custom_column', array( $this, 'listing_column' ), 10, 2 );
		add_filter( 'manage_' . Listing::OFFER_CPT . '_posts_columns', array( $this, 'offer_columns' ) );
		add_action( 'manage_' . Listing::OFFER_CPT . '_posts_custom_column', array( $this, 'offer_column' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'single_content' ), 15 );
	}

	public function init(): void {
		$slug = (string) ( $this->setting( 'archive_slug' ) ?: 'domains-for-sale' );
		register_post_type(
			Listing::CPT,
			array(
				'labels'       => array(
					'name'          => __( 'Domains for Sale', 'tlders-domain-marketplace' ),
					'singular_name' => __( 'Domain Listing', 'tlders-domain-marketplace' ),
					'add_new_item'  => __( 'List a Domain', 'tlders-domain-marketplace' ),
					'edit_item'     => __( 'Edit Listing', 'tlders-domain-marketplace' ),
					'all_items'     => __( 'Domains for Sale', 'tlders-domain-marketplace' ),
					'featured_image'     => __( 'Logo', 'tlders-domain-marketplace' ),
					'set_featured_image' => __( 'Set logo', 'tlders-domain-marketplace' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'show_in_menu' => Plugin::MENU_SLUG,
				'has_archive'  => $slug,
				'rewrite'      => array( 'slug' => $slug, 'with_front' => false ),
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
			)
		);
		register_post_type(
			Listing::OFFER_CPT,
			array(
				'labels'          => array( 'name' => __( 'Offers', 'tlders-domain-marketplace' ), 'singular_name' => __( 'Offer', 'tlders-domain-marketplace' ), 'edit_item' => __( 'Offer', 'tlders-domain-marketplace' ), 'all_items' => __( 'Domain Offers', 'tlders-domain-marketplace' ) ),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => Plugin::MENU_SLUG,
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array( 'create_posts' => 'do_not_allow' ), // Offers come from buyers only.
				'map_meta_cap'    => true,
				'rewrite'         => false,
			)
		);
		register_taxonomy(
			Listing::TAX,
			Listing::CPT,
			array(
				'labels'            => array( 'name' => __( 'Domain Categories', 'tlders-domain-marketplace' ), 'singular_name' => __( 'Domain Category', 'tlders-domain-marketplace' ) ),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => $slug . '-category', 'with_front' => false ),
			)
		);
		Fields::register( Listing::CPT, Listing::PREFIX, Listing::fields() );
		Fields::register( Listing::OFFER_CPT, Listing::PREFIX, Listing::offer_fields() );

		if ( get_option( 'tlders_flush_marketplace' ) ) {
			flush_rewrite_rules( false );
			delete_option( 'tlders_flush_marketplace' );
		}
		add_shortcode( 'tlders_marketplace', array( $this, 'shortcode_grid' ) );
		add_shortcode( 'tlders_submit_domain', array( $this, 'shortcode_submit' ) );
		// TLDers Pro's seller dashboard. Without Pro the shortcode renders nothing (never raw text).
		add_shortcode( 'tlders_seller_dashboard', static fn( $atts ) => self::kses( (string) apply_filters( 'tlders_marketplace_dashboard_html', '', (array) $atts ) ) );
	}

	public function normalize_title( array $data, array $postarr ): array {
		if ( Listing::CPT === $data['post_type'] && '' !== $data['post_title'] ) {
			$d = Domain::normalize( wp_unslash( $data['post_title'] ), true );
			if ( ! is_wp_error( $d ) ) {
				$data['post_title'] = $d;
				$data['post_name']  = sanitize_title( $d );
			}
		}
		return $data;
	}

	/* ------------------------------------------------------------- Spam guard */

	/** Signed render-time token: rejects bots that post instantly or forge the field. */
	public static function form_token(): array {
		$t = (string) time();
		return array( 't' => $t, 'sig' => hash_hmac( 'sha256', $t, wp_salt( 'nonce' ) ) );
	}

	public static function check_human( array $p ): ?WP_Error {
		$t   = (string) ( $p['t'] ?? '' );
		$sig = (string) ( $p['sig'] ?? '' );
		$age = time() - (int) $t;
		$bad = new WP_Error( 'tlders_mk_spam', __( 'Your request could not be accepted. Please reload the page and try again.', 'tlders-domain-marketplace' ), array( 'status' => 400 ) );
		if ( '' !== trim( (string) ( $p['website'] ?? '' ) ) ) {
			return $bad; // Honeypot filled in.
		}
		if ( ! ctype_digit( $t ) || ! hash_equals( hash_hmac( 'sha256', $t, wp_salt( 'nonce' ) ), $sig ) ) {
			return $bad;
		}
		if ( $age < 3 || $age > WEEK_IN_SECONDS ) { // Pages may be cached for days.
			return $bad;
		}
		return null;
	}

	private function form_hidden(): string {
		$tok = self::form_token();
		return sprintf(
			'<input type="hidden" name="t" value="%s"><input type="hidden" name="sig" value="%s"><p class="tlders-mk__hp" aria-hidden="true"><label>%s <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>',
			esc_attr( $tok['t'] ),
			esc_attr( $tok['sig'] ),
			esc_html__( 'Leave this empty', 'tlders-domain-marketplace' )
		);
	}

	/* ------------------------------------------------------------------ REST */

	public function register_routes(): void {
		register_rest_route( Plugin::REST_NAMESPACE, '/marketplace/offer', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( $this, 'rest_offer' ) ) );
		register_rest_route( Plugin::REST_NAMESPACE, '/marketplace/submit', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( $this, 'rest_submit' ) ) );
	}

	public function rest_offer( WP_REST_Request $request ) {
		$p = (array) $request->get_json_params() + (array) $request->get_body_params();
		if ( $err = self::check_human( $p ) ) {
			return $err;
		}
		if ( ! RateLimiter::allow( 'mk-offer', (int) $this->setting( 'offer_limit' ), HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'tlders_mk_limit', __( 'You have sent several offers recently. Please try again later.', 'tlders-domain-marketplace' ), array( 'status' => 429 ) );
		}
		$listing = Listing::get( absint( $p['listing'] ?? 0 ), $this->currency() );
		if ( ! $listing || 'publish' !== get_post_status( $listing['id'] ) ) {
			return new WP_Error( 'tlders_mk_listing', __( 'This domain is no longer listed.', 'tlders-domain-marketplace' ), array( 'status' => 404 ) );
		}
		if ( ! $listing['accept_offers'] || 'available' !== $listing['status'] ) {
			return new WP_Error( 'tlders_mk_closed', __( 'This domain is not accepting offers right now.', 'tlders-domain-marketplace' ), array( 'status' => 409 ) );
		}

		$name    = mb_substr( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 0, 100 );
		$email   = sanitize_email( (string) ( $p['email'] ?? '' ) );
		$amount  = Fields::sanitize( array( 'type' => 'number' ), $p['amount'] ?? '' );
		$message = mb_substr( sanitize_textarea_field( (string) ( $p['message'] ?? '' ) ), 0, 2000 );

		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'tlders_mk_contact', __( 'Please enter your name and a valid email address.', 'tlders-domain-marketplace' ), array( 'status' => 400 ) );
		}
		if ( '' === $amount || $amount <= 0 ) {
			return new WP_Error( 'tlders_mk_amount', __( 'Please enter the amount you want to offer.', 'tlders-domain-marketplace' ), array( 'status' => 400 ) );
		}
		if ( '' !== $listing['min_offer'] && $amount < (float) $listing['min_offer'] ) {
			/* translators: %s price */
			return new WP_Error( 'tlders_mk_low', sprintf( __( 'The minimum offer for this domain is %s.', 'tlders-domain-marketplace' ), Format::price( $listing['min_offer'], $listing['currency'] ) ), array( 'status' => 400 ) );
		}

		$price    = Format::price( $amount, $listing['currency'] );
		$offer_id = wp_insert_post(
			array(
				'post_type'   => Listing::OFFER_CPT,
				'post_status' => 'private',
				'post_parent' => $listing['id'],
				/* translators: 1: price, 2: domain, 3: name */
				'post_title'  => sprintf( __( '%1$s for %2$s from %3$s', 'tlders-domain-marketplace' ), $price, $listing['domain'], $name ),
			),
			true
		);
		if ( is_wp_error( $offer_id ) ) {
			return new WP_Error( 'tlders_mk_save', __( 'Your offer could not be saved. Please try again.', 'tlders-domain-marketplace' ), array( 'status' => 500 ) );
		}
		foreach ( array( 'name' => $name, 'email' => $email, 'amount' => $amount, 'currency' => $listing['currency'], 'message' => $message, 'status' => 'new' ) as $k => $v ) {
			update_post_meta( $offer_id, Listing::PREFIX . $k, $v );
		}

		$body = sprintf(
			/* translators: 1: domain, 2: price, 3: name, 4: email, 5: message */
			__( "New offer for %1\$s\n\nAmount: %2\$s\nFrom: %3\$s <%4\$s>\n\n%5\$s", 'tlders-domain-marketplace' ),
			$listing['domain'],
			$price,
			$name,
			$email,
			$message
		);
		/* translators: 1: price, 2: domain */
		$subject = sprintf( __( 'New offer: %1$s for %2$s', 'tlders-domain-marketplace' ), $price, $listing['domain'] );
		// Only letters, digits and a few separators in the header display name.
		$headers = array( 'Reply-To: ' . trim( (string) preg_replace( "/[^\\p{L}\\p{N} .'-]/u", '', $name ) ) . ' <' . $email . '>' );
		$admin   = (string) $this->setting( 'notify_email' );
		if ( is_email( $admin ) ) {
			wp_mail( $admin, $subject, $body . "\n\n" . admin_url( 'post.php?action=edit&post=' . $offer_id ), $headers );
		}
		$seller = (string) get_post_meta( $listing['id'], Listing::PREFIX . 'seller_email', true );
		if ( is_email( $seller ) && strtolower( $seller ) !== strtolower( $admin ) ) {
			wp_mail( $seller, $subject, $body, $headers );
		}
		if ( $this->setting( 'buyer_copy' ) ) {
			wp_mail(
				$email,
				/* translators: %s domain */
				sprintf( __( 'We received your offer for %s', 'tlders-domain-marketplace' ), $listing['domain'] ),
				/* translators: 1: name, 2: price, 3: domain, 4: site */
				sprintf( __( "Hi %1\$s,\n\nThanks for your offer of %2\$s for %3\$s. The seller will get back to you by email.\n\n%4\$s", 'tlders-domain-marketplace' ), $name, $price, $listing['domain'], wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) )
			);
		}
		do_action( 'tlders_marketplace_offer', $offer_id, $listing );

		return array( 'ok' => true, 'message' => __( 'Thanks! Your offer was sent. The seller will reply by email.', 'tlders-domain-marketplace' ) );
	}

	public function rest_submit( WP_REST_Request $request ) {
		if ( ! $this->setting( 'submissions' ) ) {
			return new WP_Error( 'tlders_mk_off', __( 'Submissions are closed.', 'tlders-domain-marketplace' ), array( 'status' => 403 ) );
		}
		$p = (array) $request->get_json_params() + (array) $request->get_body_params();
		if ( $err = self::check_human( $p ) ) {
			return $err;
		}
		if ( ! RateLimiter::allow( 'mk-submit', 10, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'tlders_mk_limit', __( 'Too many submissions. Please try again later.', 'tlders-domain-marketplace' ), array( 'status' => 429 ) );
		}
		$domain = Domain::normalize( (string) ( $p['domain'] ?? '' ), true );
		if ( is_wp_error( $domain ) ) {
			return $domain;
		}
		$name  = mb_substr( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 0, 100 );
		$email = sanitize_email( (string) ( $p['email'] ?? '' ) );
		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'tlders_mk_contact', __( 'Please enter your name and a valid email address.', 'tlders-domain-marketplace' ), array( 'status' => 400 ) );
		}
		$existing = get_posts( array( 'post_type' => Listing::CPT, 'post_status' => array( 'publish', 'pending', 'draft' ), 'title' => $domain, 'numberposts' => 1, 'fields' => 'ids' ) );
		if ( $existing ) {
			return new WP_Error( 'tlders_mk_dupe', __( 'This domain is already listed or waiting for review.', 'tlders-domain-marketplace' ), array( 'status' => 409 ) );
		}

		$id = wp_insert_post(
			array(
				'post_type'    => Listing::CPT,
				'post_status'  => 'pending',
				'post_title'   => $domain,
				'post_content' => mb_substr( sanitize_textarea_field( (string) ( $p['description'] ?? '' ) ), 0, 3000 ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'tlders_mk_save', __( 'Your listing could not be saved. Please try again.', 'tlders-domain-marketplace' ), array( 'status' => 500 ) );
		}
		$fields = Listing::fields();
		foreach ( array( 'price' => $p['price'] ?? '', 'min_offer' => $p['min_offer'] ?? '', 'seller_name' => $name, 'seller_email' => $email ) as $k => $v ) {
			$v = Fields::sanitize( $fields[ $k ], $v );
			if ( '' !== $v ) {
				update_post_meta( $id, Listing::PREFIX . $k, $v );
			}
		}
		$token = Listing::verification_token( $id );

		$admin = (string) $this->setting( 'notify_email' );
		if ( is_email( $admin ) ) {
			/* translators: %s domain */
			wp_mail( $admin, sprintf( __( 'New domain submitted: %s', 'tlders-domain-marketplace' ), $domain ), sprintf( "%s <%s>\n\n%s", $name, $email, admin_url( 'post.php?action=edit&post=' . $id ) ), array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
		}
		wp_mail(
			$email,
			/* translators: %s domain */
			sprintf( __( 'Your listing for %s is waiting for review', 'tlders-domain-marketplace' ), $domain ),
			/* translators: 1: domain, 2: token */
			sprintf( __( "Thanks for listing %1\$s.\n\nTo show buyers a \"Verified owner\" badge, add this TXT record to the domain's DNS:\n\n%2\$s\n\nWe will review your listing shortly.", 'tlders-domain-marketplace' ), $domain, $token )
		);

		return array(
			'ok'      => true,
			'token'   => $token,
			'message' => __( 'Thanks! Your domain was submitted for review. We emailed you the next steps.', 'tlders-domain-marketplace' ),
		);
	}

	/* ------------------------------------------------------------- Admin UI */

	public function listing_meta_boxes( WP_Post $post ): void {
		add_meta_box( 'tlders_mk', __( 'Sale details', 'tlders-domain-marketplace' ), array( $this, 'render_listing_box' ), Listing::CPT, 'normal', 'high' );
		add_meta_box( 'tlders_mk_offers', __( 'Offers', 'tlders-domain-marketplace' ), array( $this, 'render_offers_box' ), Listing::CPT, 'normal', 'default' );
		add_meta_box( 'tlders_mk_verify', __( 'Ownership', 'tlders-domain-marketplace' ), array( $this, 'render_verify_box' ), Listing::CPT, 'side', 'default' );
	}

	public function render_listing_box( WP_Post $post ): void {
		wp_nonce_field( 'tlders_mk_save', 'tlders_mk_nonce' );
		Fields::render_table( $post->ID, Listing::PREFIX, Listing::fields(), 'tlders_mk' );
		/** Extra listing settings (TLDers Pro adds the auto-decline floor, sale and commission). */
		do_action( 'tlders_marketplace_listing_box', $post );
	}

	public function render_verify_box( WP_Post $post ): void {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the listing first.', 'tlders-domain-marketplace' ) . '</p>';
			return;
		}
		$verified = (string) get_post_meta( $post->ID, Listing::PREFIX . 'verified', true );
		if ( $verified ) {
			/* translators: %s date */
			echo '<p style="color:#00a32a">✔ ' . esc_html( sprintf( __( 'Owner verified on %s', 'tlders-domain-marketplace' ), $verified ) ) . '</p>';
		}
		echo '<p>' . esc_html__( 'TXT record for the domain:', 'tlders-domain-marketplace' ) . '</p><p><code style="word-break:break-all">' . esc_html( Listing::verification_token( $post->ID ) ) . '</code></p>';
		echo '<label><input type="checkbox" name="tlders_mk_verify" value="1"> ' . esc_html__( 'Check DNS when I save', 'tlders-domain-marketplace' ) . '</label>';
		if ( $verified ) {
			echo '<br><label><input type="checkbox" name="tlders_mk_unverify" value="1"> ' . esc_html__( 'Remove verified badge', 'tlders-domain-marketplace' ) . '</label>';
		}
	}

	public function render_offers_box( WP_Post $post ): void {
		$offers = Listing::offers( $post->ID );
		if ( ! $offers ) {
			echo '<p>' . esc_html__( 'No offers yet.', 'tlders-domain-marketplace' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Amount', 'tlders-domain-marketplace' ) . '</th><th>' . esc_html__( 'From', 'tlders-domain-marketplace' ) . '</th><th>' . esc_html__( 'Status', 'tlders-domain-marketplace' ) . '</th><th>' . esc_html__( 'Date', 'tlders-domain-marketplace' ) . '</th></tr></thead><tbody>';
		foreach ( $offers as $o ) {
			$v = Fields::values( $o->ID, Listing::PREFIX, Listing::offer_fields(), true );
			printf(
				'<tr><td><a href="%s"><strong>%s</strong></a></td><td>%s &lt;%s&gt;</td><td>%s</td><td>%s</td></tr>',
				esc_url( (string) get_edit_post_link( $o ) ),
				esc_html( Format::price( $v['amount'], (string) $v['currency'] ) ),
				esc_html( (string) $v['name'] ),
				esc_html( (string) $v['email'] ),
				esc_html( Listing::offer_fields()['status']['options'][ $v['status'] ] ?? $v['status'] ),
				esc_html( get_the_date( '', $o ) )
			);
		}
		echo '</tbody></table>';
	}

	public function save_listing( int $post_id, WP_Post $post ): void {
		if ( ! Fields::can_save( $post_id, 'tlders_mk_nonce', 'tlders_mk_save' ) ) {
			return;
		}
		Fields::save( $post_id, Listing::PREFIX, Listing::fields(), Fields::posted( 'tlders_mk' ) );
		// phpcs:disable WordPress.Security.NonceVerification -- verified in can_save().
		if ( ! empty( $_POST['tlders_mk_unverify'] ) ) {
			delete_post_meta( $post_id, Listing::PREFIX . 'verified' );
		} elseif ( ! empty( $_POST['tlders_mk_verify'] ) ) {
			Listing::verify( $post_id );
		}
		// phpcs:enable
		/** After a listing is saved (nonce and capability already checked). */
		do_action( 'tlders_marketplace_listing_saved', $post_id );
	}

	public function offer_meta_box(): void {
		add_meta_box( 'tlders_mk_offer', __( 'Offer details', 'tlders-domain-marketplace' ), array( $this, 'render_offer_box' ), Listing::OFFER_CPT, 'normal', 'high' );
	}

	public function render_offer_box( WP_Post $post ): void {
		wp_nonce_field( 'tlders_mk_offer_save', 'tlders_mk_offer_nonce' );
		$v       = Fields::values( $post->ID, Listing::PREFIX, Listing::offer_fields(), true );
		$listing = get_post( $post->post_parent );
		echo '<table class="form-table" role="presentation"><tbody>';
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Domain', 'tlders-domain-marketplace' ), $listing ? '<a href="' . esc_url( (string) get_edit_post_link( $listing ) ) . '">' . esc_html( $listing->post_title ) . '</a>' : '—' );
		printf( '<tr><th>%s</th><td><strong>%s</strong></td></tr>', esc_html__( 'Amount', 'tlders-domain-marketplace' ), esc_html( Format::price( $v['amount'], (string) $v['currency'] ) ) );
		printf( '<tr><th>%s</th><td>%s &lt;<a href="%s">%s</a>&gt;</td></tr>', esc_html__( 'From', 'tlders-domain-marketplace' ), esc_html( (string) $v['name'] ), esc_url( 'mailto:' . $v['email'] . '?subject=' . rawurlencode( $listing ? $listing->post_title : '' ) ), esc_html( (string) $v['email'] ) );
		printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html__( 'Message', 'tlders-domain-marketplace' ), nl2br( esc_html( (string) $v['message'] ) ) );
		echo '<tr><th><label for="tlders_mk_offer_status">' . esc_html__( 'Status', 'tlders-domain-marketplace' ) . '</label></th><td>';
		Fields::render_input( 'tlders_mk_offer_status', 'tlders_mk_offer[status]', Listing::offer_fields()['status'], $v['status'] );
		echo '</td></tr></tbody></table>';
		/** Extra offer tools (TLDers Pro adds counter-offers). */
		do_action( 'tlders_marketplace_offer_box', $post );
	}

	public function save_offer( int $post_id, WP_Post $post ): void {
		if ( ! Fields::can_save( $post_id, 'tlders_mk_offer_nonce', 'tlders_mk_offer_save' ) ) {
			return;
		}
		$in    = Fields::posted( 'tlders_mk_offer' );
		$field = Listing::offer_fields()['status'];
		update_post_meta( $post_id, Listing::PREFIX . 'status', Fields::sanitize( $field, $in['status'] ?? 'new' ) );
		/** After an offer is saved (nonce and capability already checked). */
		do_action( 'tlders_marketplace_offer_saved', $post_id );
		if ( 'private' !== $post->post_status ) {
			remove_action( 'save_post_' . Listing::OFFER_CPT, array( $this, 'save_offer' ), 10 );
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'private' ) ); // Never publish offers.
			add_action( 'save_post_' . Listing::OFFER_CPT, array( $this, 'save_offer' ), 10, 2 );
		}
	}

	public function listing_columns( array $cols ): array {
		$date = $cols['date'] ?? null;
		unset( $cols['date'] );
		$cols['title']         = __( 'Domain', 'tlders-domain-marketplace' );
		$cols['tlders_price']  = __( 'Price', 'tlders-domain-marketplace' );
		$cols['tlders_status'] = __( 'Status', 'tlders-domain-marketplace' );
		$cols['tlders_offers'] = __( 'Offers', 'tlders-domain-marketplace' );
		if ( $date ) {
			$cols['date'] = $date;
		}
		return $cols;
	}

	public function listing_column( string $col, int $post_id ): void {
		$d = Listing::get( $post_id, $this->currency() );
		if ( ! $d ) {
			return;
		}
		if ( 'tlders_price' === $col ) {
			echo esc_html( Format::price( $d['price'], $d['currency'] ) ?: __( 'Offers only', 'tlders-domain-marketplace' ) );
		} elseif ( 'tlders_status' === $col ) {
			echo esc_html( Listing::statuses()[ $d['status'] ] ?? $d['status'] ) . ( $d['verified'] ? ' · ✔' : '' );
		} elseif ( 'tlders_offers' === $col ) {
			echo (int) count( Listing::offers( $post_id ) );
		}
	}

	public function offer_columns( array $cols ): array {
		return array(
			'cb'                  => $cols['cb'],
			'title'               => __( 'Offer', 'tlders-domain-marketplace' ),
			'tlders_offer_status' => __( 'Status', 'tlders-domain-marketplace' ),
			'tlders_offer_email'  => __( 'Email', 'tlders-domain-marketplace' ),
			'date'                => $cols['date'],
		);
	}

	public function offer_column( string $col, int $post_id ): void {
		$v = Fields::values( $post_id, Listing::PREFIX, Listing::offer_fields(), true );
		if ( 'tlders_offer_status' === $col ) {
			echo esc_html( Listing::offer_fields()['status']['options'][ $v['status'] ] ?? $v['status'] );
		} elseif ( 'tlders_offer_email' === $col ) {
			echo esc_html( (string) $v['email'] );
		}
	}

	/* ------------------------------------------------------------ Front end */

	private function price_html( array $d ): string {
		if ( '' !== $d['price'] ) {
			return '<span class="tlders-mk__price">' . esc_html( Format::price( $d['price'], $d['currency'] ) ) . '</span>';
		}
		return '<span class="tlders-mk__price tlders-mk__price--offer">' . esc_html__( 'Make an offer', 'tlders-domain-marketplace' ) . '</span>';
	}

	private function badges( array $d ): string {
		$b = '';
		if ( 'available' !== $d['status'] ) {
			$b .= '<span class="tlders-mk__badge tlders-mk__badge--' . esc_attr( $d['status'] ) . '">' . esc_html( Listing::statuses()[ $d['status'] ] ?? '' ) . '</span>';
		}
		if ( $d['verified'] ) {
			$b .= '<span class="tlders-mk__badge tlders-mk__badge--verified">' . esc_html__( 'Verified owner', 'tlders-domain-marketplace' ) . '</span>';
		}
		return $b;
	}

	private function buy_button( array $d ): string {
		if ( 'available' !== $d['status'] || '' === $d['price'] ) {
			return '';
		}
		$href = $d['buy_url'] ?: $d['url'] . '#offer';
		return sprintf( '<a class="tlders-btn tlders-mk__buy" href="%s"%s>%s</a>', esc_url( $href ), $d['buy_url'] ? ' target="_blank" rel="noopener"' : '', esc_html( (string) $this->setting( 'buy_text' ) ) );
	}

	public function card( array $d ): string {
		$html  = sprintf(
			'<article class="tlders-mk__card" data-name="%s" data-price="%s" data-length="%d" data-date="%d" data-cats="%s">',
			esc_attr( $d['domain'] . ' ' . $d['unicode'] ),
			esc_attr( '' === $d['price'] ? '' : (string) (float) $d['price'] ),
			(int) $d['length'],
			(int) $d['date'],
			esc_attr( implode( ' ', $d['cats'] ) )
		);
		$html .= '<h3 class="tlders-mk__domain"><a href="' . esc_url( $d['url'] ) . '">' . esc_html( $d['unicode'] ) . '</a></h3>';
		$html .= '<p class="tlders-mk__badges">' . $this->badges( $d ) . '</p>';
		$html .= $this->price_html( $d );
		/* translators: 1: length, 2: tld */
		$html .= '<p class="tlders-mk__meta">' . esc_html( sprintf( _n( '%1$d character · .%2$s', '%1$d characters · .%2$s', $d['length'], 'tlders-domain-marketplace' ), $d['length'], $d['tld'] ) . ( $d['registered'] ? ' · ' . sprintf( /* translators: %d year */ __( 'since %d', 'tlders-domain-marketplace' ), (int) $d['registered'] ) : '' ) ) . '</p>';
		$html .= '<p class="tlders-mk__actions">' . $this->buy_button( $d );
		if ( $d['accept_offers'] && 'available' === $d['status'] ) {
			$html .= ' <a class="tlders-mk__offer-link" href="' . esc_url( $d['url'] . '#offer' ) . '">' . esc_html( (string) $this->setting( 'offer_text' ) ) . '</a>';
		}
		return $html . '</p></article>';
	}

	public function shortcode_grid( $atts ): string {
		$atts  = shortcode_atts( array( 'category' => '', 'limit' => 48, 'show_sold' => 'no', 'filters' => 'yes', 'orderby' => 'newest' ), $atts, 'tlders_marketplace' );
		$query = array( 'post_type' => Listing::CPT, 'post_status' => 'publish', 'numberposts' => max( 1, min( 200, (int) $atts['limit'] ) ), 'orderby' => 'date', 'order' => 'DESC' );
		if ( $atts['category'] ) {
			$query['tax_query'] = array( array( 'taxonomy' => Listing::TAX, 'field' => 'slug', 'terms' => array_map( 'sanitize_title', explode( ',', $atts['category'] ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$items = array_filter( array_map( fn( $p ) => Listing::get( $p, $this->currency() ), get_posts( $query ) ), static fn( $d ) => 'yes' === $atts['show_sold'] || 'sold' !== $d['status'] );
		if ( 'price' === $atts['orderby'] ) {
			usort( $items, static fn( $a, $b ) => ( '' === $a['price'] ? PHP_FLOAT_MAX : (float) $a['price'] ) <=> ( '' === $b['price'] ? PHP_FLOAT_MAX : (float) $b['price'] ) );
		} elseif ( 'length' === $atts['orderby'] ) {
			usort( $items, static fn( $a, $b ) => $a['length'] <=> $b['length'] ?: strcmp( $a['domain'], $b['domain'] ) );
		}
		if ( ! $items ) {
			return self::kses( '<p class="tlders-mk__empty">' . esc_html__( 'No domains are listed right now.', 'tlders-domain-marketplace' ) . '</p>' );
		}
		$this->enqueue_assets();

		$html = '<div class="tlders-tool tlders-mk">';
		if ( 'yes' === $atts['filters'] && count( $items ) > 1 ) {
			$html .= '<div class="tlders-mk__filters" role="search"><input type="search" class="tlders-mk__q" placeholder="' . esc_attr__( 'Search domains…', 'tlders-domain-marketplace' ) . '" aria-label="' . esc_attr__( 'Search domains', 'tlders-domain-marketplace' ) . '">';
			$cats = get_terms( array( 'taxonomy' => Listing::TAX, 'hide_empty' => true ) );
			if ( is_array( $cats ) && $cats ) {
				$html .= '<select class="tlders-mk__cat" aria-label="' . esc_attr__( 'Category', 'tlders-domain-marketplace' ) . '"><option value="">' . esc_html__( 'All categories', 'tlders-domain-marketplace' ) . '</option>';
				foreach ( $cats as $c ) {
					$html .= '<option value="' . esc_attr( $c->slug ) . '">' . esc_html( $c->name ) . '</option>';
				}
				$html .= '</select>';
			}
			$html .= '<select class="tlders-mk__sort" aria-label="' . esc_attr__( 'Sort by', 'tlders-domain-marketplace' ) . '"><option value="">' . esc_html__( 'Newest', 'tlders-domain-marketplace' ) . '</option><option value="price">' . esc_html__( 'Lowest price', 'tlders-domain-marketplace' ) . '</option><option value="length">' . esc_html__( 'Shortest', 'tlders-domain-marketplace' ) . '</option></select></div>';
		}
		$html .= '<div class="tlders-mk__grid">' . implode( '', array_map( array( $this, 'card' ), $items ) ) . '</div>';
		$html .= '<p class="tlders-mk__none" hidden>' . esc_html__( 'No domains match your search.', 'tlders-domain-marketplace' ) . '</p>';
		return self::kses( $html . '</div>' );
	}

	public function offer_form( array $d ): string {
		$min = '' !== $d['min_offer'] ? (float) $d['min_offer'] : 1;
		/* translators: %s price */
		$hint = '' !== $d['min_offer'] ? sprintf( __( 'Minimum offer: %s', 'tlders-domain-marketplace' ), Format::price( $d['min_offer'], $d['currency'] ) ) : '';
		return '<form class="tlders-mk__form" data-endpoint="marketplace/offer" id="offer">'
			. '<h3>' . esc_html__( 'Make an offer', 'tlders-domain-marketplace' ) . '</h3>'
			. '<input type="hidden" name="listing" value="' . (int) $d['id'] . '">' . $this->form_hidden()
			. '<p><label>' . esc_html__( 'Your offer', 'tlders-domain-marketplace' ) . ' (' . esc_html( $d['currency'] ) . ')<br><input type="number" name="amount" min="' . esc_attr( (string) $min ) . '" step="1" required inputmode="numeric" value="' . esc_attr( '' !== $d['price'] ? (string) (float) $d['price'] : '' ) . '"></label>' . ( $hint ? '<br><small>' . esc_html( $hint ) . '</small>' : '' ) . '</p>'
			. '<p><label>' . esc_html__( 'Name', 'tlders-domain-marketplace' ) . '<br><input type="text" name="name" required maxlength="100" autocomplete="name"></label></p>'
			. '<p><label>' . esc_html__( 'Email', 'tlders-domain-marketplace' ) . '<br><input type="email" name="email" required autocomplete="email"></label></p>'
			. '<p><label>' . esc_html__( 'Message (optional)', 'tlders-domain-marketplace' ) . '<br><textarea name="message" rows="3" maxlength="2000"></textarea></label></p>'
			. '<p><button type="submit" class="tlders-btn">' . esc_html__( 'Send offer', 'tlders-domain-marketplace' ) . '</button></p>'
			. '<p class="tlders-mk__result" role="status" aria-live="polite"></p></form>';
	}

	public function single_content( string $content ): string {
		if ( post_password_required() || ! is_singular( Listing::CPT ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$d = Listing::get( get_the_ID(), $this->currency() );
		if ( ! $d ) {
			return $content;
		}
		$this->enqueue_assets();
		$box  = '<div class="tlders-tool tlders-mk tlders-mk--single"><div class="tlders-mk__hero">';
		$box .= '<p class="tlders-mk__badges">' . $this->badges( $d ) . '</p>';
		$box .= '<p class="tlders-mk__big">' . esc_html( $d['unicode'] ) . '</p>';
		$box .= $this->price_html( $d ) . '<p class="tlders-mk__actions">' . $this->buy_button( $d ) . '</p>';
		/* translators: 1: length, 2: tld */
		$box .= '<p class="tlders-mk__meta">' . esc_html( sprintf( _n( '%1$d character · .%2$s', '%1$d characters · .%2$s', $d['length'], 'tlders-domain-marketplace' ), $d['length'], $d['tld'] ) ) . '</p></div>';
		if ( $d['accept_offers'] && 'available' === $d['status'] ) {
			$box .= $this->offer_form( $d );
		} elseif ( 'sold' === $d['status'] ) {
			$box .= '<p>' . esc_html__( 'This domain has been sold.', 'tlders-domain-marketplace' ) . '</p>';
		}
		return self::kses( $box . '</div>' ) . $content;
	}

	public function shortcode_submit(): string {
		if ( ! $this->setting( 'submissions' ) ) {
			return '';
		}
		$this->enqueue_assets();
		return self::kses( '<div class="tlders-tool tlders-mk"><form class="tlders-mk__form" data-endpoint="marketplace/submit">' . $this->form_hidden()
			. '<p><label>' . esc_html__( 'Domain name', 'tlders-domain-marketplace' ) . '<br><input type="text" name="domain" required placeholder="example.com" spellcheck="false"></label></p>'
			. '<p class="tlders-mk__row"><label>' . esc_html__( 'Buy-now price (optional)', 'tlders-domain-marketplace' ) . '<br><input type="number" name="price" min="1" step="1"></label> <label>' . esc_html__( 'Minimum offer (optional)', 'tlders-domain-marketplace' ) . '<br><input type="number" name="min_offer" min="1" step="1"></label></p>'
			. '<p><label>' . esc_html__( 'Description (optional)', 'tlders-domain-marketplace' ) . '<br><textarea name="description" rows="3" maxlength="3000"></textarea></label></p>'
			. '<p class="tlders-mk__row"><label>' . esc_html__( 'Your name', 'tlders-domain-marketplace' ) . '<br><input type="text" name="name" required autocomplete="name"></label> <label>' . esc_html__( 'Email', 'tlders-domain-marketplace' ) . '<br><input type="email" name="email" required autocomplete="email"></label></p>'
			. '<p><button type="submit" class="tlders-btn">' . esc_html__( 'Submit for review', 'tlders-domain-marketplace' ) . '</button></p>'
			. '<p class="tlders-mk__result" role="status" aria-live="polite"></p></form></div>' );
	}

	protected function render_settings_extra(): void {
		/** TLDers Pro adds its tools for this plugin here. */
		do_action( 'tlders_marketplace_settings_extra', $this );
		foreach ( array_keys( $this->pro_features() ) as $id ) {
			if ( ! Features::can_use( $id ) ) {
				echo wp_kses( Features::locked( $id ), \TLDers\Core\Module::allowed_html() );
			}
		}
	}
}
