<?php
/**
 * Link Data Model
 *
 * @package WB_Ad_Manager
 * @since   2.1.0
 */

namespace WBAM\Modules\Links;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Formatter;
use WBAM\Core\Settings_Helper;

/**
 * Link class.
 */
class Link {

	/**
	 * Link ID.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Link name.
	 *
	 * @var string
	 */
	public $name = '';

	/**
	 * Destination URL.
	 *
	 * @var string
	 */
	public $destination_url = '';

	/**
	 * Cloaked slug.
	 *
	 * @var string
	 */
	public $slug = '';

	/**
	 * Link type (affiliate, guest_post, external, internal).
	 *
	 * @var string
	 */
	public $link_type = 'affiliate';

	/**
	 * Whether cloaking is enabled.
	 *
	 * @var bool
	 */
	public $cloaking_enabled = true;

	/**
	 * Whether to add nofollow.
	 *
	 * @var bool
	 */
	public $nofollow = true;

	/**
	 * Whether to add sponsored.
	 *
	 * @var bool
	 */
	public $sponsored = false;

	/**
	 * Whether to open in new tab.
	 *
	 * @var bool
	 */
	public $new_tab = true;

	/**
	 * Category ID.
	 *
	 * @var int
	 */
	public $category_id = 0;

	/**
	 * Description.
	 *
	 * @var string
	 */
	public $description = '';

	/**
	 * Additional URL parameters (JSON).
	 *
	 * @var string
	 */
	public $parameters = '';

	/**
	 * Redirect type (301, 302, 307).
	 *
	 * @var int
	 */
	public $redirect_type = 307;

	/**
	 * Click count.
	 *
	 * @var int
	 */
	public $click_count = 0;

	/**
	 * Status (active, inactive, expired).
	 *
	 * @var string
	 */
	public $status = 'active';

	/**
	 * Expiration date.
	 *
	 * @var string|null
	 */
	public $expires_at = null;

	/**
	 * Payment amount for this link.
	 *
	 * @var float
	 */
	public $payment_amount = 0.00;

	/**
	 * Payment type (one_time, recurring, per_click, commission).
	 *
	 * @var string
	 */
	public $payment_type = 'one_time';

	/**
	 * Payment currency.
	 *
	 * @var string
	 */
	public $payment_currency = 'USD';

	/**
	 * Payment status (pending, paid, unpaid).
	 *
	 * @var string
	 */
	public $payment_status = 'unpaid';

	/**
	 * Commission percentage (for affiliate links).
	 *
	 * @var float
	 */
	public $commission_rate = 0.00;

	/**
	 * Total revenue generated from this link.
	 *
	 * @var float
	 */
	public $total_revenue = 0.00;

	/**
	 * User who created the link.
	 *
	 * @var int
	 */
	public $created_by = 0;

	/**
	 * Created date.
	 *
	 * @var string
	 */
	public $created_at = '';

	/**
	 * Updated date.
	 *
	 * @var string
	 */
	public $updated_at = '';

	/**
	 * Constructor.
	 *
	 * @param object|array $data Link data.
	 */
	public function __construct( $data = null ) {
		if ( $data ) {
			$this->populate( $data );
		}
	}

	/**
	 * Populate link from data.
	 *
	 * @param object|array $data Link data.
	 */
	public function populate( $data ) {
		$data = (object) $data;

		foreach ( get_object_vars( $this ) as $key => $value ) {
			if ( isset( $data->$key ) ) {
				$this->$key = $data->$key;
			}
		}

		// Cast boolean fields.
		$this->cloaking_enabled = (bool) $this->cloaking_enabled;
		$this->nofollow         = (bool) $this->nofollow;
		$this->sponsored        = (bool) $this->sponsored;
		$this->new_tab          = (bool) $this->new_tab;

		// Cast integer fields.
		$this->id            = (int) $this->id;
		$this->category_id   = (int) $this->category_id;
		$this->redirect_type = (int) $this->redirect_type;
		$this->click_count   = (int) $this->click_count;
		$this->created_by    = (int) $this->created_by;

		// Cast payment fields.
		$this->payment_amount  = (float) $this->payment_amount;
		$this->commission_rate = (float) $this->commission_rate;
		$this->total_revenue   = (float) $this->total_revenue;
	}

