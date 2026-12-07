<?php
/**
 * Extension points for the member dashboard and the owner lists (card
 * 10578507489). Each test fails if its apply_filters()/do_action() call is
 * removed: it changes the output only through the hook.
 *
 * @package WBAM\Tests
 */

namespace WBAM\Tests\Pro;

use WBAM_Pro\Core\Site_Mode;
use WBAM_Pro\Core\Status_Labels;
use WBAM_Pro\Core\Template_Loader;
use WBAM_Pro\Modules\Advertisers\Advertiser_Manager;
use WBAM_Pro\Modules\Advertisers\Advertiser_Shortcodes;

class Test_Dashboard_Extension_Points extends Pro_Test_Case {

	private object $advertiser;

	public function set_up(): void {
		parent::set_up();
		$this->snapshot_options( array( 'wbam_pro_settings' ) );
		Site_Mode::apply( Site_Mode::FULL );

		$user             = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->advertiser = Advertiser_Manager::get_instance()->get_or_create( $user );
		Advertiser_Manager::get_instance()->update_status( $this->advertiser->id, 'active' );
		$this->advertiser = Advertiser_Manager::get_instance()->get( $this->advertiser->id );
		wp_set_current_user( $user );
	}

	public function tear_down(): void {
		unset( $_GET['tab'] );
		parent::tear_down();
	}

	private function row( string $context = 'favorites' ): string {
		$item = (object) array( 'id' => 7 );
		ob_start();
		wbam_pro_item_row(
			array(
				'title'   => 'Probe row',
				'url'     => 'https://example.org/probe',
				'meta'    => array( 'Built-in line' ),
				'actions' => array(
					'view' => array(
						'label' => 'View',
						'url'   => 'https://example.org/probe',
					),
				),
			),
			$item,
			'classified',
			$context
		);
		return (string) ob_get_clean();
	}

	private function dashboard( string $tab ): string {
		$_GET['tab'] = $tab;
		return do_shortcode( '[wbam_advertiser_dashboard]' );
	}

	public function test_item_row_actions_filter_adds_a_button_and_a_more_item(): void {
		$seen = array();
		add_filter(
			'wbam_pro_item_row_actions',
			static function ( $actions, $item, $type, $context ) use ( &$seen ) {
				$seen                 = array( $item->id, $type, $context );
				$actions['boost']     = array(
					'label' => 'Probe boost',
					'url'   => '#boost',
				);
				$actions['share']     = array(
					'label' => 'Probe share',
					'menu'  => true,
				);
				return $actions;
			},
			10,
			4
		);
		$html = $this->row();

		$this->assertSame( array( 7, 'classified', 'favorites' ), $seen );
		$this->assertMatchesRegularExpression( '#<a href="\#boost" class="wbam-btn wbam-btn-outline wbam-btn-sm">Probe boost</a>#', $html );
		$this->assertMatchesRegularExpression( '#<div class="wbam-more__menu">\s*<button type="button" class="wbam-more__item">Probe share</button>#', $html );
	}

	public function test_item_row_meta_filter_adds_a_line(): void {
		add_filter(
			'wbam_pro_item_row_meta',
			static function ( $lines, $item, $type, $context ) {
				$lines[] = "Probe meta {$type} {$context}";
				return $lines;
			},
			10,
			4
		);
		$html = $this->row( 'classifieds' );

		$this->assertStringContainsString( '<p class="wbam-ad-row__facts">Built-in line</p>', $html );
		$this->assertStringContainsString( '<p class="wbam-ad-row__facts">Probe meta classified classifieds</p>', $html );
	}

	public function test_item_row_and_pager_load_through_the_template_loader(): void {
		$this->assertStringEndsWith( 'templates/portal/partials/item-row.php', Template_Loader::get_template_path( 'portal/partials/item-row' ) );
		$this->assertStringEndsWith( 'templates/portal/partials/pager.php', Template_Loader::get_template_path( 'portal/partials/pager' ) );

		// The pager prints through the loader with its args.
		$html = Template_Loader::get_template(
			'portal/partials/pager',
			array(
				'pager_param'    => 'probe_page',
				'pager_page'     => 2,
				'pager_total'    => 45,
				'pager_per_page' => 20,
				'pager_label'    => 'Probe pages',
			)
		);
		$this->assertStringContainsString( 'aria-label="Probe pages"', $html );
		$this->assertStringContainsString( '21-40 of 45', $html );
	}

