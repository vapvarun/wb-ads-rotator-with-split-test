<?php
/**
 * The abilities that set up and configure the site: describe, settings, setup and totals.
 *
 * @package WB_Ad_Manager
 * @since   3.2.2
 */

namespace WBAM\Core;

use WBAM\Admin\Setup_Wizard;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registered through Abilities::register(), so administrators only. Pro adds to these answers through the filters
 * below and registers none of its own.
 */
class Site_Abilities {

	/**
	 * Register them. Runs on wp_abilities_api_init.
	 *
	 * @return void
	 */
	public static function register() {
		$text    = array( 'type' => 'string' );
		$flag    = array( 'type' => 'boolean' );
		$texts   = array(
			'type'  => 'array',
			'items' => $text,
		);
		$dry_run = array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => __( 'Only say what would change.', 'wb-ads-rotator-with-split-test' ),
		);
		$list    = static function ( array $properties ) {
			return array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => $properties,
				),
			);
		};
		/** @param lowercase-string&non-falsy-string $name Full ability name. */
		$add     = static function ( $name, $annotations, $label, $description, array $input, array $output, $run, array $required = array() ) {
			Abilities::register(
				$name,
				$annotations,
				array(
					'label'            => $label,
					'description'      => $description,
					'category'         => 'wbam-site',
					'input_schema'     => array(
						'type'                 => 'object',
						'properties'           => $input,
						'required'             => $required,
						'additionalProperties' => false,
					),
					'output_schema'    => array(
						'type'       => 'object',
						'properties' => $output,
					),
					'execute_callback' => $run,
				)
			);
		};

		$add(
			'wbam/describe',
			Abilities::READS,
			__( 'Describe Ad Manager', 'wb-ads-rotator-with-split-test' ),
			__( 'What the plugin is for, its version, whether Pro is active and licensed, and the sections of its settings.', 'wb-ads-rotator-with-split-test' ),
			array(),
			array(
				'name'              => $text,
				'summary'           => $text,
				'version'           => $text,
				'pro_active'        => $flag,
				'pro_version'       => array( 'type' => array( 'string', 'null' ) ),
				'licence'           => $text,
				'does'              => $texts,
				'needs'             => $texts,
				'demo_kinds'        => array( 'type' => 'array' ),
				'settings_sections' => $list(
					array(
						'id'    => $text,
						'label' => $text,
					)
				),
			),
			array( __CLASS__, 'describe' )
		);

		$add(
			'wbam/get-settings',
			Abilities::READS,
			__( 'Get settings', 'wb-ads-rotator-with-split-test' ),
			__( 'The settings with their value, default and choices. Search in plain words, or ask for one section. Payment gateway accounts, page choices and listing packages are changed on their screens.', 'wb-ads-rotator-with-split-test' ),
			array(
				'search'  => $text + array( 'description' => __( 'Words to look for, for example "ad label".', 'wb-ads-rotator-with-split-test' ) ),
				'section' => $text + array( 'description' => __( 'Section ID, from describe.', 'wb-ads-rotator-with-split-test' ) ),
			),
			array(
				'settings' => $list(
					array(
						'id'          => $text,
						'label'       => $text,
						'description' => $text,
						'section'     => $text,
						'where'       => $text,
						'link'        => $text,
						'type'        => $text,
						'value'       => array( 'type' => array( 'string', 'integer', 'number', 'boolean', 'array' ) ),
						'default'     => array( 'type' => array( 'string', 'integer', 'number', 'boolean', 'array' ) ),
						'choices'     => $list(
							array(
								'value' => $text,
								'label' => $text,
							)
						),
						'secret'      => $flag,
					)
				),
			),
			static function ( $input ) {
				return array( 'settings' => Settings_Registry::read( $input['search'] ?? '', $input['section'] ?? '' ) );
			}
		);

		$add(
			'wbam/update-settings',
			Abilities::OVERWRITES,
			__( 'Update settings', 'wb-ads-rotator-with-split-test' ),
			__( 'Change settings by ID. When one value is wrong, nothing is changed. The answer has the old values, so a change can be put back, except a saved key: it is only shown as stars.', 'wb-ads-rotator-with-split-test' ),
			array(
				'settings' => array(
					'type'          => 'object',
					'description'   => __( 'Setting ID => new value, with the IDs from get-settings.', 'wb-ads-rotator-with-split-test' ),
					'minProperties' => 1,
				),
				'dry_run'  => $dry_run,
			),
			array(
				'dry_run' => $flag,
				'changed' => $list(
					array(
						'id'    => $text,
						'label' => $text,
						'where' => $text,
						'old'   => array( 'type' => array( 'string', 'integer', 'number', 'boolean', 'array' ) ),
						'new'   => array( 'type' => array( 'string', 'integer', 'number', 'boolean', 'array' ) ),
					)
				),
				'notes'   => $texts,
			),
			static function ( $input ) {
				$dry_run = ! empty( $input['dry_run'] );
				$result  = Settings_Registry::update( (array) $input['settings'], $dry_run );
				return is_wp_error( $result ) ? $result : array( 'dry_run' => $dry_run ) + $result;
			},
			array( 'settings' )
		);

		$add(
			'wbam/get-setup-state',
			Abilities::READS,
			__( 'Get setup state', 'wb-ads-rotator-with-split-test' ),
			__( 'Whether the site is ready to show ads, step by step, with what is missing and where to fix it.', 'wb-ads-rotator-with-split-test' ),
			array(),
			array(
				'complete' => $flag,
				'steps'    => $list(
					array(
						'id'       => $text,
						'label'    => $text,
						'done'     => $flag,
						'required' => $flag,
						'missing'  => array( 'type' => array( 'string', 'null' ) ),
						'where'    => $text,
						'link'     => $text,
					)
				),
			),
			array( __CLASS__, 'setup_state' )
		);

		/**
		 * Filter the choices run-setup takes. Pro adds the ones its wizard asks.
		 *
		 * @since 3.2.2
		 * @param array<string, array<string, mixed>> $choices Input name => schema.
		 */
		$choices = (array) apply_filters( 'wbam_setup_choices', array() );
		$add(
			'wbam/run-setup',
			Abilities::SWITCHES,
			__( 'Run setup', 'wb-ads-rotator-with-split-test' ),
			__( 'Finish the setup wizard with these choices. What the owner already set is kept. It creates no ads: use create-ad for the first one.', 'wb-ads-rotator-with-split-test' ),
			$choices + array( 'dry_run' => $dry_run ),
			array(
				'dry_run'  => $flag,
				'complete' => $flag,
				'changes'  => $texts,
				'kept'     => $texts,
			),
			array( __CLASS__, 'run_setup' )
		);

		$add(
			'wbam/get-site-overview',
			Abilities::READS,
			__( 'Get site overview', 'wb-ads-rotator-with-split-test' ),
			__( 'How many ads, short links, partnership requests and email sign-ups there are; with Pro also advertisers, campaigns and listings.', 'wb-ads-rotator-with-split-test' ),
			array(),
			array(
				'counts' => array(
					'type'                 => 'object',
					'additionalProperties' => array( 'type' => 'integer' ),
				),
			),
			array( __CLASS__, 'overview' )
		);
	}

	/**
	 * What the plugin is.
	 *
	 * @return array<string, mixed>
	 */
	public static function describe() {
		$sections = array();
		foreach ( Settings_Registry::rows() as $row ) {
			$sections[ $row['section'] ] = array(
				'id'    => $row['section'],
				'label' => $row['where'],
			);
		}

		/**
		 * Filter what describe answers. Pro adds its version, licence and what it does.
		 *
		 * @since 3.2.2
		 * @param array<string, mixed> $about Answer.
		 */
		return (array) apply_filters(
			'wbam_describe',
			array(
				'name'              => __( 'WB Ad Manager', 'wb-ads-rotator-with-split-test' ),
				'summary'           => __( 'Shows your ads on the site, counts views and clicks, and manages short links.', 'wb-ads-rotator-with-split-test' ),
				'version'           => WBAM_VERSION,
				'pro_active'        => false,
				'pro_version'       => null,
				'licence'           => 'none',
				'does'              => array( 'advertise' ),
				'needs'             => array(),
				'demo_kinds'        => array(),
				'settings_sections' => array_values( $sections ),
			)
		);
	}

	/**
	 * Where setup stands.
	 *
	 * @return array{complete: bool, steps: array<int, array<string, mixed>>}
	 */
	public static function setup_state() {
		$steps = array(
			array(
				'id'       => 'first_ad',
				'label'    => __( 'First ad', 'wb-ads-rotator-with-split-test' ),
				'done'     => Setup_Wizard::site_has_ads(),
				'required' => true,
				'missing'  => __( 'There is no ad yet.', 'wb-ads-rotator-with-split-test' ),
				'where'    => __( 'Ad Manager > Add New Ad', 'wb-ads-rotator-with-split-test' ),
				'link'     => Admin_Links::ads_new(),
			),
			array(
				'id'       => 'permalinks',
				'label'    => __( 'Readable links', 'wb-ads-rotator-with-split-test' ),
				'done'     => '' !== (string) get_option( 'permalink_structure' ),
				'required' => false,
				'missing'  => __( 'The site uses plain links. Ads work; short links need another structure.', 'wb-ads-rotator-with-split-test' ),
				'where'    => __( 'Settings > Permalinks', 'wb-ads-rotator-with-split-test' ),
				'link'     => admin_url( 'options-permalink.php' ),
			),
		);

		/**
		 * Filter the setup steps. Pro adds site mode, payments and accounts.
		 *
		 * @since 3.2.2
		 * @param array<int, array<string, mixed>> $steps Steps: id, label, done, required, missing, where, link.
		 */
		$steps    = array_values( (array) apply_filters( 'wbam_setup_steps', $steps ) );
		$complete = true;
		foreach ( $steps as $i => $step ) {
			$complete               = $complete && ( $step['done'] || ! $step['required'] );
			$steps[ $i ]['missing'] = $step['done'] ? null : $step['missing'];
		}
		return array(
			'complete' => $complete,
			'steps'    => $steps,
		);
	}

	/**
	 * Finish setup without the wizard.
	 *
	 * @param array<string, mixed> $input Choices and dry_run.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function run_setup( $input ) {
		$dry_run = ! empty( $input['dry_run'] );

		/**
		 * Do an add-on's part of setup.
		 *
		 * @since 3.2.2
		 * @param array{changes: string[], kept: string[]}|\WP_Error $done    What changed and what was kept, in words.
		 * @param array<string, mixed>                               $input   The choices.
		 * @param bool                                               $dry_run Whether to only say what would change.
		 */
		$done = apply_filters(
			'wbam_run_setup',
			array(
				'changes' => array(),
				'kept'    => array(),
			),
			(array) $input,
			$dry_run
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}

		// With Pro, its own wizard is the one to finish.
		if ( ! Setup_Wizard::pro_wizard_pending() && ! get_option( 'wbam_setup_complete' ) ) {
			$done['changes'][] = __( 'Close the setup wizard', 'wb-ads-rotator-with-split-test' );
			if ( ! $dry_run ) {
				update_option( 'wbam_setup_complete', true );
				/** This action is documented in includes/Admin/class-setup-wizard.php */
				do_action( 'wbam_setup_wizard_complete' );
			}
		}

		return array(
			'dry_run'  => $dry_run,
			'complete' => self::setup_state()['complete'],
			'changes'  => $done['changes'],
			'kept'     => $done['kept'],
		);
	}

	/**
	 * Site totals.
	 *
	 * @return array{counts: array<string, int>}
	 */
	public static function overview() {
		global $wpdb;
		$ads    = wp_count_posts( 'wbam-ad' );
		$counts = array(
			'ads'           => (int) $ads->publish,
			'draft_ads'     => (int) $ads->draft + (int) $ads->pending,
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one COUNT on the plugin's own table.
			'email_signups' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wbam_email_submissions" ),
		);
		if ( Settings_Helper::is_module_enabled( 'links' ) ) {
			$counts['short_links']          = (int) \WBAM\Modules\Links\Link_Manager::get_instance()->count_links();
			$counts['partnership_requests'] = (int) \WBAM\Modules\Links\Partnership_Manager::get_instance()->count_partnerships();
		}

		/**
		 * Filter the totals in get-site-overview. Pro adds its own.
		 *
		 * @since 3.2.2
		 * @param array<string, int> $counts Object => total.
		 */
		return array( 'counts' => (array) apply_filters( 'wbam_site_overview', $counts ) );
	}
}