	/**
	 * Whether visitors get the short address, which redirects and counts the click.
	 *
	 * @since 3.2.2
	 *
	 * @return bool
	 */
	public function is_short() {
		return $this->cloaking_enabled && '' !== (string) $this->slug;
	}

	/**
	 * Get the link URL (cloaked or direct based on settings).
	 *
	 * @return string
	 */
	public function get_url() {
		if ( $this->is_short() ) {
			return home_url( '/' . $this->get_cloak_prefix() . '/' . $this->slug );
		}
		return $this->get_destination_url();
	}

	/**
	 * Get destination URL with parameters appended.
	 *
	 * @return string
	 */
	public function get_destination_url() {
		$url = $this->destination_url;

		if ( ! empty( $this->parameters ) ) {
			$params = json_decode( $this->parameters, true );
			if ( $params && is_array( $params ) ) {
				$url = add_query_arg( $params, $url );
			}
		}

		return $url;
	}

	/**
	 * Get cloaking prefix from settings.
	 *
	 * @return string
	 */
	public function get_cloak_prefix() {
		return Settings_Helper::get( 'link_cloak_prefix', 'go' );
	}

	/**
	 * Whether a link is paid and must carry rel="sponsored" (Google's rule
	 * for affiliate and sponsored links), whatever its sponsored flag says.
	 *
	 * @param bool   $sponsored Owner's sponsored flag.
	 * @param string $link_type Link type.
	 * @return bool
	 */
	public static function is_paid( $sponsored, $link_type ) {
		return (bool) $sponsored || in_array( (string) $link_type, array( 'affiliate', 'sponsored' ), true );
	}

	/**
	 * Starting rel / target flags for a new link of this type. An internal
	 * link points at your own site, so it is a normal followed link that
	 * opens in the same tab; every other type starts nofollow, sponsored
	 * and in a new tab. Explicit values always win (create() and the form).
	 *
	 * @param string $link_type Link type.
	 * @return array{nofollow: int, sponsored: int, new_tab: int}
	 */
	public static function default_flags( $link_type ) {
		$on = 'internal' === (string) $link_type ? 0 : 1;

		return array(
			'nofollow'  => $on,
			'sponsored' => $on,
			'new_tab'   => $on,
		);
	}

	/**
	 * Get HTML link attributes.
	 *
	 * @return array
	 */
	public function get_attributes() {
		$rel = array();

		if ( $this->nofollow ) {
			$rel[] = 'nofollow';
		}
		if ( self::is_paid( $this->sponsored, $this->link_type ) ) {
			$rel[] = 'sponsored';
		}
		if ( $this->new_tab ) {
			$rel[] = 'noopener';
		}

		$attrs = array(
			'href'         => $this->get_url(),
			'rel'          => implode( ' ', $rel ),
			'target'       => $this->new_tab ? '_blank' : '_self',
			'class'        => 'wbam-link wbam-link-' . esc_attr( $this->link_type ),
			'data-link-id' => $this->id,
		);

		return $attrs;
	}

	/**
	 * Get HTML link tag.
	 *
	 * @param string $text Link text.
	 * @return string
	 */
	public function get_html( $text = '' ) {
		if ( empty( $text ) ) {
			$text = $this->name;
		}

		$attrs      = $this->get_attributes();
		$attr_parts = array();

		foreach ( $attrs as $name => $value ) {
			if ( '' !== $value ) {
				$attr_parts[] = sprintf( '%s="%s"', esc_attr( $name ), esc_attr( $value ) );
			}
		}

		return sprintf( '<a %s>%s</a>', implode( ' ', $attr_parts ), esc_html( $text ) );
	}

	/**
	 * Check if link is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( 'active' !== $this->status ) {
			return false;
		}

		if ( $this->expires_at ) {
			$expires_ts = strtotime( $this->expires_at );
			// A malformed expires_at shouldn't silently mark the link expired
			// (strtotime(false) would compare 0 < time() and always win); treat
			// unparseable values as "no expiration set".
			if ( false !== $expires_ts && $expires_ts < time() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get link type label.
	 *
	 * @return string
	 */
	public function get_type_label() {
		$types = self::get_link_types();
		return isset( $types[ $this->link_type ] ) ? $types[ $this->link_type ] : $this->link_type;
	}

