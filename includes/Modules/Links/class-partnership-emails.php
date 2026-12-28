<?php
/**
 * Partnership Emails Class
 *
 * Handles email notifications for partnership events.
 *
 * @package WB_Ad_Manager
 * @since   2.2.0
 */

namespace WBAM\Modules\Links;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
use WBAM\Core\Singleton;

/**
 * Partnership Emails class.
 */
class Partnership_Emails {

	use Singleton;

	/**
	 * Constructor.
	 */
	protected function __construct() {
		// Nothing to construct.
	}

	/**
	 * Initialize email hooks.
	 */
	public function init() {
		// Admin notification on new inquiry.
		add_action( 'wbam_partnership_created', array( $this, 'notify_admin_new_inquiry' ) );

		// Notify requester on acceptance.
		add_action( 'wbam_partnership_accepted', array( $this, 'notify_requester_accepted' ) );

		// Notify requester on rejection.
		add_action( 'wbam_partnership_rejected', array( $this, 'notify_requester_rejected' ) );

		// Allow custom email templates via filters.
		add_filter( 'wbam_partnership_email_headers', array( $this, 'get_email_headers' ) );
	}

	/**
	 * Send email notification to admin when new inquiry is submitted.
	 *
	 * @param Partnership $partnership Partnership object.
	 */
	public function notify_admin_new_inquiry( $partnership ) {
		/**
		 * Filter whether the admin new-inquiry notification email sends.
		 *
		 * @since 2.0.0
		 * @param bool        $send        Whether to send the email. Default true.
		 * @param Partnership $partnership Partnership object the inquiry was submitted for.
		 */
		if ( ! apply_filters( 'wbam_send_partnership_admin_notification', true, $partnership ) ) {
			return;
		}

		$admin_email = get_option( 'admin_email' );
		$site_name   = get_bloginfo( 'name' );

		$subject = sprintf(
			/* translators: 1: site name, 2: the requester's name */
			__( '[%1$s] New link partnership request from %2$s', 'wb-ads-rotator-with-split-test' ),
			$site_name,
			$partnership->name
		);

		$parts   = $this->get_email_parts( 'admin_new', $partnership );
		$message = $this->get_admin_notification_message( $partnership, $parts );

		$this->send_email( $admin_email, $subject, $message, $parts );
	}

	/**
	 * Send email notification to requester when partnership is accepted.
	 *
	 * @param Partnership $partnership Partnership object.
	 */
	public function notify_requester_accepted( $partnership ) {
		/**
		 * Filter whether the requester's "accepted" notification email sends.
		 *
		 * @since 2.0.0
		 * @param bool        $send        Whether to send the email. Default true.
		 * @param Partnership $partnership Partnership object that was accepted.
		 */
		if ( ! apply_filters( 'wbam_send_partnership_accepted_notification', true, $partnership ) ) {
			return;
		}

		$site_name = get_bloginfo( 'name' );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Your link partnership request was accepted', 'wb-ads-rotator-with-split-test' ),
			$site_name
		);

		$parts   = $this->get_email_parts( 'accepted', $partnership );
		$message = $this->get_accepted_notification_message( $partnership, $parts );

