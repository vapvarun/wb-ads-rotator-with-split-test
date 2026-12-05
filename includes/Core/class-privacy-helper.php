<?php
/**
 * Privacy Helper
 *
 * GDPR-compliant privacy utilities for WB Ad Manager.
 * Provides consent checking and IP anonymization.
 *
 * @package WB_Ad_Manager
 * @since   1.0.1
 */

namespace WBAM\Core;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy_Helper class.
 */
class Privacy_Helper {

	/**
	 * Check if user has given consent for third-party scripts.
	 *
	 * Integrates with popular consent management plugins:
	 * - Cookie Notice by dFactory
	 * - CookieYes (Cookie Law Info)
	 * - Complianz GDPR
	 * - GDPR Cookie Consent (WebToffee)
	 * - Borlabs Cookie
	 * - Real Cookie Banner
	 *
	 * @param string $consent_type Type of consent to check (statistics, marketing, preferences).
	 * @return bool True if consent given or not required, false if consent required but not given.
	 */
	public static function has_consent( $consent_type = 'marketing' ) {
		// Check if consent requirement is enabled in plugin settings.
		if ( ! Settings_Helper::is_enabled( 'require_consent_adsense' ) ) {
			return true; // Consent not required by settings.
		}

		/**
		 * Filter the consent check result before the plugin's own logic
		 * runs, e.g. to bridge a third-party consent-management plugin.
		 *
		 * @since 2.4.0
		 * @param bool|null $has_consent Return true/false to short-circuit;
		 *                               null (default) to defer to the
		 *                               plugin's own `require_consent_adsense`
		 *                               setting.
		 * @param string    $consent_type Consent category, e.g. 'marketing'.
		 */
		$has_consent = apply_filters( 'wbam_has_consent', null, $consent_type );
		if ( null !== $has_consent ) {
			return (bool) $has_consent;
		}

		// Cookie Notice by dFactory.
		if ( function_exists( 'cn_cookies_accepted' ) ) {
			return cn_cookies_accepted();
		}

		// CookieYes / Cookie Law Info.
		if ( isset( $_COOKIE['cookieyes-consent'] ) ) {
			$consent = sanitize_text_field( wp_unslash( $_COOKIE['cookieyes-consent'] ) );
			// Check for marketing or advertisement consent.
			if ( strpos( $consent, 'advertisement:yes' ) !== false || strpos( $consent, 'analytics:yes' ) !== false ) {
				return true;
			}
			return false;
		}

		// Complianz GDPR.
		if ( function_exists( 'cmplz_has_consent' ) ) {
			return cmplz_has_consent( $consent_type );
		}

		// GDPR Cookie Consent by WebToffee.
		if ( isset( $_COOKIE['viewed_cookie_policy'] ) && 'yes' === $_COOKIE['viewed_cookie_policy'] ) {
			return true;
		}

		// Borlabs Cookie.
		if ( function_exists( 'BorlabsCookieHelper' ) ) {
			return BorlabsCookieHelper()->giveConsent( 'statistics' ) || BorlabsCookieHelper()->giveConsent( 'marketing' );
		}

		// Real Cookie Banner.
		if ( function_exists( 'wp_rcb_consent_given' ) ) {
			return wp_rcb_consent_given( 'http' );
		}

		// Generic consent cookie check (fallback).
		$consent_cookies = array(
			'cookie_notice_accepted',
			'moove_gdpr_popup',
			'cookieconsent_status',
			'eu-cookie',
		);

		foreach ( $consent_cookies as $cookie ) {
			if ( isset( $_COOKIE[ $cookie ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie ] ) );
				if ( in_array( $value, array( 'true', '1', 'yes', 'allow', 'allowed', 'accepted' ), true ) ) {
					return true;
				}
			}
		}

