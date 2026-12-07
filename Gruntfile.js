/**
 * Grunt configuration for WB Ad Manager
 *
 * @package WB_Ad_Manager
 */

module.exports = function( grunt ) {
	'use strict';

	// Load all grunt tasks.
	require( 'load-grunt-tasks' )( grunt );

	// Project configuration.
	grunt.initConfig( {
		pkg: grunt.file.readJSON( 'package.json' ),

		// Clean generated files.
		clean: {
			build: [
				'assets/css/*.min.css',
				'assets/js/*.min.js',
				'blocks/*.min.js'
			]
		},

		// Minify CSS.
		cssmin: {
			options: {
				sourceMap: false
			},
			target: {
				files: [ {
					expand: true,
					cwd: 'assets/css',
					src: [ '*.css', '!*.min.css' ],
					dest: 'assets/css',
					ext: '.min.css'
				} ]
			}
		},

		// Minify JavaScript.
		uglify: {
			options: {
				sourceMap: false,
				mangle: {
					reserved: [ 'jQuery' ]
				}
			},
			target: {
				files: [ {
					expand: true,
					cwd: 'assets/js',
					src: [ '*.js', '!*.min.js' ],
					dest: 'assets/js',
					ext: '.min.js'
				} ]
			},
			// The block editor script is a plain file with no build pipeline
			// (see includes/Modules/Blocks/class-block-registry.php) but is
			// still routed through wbam_asset_url(), so it needs the same
			// SCRIPT_DEBUG-off .min sibling as everything under assets/js.
			blocks: {
				files: [ {
					expand: true,
					cwd: 'blocks',
					src: [ '*.js', '!*.min.js' ],
					dest: 'blocks',
					ext: '.min.js'
				} ]
			}
		},

		// No makepot task. wp i18n make-pot is the ONLY .pot generator -
		// grunt-wp-i18n scanned PHP only and would silently drop every
		// block-editor string. Regenerate the .pot and commit it before a release.

		// No copy/compress dist task on purpose. The release zip is built by
		// bin/build-release.sh (git archive of the committed tree, minus
		// .distignore) or bin/build-zips.sh, both reading .distignore - the one
		// list of what ships.

		// Watch for changes.
		watch: {
			css: {
				files: [ 'assets/css/*.css', '!assets/css/*.min.css' ],
				tasks: [ 'cssmin' ]
			},
			js: {
				files: [ 'assets/js/*.js', '!assets/js/*.min.js' ],
				tasks: [ 'uglify:target' ]
			},
			blocks: {
				files: [ 'blocks/*.js', '!blocks/*.min.js' ],
				tasks: [ 'uglify:blocks' ]
			}
		}
	} );

	// Register tasks.
	grunt.registerTask( 'minify', [ 'cssmin', 'uglify' ] );
	grunt.registerTask( 'build', [ 'clean:build', 'minify' ] );
	grunt.registerTask( 'default', [ 'build' ] );

	// Release zip: bin/build-release.sh (WordPress.org folder standard).
};