		$this->send_email( $partnership->email, $subject, $message, $parts );
	}

	/**
	 * Send email notification to requester when partnership is rejected.
	 *
	 * @param Partnership $partnership Partnership object.
	 */
	public function notify_requester_rejected( $partnership ) {
		/**
		 * Filter whether the requester's "rejected" notification email sends.
		 *
		 * @since 2.0.0
		 * @param bool        $send        Whether to send the email. Default true.
		 * @param Partnership $partnership Partnership object that was rejected.
		 */
		if ( ! apply_filters( 'wbam_send_partnership_rejected_notification', true, $partnership ) ) {
			return;
		}

		$site_name = get_bloginfo( 'name' );

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Your link partnership request was not accepted', 'wb-ads-rotator-with-split-test' ),
			$site_name
		);

		$parts   = $this->get_email_parts( 'rejected', $partnership );
		$message = $this->get_rejected_notification_message( $partnership, $parts );

		$this->send_email( $partnership->email, $subject, $message, $parts );
	}

	/**
	 * The parts of a partnership email: who it greets, what happened, the
	 * request's details, the owner's reply and the one next step. Free sends
	 * them as plain text (to_plain_text()); Pro lays the same parts out in
	 * its branded template with a button (wbam_partnership_pre_send_email).
	 *
	 * @since 3.2.0
	 * @param string      $kind        'admin_new', 'accepted' or 'rejected'.
	 * @param Partnership $partnership Partnership object.
	 * @return array<string,mixed> kind, greeting, intro, details (label => value), reply, next, button_label, button_url, partnership.
	 */
	public function get_email_parts( $kind, $partnership ) {
		$site_name = get_bloginfo( 'name' );
		$budget    = null !== $partnership->budget_min || null !== $partnership->budget_max ? $partnership->get_budget_range() : '';
		$page      = $partnership->target_post_id ? (string) $partnership->get_target_post_title() : '';
		$parts     = array(
			'kind'         => $kind,
			/* translators: %s: requester name */
			'greeting'     => sprintf( __( 'Hi %s,', 'wb-ads-rotator-with-split-test' ), $partnership->name ),
			'intro'        => '',
			'details'      => array(),
			'reply'        => 'admin_new' === $kind ? '' : $partnership->get_reply_text(),
			'next'         => '',
			'button_label' => '',
			'button_url'   => '',
			'partnership'  => $partnership,
		);

		if ( 'admin_new' === $kind ) {
			$parts['greeting'] = '';
			/* translators: 1: requester name, 2: site name */
			$parts['intro']        = sprintf( __( '%1$s sent a link partnership request on %2$s.', 'wb-ads-rotator-with-split-test' ), $partnership->name, $site_name );
			$parts['details']      = array_filter(
				array(
					__( 'Name', 'wb-ads-rotator-with-split-test' )         => (string) $partnership->name,
					__( 'Email', 'wb-ads-rotator-with-split-test' )        => (string) $partnership->email,
					__( 'Website', 'wb-ads-rotator-with-split-test' )      => (string) $partnership->website_url,
					__( 'Request type', 'wb-ads-rotator-with-split-test' ) => $partnership->get_type_label(),
					__( 'Anchor text', 'wb-ads-rotator-with-split-test' )  => (string) $partnership->anchor_text,
					__( 'Page for the link', 'wb-ads-rotator-with-split-test' ) => $page,
					__( 'Budget', 'wb-ads-rotator-with-split-test' )       => $budget,
					__( 'Message', 'wb-ads-rotator-with-split-test' )      => (string) $partnership->message,
				),
				array( __CLASS__, 'has_text' )
			);
			$parts['next']         = __( 'Accept or reject it from your Partnership Requests screen.', 'wb-ads-rotator-with-split-test' );
			$parts['button_label'] = __( 'Review the request', 'wb-ads-rotator-with-split-test' );
			$parts['button_url']   = admin_url( 'admin.php?page=wbam-partnerships&view=' . $partnership->id );
		} else {
			$parts['details'] = array_filter(
				array(
					__( 'Request type', 'wb-ads-rotator-with-split-test' ) => $partnership->get_type_label(),
					__( 'Your website', 'wb-ads-rotator-with-split-test' ) => (string) $partnership->website_url,
					__( 'Anchor text', 'wb-ads-rotator-with-split-test' )  => (string) $partnership->anchor_text,
					__( 'Page for the link', 'wb-ads-rotator-with-split-test' ) => $page,
					__( 'Budget', 'wb-ads-rotator-with-split-test' )       => $budget,
				),
				array( __CLASS__, 'has_text' )
			);
			if ( 'accepted' === $kind ) {
				/* translators: %s: site name */
				$parts['intro'] = sprintf( __( 'Your link partnership request for %s was accepted.', 'wb-ads-rotator-with-split-test' ), $site_name );
				$parts['next']  = __( 'Next step: the site owner will contact you to agree the details. You can reply to this email at any time.', 'wb-ads-rotator-with-split-test' );
			} else {
				/* translators: %s: site name */
				$parts['intro'] = sprintf( __( 'Your link partnership request for %s was not accepted this time.', 'wb-ads-rotator-with-split-test' ), $site_name );
				$parts['next']  = __( 'You are welcome to send a new request if things change, or reply to this email with any questions.', 'wb-ads-rotator-with-split-test' );
			}
			$parts['button_label'] = __( 'Visit the site', 'wb-ads-rotator-with-split-test' );
			$parts['button_url']   = home_url( '/' );
		}

		/**
		 * Filter the parts of a partnership email before it is written out.
		 *
		 * @since 3.2.0
		 * @param array       $parts       Greeting, intro, details (label => value), reply, next, button_label, button_url.
		 * @param string      $kind        'admin_new', 'accepted' or 'rejected'.
		 * @param Partnership $partnership Partnership object.
		 */
		return apply_filters( 'wbam_partnership_email_parts', $parts, $kind, $partnership );
	}

	/**
	 * Whether a value has text (array_filter() callback; 0 counts as text).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function has_text( $value ) {
		return '' !== trim( (string) $value );
	}

	/**
	 * Write email parts out as a plain-text body.
	 *
	 * @since 3.2.0
	 * @param array<string,mixed> $parts From get_email_parts().
	 * @return string
	 */
	public static function to_plain_text( $parts ) {
		$blocks = array_filter( array( (string) ( $parts['greeting'] ?? '' ), (string) ( $parts['intro'] ?? '' ) ), array( __CLASS__, 'has_text' ) );
		$lines  = array();
		foreach ( (array) ( $parts['details'] ?? array() ) as $label => $value ) {
			/* translators: 1: detail label, e.g. "Website", 2: its value */
			$lines[] = sprintf( __( '%1$s: %2$s', 'wb-ads-rotator-with-split-test' ), $label, $value );
		}
		if ( $lines ) {
			$blocks[] = implode( "\n", $lines );
		}
		if ( '' !== (string) ( $parts['reply'] ?? '' ) ) {
			/* translators: %s: the site owner's reply, one or more lines */
			$blocks[] = sprintf( __( "Reply from the site owner:\n%s", 'wb-ads-rotator-with-split-test' ), $parts['reply'] );
		}
		if ( '' !== (string) ( $parts['next'] ?? '' ) ) {
			$blocks[] = $parts['next'];
		}
		if ( '' !== (string) ( $parts['button_url'] ?? '' ) ) {
			/* translators: 1: link label, e.g. "Review the request", 2: its address */
			$blocks[] = sprintf( __( '%1$s: %2$s', 'wb-ads-rotator-with-split-test' ), $parts['button_label'], $parts['button_url'] );
		}
		return implode( "\n\n", $blocks ) . "\n";
	}

	/**
	 * Get admin notification message.
	 *
	 * @param Partnership $partnership Partnership object.
	 * @param array<string,mixed> $parts       From get_email_parts().
	 * @return string
	 */
	private function get_admin_notification_message( $partnership, $parts ) {
		$message = self::to_plain_text( $parts );

		/**
		 * Filter the plain-text body of the admin new-inquiry notification email.
		 *
		 * @since 2.0.0
		 * @param string      $message     Rendered email body.
		 * @param Partnership $partnership Partnership object the inquiry was submitted for.
		 */
		return apply_filters( 'wbam_partnership_admin_notification_message', $message, $partnership );
	}

	/**
	 * Get accepted notification message.
	 *
	 * @param Partnership $partnership Partnership object.
	 * @param array<string,mixed> $parts       From get_email_parts().
	 * @return string
	 */
	private function get_accepted_notification_message( $partnership, $parts ) {
		$message = self::to_plain_text( $parts );

		/**
		 * Filter the plain-text body of the requester's "accepted" notification email.
		 *
		 * @since 2.0.0
		 * @param string      $message     Rendered email body.
		 * @param Partnership $partnership Partnership object that was accepted.
		 */
		return apply_filters( 'wbam_partnership_accepted_notification_message', $message, $partnership );
	}

	/**
	 * Get rejected notification message.
	 *
	 * @param Partnership $partnership Partnership object.
	 * @param array<string,mixed> $parts       From get_email_parts().
	 * @return string
	 */
	private function get_rejected_notification_message( $partnership, $parts ) {
		$message = self::to_plain_text( $parts );

		/**
		 * Filter the plain-text body of the requester's "rejected" notification email.
		 *
		 * @since 2.0.0
		 * @param string      $message     Rendered email body.
		 * @param Partnership $partnership Partnership object that was rejected.
		 */
		return apply_filters( 'wbam_partnership_rejected_notification_message', $message, $partnership );
	}

	/**
	 * Send email.
	 *
	 * @param string $to      Recipient email.
	 * @param string $subject Email subject.
	 * @param string $message Email message.
	 * @param array<string,mixed> $parts The message's parts (get_email_parts()), for a layout that builds its own.
	 * @return bool
	 */
	private function send_email( $to, $subject, $message, $parts = array() ) {
		// A subject is plain text; the stored site name holds entities.
		$subject = wp_specialchars_decode( $subject, ENT_QUOTES );

		/**
		 * Short-circuit sending a partnership email, e.g. to route it through
		 * another mailer or email layout.
		 *
		 * @since 3.2.0
		 *
		 * @param bool|null $sent    Null to send with wp_mail() as plain text; a bool to skip it and report that result.
		 * @param string    $to      Recipient email.
		 * @param string    $subject Email subject.
		 * @param string    $message Plain-text email body.
		 * @param array     $parts   Since 3.2.0: the body's parts (greeting, intro, details, reply, next, button),
		 *                           see get_email_parts(). Use them only while $message is still
		 *                           to_plain_text( $parts ): a site that filtered the body wants its own text.
		 */
		$sent = apply_filters( 'wbam_partnership_pre_send_email', null, $to, $subject, $message, $parts );

		if ( null === $sent ) {
			/**
			 * Filter the wp_mail() headers used for a partnership email. This
			 * class's own get_email_headers() adds the plain-text Content-Type
			 * and From header at default priority.
			 *
			 * @since 2.0.0
			 * @param string[] $headers Email headers. Empty until a callback adds to it.
			 */
			$headers = apply_filters( 'wbam_partnership_email_headers', array() );
			$sent    = wp_mail( $to, $subject, $message, $headers );
		}

		/**
		 * Fires after a partnership email has been sent (or skipped/failed).
		 *
		 * @since 2.0.0
		 * @param string    $to      Recipient email.
		 * @param string    $subject Email subject.
		 * @param string    $message Plain-text email body.
		 * @param bool|null $sent    wp_mail()'s result, or the pre_send_email filter's result.
		 */
		do_action( 'wbam_partnership_email_sent', $to, $subject, $message, $sent );

		return $sent;
	}

	/**
	 * Get default email headers.
	 *
	 * @param array $headers Existing headers.
	 * @return array
	 */
	public function get_email_headers( $headers = array() ) {
		$site_name   = get_bloginfo( 'name' );
		$admin_email = get_option( 'admin_email' );

		$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		$headers[] = sprintf( 'From: %s <%s>', $site_name, $admin_email );

		return $headers;
	}
}