		// No consent mechanism detected - default to requiring consent.
		// This is the safest approach for GDPR compliance.
		return false;
	}

	/**
	 * Get anonymized IP address using hash with daily rotating salt.
	 *
	 * This provides a GDPR-compliant way to track unique visitors without
	 * storing personally identifiable information.
	 *
	 * @param string $ip Optional. IP address to anonymize. Defaults to current visitor IP.
	 * @return string Hashed IP (64 char hex string) or empty string if no IP.
	 */
	public static function get_anonymized_ip( $ip = '' ) {
		if ( empty( $ip ) ) {
			$ip = self::visitor_ip();
		}

		if ( empty( $ip ) ) {
			return '';
		}

		// Use daily rotating salt to prevent long-term tracking.
		$daily_salt = wp_hash( gmdate( 'Y-m-d' ) );

		return hash( 'sha256', $ip . $daily_salt );
	}

	/**
	 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * The visitor's IP address: the one getter for rate limits, hashes and
	 * the audit log in both plugins (card 10578423149).
	 *
	 * A forwarding header is trusted only when the request came from a
	 * proxy that sets it: CF-Connecting-IP when REMOTE_ADDR is one of
	 * Cloudflare's ranges, X-Forwarded-For when REMOTE_ADDR is a loopback
	 * or private address (a proxy on the same host or network). Anything
	 * else is REMOTE_ADDR, so a visitor cannot pick their own address by
	 * sending a header.
	 *
	 * @since 3.2.0
	 * @return string Valid IP, or '' when none is available.
	 */
	public static function visitor_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) ) : '';
		$remote = filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
		$ip     = $remote;

		if ( '' !== $remote ) {
			if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::ip_in_ranges( $remote, self::cloudflare_ranges() ) ) {
				$cf = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
				$ip = filter_var( $cf, FILTER_VALIDATE_IP ) ? $cf : $remote;
			} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && self::is_private_ip( $remote ) ) {
				$ip = self::client_from_forwarded( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ), $remote );
			}
		}

		/**
		 * Filter the visitor IP, for a proxy this plugin does not trust on
		 * its own (a load balancer with a public address, a CDN other than
		 * Cloudflare). Return a valid IP; anything else falls back to the
		 * address worked out above.
		 *
		 * @since 3.2.0
		 * @param string $ip          Visitor IP worked out from REMOTE_ADDR and trusted headers.
		 * @param string $remote_addr REMOTE_ADDR as received.
		 */
		$filtered = apply_filters( 'wbam_visitor_ip', $ip, $remote );

		return is_string( $filtered ) && filter_var( $filtered, FILTER_VALIDATE_IP ) ? $filtered : $ip;
	}

	/**
	 * Cloudflare's ranges, filterable for a list newer than this release.
	 *
	 * @return string[] CIDR ranges.
	 */
	private static function cloudflare_ranges() {
		/**
		 * Filter the Cloudflare edge ranges trusted for CF-Connecting-IP.
		 *
		 * @since 3.2.0
		 * @param string[] $ranges CIDR ranges (IPv4 and IPv6).
		 */
		return (array) apply_filters( 'wbam_cloudflare_ip_ranges', self::CLOUDFLARE_RANGES );
	}

	/**
	 * The client in an X-Forwarded-For chain: the last address that is not
	 * a private proxy, reading from the proxy nearest to us.
	 *
	 * @param string $header   Header value.
	 * @param string $fallback Address to use when the header has no valid entry.
	 * @return string
	 */
	private static function client_from_forwarded( $header, $fallback ) {
		$valid = array_values( array_filter( array_map( 'trim', explode( ',', $header ) ), static fn( $candidate ) => (bool) filter_var( $candidate, FILTER_VALIDATE_IP ) ) );

		foreach ( array_reverse( $valid ) as $candidate ) {
			if ( ! self::is_private_ip( $candidate ) ) {
				return $candidate;
			}
		}

		return $valid ? $valid[0] : $fallback;
	}

	/**
	 * Whether an address is loopback, private or otherwise reserved.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	private static function is_private_ip( $ip ) {
		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Whether an IP falls in any of the CIDR ranges (IPv4 or IPv6).
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges CIDR ranges.
	 * @return bool
	 */
	public static function ip_in_ranges( $ip, array $ranges ) {
		$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $packed ) {
			return false;
		}

		foreach ( $ranges as $range ) {
			$parts = explode( '/', (string) $range, 2 );
			$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
			if ( false === $net || strlen( $net ) !== strlen( $packed ) ) {
				continue;
			}
			$bits  = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
			$bytes = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( substr( $packed, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return true;
			}
			$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
			if ( ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Generate a visitor hash for anonymous tracking.
	 *
	 * Combines IP, User-Agent, and daily salt for unique but anonymous visitor identification.
	 *
	 * @return string 64 character hex hash.
	 */
	public static function get_visitor_hash() {
		$ip             = self::visitor_ip();
		$user_agent_raw = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$daily_salt     = wp_hash( gmdate( 'Y-m-d' ) );

		return hash( 'sha256', $ip . $user_agent_raw . $daily_salt );
	}

	/**
	 * IP address for storage: always the salted one-way hash, never the raw
	 * address (owner decision 6a, card 10344382999). Email captures and
	 * partnership inquiries store this; there is no setting that stores a
	 * raw IP.
	 *
	 * @return string 64-character hash, or '' when no IP is available.
	 */
	public static function get_storage_ip() {
		return self::get_anonymized_ip();
	}

	/**
	 * Whether the current request looks like a bot or crawler, so it is not
	 * counted as an impression or billed. One list for Free and Pro.
	 *
	 * @since 3.2.0
	 * @return bool
	 */
	public static function is_bot() {
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		if ( '' === $user_agent ) {
			return true;
		}

		/**
		 * Filter the user-agent fragments treated as bots.
		 *
		 * @param string[] $bot_patterns Lower-case fragments.
		 */
		$patterns = apply_filters(
			'wbam_bot_patterns',
			array( 'googlebot', 'bingbot', 'slurp', 'duckduckbot', 'baiduspider', 'yandexbot', 'sogou', 'exabot', 'facebot', 'facebookexternalhit', 'ia_archiver', 'mj12bot', 'semrushbot', 'ahrefsbot', 'dotbot', 'petalbot', 'bytespider', 'applebot', 'twitterbot', 'linkedinbot', 'pinterest', 'crawler', 'spider', 'bot/', 'bot;', 'headless', 'phantomjs', 'selenium', 'puppeteer', 'scraper', 'wget', 'curl/', 'python-requests', 'python-urllib', 'java/', 'httpclient', 'go-http-client', 'apache-httpclient', 'libwww-perl', 'mediapartners', 'lighthouse', 'slackbot', 'slack-imgproxy', 'whatsapp', 'skypeuripreview', 'telegrambot', 'discordbot', 'redditbot', 'embedly', 'iframely', 'vkshare', 'bitlybot', 'google-inspectiontool', 'microsoftpreview' )
		);

		foreach ( (array) $patterns as $pattern ) {
			if ( '' !== $pattern && false !== strpos( $user_agent, (string) $pattern ) ) {
				return true;
			}
		}

		return false;
	}
}