	/**
	 * Get status label.
	 *
	 * @return string
	 */
	public function get_status_label() {
		$statuses = self::get_statuses();
		return isset( $statuses[ $this->status ] ) ? $statuses[ $this->status ] : $this->status;
	}

	/**
	 * Get available link types.
	 *
	 * @return array
	 */
	public static function get_link_types() {
		return array(
			'affiliate'      => __( 'Affiliate', 'wb-ads-rotator-with-split-test' ),
			'guest_post'     => __( 'Guest post', 'wb-ads-rotator-with-split-test' ),
			'external'       => __( 'External', 'wb-ads-rotator-with-split-test' ),
			'internal'       => __( 'Internal', 'wb-ads-rotator-with-split-test' ),
			'paid_link'      => __( 'Paid link', 'wb-ads-rotator-with-split-test' ),
			'exchange'       => __( 'Link exchange', 'wb-ads-rotator-with-split-test' ),
			'sponsored_post' => __( 'Sponsored post', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get available statuses.
	 *
	 * @return array
	 */
	public static function get_statuses() {
		return array(
			'active'   => __( 'Active', 'wb-ads-rotator-with-split-test' ),
			'inactive' => __( 'Inactive', 'wb-ads-rotator-with-split-test' ),
			'expired'  => __( 'Expired', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get available redirect types.
	 *
	 * @return array
	 */
	public static function get_redirect_types() {
		return array(
			301 => __( '301 Permanent', 'wb-ads-rotator-with-split-test' ),
			302 => __( '302 Temporary', 'wb-ads-rotator-with-split-test' ),
			307 => __( '307 Temporary (Recommended)', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get available payment types.
	 *
	 * @return array
	 */
	public static function get_payment_types() {
		return array(
			'one_time'   => __( 'One time', 'wb-ads-rotator-with-split-test' ),
			'recurring'  => __( 'Recurring', 'wb-ads-rotator-with-split-test' ),
			'per_click'  => __( 'Per click', 'wb-ads-rotator-with-split-test' ),
			'commission' => __( 'Commission', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get available payment statuses.
	 *
	 * @return array
	 */
	public static function get_payment_statuses() {
		return array(
			'unpaid'  => __( 'Unpaid', 'wb-ads-rotator-with-split-test' ),
			'pending' => __( 'Pending', 'wb-ads-rotator-with-split-test' ),
			'paid'    => __( 'Paid', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Get formatted payment amount.
	 *
	 * @return string
	 */
	public function get_formatted_payment() {
		if ( $this->payment_amount <= 0 ) {
			return '—';
		}

		return Formatter::currency( $this->payment_amount, $this->payment_currency );
	}

	/**
	 * Get formatted total revenue.
	 *
	 * @return string
	 */
	public function get_formatted_revenue() {
		if ( $this->total_revenue <= 0 ) {
			return '—';
		}

		return Formatter::currency( $this->total_revenue, $this->payment_currency );
	}

	/**
	 * Get payment type label.
	 *
	 * @return string
	 */
	public function get_payment_type_label() {
		$types = self::get_payment_types();
		return isset( $types[ $this->payment_type ] ) ? $types[ $this->payment_type ] : $this->payment_type;
	}

	/**
	 * Get payment status label.
	 *
	 * @return string
	 */
	public function get_payment_status_label() {
		$statuses = self::get_payment_statuses();
		return isset( $statuses[ $this->payment_status ] ) ? $statuses[ $this->payment_status ] : $this->payment_status;
	}

	/**
	 * Calculate estimated revenue based on clicks and payment type.
	 *
	 * @return float
	 */
	public function calculate_estimated_revenue() {
		if ( 'per_click' === $this->payment_type && $this->payment_amount > 0 ) {
			return $this->click_count * $this->payment_amount;
		}

		if ( 'one_time' === $this->payment_type && 'paid' === $this->payment_status ) {
			return (float) $this->payment_amount;
		}

		return $this->total_revenue;
	}

	/**
	 * Convert to array.
	 *
	 * @return array
	 */
	public function to_array() {
		return get_object_vars( $this );
	}
}
