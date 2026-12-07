<?php
/**
 * Geo Engine
 *
 * @package WB_Ad_Manager
 * @since   1.0.0
 */

namespace WBAM\Modules\GeoTargeting;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Settings_Helper;
use WBAM\Core\Singleton;

/**
 * Geo Engine class.
 */
class Geo_Engine {

	use Singleton;

	/**
	 * Cache key prefix.
	 */
	const CACHE_PREFIX = 'wbam_geo_';

	/**
	 * Cache expiration (24 hours).
	 */
	const CACHE_EXPIRATION = DAY_IN_SECONDS;

	/**
	 * Background lookup of a counted visitor's country (lookup_later()).
	 *
	 * @since 3.2.0
	 */
	const LOOKUP_HOOK = 'wbam_geo_lookup';

	/**
	 * Analytics rows waiting for one visitor's country, at most this many.
	 *
	 * @since 3.2.0
	 */
	const LOOKUP_MAX_ROWS = 50;

	/**
	 * Transient holding the visitors waiting for a lookup (keyed hashes).
	 *
	 * @since 3.2.0
	 */
	const QUEUE_KEY = 'wbam_geo_queue';

	/**
	 * Most visitors waiting at once; later ones keep no country.
	 *
	 * @since 3.2.0
	 */
	const QUEUE_MAX = 500;

	/**
	 * Seconds one lookup run may spend before re-arming itself.
	 *
	 * @since 3.2.0
	 */
	const LOOKUP_BUDGET = 20;

	/**
	 * Current location data.
	 *
	 * @var array|null
	 */
	private $current_location = null;

	/**
	 * Available providers.
	 *
	 * `ip-api` and `ipapi-co` are legacy-only (owner decision 8, 3.2.0):
	 * still queryable so a pre-3.2.0 site's existing choice keeps working,
	 * but no longer offered on the settings screen. `maxmind` reads a local
	 * file - nothing leaves the site.
	 *
	 * @var array
	 */
	private $providers = array(
		'maxmind'  => array(
			'name'         => 'MaxMind (local database)',
			'requires_key' => false,
			'limit'        => 'unlimited, local file',
		),
		'ipinfo'   => array(
			'name'         => 'ipinfo.io',
			'requires_key' => true,
			'limit'        => '50K requests/month',
		),
		'ip-api'   => array(
			'name'         => 'ip-api.com',
			'requires_key' => false,
			'limit'        => '45 requests/minute',
		),
		'ipapi-co' => array(
			'name'         => 'ipapi.co',
			'requires_key' => false,
			'limit'        => '1K requests/day',
		),
	);

	/**
	 * Get available providers.
	 *
	 * @return array
	 */
	public function get_providers() {
		return $this->providers;
	}

	/**
	 * Get visitor location.
	 *
	 * @since 3.2.0 IP-based lookup is gated behind `geo_enabled` (owner
	 *              decision 8) - off by default, no visitor IP is resolved
	 *              or sent anywhere until the owner opts in. The BuddyPress
	 *              profile path is unaffected: that's the visitor's own
	 *              profile data, already on this site, nothing sent to a
	 *              third party either way.
	 * @since 3.2.0 $remote: false answers from the cache only and returns
	 *              null when the visitor's IP is not cached yet (the ad
	 *              counting request, which must never wait on a provider).
	 *              A local MaxMind file still answers: it is not a network call.
	 * @param bool $remote Ask an HTTP provider when the IP is not cached.
	 * @return array|null Null only when $remote is false and the IP is not cached.
	 */
	public function get_visitor_location( $remote = true ) {
		if ( null !== $this->current_location ) {
			return $this->current_location;
		}

		// Try BuddyPress profile location first.
		if ( is_user_logged_in() && function_exists( 'bp_is_active' ) ) {
			$location = $this->get_bp_location();
			if ( ! empty( $location['country'] ) ) {
				$this->current_location = $location;
				return $this->current_location;
			}
		}

		if ( ! Settings_Helper::is_enabled( 'geo_enabled' ) ) {
			$this->current_location = $this->empty_location();
			return $this->current_location;
		}

		// Geolocation is on - look up the visitor's IP with the chosen provider.
		$ip       = \WBAM\Core\Privacy_Helper::visitor_ip();
		$location = $this->get_location_by_ip( $ip, $remote );
		if ( null === $location ) {
			return null;
		}

		$this->current_location = $location;
		return $this->current_location;
	}

	/**
	 * Empty/unknown location shape - fail-open result used whenever
	 * geolocation is off, unconfigured, or a lookup fails.
	 *
	 * @since 3.2.0
	 * @return array
	 */
	private function empty_location() {
		return array(
			'country'      => '',
			'country_code' => '',
			'region'       => '',
			'city'         => '',
			'source'       => 'ip',
			'provider'     => '',
		);
	}

