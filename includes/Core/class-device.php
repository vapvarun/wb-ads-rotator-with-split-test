<?php
/**
 * One reading of the visitor's device, OS and browser.
 *
 * Targeting, analytics and link stats used four detectors that disagreed:
 * an iPad was "tablet" to targeting and "mobile" to analytics and link
 * stats, and iPhones were recorded as macOS (card 10578407286). Every
 * reader now asks this class.
 *
 * @package WB_Ad_Manager
 * @since   3.2.0
 */

namespace WBAM\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Device
 */
class Device {

	/**
	 * Per-request result for the current visitor.
	 *
	 * @var string|null
	 */
	private static $current_type = null;

	/**
	 * The current request's user agent.
	 *
	 * @return string
	 */
	public static function user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/**
	 * Device type of the current visitor: desktop, tablet or mobile.
	 * Client hints first, then the user agent, then wp_is_mobile().
	 *
	 * @return string
	 */
	public static function type() {
		if ( null !== self::$current_type ) {
			return self::$current_type;
		}

		$ua     = self::user_agent();
		$device = self::type_from_client_hints( $ua );
		if ( 'desktop' === $device ) {
			$device = self::type_from_user_agent( $ua );
		}
		if ( 'unknown' === $device ) {
			$device = 'desktop';
		}
		if ( 'desktop' === $device && function_exists( 'wp_is_mobile' ) && wp_is_mobile() ) {
			$device = 'mobile';
		}

		/**
		 * Filter the detected device type.
		 *
		 * @since 2.x
		 * @param string $device     desktop, tablet or mobile.
		 * @param string $user_agent The visitor's user agent.
		 */
		self::$current_type = (string) apply_filters( 'wbam_detected_device', $device, $ua );

		return self::$current_type;
	}

	/**
	 * Forget the per-request result (tests; a changed user agent).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$current_type = null;
	}

	/**
	 * Device type from a user agent alone: desktop, tablet, mobile or
	 * unknown (empty user agent).
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function type_from_user_agent( $ua ) {
		$ua = (string) $ua;
		if ( '' === $ua ) {
			return 'unknown';
		}

		// Tablets first: several match mobile patterns too.
		$tablet_patterns = array(
			'/ipad/i',
			'/macintosh.*mobile/i', // iPadOS 13+ asking for the desktop site.
			'/android(?!.*mobile)/i',
			'/kindle|silk|kftt|kfot|kfjwa|kfjwi|kfsowi|kfthwa|kfthwi|kfapwa|kfapwi|kfdowi|kfgiwi|kffowi|kfmewi|kftbwi|kfarwi|kfaswi|kfsawa|kfsawi|kfauwi/i',
			'/tablet|playbook|nexus\s*(?:7|9|10)/i',
			'/samsung.*tablet|gt-p|sm-t|sm-p/i',
			'/surface|tab\s/i',
		);
		foreach ( $tablet_patterns as $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				return 'tablet';
			}
		}

		$mobile_patterns = array(
			'/iphone|ipod/i',
			'/android.*mobile/i',
			'/windows\s*phone|iemobile|wpdesktop/i',
			'/blackberry|bb10|rim\s*tablet/i',
			'/opera\s*(mini|mobi)/i',
			'/mobile|webos|palm|symbian|nokia|samsung.*mobile|lg[-;\/\s]|htc[-;\/\s]|mot[-;\/\s]|sonyericsson|sie-|portalmmm|blazer|avantgo|danger|elaine|hiptop|fennec|maemo|iris|3g_t|g1\su|mobile\ssafari/i',
			'/vodafone|o2|pocket|wap|midp|cldc|j2me|docomo|au-mic|softbank|kddi|obigo|netfront/i',
			'/smart-tv|googletv|appletv|hbbtv|pov_tv|netcast\.tv/i',
		);
		foreach ( $mobile_patterns as $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				return 'mobile';
			}
		}

		return 'desktop';
	}

	/**
	 * Device type from Sec-CH-UA client hints, 'desktop' when they say
	 * nothing.
	 *
	 * @param string $ua User agent (Android tablet check).
	 * @return string
	 */
	private static function type_from_client_hints( $ua ) {
		if ( ! isset( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] ) ) {
			return 'desktop';
		}
		$mobile = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] ) ), '"? ' );
		if ( '1' !== $mobile && 'true' !== strtolower( $mobile ) ) {
			return 'desktop';
		}
		$platform = isset( $_SERVER['HTTP_SEC_CH_UA_PLATFORM'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_CH_UA_PLATFORM'] ) ), '"' ) ) : '';
		if ( 'android' === $platform && preg_match( '/android/i', $ua ) && ! preg_match( '/mobile/i', $ua ) ) {
			return 'tablet';
		}
		return 'mobile';
	}

	/**
	 * Operating system: Windows, iOS, macOS, Android, Linux, Chrome OS,
	 * other or unknown. First match wins, so iOS ("like Mac OS X") is
	 * tested before macOS.
	 *
	 * @param string|null $ua User agent; the current request's when null.
	 * @return string
	 */
	public static function os( $ua = null ) {
		$ua = null === $ua ? self::user_agent() : (string) $ua;
		if ( '' === $ua ) {
			return 'unknown';
		}
		$map = array(
			'Windows'   => '/Windows NT/',
			'iOS'       => '/iPhone|iPad|iPod/',
			'macOS'     => '/Mac OS X/',
			'Android'   => '/Android/',
			'Chrome OS' => '/CrOS/',
			'Linux'     => '/Linux/',
		);
		foreach ( $map as $os => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				return $os;
			}
		}
		return 'other';
	}

	/**
	 * Browser name (no version): Edge, Opera, Firefox, Chrome, Safari, IE,
	 * other or unknown. Edge and Opera send "Chrome" too, so they are
	 * tested first.
	 *
	 * @param string|null $ua User agent; the current request's when null.
	 * @return string
	 */
	public static function browser( $ua = null ) {
		$ua = null === $ua ? self::user_agent() : (string) $ua;
		if ( '' === $ua ) {
			return 'unknown';
		}
		$map = array(
			'Edge'    => '/Edg(e|A|iOS)?\//',
			'Opera'   => '/OPR\/|Opera/',
			'Firefox' => '/Firefox\/|FxiOS\//',
			'Chrome'  => '/Chrome\/|CriOS\//',
			'Safari'  => '/Safari\//',
			'IE'      => '/MSIE |Trident\//',
		);
		foreach ( $map as $browser => $pattern ) {
			if ( preg_match( $pattern, $ua ) ) {
				return $browser;
			}
		}
		return 'other';
	}
}
