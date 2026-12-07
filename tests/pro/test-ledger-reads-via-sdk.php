<?php
/**
 * Pro reads the Credits ledger only through the SDK (card 10510738049).
 *
 * Each reader that used raw SQL on the ledger table now calls the SDK
 * (1.14.0 query args). These tests run the old SQL, kept here verbatim,
 * against one seeded ledger and require the same numbers and rows: pre-1.9
 * rows with no reason, refund-type rows with and without an item, item-linked
 * top-ups, admin adjustments, notes, several users.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Credits_Bridge;
use WBAM_Pro\Core\Revenue_Ledger;
use WBAM_Pro\Core\Revenue_Query;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;

class Test_Ledger_Reads_Via_Sdk extends Pro_Test_Case {

	/** @var object[] */
	private array $advertisers = array();

	public function set_up(): void {
		parent::set_up();
		global $wpdb;

		$names = array( 'Acme Widgets', 'Blue Harbor', 'Cedar Lane' );
		foreach ( $names as $i => $company ) {
			$user = (int) self::factory()->user->create(
				array(
					'user_login'   => 'ledger_user_' . $i,
					'display_name' => 'Ledger Person ' . $i,
					'user_email'   => 'person' . $i . '@example.test',
				)
			);
			$adv  = Advertiser_Manager::get_instance()->get_or_create( $user );
			Advertiser_Manager::get_instance()->update( $adv->id, array( 'company_name' => $company ) );
			$this->advertisers[] = Advertiser_Manager::get_instance()->get( $adv->id );
		}

		list( $a, $b, $c ) = $this->advertisers;
		Credits_Bridge::topup( $a->id, 500, 'Grant for Acme widgets' ); // Matches by note and by company: overlapping parts.
		Credits_Bridge::charge( $a->id, 98, 11, 'Package A', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::charge( $a->id, 20, 13, 'Package C', false, Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::credit( $a->id, 20, 13, 'Refund for rejected ad submission', Revenue_Ledger::SOURCE_AD_PACKAGE );
		Credits_Bridge::adjust( $a->id, -30, 'Admin debit adjustment' );
		Credits_Bridge::topup( $b->id, 200, 'Widget welcome credit' );
		Credits_Bridge::charge( $b->id, 49, 21, 'Featured listing', false, Revenue_Ledger::SOURCE_AD_PACKAGE );

		// Rows only an older SDK or another path wrote: no reason, refund
		// entry type with and without an item, a hold.
		$table = $wpdb->prefix . 'wbam_credit_ledger';
		$rows  = array(
			array( $c->user_id, 'topup', 7000, 0, 'Credits from WooCommerce order #9', '' ),
			array( $c->user_id, 'deduction', -1500, 31, 'Legacy charge', '' ),
			array( $c->user_id, 'refund', 500, 31, 'Legacy refund', '' ),
			array( $c->user_id, 'refund', 250, 0, 'Unlinked refund', '' ),
			array( $b->user_id, 'hold', -300, 22, 'Legacy hold', '' ),
		);
		foreach ( $rows as list( $user_id, $type, $amount, $item, $note, $reason ) ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'user_id'    => $user_id,
					'entry_type' => $type,
					'amount'     => $amount,
					'item_id'    => $item,
					'note'       => $note,
					'reason'     => $reason,
					'created_at' => '2026-11-02 10:00:00',
				)
			);
		}
		self::flush_credits_balance_cache();
	}

	// ----- The old raw SQL, verbatim, as the reference. -----

	private function old_spent( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( -amount ), 0 ) FROM {$wpdb->prefix}wbam_credit_ledger WHERE user_id = %d AND item_id > 0 AND entry_type IN ( 'deduction', 'topup', 'refund' )", $user_id ) );
	}

	/** @return array{0:string,1:array} Old ledger_where(). */
	private function old_where( array $args ): array {
		global $wpdb;
		$kind_sql = array(
			'topup'     => "entry_type = 'topup' AND item_id = 0",
			'refund'    => "( entry_type = 'refund' OR ( entry_type = 'topup' AND item_id > 0 ) )",
			// Paid: deductions but the owner's corrections (no held-for-review notes in these rows).
			'deduction'  => "entry_type = 'deduction' AND COALESCE( reason, '' ) <> 'admin_adjust'",
			'correction' => "entry_type = 'deduction' AND reason = 'admin_adjust'",
		);
		$where    = array( '1=1' );
		$params   = array();
		if ( null !== ( $args['user_id'] ?? null ) ) {
			$ids = array_filter( array_map( 'absint', (array) $args['user_id'] ) );
			if ( $ids ) {
				$where[] = 'user_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
				$params  = array_merge( $params, $ids );
			}
		}
		if ( null !== ( $args['entry_type'] ?? null ) ) {
			$types   = array_filter( array_map( 'sanitize_key', (array) $args['entry_type'] ) );
			$where[] = 'entry_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
			$params  = array_merge( $params, $types );
		}
		if ( ! empty( $args['kind'] ) ) {
			$where[] = $kind_sql[ $args['kind'] ];
		}
		if ( null !== ( $args['item_id'] ?? null ) ) {
			$where[]  = 'item_id = %d';
			$params[] = absint( $args['item_id'] );
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = $args['date_from'];
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = $args['date_to'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[] = "( note LIKE %s
				OR user_id IN ( SELECT ID FROM {$wpdb->users} WHERE user_login LIKE %s OR display_name LIKE %s OR user_email LIKE %s )
				OR user_id IN ( SELECT user_id FROM {$wpdb->prefix}wbam_advertisers WHERE company_name LIKE %s ) )";
			$params  = array_merge( $params, array_fill( 0, 5, $like ) );
		}
		return array( implode( ' AND ', $where ), $params );
	}

	/** @return int[] Row ids the old query_ledger() returned, in its order. */
	private function old_ids( array $args ): array {
		global $wpdb;
		list( $where, $params ) = $this->old_where( $args );
		$orderby                = $args['orderby'] ?? 'id';
		$order                  = $args['order'] ?? 'DESC';
		// The SDK breaks ties by id; the old query left ties to MySQL.
		$tie = 'id' === $orderby ? '' : ", id {$order}";
		$sql = "SELECT id FROM {$wpdb->prefix}wbam_credit_ledger WHERE {$where} ORDER BY {$orderby} {$order}{$tie} LIMIT %d OFFSET %d";
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $params, array( $args['limit'] ?? 50, $args['offset'] ?? 0 ) ) ) ) );
	}

	private function old_count( array $args ): int {
		global $wpdb;
		list( $where, $params ) = $this->old_where( $args );
		$sql                    = "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_credit_ledger WHERE {$where}";
		return (int) $wpdb->get_var( $params ? $wpdb->prepare( $sql, $params ) : $sql );
	}

	// ----- Readers. -----

	public function test_total_spent_matches_the_old_sum(): void {
		foreach ( $this->advertisers as $adv ) {
			$expected = max( 0.0, round( $this->old_spent( (int) $adv->user_id ) / 100 - Credits_Bridge::get_reserved( $adv->id ) - Credits_Bridge::get_held_for_review( $adv->id ), 2 ) );
			$this->assertSame( (float) $expected, (float) Credits_Bridge::get_total_spent( $adv->id ), 'Advertiser ' . $adv->company_name );
		}
		$this->assertSame( 98.0, (float) Credits_Bridge::get_total_spent( $this->advertisers[0]->id ) );
	}

	public function test_wallet_totals_match_the_old_group_by(): void {
		global $wpdb;
		$user_ids = array_map( 'intval', wp_list_pluck( $this->advertisers, 'user_id' ) );
		$old      = $wpdb->get_results(
			"SELECT user_id, COALESCE( SUM( amount ), 0 ) AS balance,
				COALESCE( SUM( CASE WHEN item_id > 0 AND entry_type IN ( 'deduction', 'topup', 'refund' ) THEN -amount ELSE 0 END ), 0 ) AS spent
			FROM {$wpdb->prefix}wbam_credit_ledger WHERE user_id IN (" . implode( ',', $user_ids ) . ') GROUP BY user_id',
			OBJECT_K
		);
		$new      = Credits_Bridge::wallet_totals( array_merge( $user_ids, array( 999999 ) ) );

		$this->assertSame( array_map( 'intval', array_keys( $old ) ), array_map( 'intval', array_keys( $new ) ), 'Same users, none without rows.' );
		foreach ( $old as $user_id => $row ) {
			$this->assertSame( (float) ( $row->balance / 100 ), $new[ $user_id ]['balance'] );
			$this->assertSame( max( 0.0, round( $row->spent / 100 - $new[ $user_id ]['reserved'] - $new[ $user_id ]['held_for_review'], 2 ) ), $new[ $user_id ]['spent'] );
		}
	}

	/** Every Transactions filter, alone and combined, returns the old rows and count. */
	public function test_query_ledger_matches_the_old_query_for_every_filter(): void {
		$a     = $this->advertisers[0];
		$c     = $this->advertisers[2];
		$cases = array(
			array(),
			array( 'kind' => 'topup' ),
			array( 'kind' => 'refund' ),
			array( 'kind' => 'deduction' ),
			array( 'user_id' => (int) $c->user_id ),
			array( 'user_id' => array( (int) $a->user_id, (int) $c->user_id ) ),
			array( 'entry_type' => 'refund' ),
			array( 'item_id' => 13 ),
			array( 'date_from' => '2026-11-02 10:00:00', 'date_to' => '2026-11-02 10:00:00' ),
			array( 'date_to' => '2026-11-02 09:59:59' ),
			array( 'search' => 'widget' ),     // Company of A and a note of B: overlapping parts.
			array( 'search' => 'Ledger Person 2' ),
			array( 'search' => 'person1@example' ),
			array( 'search' => 'Legacy' ),
			array( 'search' => 'widget', 'kind' => 'refund' ),
			array( 'search' => 'cedar', 'kind' => 'refund', 'user_id' => (int) $c->user_id ),
			array( 'kind' => 'refund', 'orderby' => 'amount', 'order' => 'ASC' ),
			array( 'search' => 'widget', 'orderby' => 'created_at', 'order' => 'ASC' ),
			array( 'orderby' => 'user_id', 'order' => 'DESC', 'limit' => 3, 'offset' => 2 ),
			array( 'search' => 'widget', 'limit' => 2, 'offset' => 1 ),
		);

		foreach ( $cases as $args ) {
			$label = wp_json_encode( $args );
			$rows  = Credits_Bridge::query_ledger( $args );
			$this->assertSame( $this->old_ids( $args ), array_map( 'intval', wp_list_pluck( $rows, 'id' ) ), "Rows for {$label}" );
			$this->assertSame( $this->old_count( $args ), Credits_Bridge::query_ledger( $args + array( 'count_only' => true ) ), "Count for {$label}" );
		}
	}

	public function test_kind_counts_match_the_old_case_group_by(): void {
		foreach ( array( array(), array( 'search' => 'widget' ), array( 'user_id' => (int) $this->advertisers[2]->user_id ), array( 'search' => 'Legacy' ) ) as $args ) {
			$expected = array(
				'all'       => $this->old_count( $args ),
				'topup'     => $this->old_count( $args + array( 'kind' => 'topup' ) ),
				'refund'    => $this->old_count( $args + array( 'kind' => 'refund' ) ),
				'deduction'  => $this->old_count( $args + array( 'kind' => 'deduction' ) ),
				'hold'       => 0,
				'correction' => $this->old_count( $args + array( 'kind' => 'correction' ) ),
			);
			$this->assertSame( $expected, Credits_Bridge::count_ledger_by_kind( $args ), wp_json_encode( $args ) );
		}
	}

	public function test_billing_mismatches_match_the_old_join(): void {
		global $wpdb;
		delete_option( Revenue_Ledger::BACKFILL_OPTION );
		wp_cache_set_last_changed( Revenue_Ledger::CACHE_GROUP );

		$old = $wpdb->get_results(
			"SELECT a.id AS advertiser_id, SUM( -l.amount ) AS ledger, SUM( COALESCE( r.amount, 0 ) ) AS revenue
			FROM {$wpdb->prefix}wbam_credit_ledger l
			INNER JOIN {$wpdb->prefix}wbam_advertisers a ON a.user_id = l.user_id
			LEFT JOIN {$wpdb->prefix}wbam_revenue r ON r.ledger_id = l.id
			WHERE l.item_id > 0 AND l.entry_type IN ( 'deduction', 'topup' )
			GROUP BY a.id
			HAVING SUM( -l.amount ) <> SUM( COALESCE( r.amount, 0 ) )"
		);
		$expected = array();
		foreach ( $old as $row ) {
			$expected[ (int) $row->advertiser_id ] = array(
				'ledger'  => (int) $row->ledger,
				'revenue' => (int) $row->revenue,
			);
		}

		$this->assertSame( $expected, Revenue_Query::billing_mismatches() );
		$this->assertArrayHasKey( (int) $this->advertisers[2]->id, $expected, 'The legacy charge has no revenue row: a real mismatch to find.' );
	}

	public function test_claim_for_advertiser_names_the_buyer(): void {
		global $wpdb;
		$user   = (int) self::factory()->user->create();
		$ledger = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$wpdb->insert( $wpdb->prefix . 'wbam_credit_ledger', array( 'user_id' => $user, 'entry_type' => 'topup', 'amount' => 1000, 'item_id' => 0, 'note' => 'gateway:stripe:cs_' . $i, 'reason' => 'topup' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ledger[] = (int) $wpdb->insert_id;
			Revenue_Ledger::record( $wpdb->insert_id, 0, Revenue_Ledger::SOURCE_TOPUP, 0, 1000 );
		}

		$this->assertSame( 3, Revenue_Ledger::claim_for_advertiser( $user, 4242 ) );
		$this->assertSame( array( '4242' ), array_unique( $wpdb->get_col( "SELECT advertiser_id FROM {$wpdb->prefix}wbam_revenue WHERE ledger_id IN (" . implode( ',', $ledger ) . ')' ) ) );
		$this->assertSame( 0, Revenue_Ledger::claim_for_advertiser( $user, 4243 ), 'Rows already claimed stay with their advertiser.' );
	}

	/** An older SDK copy without the 1.14.0 API turns money paths off, not into unfiltered totals. */
	public function test_guard_requires_the_1_14_ledger_api(): void {
		$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/class-credits-bridge.php' );
		$this->assertMatchesRegularExpression( "/\\\$required = array\\([^)]*'count_ledger_grouped'[^)]*'sum_ledger_grouped'|\\\$required = array\\([^)]*'sum_ledger_grouped'[^)]*'count_ledger_grouped'/", $source );
	}

	/** No Pro reader queries the ledger table itself; the one-time migrations are the allowlist. */
	public function test_no_runtime_reader_queries_the_ledger_table(): void {
		foreach ( array( 'class-credits-bridge.php', 'class-revenue-query.php' ) as $file ) {
			$source = (string) file_get_contents( WBAM_PRO_PATH . 'includes/Core/' . $file );
			$this->assertStringNotContainsString( '_credit_ledger', $source, $file );
			$this->assertDoesNotMatchRegularExpression( '/(?<!Revenue_)Ledger::table_name/', $source, $file );
		}
	}
}