	/**
	 * Get BuddyPress profile location.
	 *
	 * @return array
	 */
	private function get_bp_location() {
		$user_id  = get_current_user_id();
		$location = array(
			'country'      => '',
			'country_code' => '',
			'region'       => '',
			'city'         => '',
			'source'       => 'buddypress',
		);

		if ( ! $user_id || ! function_exists( 'xprofile_get_field_data' ) ) {
			return $location;
		}

		// Common BuddyPress field names for location.
		$country_fields = array( 'Country', 'country', 'Location Country' );
		$city_fields    = array( 'City', 'city', 'Location', 'location' );

		foreach ( $country_fields as $field ) {
			$value = xprofile_get_field_data( $field, $user_id );
			if ( ! empty( $value ) ) {
				$location['country'] = $value;
				break;
			}
		}

		foreach ( $city_fields as $field ) {
			$value = xprofile_get_field_data( $field, $user_id );
			if ( ! empty( $value ) ) {
				$location['city'] = $value;
				break;
			}
		}

		return $location;
	}

	/**
	 * Get location for an IP using whichever single provider the owner
	 * chose.
	 *
	 * @since 3.2.0 No more cross-provider fallback. When an owner picks
	 *              MaxMind ("nothing leaves your site") or ipinfo.io ("my
	 *              own key"), silently trying a different, unconsented
	 *              third-party service behind their back on failure would
	 *              defeat the point of asking. A failed lookup fails open
	 *              to unknown instead - see empty_location().
	 * @param string $ip     IP address.
	 * @param bool   $remote Ask the provider on a cache miss.
	 * @return array|null Null on a cache miss when $remote is false.
	 */
	private function get_location_by_ip( $ip, $remote = true ) {
		$default = $this->empty_location();

		if ( empty( $ip ) || in_array( $ip, array( '127.0.0.1', '::1' ), true ) ) {
			return $default;
		}

		$primary = Settings_Helper::get( 'geo_primary_provider', '' );
		if ( empty( $primary ) ) {
			return $default; // Enabled, but no provider chosen yet.
		}

		// Check cache.
		$cache_key = self::CACHE_PREFIX . md5( $ip );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			return $cached;
		}

		// A local MaxMind file answers inside the request; an HTTP provider
		// never does when the caller asked for the cache only.
		if ( ! $remote && 'maxmind' !== $primary ) {
			return null;
		}

		$location = $this->query_provider( $primary, $ip, Settings_Helper::get() );

		if ( empty( $location['country_code'] ) ) {
			// Remember the miss for an hour: a bad key or an unknown IP used
			// to cost one provider call on every page view.
			set_transient( $cache_key, $default, HOUR_IN_SECONDS );
			return $default;
		}

		$location['provider'] = $primary;

		// Cache the result.
		set_transient( $cache_key, $location, self::CACHE_EXPIRATION );