	public function test_tab_label_and_icon_filters_name_a_custom_tab(): void {
		add_filter(
			'wbam_pro_dashboard_tabs',
			static function ( $tabs ) {
				$tabs[] = 'probe-rewards';
				return $tabs;
			}
		);
		add_filter(
			'wbam_pro_dashboard_tab_label',
			static fn( $label, $tab ) => 'probe-rewards' === $tab ? 'Probe Rewards' : $label,
			10,
			2
		);
		add_filter(
			'wbam_pro_dashboard_tab_icon',
			static fn( $icon, $tab ) => 'probe-rewards' === $tab ? 'gift' : $icon,
			10,
			2
		);

		$this->assertSame( 'gift', Advertiser_Shortcodes::get_tab_icon( 'probe-rewards' ) );
		$html = $this->dashboard( 'probe-rewards' );
		$this->assertStringContainsString( '<h2>Probe Rewards</h2>', $html );
		$this->assertStringNotContainsString( 'Probe-rewards', $html );
	}

	public function test_before_and_after_tab_content_actions_fire_inside_the_panel(): void {
		$calls = array();
		add_action(
			'wbam_pro_dashboard_before_tab_content',
			static function ( $tab, $advertiser ) use ( &$calls ) {
				$calls[] = array( 'before', $tab, (int) $advertiser->id );
				echo '<p>probe-before</p>';
			},
			10,
			2
		);
		add_action(
			'wbam_pro_dashboard_after_tab_content',
			static function ( $tab, $advertiser ) use ( &$calls ) {
				$calls[] = array( 'after', $tab, (int) $advertiser->id );
				echo '<p>probe-after</p>';
			},
			10,
			2
		);
		$html = $this->dashboard( 'overview' );

		$id = (int) $this->advertiser->id;
		$this->assertSame( array( array( 'before', 'overview', $id ), array( 'after', 'overview', $id ) ), $calls );
		$this->assertLessThan( strpos( $html, 'probe-after' ), strpos( $html, 'probe-before' ) );
	}

	public function test_overview_stats_and_attention_filters(): void {
		update_user_meta( (int) $this->advertiser->user_id, '_wbam_dismiss_getting_started', 1 ); // Past the first-run card.
		$mode_seen = null;
		add_filter(
			'wbam_pro_overview_stats',
			static function ( $stats, $mode ) use ( &$mode_seen ) {
				$mode_seen            = $mode;
				$stats['probe_stat'] = array(
					'icon'  => 'gift',
					'value' => '42',
					'label' => 'Probe points',
				);
				return $stats;
			},
			10,
			2
		);
		add_filter(
			'wbam_pro_overview_attention',
			static function ( $items ) {
				$items[] = array(
					'text' => 'Probe attention line.',
					'url'  => 'https://example.org/attention',
				);
				return $items;
			}
		);
		$html = (string) Template_Loader::load_template( 'portal/tabs/overview', array( 'advertiser' => $this->advertiser ), true );

		$this->assertSame( 'ads', $mode_seen );
		$this->assertMatchesRegularExpression( '#<span class="wbam-metric__label">Probe points</span>\s*<span class="wbam-metric__main">\s*<span class="wbam-metric__value">42</span>#', $html );
		$this->assertStringContainsString( '<p>Probe attention line.</p>', $html );
	}

	/**
	 * Metric card (card 10578491753): a trend says its direction in words and
	 * screen readers hear one sentence; no delta means no comparison line.
	 */
	public function test_overview_metric_card_trend_words(): void {
		update_user_meta( (int) $this->advertiser->user_id, '_wbam_dismiss_getting_started', 1 );
		add_filter(
			'wbam_pro_overview_stats',
			static function ( $stats ) {
				$stats['probe_up']  = array(
					'value'   => '1,000',
					'label'   => 'Probe up',
					'delta'   => 12,
					'trend'   => 'up',
					'context' => 'vs the previous 30 days',
				);
				$stats['probe_new'] = array(
					'value' => '5',
					'label' => 'Probe new',
					'delta' => null,
					'trend' => '',
				);
				return $stats;
			}
		);
		$html = (string) Template_Loader::load_template( 'portal/tabs/overview', array( 'advertiser' => $this->advertiser ), true );

		$this->assertStringContainsString( 'wbam-metric__trend--up">Up 12%</span>', $html );
		$this->assertStringContainsString( 'aria-label="Probe up 1,000, up 12%, vs the previous 30 days"', $html );
		// No delta: value and nothing after it in the card.
		$this->assertMatchesRegularExpression( '#<span class="wbam-metric__value">5</span>\s*</span>\s*</div>#', $html );
	}

