<?php
/**
 * Partnership status changes: every path (detail form, Accept link, bulk,
 * REST) goes through Partnership_Manager::set_status(), which emails the
 * requester once per real change, moves responded_at only then, and keeps
 * saved notes unless new ones were submitted.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Free;

use WBAM\Modules\Links\Partnership_Admin;
use WBAM\Modules\Links\Partnership_Manager;
use WP_UnitTestCase;

class Test_Partnership_Status_Change extends WP_UnitTestCase {

	/**
	 * Recipients of every mail sent during the test.
	 *
	 * @var string[]
	 */
	private $mail_to = array();

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		$this->mail_to          = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10, 2 );
		add_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
	}

	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_mail' ), 10 );
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		$_GET  = array();
		$_POST = array();
		unset( $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	/**
	 * Record the recipient and stop the real send.
	 *
	 * @param null|bool $short Short-circuit value.
	 * @param array     $atts  wp_mail() arguments.
	 * @return bool
	 */
	public function capture_mail( $short, $atts ) {
		$this->mail_to[] = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : $atts['to'];
		return true;
	}

	public function stop_redirect() {
		throw new \RuntimeException( 'redirected' );
	}

	private function inquiry( string $name ): int {
		$p = Partnership_Manager::get_instance()->create(
			array(
				'name'             => $name,
				'email'            => strtolower( $name ) . '@example.com',
				'website_url'      => 'https://example.com/' . $name,
				'partnership_type' => 'paid_link',
				'message'          => 'Hello',
			)
		);
		$this->mail_to = array(); // Drop the admin new-inquiry mail.
		return (int) ( is_object( $p ) ? $p->id : $p );
	}

	private function run_actions(): void {
		try {
			Partnership_Admin::get_instance()->handle_actions();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}
	}

	private function submit_detail_form( int $id, string $status, string $notes ): void {
		$_GET  = array( 'page' => 'wbam-partnerships' );
		$_POST = array(
			'wbam_update_partnership' => '1',
			'wbam_partnership_nonce'  => wp_create_nonce( 'wbam_update_partnership' ),
			'partnership_id'          => (string) $id,
			'admin_notes'             => $notes,
			'status'                  => $status,
		);
		$this->run_actions();
	}

	private function mails_to( string $email ): int {
		return count( array_keys( $this->mail_to, $email, true ) );
	}

	public function test_dropdown_status_change_sends_one_email(): void {
		$id = $this->inquiry( 'Dora' );

		$this->submit_detail_form( $id, 'accepted', 'Looks good' );

		$p = Partnership_Manager::get_instance()->get( $id );
		$this->assertSame( 'accepted', $p->status );
		$this->assertSame( 'Looks good', $p->admin_notes );
		$this->assertNotEmpty( $p->responded_at );
		$this->assertSame( 1, $this->mails_to( 'dora@example.com' ), 'Choosing Accepted in Update Status emails the requester once.' );
	}

	public function test_save_notes_alone_keeps_status_and_responded_at(): void {
		$manager = Partnership_Manager::get_instance();
		$id      = $this->inquiry( 'Eve' );
		$manager->accept( $id );
		$manager->update( $id, array( 'responded_at' => '2026-01-02 03:04:05' ) );
		$this->mail_to = array();

		// The dropdown is preselected with the current status on the real screen.
		$this->submit_detail_form( $id, 'accepted', 'Follow up in March' );

		$p = $manager->get( $id );
		$this->assertSame( 'accepted', $p->status );
		$this->assertSame( '2026-01-02 03:04:05', $p->responded_at, 'Saving notes must not move the Responded date.' );
		$this->assertSame( 'Follow up in March', $p->admin_notes );
		$this->assertSame( array(), $this->mail_to, 'Saving notes sends no email.' );
	}

	public function test_accept_link_keeps_saved_notes(): void {
		$manager = Partnership_Manager::get_instance();
		$id      = $this->inquiry( 'Finn' );
		$manager->update( $id, array( 'admin_notes' => 'Called them Tuesday' ) );

		$_GET = array(
			'page'           => 'wbam-partnerships',
			'action'         => 'accept',
			'partnership_id' => (string) $id,
			'_wpnonce'       => wp_create_nonce( 'wbam_partnership_accept_' . $id ),
		);
		$this->run_actions();

		$p = $manager->get( $id );
		$this->assertSame( 'accepted', $p->status );
		$this->assertSame( 'Called them Tuesday', $p->admin_notes, 'Accept must not blank the saved notes.' );
		$this->assertSame( 1, $this->mails_to( 'finn@example.com' ) );
	}

	public function test_bulk_accept_sends_one_email_each(): void {
		$ids = array( $this->inquiry( 'Gus' ), $this->inquiry( 'Hal' ) );
		// One already accepted: a second accept is not news and sends nothing.
		Partnership_Manager::get_instance()->accept( $ids[1] );
		$this->mail_to = array();
		$ids[]         = $this->inquiry( 'Ivy' );

		$_GET                 = array(
			'page'            => 'wbam-partnerships',
			'action'          => 'accept',
			'partnership_ids' => array_map( 'strval', $ids ),
			'_wpnonce'        => wp_create_nonce( 'bulk-partnerships' ),
		);
		$_REQUEST['_wpnonce'] = $_GET['_wpnonce'];
		$this->run_actions();

		$this->assertSame( 1, $this->mails_to( 'gus@example.com' ) );
		$this->assertSame( 0, $this->mails_to( 'hal@example.com' ), 'An already-accepted inquiry is not emailed again.' );
		$this->assertSame( 1, $this->mails_to( 'ivy@example.com' ) );
	}

	public function test_rest_status_change_keeps_notes_and_emails_once(): void {
		$manager = Partnership_Manager::get_instance();
		$id      = $this->inquiry( 'Jo' );
		$manager->update( $id, array( 'admin_notes' => 'Keep this' ) );

		$request = new \WP_REST_Request( 'PUT', '/wbam/v1/partnerships/' . $id );
		$request->set_param( 'status', 'rejected' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Keep this', $manager->get( $id )->admin_notes );
		$this->assertSame( 1, $this->mails_to( 'jo@example.com' ) );
	}

	public function test_unknown_status_is_refused(): void {
		$id = $this->inquiry( 'Kim' );
		$this->assertFalse( Partnership_Manager::get_instance()->set_status( $id, 'bogus' ) );
		$this->assertSame( 'pending', Partnership_Manager::get_instance()->get( $id )->status );
	}
}