		return $location;
	}

	/**
	 * Why the chosen provider can't look anything up, or '' when it can.
	 * One check for the settings save, the ad editor's warning and the
	 * lookup itself (card 10344381767): a broken setup used to save as
	 * 'Settings saved.' while country rules matched no one.
	 *
	 * @param array<string, mixed>|null $settings Settings (defaults to the stored ones).
	 * @return string Sentence for the owner, or ''.
	 */
	public static function provider_problem( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : Settings_Helper::get();

		switch ( $settings['geo_primary_provider'] ?? '' ) {
			case 'maxmind':
				$path = (string) ( $settings['geo_maxmind_db_path'] ?? '' );
				if ( '' === $path ) {
					return __( 'Add the path to your MaxMind GeoLite2 database file.', 'wb-ads-rotator-with-split-test' );
				}
				if ( ! is_readable( $path ) ) {
					/* translators: %s: file path the owner entered */
					return sprintf( __( 'The MaxMind database file can\'t be read: %s', 'wb-ads-rotator-with-split-test' ), $path );
				}
				return '';

			case 'ipinfo':
				return '' === (string) ( $settings['geo_ipinfo_key'] ?? '' )
					? __( 'Add your ipinfo.io API key.', 'wb-ads-rotator-with-split-test' )
					: '';

			case '':
				return __( 'Choose a location provider.', 'wb-ads-rotator-with-split-test' );
		}

		return '';
	}

	/**
	 * Query a specific provider.
	 *
	 * @param string               $provider Provider ID.
	 * @param string               $ip       IP address.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>|null
	 */
	private function query_provider( $provider, $ip, $settings ) {
		if ( '' !== self::provider_problem( $settings ) ) {
			return array(); // Not set up: no file to read, no call without a key.
		}

		switch ( $provider ) {
			case 'maxmind':
				$db_path = isset( $settings['geo_maxmind_db_path'] ) ? $settings['geo_maxmind_db_path'] : '';
				return $this->query_maxmind( $ip, $db_path );

			case 'ipinfo':
				$api_key = isset( $settings['geo_ipinfo_key'] ) ? $settings['geo_ipinfo_key'] : '';
				return $this->query_ipinfo( $ip, $api_key );

			case 'ip-api': // Legacy - pre-3.2.0 installs only, see $this->providers.
				return $this->query_ip_api( $ip );

			case 'ipapi-co': // Legacy - pre-3.2.0 installs only.
				return $this->query_ipapi_co( $ip );

			default:
				return null;
		}
	}

	/**
	 * Query a local MaxMind GeoLite2/GeoIP2 database. No network call - the
	 * owner-supplied `.mmdb` file never leaves the server, and neither does
	 * the visitor's IP.
	 *
	 * Fails open (empty array) on any missing/unreadable/corrupt database
	 * rather than letting a bad file fatal the page — geolocation is a
	 * targeting nicety, never a render blocker.
	 *
	 * @since 3.2.0
	 * @param string $ip      IP address.
	 * @param string $db_path Absolute path to the .mmdb file.
	 * @return array
	 */
	private function query_maxmind( $ip, $db_path ) {
		if ( empty( $db_path ) || ! is_readable( $db_path ) ) {
			return array();
		}

		if ( ! class_exists( '\MaxMind\Db\Reader', false ) ) {
			require_once WBAM_PATH . 'libs/maxmind-db-reader/load.php';
		}

		try {
			$reader = new \MaxMind\Db\Reader( $db_path );
			$record = $reader->get( $ip );
			$reader->close();
		} catch ( \Throwable $e ) {
			return array();
		}

		if ( empty( $record['country']['iso_code'] ) ) {
			return array();
		}

		$country_code = strtoupper( $record['country']['iso_code'] );

		return array(
			'country'      => $record['country']['names']['en'] ?? $this->get_country_name( $country_code ),
			'country_code' => $country_code,
			'region'       => $record['subdivisions'][0]['names']['en'] ?? '',
			'city'         => $record['city']['names']['en'] ?? '',
			'source'       => 'ip',
		);
	}

	/**
	 * Query ip-api.com.
	 *
	 * @param string $ip IP address.
	 * @return array
	 */
	private function query_ip_api( $ip ) {
		$response = wp_remote_get(
			"http://ip-api.com/json/{$ip}?fields=status,country,countryCode,regionName,city",
			array(
				'timeout' => 3,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( empty( $data ) || 'success' !== ( $data['status'] ?? '' ) ) {
			return array();
		}

		return array(
			'country'      => $data['country'] ?? '',
			'country_code' => strtoupper( $data['countryCode'] ?? '' ),
			'region'       => $data['regionName'] ?? '',
			'city'         => $data['city'] ?? '',
			'source'       => 'ip',
		);
	}

	/**
	 * Query ipinfo.io.
	 *
	 * @param string $ip      IP address.
	 * @param string $api_key API key.
	 * @return array
	 */
	private function query_ipinfo( $ip, $api_key = '' ) {
		$url = "https://ipinfo.io/{$ip}/json";

		if ( ! empty( $api_key ) ) {
			$url .= "?token={$api_key}";
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 3,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return array();
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( empty( $data ) || isset( $data['error'] ) ) {
			return array();
		}

		return array(
			'country'      => $this->get_country_name( $data['country'] ?? '' ),
			'country_code' => strtoupper( $data['country'] ?? '' ),
			'region'       => $data['region'] ?? '',
			'city'         => $data['city'] ?? '',
			'source'       => 'ip',
		);
	}

	/**
	 * Query ipapi.co.
	 *
	 * @param string $ip IP address.
	 * @return array
	 */
	private function query_ipapi_co( $ip ) {
		$response = wp_remote_get(
			"https://ipapi.co/{$ip}/json/",
			array(
				'timeout' => 3,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'Mozilla/5.0',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return array();
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( empty( $data ) || isset( $data['error'] ) ) {
			return array();
		}

		return array(
			'country'      => $data['country_name'] ?? '',
			'country_code' => strtoupper( $data['country_code'] ?? '' ),
			'region'       => $data['region'] ?? '',
			'city'         => $data['city'] ?? '',
			'source'       => 'ip',
		);
	}

	/**
	 * Check if visitor matches geo targeting.
	 *
	 * @param int $ad_id Ad ID.
	 * @return bool
	 */
	public function matches_targeting( $ad_id ) {
		$geo_rules = get_post_meta( $ad_id, '_wbam_geo_targeting', true );

		if ( empty( $geo_rules ) || ! is_array( $geo_rules ) ) {
			return true; // No geo rules = show everywhere.
		}

		$geo_enabled = isset( $geo_rules['enabled'] ) ? $geo_rules['enabled'] : false;

		if ( ! $geo_enabled ) {
			return true;
		}

		// A page never waits on a geolocation provider: a visitor whose IP is
		// not cached yet is looked up in the background and counts as unknown
		// location (the ad's show_unknown rule) until the answer is cached.
		$location = $this->get_visitor_location( false );
		if ( null === $location ) {
			$this->lookup_later( \WBAM\Core\Privacy_Helper::visitor_ip() );
			$location = $this->empty_location();
		}

		if ( empty( $location['country_code'] ) && empty( $location['country'] ) ) {
			// Unknown location - check default behavior.
			$show_unknown = isset( $geo_rules['show_unknown'] ) ? $geo_rules['show_unknown'] : true;
			return $show_unknown;
		}

		$include_countries = isset( $geo_rules['include_countries'] ) ? (array) $geo_rules['include_countries'] : array();
		$exclude_countries = isset( $geo_rules['exclude_countries'] ) ? (array) $geo_rules['exclude_countries'] : array();

		// Check exclusions first.
		if ( ! empty( $exclude_countries ) ) {
			if ( in_array( $location['country_code'], $exclude_countries, true ) ) {
				return false;
			}
		}

		// Check inclusions.
		if ( ! empty( $include_countries ) ) {
			if ( ! in_array( $location['country_code'], $include_countries, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get country name from code.
	 *
	 * @param string $code Country code.
	 * @return string
	 */
	private function get_country_name( $code ) {
		$countries = $this->get_countries_list();
		$code      = strtoupper( $code );

		return isset( $countries[ $code ] ) ? $countries[ $code ] : $code;
	}

	/**
	 * Get list of countries.
	 *
	 * @return array
	 */
	public function get_countries_list() {
		return array(
			'AF' => __( 'Afghanistan', 'wb-ads-rotator-with-split-test' ),
			'AL' => __( 'Albania', 'wb-ads-rotator-with-split-test' ),
			'DZ' => __( 'Algeria', 'wb-ads-rotator-with-split-test' ),
			'AD' => __( 'Andorra', 'wb-ads-rotator-with-split-test' ),
			'AO' => __( 'Angola', 'wb-ads-rotator-with-split-test' ),
			'AG' => __( 'Antigua and Barbuda', 'wb-ads-rotator-with-split-test' ),
			'AR' => __( 'Argentina', 'wb-ads-rotator-with-split-test' ),
			'AM' => __( 'Armenia', 'wb-ads-rotator-with-split-test' ),
			'AU' => __( 'Australia', 'wb-ads-rotator-with-split-test' ),
			'AT' => __( 'Austria', 'wb-ads-rotator-with-split-test' ),
			'AZ' => __( 'Azerbaijan', 'wb-ads-rotator-with-split-test' ),
			'BS' => __( 'Bahamas', 'wb-ads-rotator-with-split-test' ),
			'BH' => __( 'Bahrain', 'wb-ads-rotator-with-split-test' ),
			'BD' => __( 'Bangladesh', 'wb-ads-rotator-with-split-test' ),
			'BB' => __( 'Barbados', 'wb-ads-rotator-with-split-test' ),
			'BY' => __( 'Belarus', 'wb-ads-rotator-with-split-test' ),
			'BE' => __( 'Belgium', 'wb-ads-rotator-with-split-test' ),
			'BZ' => __( 'Belize', 'wb-ads-rotator-with-split-test' ),
			'BJ' => __( 'Benin', 'wb-ads-rotator-with-split-test' ),
			'BT' => __( 'Bhutan', 'wb-ads-rotator-with-split-test' ),
			'BO' => __( 'Bolivia', 'wb-ads-rotator-with-split-test' ),
			'BA' => __( 'Bosnia and Herzegovina', 'wb-ads-rotator-with-split-test' ),
			'BW' => __( 'Botswana', 'wb-ads-rotator-with-split-test' ),
			'BR' => __( 'Brazil', 'wb-ads-rotator-with-split-test' ),
			'BN' => __( 'Brunei', 'wb-ads-rotator-with-split-test' ),
			'BG' => __( 'Bulgaria', 'wb-ads-rotator-with-split-test' ),
			'BF' => __( 'Burkina Faso', 'wb-ads-rotator-with-split-test' ),
			'BI' => __( 'Burundi', 'wb-ads-rotator-with-split-test' ),
			'KH' => __( 'Cambodia', 'wb-ads-rotator-with-split-test' ),
			'CM' => __( 'Cameroon', 'wb-ads-rotator-with-split-test' ),
			'CA' => __( 'Canada', 'wb-ads-rotator-with-split-test' ),
			'CV' => __( 'Cape Verde', 'wb-ads-rotator-with-split-test' ),
			'CF' => __( 'Central African Republic', 'wb-ads-rotator-with-split-test' ),
			'TD' => __( 'Chad', 'wb-ads-rotator-with-split-test' ),
			'CL' => __( 'Chile', 'wb-ads-rotator-with-split-test' ),
			'CN' => __( 'China', 'wb-ads-rotator-with-split-test' ),
			'CO' => __( 'Colombia', 'wb-ads-rotator-with-split-test' ),
			'KM' => __( 'Comoros', 'wb-ads-rotator-with-split-test' ),
			'CG' => __( 'Congo', 'wb-ads-rotator-with-split-test' ),
			'CD' => __( 'Congo (DRC)', 'wb-ads-rotator-with-split-test' ),
			'CR' => __( 'Costa Rica', 'wb-ads-rotator-with-split-test' ),
			'CI' => __( 'Côte d\'Ivoire', 'wb-ads-rotator-with-split-test' ),
			'HR' => __( 'Croatia', 'wb-ads-rotator-with-split-test' ),
			'CU' => __( 'Cuba', 'wb-ads-rotator-with-split-test' ),
			'CY' => __( 'Cyprus', 'wb-ads-rotator-with-split-test' ),
			'CZ' => __( 'Czech Republic', 'wb-ads-rotator-with-split-test' ),
			'DK' => __( 'Denmark', 'wb-ads-rotator-with-split-test' ),
			'DJ' => __( 'Djibouti', 'wb-ads-rotator-with-split-test' ),
			'DM' => __( 'Dominica', 'wb-ads-rotator-with-split-test' ),
			'DO' => __( 'Dominican Republic', 'wb-ads-rotator-with-split-test' ),
			'EC' => __( 'Ecuador', 'wb-ads-rotator-with-split-test' ),
			'EG' => __( 'Egypt', 'wb-ads-rotator-with-split-test' ),
			'SV' => __( 'El Salvador', 'wb-ads-rotator-with-split-test' ),
			'GQ' => __( 'Equatorial Guinea', 'wb-ads-rotator-with-split-test' ),
			'ER' => __( 'Eritrea', 'wb-ads-rotator-with-split-test' ),
			'EE' => __( 'Estonia', 'wb-ads-rotator-with-split-test' ),
			'ET' => __( 'Ethiopia', 'wb-ads-rotator-with-split-test' ),
			'FJ' => __( 'Fiji', 'wb-ads-rotator-with-split-test' ),
			'FI' => __( 'Finland', 'wb-ads-rotator-with-split-test' ),
			'FR' => __( 'France', 'wb-ads-rotator-with-split-test' ),
			'GA' => __( 'Gabon', 'wb-ads-rotator-with-split-test' ),
			'GM' => __( 'Gambia', 'wb-ads-rotator-with-split-test' ),
			'GE' => __( 'Georgia', 'wb-ads-rotator-with-split-test' ),
			'DE' => __( 'Germany', 'wb-ads-rotator-with-split-test' ),
			'GH' => __( 'Ghana', 'wb-ads-rotator-with-split-test' ),
			'GR' => __( 'Greece', 'wb-ads-rotator-with-split-test' ),
			'GD' => __( 'Grenada', 'wb-ads-rotator-with-split-test' ),
			'GT' => __( 'Guatemala', 'wb-ads-rotator-with-split-test' ),
			'GN' => __( 'Guinea', 'wb-ads-rotator-with-split-test' ),
			'GW' => __( 'Guinea-Bissau', 'wb-ads-rotator-with-split-test' ),
			'GY' => __( 'Guyana', 'wb-ads-rotator-with-split-test' ),
			'HT' => __( 'Haiti', 'wb-ads-rotator-with-split-test' ),
			'HN' => __( 'Honduras', 'wb-ads-rotator-with-split-test' ),
			'HK' => __( 'Hong Kong', 'wb-ads-rotator-with-split-test' ),
			'HU' => __( 'Hungary', 'wb-ads-rotator-with-split-test' ),
			'IS' => __( 'Iceland', 'wb-ads-rotator-with-split-test' ),
			'IN' => __( 'India', 'wb-ads-rotator-with-split-test' ),
			'ID' => __( 'Indonesia', 'wb-ads-rotator-with-split-test' ),
			'IR' => __( 'Iran', 'wb-ads-rotator-with-split-test' ),
			'IQ' => __( 'Iraq', 'wb-ads-rotator-with-split-test' ),
			'IE' => __( 'Ireland', 'wb-ads-rotator-with-split-test' ),
			'IL' => __( 'Israel', 'wb-ads-rotator-with-split-test' ),
			'IT' => __( 'Italy', 'wb-ads-rotator-with-split-test' ),
			'JM' => __( 'Jamaica', 'wb-ads-rotator-with-split-test' ),
			'JP' => __( 'Japan', 'wb-ads-rotator-with-split-test' ),
			'JO' => __( 'Jordan', 'wb-ads-rotator-with-split-test' ),
			'KZ' => __( 'Kazakhstan', 'wb-ads-rotator-with-split-test' ),
			'KE' => __( 'Kenya', 'wb-ads-rotator-with-split-test' ),
			'KI' => __( 'Kiribati', 'wb-ads-rotator-with-split-test' ),
			'KP' => __( 'North Korea', 'wb-ads-rotator-with-split-test' ),
			'KR' => __( 'South Korea', 'wb-ads-rotator-with-split-test' ),
			'KW' => __( 'Kuwait', 'wb-ads-rotator-with-split-test' ),
			'KG' => __( 'Kyrgyzstan', 'wb-ads-rotator-with-split-test' ),
			'LA' => __( 'Laos', 'wb-ads-rotator-with-split-test' ),
			'LV' => __( 'Latvia', 'wb-ads-rotator-with-split-test' ),
			'LB' => __( 'Lebanon', 'wb-ads-rotator-with-split-test' ),
			'LS' => __( 'Lesotho', 'wb-ads-rotator-with-split-test' ),
			'LR' => __( 'Liberia', 'wb-ads-rotator-with-split-test' ),
			'LY' => __( 'Libya', 'wb-ads-rotator-with-split-test' ),
			'LI' => __( 'Liechtenstein', 'wb-ads-rotator-with-split-test' ),
			'LT' => __( 'Lithuania', 'wb-ads-rotator-with-split-test' ),
			'LU' => __( 'Luxembourg', 'wb-ads-rotator-with-split-test' ),
			'MO' => __( 'Macau', 'wb-ads-rotator-with-split-test' ),
			'MK' => __( 'North Macedonia', 'wb-ads-rotator-with-split-test' ),
			'MG' => __( 'Madagascar', 'wb-ads-rotator-with-split-test' ),
			'MW' => __( 'Malawi', 'wb-ads-rotator-with-split-test' ),
			'MY' => __( 'Malaysia', 'wb-ads-rotator-with-split-test' ),
			'MV' => __( 'Maldives', 'wb-ads-rotator-with-split-test' ),
			'ML' => __( 'Mali', 'wb-ads-rotator-with-split-test' ),
			'MT' => __( 'Malta', 'wb-ads-rotator-with-split-test' ),
			'MH' => __( 'Marshall Islands', 'wb-ads-rotator-with-split-test' ),
			'MR' => __( 'Mauritania', 'wb-ads-rotator-with-split-test' ),
			'MU' => __( 'Mauritius', 'wb-ads-rotator-with-split-test' ),
			'MX' => __( 'Mexico', 'wb-ads-rotator-with-split-test' ),
			'FM' => __( 'Micronesia', 'wb-ads-rotator-with-split-test' ),
			'MD' => __( 'Moldova', 'wb-ads-rotator-with-split-test' ),
			'MC' => __( 'Monaco', 'wb-ads-rotator-with-split-test' ),
			'MN' => __( 'Mongolia', 'wb-ads-rotator-with-split-test' ),
			'ME' => __( 'Montenegro', 'wb-ads-rotator-with-split-test' ),
			'MA' => __( 'Morocco', 'wb-ads-rotator-with-split-test' ),
			'MZ' => __( 'Mozambique', 'wb-ads-rotator-with-split-test' ),
			'MM' => __( 'Myanmar', 'wb-ads-rotator-with-split-test' ),
			'NA' => __( 'Namibia', 'wb-ads-rotator-with-split-test' ),
			'NR' => __( 'Nauru', 'wb-ads-rotator-with-split-test' ),
			'NP' => __( 'Nepal', 'wb-ads-rotator-with-split-test' ),
			'NL' => __( 'Netherlands', 'wb-ads-rotator-with-split-test' ),
			'NZ' => __( 'New Zealand', 'wb-ads-rotator-with-split-test' ),
			'NI' => __( 'Nicaragua', 'wb-ads-rotator-with-split-test' ),
			'NE' => __( 'Niger', 'wb-ads-rotator-with-split-test' ),
			'NG' => __( 'Nigeria', 'wb-ads-rotator-with-split-test' ),
			'NO' => __( 'Norway', 'wb-ads-rotator-with-split-test' ),
			'OM' => __( 'Oman', 'wb-ads-rotator-with-split-test' ),
			'PK' => __( 'Pakistan', 'wb-ads-rotator-with-split-test' ),
			'PW' => __( 'Palau', 'wb-ads-rotator-with-split-test' ),
			'PS' => __( 'Palestine', 'wb-ads-rotator-with-split-test' ),
			'PA' => __( 'Panama', 'wb-ads-rotator-with-split-test' ),
			'PG' => __( 'Papua New Guinea', 'wb-ads-rotator-with-split-test' ),
			'PY' => __( 'Paraguay', 'wb-ads-rotator-with-split-test' ),
			'PE' => __( 'Peru', 'wb-ads-rotator-with-split-test' ),
			'PH' => __( 'Philippines', 'wb-ads-rotator-with-split-test' ),
			'PL' => __( 'Poland', 'wb-ads-rotator-with-split-test' ),
			'PT' => __( 'Portugal', 'wb-ads-rotator-with-split-test' ),
			'PR' => __( 'Puerto Rico', 'wb-ads-rotator-with-split-test' ),
			'QA' => __( 'Qatar', 'wb-ads-rotator-with-split-test' ),
			'RO' => __( 'Romania', 'wb-ads-rotator-with-split-test' ),
			'RU' => __( 'Russia', 'wb-ads-rotator-with-split-test' ),
			'RW' => __( 'Rwanda', 'wb-ads-rotator-with-split-test' ),
			'KN' => __( 'Saint Kitts and Nevis', 'wb-ads-rotator-with-split-test' ),
			'LC' => __( 'Saint Lucia', 'wb-ads-rotator-with-split-test' ),
			'VC' => __( 'Saint Vincent and the Grenadines', 'wb-ads-rotator-with-split-test' ),
			'WS' => __( 'Samoa', 'wb-ads-rotator-with-split-test' ),
			'SM' => __( 'San Marino', 'wb-ads-rotator-with-split-test' ),
			'ST' => __( 'São Tomé and Príncipe', 'wb-ads-rotator-with-split-test' ),
			'SA' => __( 'Saudi Arabia', 'wb-ads-rotator-with-split-test' ),
			'SN' => __( 'Senegal', 'wb-ads-rotator-with-split-test' ),
			'RS' => __( 'Serbia', 'wb-ads-rotator-with-split-test' ),
			'SC' => __( 'Seychelles', 'wb-ads-rotator-with-split-test' ),
			'SL' => __( 'Sierra Leone', 'wb-ads-rotator-with-split-test' ),
			'SG' => __( 'Singapore', 'wb-ads-rotator-with-split-test' ),
			'SK' => __( 'Slovakia', 'wb-ads-rotator-with-split-test' ),
			'SI' => __( 'Slovenia', 'wb-ads-rotator-with-split-test' ),
			'SB' => __( 'Solomon Islands', 'wb-ads-rotator-with-split-test' ),
			'SO' => __( 'Somalia', 'wb-ads-rotator-with-split-test' ),
			'ZA' => __( 'South Africa', 'wb-ads-rotator-with-split-test' ),
			'SS' => __( 'South Sudan', 'wb-ads-rotator-with-split-test' ),
			'ES' => __( 'Spain', 'wb-ads-rotator-with-split-test' ),
			'LK' => __( 'Sri Lanka', 'wb-ads-rotator-with-split-test' ),
			'SD' => __( 'Sudan', 'wb-ads-rotator-with-split-test' ),
			'SR' => __( 'Suriname', 'wb-ads-rotator-with-split-test' ),
			'SZ' => __( 'Eswatini', 'wb-ads-rotator-with-split-test' ),
			'SE' => __( 'Sweden', 'wb-ads-rotator-with-split-test' ),
			'CH' => __( 'Switzerland', 'wb-ads-rotator-with-split-test' ),
			'SY' => __( 'Syria', 'wb-ads-rotator-with-split-test' ),
			'TW' => __( 'Taiwan', 'wb-ads-rotator-with-split-test' ),
			'TJ' => __( 'Tajikistan', 'wb-ads-rotator-with-split-test' ),
			'TZ' => __( 'Tanzania', 'wb-ads-rotator-with-split-test' ),
			'TH' => __( 'Thailand', 'wb-ads-rotator-with-split-test' ),
			'TL' => __( 'Timor-Leste', 'wb-ads-rotator-with-split-test' ),
			'TG' => __( 'Togo', 'wb-ads-rotator-with-split-test' ),
			'TO' => __( 'Tonga', 'wb-ads-rotator-with-split-test' ),
			'TT' => __( 'Trinidad and Tobago', 'wb-ads-rotator-with-split-test' ),
			'TN' => __( 'Tunisia', 'wb-ads-rotator-with-split-test' ),
			'TR' => __( 'Turkey', 'wb-ads-rotator-with-split-test' ),
			'TM' => __( 'Turkmenistan', 'wb-ads-rotator-with-split-test' ),
			'TV' => __( 'Tuvalu', 'wb-ads-rotator-with-split-test' ),
			'UG' => __( 'Uganda', 'wb-ads-rotator-with-split-test' ),
			'UA' => __( 'Ukraine', 'wb-ads-rotator-with-split-test' ),
			'AE' => __( 'United Arab Emirates', 'wb-ads-rotator-with-split-test' ),
			'GB' => __( 'United Kingdom', 'wb-ads-rotator-with-split-test' ),
			'US' => __( 'United States', 'wb-ads-rotator-with-split-test' ),
			'UY' => __( 'Uruguay', 'wb-ads-rotator-with-split-test' ),
			'UZ' => __( 'Uzbekistan', 'wb-ads-rotator-with-split-test' ),
			'VU' => __( 'Vanuatu', 'wb-ads-rotator-with-split-test' ),
			'VA' => __( 'Vatican City', 'wb-ads-rotator-with-split-test' ),
			'VE' => __( 'Venezuela', 'wb-ads-rotator-with-split-test' ),
			'VN' => __( 'Vietnam', 'wb-ads-rotator-with-split-test' ),
			'YE' => __( 'Yemen', 'wb-ads-rotator-with-split-test' ),
			'ZM' => __( 'Zambia', 'wb-ads-rotator-with-split-test' ),
			'ZW' => __( 'Zimbabwe', 'wb-ads-rotator-with-split-test' ),
		);
	}

	/**
	 * Find an IP's country in the background and write it onto analytics
	 * rows counted before it was known. The counting request only reads
	 * the cache (get_visitor_location( false )); it queues the lookup here
	 * and answers at once, whether or not the provider is reachable.
	 *
	 * One queue and one job for the site, not one job per visitor: a burst
	 * of new visitors must not grow the cron option. Each visitor's IP and
	 * waiting rows sit in a short-lived cache entry named by a keyed hash;
	 * the job deletes it. The IP never goes into job arguments.
	 *
	 * shortcut: the queue is one transient, so two requests appending at the
	 * same moment can drop one visitor (their rows keep no country); move to
	 * a table-backed queue if exact country coverage under bursts matters.
	 *
	 * @since 3.2.0
	 * @param string $ip     Visitor IP.
	 * @param int    $row_id wbam_analytics row ID waiting for the country, or 0
	 *                       to only cache the country for the visitor's next views
	 *                       (geo targeting on a page view).
	 * @return void
	 */
	public function lookup_later( $ip, $row_id = 0 ) {
		$row_id = absint( $row_id );
		if ( '' === (string) $ip ) {
			return;
		}

		$token   = substr( wp_hash( 'wbam_geo|' . $ip ), 0, 32 );
		$key     = self::CACHE_PREFIX . 'q_' . $token;
		$pending = get_transient( $key );

		if ( is_array( $pending ) ) {
			if ( $row_id && count( $pending['rows'] ) < self::LOOKUP_MAX_ROWS ) {
				$pending['rows'][] = $row_id;
				set_transient( $key, $pending, HOUR_IN_SECONDS );
			}
			return;
		}

		$queue = get_transient( self::QUEUE_KEY );
		$queue = is_array( $queue ) ? $queue : array();
		if ( count( $queue ) >= self::QUEUE_MAX ) {
			return; // Full: this visitor's rows keep no country.
		}

		set_transient(
			$key,
			array(
				'ip'   => (string) $ip,
				'rows' => $row_id ? array( $row_id ) : array(),
			),
			HOUR_IN_SECONDS
		);
		$queue[] = $token;
		set_transient( self::QUEUE_KEY, $queue, HOUR_IN_SECONDS );

		if ( 1 === count( $queue ) ) {
			self::schedule_lookup();
		}
	}

	/**
	 * Arm the one lookup job: Action Scheduler when present, else WP-Cron.
	 *
	 * @return void
	 */
	private static function schedule_lookup() {
		if ( function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( self::LOOKUP_HOOK, array(), 'wbam' ) ) {
				as_enqueue_async_action( self::LOOKUP_HOOK, array(), 'wbam' );
			}
		} elseif ( ! wp_next_scheduled( self::LOOKUP_HOOK ) ) {
			wp_schedule_single_event( time(), self::LOOKUP_HOOK );
		}
	}

	/**
	 * Job for lookup_later(): for each queued visitor, ask the provider
	 * (short timeout), cache the answer for their next views and fill their
	 * waiting rows. Stops after LOOKUP_BUDGET seconds and re-arms itself
	 * for the rest; gives up on the batch after three failed lookups in a
	 * row, so an unreachable provider costs seconds, not one timeout per
	 * visitor.
	 *
	 * @since 3.2.0
	 * @return void
	 */
	public static function run_lookup() {
		global $wpdb;

		$queue = get_transient( self::QUEUE_KEY );
		delete_transient( self::QUEUE_KEY );
		$queue  = is_array( $queue ) ? $queue : array();
		$engine = self::get_instance();
		$until  = microtime( true ) + self::LOOKUP_BUDGET;
		$failed = 0;

		while ( $queue && microtime( true ) < $until && $failed < 3 ) {
			$key     = self::CACHE_PREFIX . 'q_' . preg_replace( '/[^a-f0-9]/', '', (string) array_shift( $queue ) );
			$pending = get_transient( $key );
			delete_transient( $key );
			if ( ! is_array( $pending ) || empty( $pending['ip'] ) ) {
				continue;
			}

			$country = (string) ( $engine->get_location_by_ip( (string) $pending['ip'] )['country_code'] ?? '' );
			$failed  = '' === $country ? $failed + 1 : 0;
			$ids     = array_values( array_filter( array_map( 'absint', (array) ( $pending['rows'] ?? array() ) ) ) );
			if ( ! $ids ) {
				continue; // A page view's lookup: the answer is now cached, no rows wait.
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- this plugin's own table; IDs absint()ed and bound via prepare().
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->prefix}wbam_analytics SET country = %s WHERE country IS NULL AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
					array_merge( array( $country ), $ids )
				)
			);
			// phpcs:enable
		}

		// Out of time: the rest waits for the next run. Provider failing:
		// the rest is dropped (rows keep no country); the next new visitor
		// starts a fresh queue.
		if ( $queue && $failed < 3 ) {
			$current = get_transient( self::QUEUE_KEY );
			set_transient( self::QUEUE_KEY, array_merge( $queue, is_array( $current ) ? $current : array() ), HOUR_IN_SECONDS );
			self::schedule_lookup();
		}
	}

	/**
	 * Clear geo cache for an IP.
	 *
	 * @param string $ip IP address.
	 */
	public function clear_cache( $ip = '' ) {
		if ( empty( $ip ) ) {
			$ip = \WBAM\Core\Privacy_Helper::visitor_ip();
		}

		$cache_key = self::CACHE_PREFIX . md5( $ip );
		delete_transient( $cache_key );
		$this->current_location = null;
	}

	/**
	 * Test a specific provider.
	 *
	 * @param string $provider Provider ID.
	 * @param string $ip       Test IP (optional).
	 * @return array
	 */
	public function test_provider( $provider, $ip = '' ) {
		if ( empty( $ip ) ) {
			$ip = '8.8.8.8'; // Google DNS as test IP.
		}

		return $this->query_provider( $provider, $ip, Settings_Helper::get() );
	}
}