	public function test_status_label_filter_reaches_every_reader(): void {
		add_filter(
			'wbam_pro_status_label',
			static fn( $label, $status, $context ) => 'pending' === $status && 'classified' === $context ? 'Probe waiting' : $label,
			10,
			3
		);
		add_filter(
			'wbam_pro_status_label',
			static fn( $label, $status, $context ) => 'expired' === $status && 'campaign' === $context ? 'Probe finished' : $label,
			10,
			3
		);

		$this->assertSame( 'Probe waiting', Status_Labels::get_label( 'classified', 'pending' ) );
		$this->assertSame( 'Probe waiting', Status_Labels::all( 'classified' )['pending'] );
		$this->assertSame( 'Live', Status_Labels::get_label( 'classified', 'active' ) );

		$ended = (object) array(
			'status'     => 'completed',
			'start_date' => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
			'end_date'   => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
		);
		$this->assertSame( 'Probe finished', Status_Labels::campaign( $ended )['label'] );
	}

	public function test_list_row_actions_filter_on_every_owner_list(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';

		$table = new class( array(
			'plural'   => 'probes',
			'singular' => 'probe',
			'screen'   => 'wbam-probe',
		) ) extends \WP_List_Table {
			use \WBAM_Pro\Admin\List_Row_Actions;

			public function get_columns() {
				return array( 'title' => 'Title' );
			}

			protected function get_primary_column_name() {
				return 'title';
			}

			protected function column_default( $item, $column_name ) {
				return esc_html( $item['title'] ) . $this->row_actions( array( 'edit' => '<a href="#edit">Edit</a>' ) );
			}
		};

		$seen = array();
		add_filter(
			'wbam_pro_list_row_actions',
			static function ( $actions, $item, $list ) use ( &$seen ) {
				$seen              = array( $item['title'], $list );
				$actions['probe'] = '<a href="#probe">Probe action</a>';
				return $actions;
			},
			10,
			3
		);
		ob_start();
		$table->single_row( array( 'title' => 'Row one' ) );
		$html = (string) ob_get_clean();

		$this->assertSame( array( 'Row one', 'probes' ), $seen );
		$this->assertStringContainsString( '<a href="#probe">Probe action</a>', $html );
		$this->assertStringContainsString( '<a href="#edit">Edit</a>', $html );

		// Every owner list that prints row actions uses the one trait.
		foreach ( glob( WBAM_PRO_PATH . 'includes/Admin/class-*-list-table.php' ) as $file ) {
			if ( false === strpos( (string) file_get_contents( $file ), '$this->row_actions(' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				continue;
			}
			$this->assertStringContainsString( 'use List_Row_Actions;', (string) file_get_contents( $file ), basename( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
	}

	/**
	 * Row notice (card 10578491753): the owner's own text in full and
	 * escaped, line breaks kept for CSS, the tone and the next-step link;
	 * no delivery column when the row passes none; money beside the badge.
	 */
	public function test_row_notice_full_text_tone_and_link(): void {
		$ad = self::factory()->post->create_and_get( array( 'post_type' => 'wbam-ad', 'post_title' => 'Probe ad' ) );
		ob_start();
		wbam_pro_item_row(
			array(
				'title'    => 'Probe ad',
				'money'    => 'Released $49.00',
				'notice'   => array(
					'tone'  => 'warning',
					'text'  => "Not approved: \"Line one.\nLine two <script>x</script>\"",
					'url'   => 'https://example.org/new',
					'label' => 'Create a new ad',
				),
				'delivery' => array(),
			),
			$ad,
			'ad',
			'ads'
		);
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'wbam-row-notice wbam-row-notice--warning', $html );
		$this->assertStringContainsString( "Line one.\nLine two &lt;script&gt;", $html );
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( 'href="https://example.org/new">Create a new ad</a>', $html );
		$this->assertStringContainsString( '<span class="wbam-ad-row__money">Released $49.00</span>', $html );
		// The delivery column stays (rows line up) but says nothing.
		$this->assertStringNotContainsString( 'wbam-ad-row__delivered', $html );
	}
}
