<?php
/**
 * Admin screen, batched AJAX scan and report.
 *
 * @package IntellectSight_PHP_Compatibility_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISPCS_Admin {

	const SLUG       = 'intellectsight-php-compatibility-scanner';
	const REPORT     = 'ispcs_report';
	const BATCH      = 150;
	const MAX_BYTES  = 2097152;
	const MAX_FILES  = 20000;
	const MAX_DETAIL = 500;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_ispcs_start', array( $this, 'ajax_start' ) );
		add_action( 'wp_ajax_ispcs_step', array( $this, 'ajax_step' ) );
		add_action( 'admin_post_ispcs_csv', array( $this, 'csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ISPCS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Reading every plugin's code is a site-owner task; on multisite only super admins.
	 */
	public static function cap() {
		return is_multisite() ? 'manage_network_plugins' : 'manage_options';
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( $this->url() ) . '">' . esc_html__( 'Scan', 'intellectsight-php-compatibility-scanner' ) . '</a>' );
		if ( ! defined( 'ISPCSPRO_VERSION' ) ) {
			$links[] = '<a href="https://intellectsight.com/products/intellectsight-php-compatibility-scanner-pro" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'intellectsight-php-compatibility-scanner' ) . '</a>';
		}
		return $links;
	}

	public function menu() {
		add_management_page(
			__( 'PHP Compatibility', 'intellectsight-php-compatibility-scanner' ),
			__( 'PHP Compatibility', 'intellectsight-php-compatibility-scanner' ),
			self::cap(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public function assets( $hook ) {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ispcs-admin', plugins_url( 'assets/admin.css', ISPCS_FILE ), array(), ISPCS_VERSION );
		wp_enqueue_script( 'ispcs-admin', plugins_url( 'assets/admin.js', ISPCS_FILE ), array(), ISPCS_VERSION, true );
		wp_localize_script(
			'ispcs-admin',
			'ISPCS',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ispcs_scan' ),
				'done'  => $this->url( array( 'scanned' => 1 ) ),
				'i18n'  => array(
					'none'     => __( 'Select at least one plugin or theme.', 'intellectsight-php-compatibility-scanner' ),
					'starting' => __( 'Collecting files…', 'intellectsight-php-compatibility-scanner' ),
					/* translators: 1: files scanned, 2: total files. */
					'progress' => __( 'Scanned %1$s of %2$s files', 'intellectsight-php-compatibility-scanner' ),
					'failed'   => __( 'The scan stopped because of a server error. Try again with fewer plugins selected.', 'intellectsight-php-compatibility-scanner' ),
				),
			)
		);
	}

	protected function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Everything that can be scanned: key => array( label, type, version, requires, path, single, active ).
	 */
	public static function components() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$list = array();
		foreach ( get_plugins() as $file => $data ) {
			$dir                 = dirname( $file );
			$list[ 'p:' . $file ] = array(
				'label'    => $data['Name'],
				'type'     => 'plugin',
				'version'  => $data['Version'],
				'requires' => isset( $data['RequiresPHP'] ) ? $data['RequiresPHP'] : '',
				'path'     => '.' === $dir ? WP_PLUGIN_DIR . '/' . $file : WP_PLUGIN_DIR . '/' . $dir,
				'single'   => '.' === $dir,
				'active'   => is_plugin_active( $file ) || ( is_multisite() && is_plugin_active_for_network( $file ) ),
			);
		}
		$stylesheet = get_stylesheet();
		$template   = get_template();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$list[ 't:' . $slug ] = array(
				'label'    => $theme->get( 'Name' ),
				'type'     => 'theme',
				'version'  => $theme->get( 'Version' ),
				'requires' => (string) $theme->get( 'RequiresPHP' ),
				'path'     => $theme->get_stylesheet_directory(),
				'single'   => false,
				'active'   => $slug === $stylesheet || $slug === $template,
			);
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
			$list['mu'] = array(
				'label'    => __( 'Must-use plugins', 'intellectsight-php-compatibility-scanner' ),
				'type'     => 'mu-plugin',
				'version'  => '',
				'requires' => '',
				'path'     => WPMU_PLUGIN_DIR,
				'single'   => false,
				'active'   => true,
			);
		}
		return $list;
	}

	/**
	 * PHP files of one component, absolute paths.
	 */
	protected static function files( $comp ) {
		if ( $comp['single'] ) {
			return is_readable( $comp['path'] ) ? array( $comp['path'] ) : array();
		}
		if ( ! is_dir( $comp['path'] ) ) {
			return array();
		}
		/**
		 * Folder names that are never loaded on a live site and are skipped.
		 *
		 * @param string[] $dirs Lowercase folder names.
		 */
		$skip  = (array) apply_filters( 'ispcs_skip_dirs', array( 'node_modules', '.git', '.svn', 'tests', 'test', 'bower_components' ) );
		$files = array();
		try {
			$dir  = new RecursiveDirectoryIterator( $comp['path'], FilesystemIterator::SKIP_DOTS );
			$filt = new RecursiveCallbackFilterIterator(
				$dir,
				function ( $file ) use ( $skip ) {
					if ( $file->isDir() ) {
						return ! in_array( strtolower( $file->getFilename() ), $skip, true );
					}
					return 'php' === strtolower( $file->getExtension() );
				}
			);
			foreach ( new RecursiveIteratorIterator( $filt ) as $file ) {
				$files[] = $file->getPathname();
				if ( count( $files ) >= self::MAX_FILES ) {
					break;
				}
			}
		} catch ( Exception $e ) {
			return $files;
		}
		sort( $files );
		return $files;
	}

	protected static function job_key() {
		return 'ispcs_job_' . get_current_user_id();
	}

	protected function check_ajax() {
		check_ajax_referer( 'ispcs_scan' );
		if ( ! current_user_can( self::cap() ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'intellectsight-php-compatibility-scanner' ) ), 403 );
		}
	}

	public function ajax_start() {
		check_ajax_referer( 'ispcs_scan' );
		$this->check_ajax();

		$target = isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '';
		if ( ! in_array( $target, ISPCS_Rules::targets(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown PHP version.', 'intellectsight-php-compatibility-scanner' ) ) );
		}
		$keys = isset( $_POST['items'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['items'] ) ) : array();
		$all  = self::components();
		$job  = array(
			'target' => $target,
			'comps'  => array(),
			'queue'  => array(),
			'pos'    => 0,
		);
		foreach ( $keys as $key ) {
			if ( ! isset( $all[ $key ] ) ) {
				continue; // Only components WordPress itself lists can be read.
			}
			$comp  = $all[ $key ];
			$files = self::files( $comp );
			$base  = $comp['single'] ? dirname( $comp['path'] ) : $comp['path'];

			$job['comps'][ $key ] = array(
				'label'    => $comp['label'],
				'type'     => $comp['type'],
				'version'  => $comp['version'],
				'requires' => $comp['requires'],
				'active'   => $comp['active'],
				'base'     => $base,
				'files'    => count( $files ),
				'skipped'  => 0,
				'findings' => array(),
				'defines'  => array(),
			);
			foreach ( $files as $f ) {
				$job['queue'][] = array( $key, $f );
			}
		}
		if ( ! $job['comps'] ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one plugin or theme.', 'intellectsight-php-compatibility-scanner' ) ) );
		}
		update_option( self::job_key(), $job, false );
		wp_send_json_success(
			array(
				'total' => count( $job['queue'] ),
				'pos'   => 0,
			)
		);
	}

	public function ajax_step() {
		$this->check_ajax();
		$job = get_option( self::job_key() );
		if ( ! is_array( $job ) || empty( $job['queue'] ) && empty( $job['comps'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No scan is running. Start a new one.', 'intellectsight-php-compatibility-scanner' ) ) );
		}

		$start = microtime( true );
		$total = count( $job['queue'] );
		$done  = 0;
		while ( $job['pos'] < $total && $done < self::BATCH && microtime( true ) - $start < 8 ) {
			list( $key, $file ) = $job['queue'][ $job['pos'] ];
			++$job['pos'];
			++$done;
			$this->scan_file( $job, $key, $file );
		}

		if ( $job['pos'] >= $total ) {
			$this->finish( $job );
			delete_option( self::job_key() );
			wp_send_json_success(
				array(
					'done'  => true,
					'pos'   => $total,
					'total' => $total,
				)
			);
		}

		update_option( self::job_key(), $job, false );
		wp_send_json_success(
			array(
				'done'  => false,
				'pos'   => $job['pos'],
				'total' => $total,
			)
		);
	}

	protected function scan_file( &$job, $key, $file ) {
		$comp = &$job['comps'][ $key ];
		$size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file can disappear during the scan; that is not an error worth showing.
		if ( false === $size || $size > self::MAX_BYTES || ! is_readable( $file ) ) {
			++$comp['skipped'];
			return;
		}
		$code = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local plugin/theme file, never a URL.
		if ( false === $code ) {
			++$comp['skipped'];
			return;
		}
		try {
			$res = ISPCS_Scanner::scan( $code, $job['target'] );
		} catch ( Throwable $e ) {
			++$comp['skipped'];
			return;
		}
		$rel = ltrim( substr( $file, strlen( $comp['base'] ) ), '/\\' );
		foreach ( $res['findings'] as $f ) {
			$comp['findings'][] = array( $rel, $f[0], $f[1], $f[2], $f[3] );
		}
		foreach ( $res['defines'] as $d ) {
			$comp['defines'][ $d ] = true;
		}
	}

	/**
	 * Turn raw findings into a stored report.
	 */
	protected function finish( $job ) {
		$report = array(
			'target' => $job['target'],
			'php'    => PHP_VERSION,
			'time'   => time(),
			'comps'  => array(),
		);
		foreach ( $job['comps'] as $key => $comp ) {
			$items  = array();
			$counts = array(
				'error'   => 0,
				'warning' => 0,
				'info'    => 0,
			);
			foreach ( $comp['findings'] as $f ) {
				list( $file, $line, $rule, $name, $guarded ) = $f;
				if ( 'func' === $rule && isset( $comp['defines'][ $name ] ) ) {
					continue; // The plugin ships its own version of this function (a polyfill).
				}
				$level = self::level( $rule, $name, $guarded );
				++$counts[ $level ];
				$items[] = array( $level, $file, $line, $rule, $name );
			}
			$order = array(
				'error'   => 0,
				'warning' => 1,
				'info'    => 2,
			);
			usort(
				$items,
				function ( $a, $b ) use ( $order ) {
					return array( $order[ $a[0] ], $a[1], $a[2] ) <=> array( $order[ $b[0] ], $b[1], $b[2] );
				}
			);
			$report['comps'][ $key ] = array(
				'label'    => $comp['label'],
				'type'     => $comp['type'],
				'version'  => $comp['version'],
				'requires' => $comp['requires'],
				'active'   => $comp['active'],
				'files'    => $comp['files'],
				'skipped'  => $comp['skipped'],
				'counts'   => $counts,
				'items'    => array_slice( $items, 0, self::MAX_DETAIL ),
			);
		}
		uasort(
			$report['comps'],
			function ( $a, $b ) {
				return array( $b['counts']['error'], $b['counts']['warning'], $a['label'] ) <=> array( $a['counts']['error'], $a['counts']['warning'], $b['label'] );
			}
		);
		update_option( self::REPORT, $report, false );
	}

	public static function level( $rule, $name, $guarded ) {
		if ( $guarded ) {
			return 'info';
		}
		if ( 'func' === $rule ) {
			$r = ISPCS_Rules::functions();
			return isset( $r[ $name ] ) && 'removed' === $r[ $name ][1] ? 'error' : 'warning';
		}
		if ( 'const' === $rule ) {
			return 'warning';
		}
		$s = ISPCS_Rules::syntax();
		return isset( $s[ $rule ] ) && 'removed' === $s[ $rule ][1] ? 'error' : 'warning';
	}

	/**
	 * Human message for one finding.
	 */
	public static function message( $level, $rule, $name ) {
		if ( 'func' === $rule ) {
			$r     = ISPCS_Rules::functions();
			$since = isset( $r[ $name ] ) ? $r[ $name ][0] : '';
			$alt   = isset( $r[ $name ] ) ? $r[ $name ][2] : '';
			if ( 'info' === $level ) {
				/* translators: 1: function name, 2: PHP version. */
				$msg = sprintf( __( '%1$s() does not exist in PHP %2$s, but this file checks function_exists() first, so it is probably safe.', 'intellectsight-php-compatibility-scanner' ), $name, $since );
			} elseif ( isset( $r[ $name ] ) && 'removed' === $r[ $name ][1] ) {
				/* translators: 1: function name, 2: PHP version. */
				$msg = sprintf( __( '%1$s() was removed in PHP %2$s. Calling it causes a fatal error.', 'intellectsight-php-compatibility-scanner' ), $name, $since );
			} else {
				/* translators: 1: function name, 2: PHP version. */
				$msg = sprintf( __( '%1$s() is deprecated since PHP %2$s.', 'intellectsight-php-compatibility-scanner' ), $name, $since );
			}
			if ( $alt && 'info' !== $level ) {
				$msg .= ' ' . self::fix( $alt );
			}
			return $msg;
		}
		if ( 'const' === $rule ) {
			$c = ISPCS_Rules::constants();
			/* translators: 1: constant name, 2: PHP version. */
			return sprintf( __( 'The %1$s constant is deprecated since PHP %2$s.', 'intellectsight-php-compatibility-scanner' ), $name, $c[ $name ][0] ) . ' ' . self::fix( $c[ $name ][1] );
		}
		$s = ISPCS_Rules::syntax();
		if ( ! isset( $s[ $rule ] ) ) {
			return $rule;
		}
		$msg = $s[ $rule ][2];
		if ( 'implicit_nullable' === $rule ) {
			/* translators: %s: parameter name. */
			$msg .= ' ' . sprintf( __( 'Parameter: %s', 'intellectsight-php-compatibility-scanner' ), $name );
		}
		/* translators: 1: PHP version, 2: message. */
		return sprintf( 'removed' === $s[ $rule ][1] ? __( 'Removed in PHP %1$s: %2$s', 'intellectsight-php-compatibility-scanner' ) : __( 'Deprecated since PHP %1$s: %2$s', 'intellectsight-php-compatibility-scanner' ), $s[ $rule ][0], $msg );
	}

	/**
	 * "Fix: use X." or "Fix: remove the call…".
	 */
	protected static function fix( $alt ) {
		if ( 0 !== strpos( $alt, 'remove' ) ) {
			/* translators: %s: replacement function or feature. */
			$alt = sprintf( __( 'use %s', 'intellectsight-php-compatibility-scanner' ), $alt );
		}
		/* translators: %s: how to fix the problem. */
		return sprintf( __( 'Fix: %s.', 'intellectsight-php-compatibility-scanner' ), $alt );
	}

	protected static function default_target() {
		$current = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		foreach ( ISPCS_Rules::targets() as $t ) {
			if ( version_compare( $t, $current, '>' ) ) {
				return $t;
			}
		}
		return '8.5';
	}

	public function render() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'intellectsight-php-compatibility-scanner' ) );
		}
		$report = get_option( self::REPORT );
		$comps  = self::components();
		$target = is_array( $report ) ? $report['target'] : self::default_target();

		echo '<div class="wrap ispcs"><h1>' . esc_html__( 'PHP Compatibility Scanner', 'intellectsight-php-compatibility-scanner' ) . '</h1>';
		/* translators: %s: PHP version. */
		echo '<p class="ispcs-lead">' . sprintf( esc_html__( 'Your server runs PHP %s.', 'intellectsight-php-compatibility-scanner' ), '<strong>' . esc_html( PHP_VERSION ) . '</strong>' ) . ' ' . esc_html__( 'Before your host upgrades PHP, check which plugins and themes would break. The scanner reads the code; it never runs it and never sends it anywhere.', 'intellectsight-php-compatibility-scanner' ) . '</p>';

		echo '<form id="ispcs-form" class="ispcs-box">';
		echo '<p><label for="ispcs-target"><strong>' . esc_html__( 'Check against PHP', 'intellectsight-php-compatibility-scanner' ) . '</strong></label> <select id="ispcs-target">';
		foreach ( ISPCS_Rules::targets() as $t ) {
			echo '<option value="' . esc_attr( $t ) . '"' . selected( $t, $target, false ) . '>' . esc_html( $t ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ispcs-quick">' . esc_html__( 'Select:', 'intellectsight-php-compatibility-scanner' ) . ' <button type="button" class="button-link" data-sel="active">' . esc_html__( 'Active only', 'intellectsight-php-compatibility-scanner' ) . '</button> · <button type="button" class="button-link" data-sel="all">' . esc_html__( 'All', 'intellectsight-php-compatibility-scanner' ) . '</button> · <button type="button" class="button-link" data-sel="none">' . esc_html__( 'None', 'intellectsight-php-compatibility-scanner' ) . '</button></p>';

		$groups = array(
			'plugin'    => __( 'Plugins', 'intellectsight-php-compatibility-scanner' ),
			'theme'     => __( 'Themes', 'intellectsight-php-compatibility-scanner' ),
			'mu-plugin' => __( 'Other', 'intellectsight-php-compatibility-scanner' ),
		);
		echo '<div class="ispcs-cols">';
		foreach ( $groups as $type => $title ) {
			$rows = wp_list_filter( $comps, array( 'type' => $type ) );
			if ( ! $rows ) {
				continue;
			}
			echo '<fieldset><legend>' . esc_html( $title ) . '</legend>';
			foreach ( $rows as $key => $c ) {
				echo '<label class="ispcs-item"><input type="checkbox" name="items[]" value="' . esc_attr( $key ) . '" data-active="' . ( $c['active'] ? '1' : '0' ) . '"' . checked( $c['active'], true, false ) . ' /> ' . esc_html( $c['label'] );
				if ( $c['active'] ) {
					echo ' <span class="ispcs-tag">' . esc_html__( 'active', 'intellectsight-php-compatibility-scanner' ) . '</span>';
				}
				echo '</label>';
			}
			echo '</fieldset>';
		}
		echo '</div>';
		echo '<p><button type="submit" class="button button-primary" id="ispcs-start">' . esc_html__( 'Scan now', 'intellectsight-php-compatibility-scanner' ) . '</button></p>';
		echo '<div id="ispcs-progress" hidden><div class="ispcs-bar"><i></i></div><p class="ispcs-status" aria-live="polite"></p></div>';
		echo '</form>';

		if ( is_array( $report ) ) {
			$this->render_report( $report );
		}
		if ( ! defined( 'ISPCSPRO_VERSION' ) ) {
			echo '<p class="description">' . wp_kses(
				sprintf(
					/* translators: %s: link to the Pro add-on. */
					__( 'Want every PHP version checked at once, scheduled scans and alerts after updates? See %s.', 'intellectsight-php-compatibility-scanner' ),
					'<a href="https://intellectsight.com/products/intellectsight-php-compatibility-scanner-pro" target="_blank" rel="noopener">PHP Compatibility Scanner Pro</a>'
				),
				array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
			) . '</p>';
		}
		echo '</div>';
	}

	protected function render_report( $report ) {
		$break = 0;
		$warn  = 0;
		$ok    = 0;
		foreach ( $report['comps'] as $c ) {
			if ( $c['counts']['error'] ) {
				++$break;
			} elseif ( $c['counts']['warning'] ) {
				++$warn;
			} else {
				++$ok;
			}
		}
		echo '<h2>';
		/* translators: %s: PHP version. */
		printf( esc_html__( 'Report for PHP %s', 'intellectsight-php-compatibility-scanner' ), esc_html( $report['target'] ) );
		echo '</h2><p class="description">';
		/* translators: %s: date and time. */
		printf( esc_html__( 'Scanned %s.', 'intellectsight-php-compatibility-scanner' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $report['time'] ) ) );
		echo ' <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ispcs_csv' ), 'ispcs_csv' ) ) . '">' . esc_html__( 'Download CSV', 'intellectsight-php-compatibility-scanner' ) . '</a></p>';

		echo '<div class="ispcs-cards">';
		echo '<div class="ispcs-card ispcs-bad"><b>' . esc_html( number_format_i18n( $break ) ) . '</b><span>' . esc_html__( 'Will break (fatal errors)', 'intellectsight-php-compatibility-scanner' ) . '</span></div>';
		echo '<div class="ispcs-card ispcs-warn"><b>' . esc_html( number_format_i18n( $warn ) ) . '</b><span>' . esc_html__( 'Deprecation notices only', 'intellectsight-php-compatibility-scanner' ) . '</span></div>';
		echo '<div class="ispcs-card ispcs-good"><b>' . esc_html( number_format_i18n( $ok ) ) . '</b><span>' . esc_html__( 'No problems found', 'intellectsight-php-compatibility-scanner' ) . '</span></div>';
		echo '</div>';
		echo '<p class="description" style="max-width:60em">' . esc_html__( 'Fatal errors stop the site or a feature from working on that PHP version. Deprecation notices do not break anything today; they are warnings that the code must be updated before a future PHP release. Code that only runs on older PHP versions behind a version check can still show up here.', 'intellectsight-php-compatibility-scanner' ) . '</p>';

		echo '<table class="widefat striped ispcs-table"><thead><tr><th>' . esc_html__( 'Name', 'intellectsight-php-compatibility-scanner' ) . '</th><th>' . esc_html__( 'Result', 'intellectsight-php-compatibility-scanner' ) . '</th><th>' . esc_html__( 'Fatal', 'intellectsight-php-compatibility-scanner' ) . '</th><th>' . esc_html__( 'Deprecated', 'intellectsight-php-compatibility-scanner' ) . '</th><th>' . esc_html__( 'Files', 'intellectsight-php-compatibility-scanner' ) . '</th></tr></thead><tbody>';
		foreach ( $report['comps'] as $c ) {
			if ( $c['counts']['error'] ) {
				$badge = '<span class="ispcs-badge bad">' . esc_html__( 'Will break', 'intellectsight-php-compatibility-scanner' ) . '</span>';
			} elseif ( $c['counts']['warning'] ) {
				$badge = '<span class="ispcs-badge warn">' . esc_html__( 'Deprecated code', 'intellectsight-php-compatibility-scanner' ) . '</span>';
			} else {
				$badge = '<span class="ispcs-badge good">' . esc_html__( 'Compatible', 'intellectsight-php-compatibility-scanner' ) . '</span>';
			}
			echo '<tr><td><strong>' . esc_html( $c['label'] ) . '</strong> <span class="ispcs-muted">' . esc_html( trim( $c['type'] . ' ' . $c['version'] ) ) . '</span>';
			if ( $c['requires'] && version_compare( $c['requires'], $report['target'], '>' ) ) {
				/* translators: %s: PHP version. */
				echo '<br /><span class="ispcs-badge warn">' . esc_html( sprintf( __( 'Needs PHP %s or newer', 'intellectsight-php-compatibility-scanner' ), $c['requires'] ) ) . '</span>';
			}
			if ( $c['items'] ) {
				echo '<details><summary>' . esc_html__( 'Show details', 'intellectsight-php-compatibility-scanner' ) . '</summary><table class="ispcs-detail"><tbody>';
				foreach ( $c['items'] as $it ) {
					list( $level, $file, $line, $rule, $name ) = $it;
					echo '<tr class="ispcs-' . esc_attr( $level ) . '"><td class="ispcs-file">' . esc_html( $file . ':' . $line ) . '</td><td>' . esc_html( self::message( $level, $rule, $name ) ) . '</td></tr>';
				}
				$shown = count( $c['items'] );
				$all   = array_sum( $c['counts'] );
				if ( $all > $shown ) {
					/* translators: 1: shown, 2: total. */
					echo '<tr><td colspan="2"><em>' . esc_html( sprintf( __( 'Showing the first %1$s of %2$s. Download the CSV for the rest of the summary.', 'intellectsight-php-compatibility-scanner' ), number_format_i18n( $shown ), number_format_i18n( $all ) ) ) . '</em></td></tr>';
				}
				echo '</tbody></table></details>';
			}
			echo '</td><td>' . wp_kses_post( $badge ) . '</td><td>' . esc_html( number_format_i18n( $c['counts']['error'] ) ) . '</td><td>' . esc_html( number_format_i18n( $c['counts']['warning'] ) ) . '</td><td>' . esc_html( number_format_i18n( $c['files'] ) );
			if ( $c['skipped'] ) {
				/* translators: %s: number of files. */
				echo '<br /><span class="ispcs-muted">' . esc_html( sprintf( __( '%s skipped (too large or unreadable)', 'intellectsight-php-compatibility-scanner' ), number_format_i18n( $c['skipped'] ) ) ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public function csv() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'intellectsight-php-compatibility-scanner' ) );
		}
		check_admin_referer( 'ispcs_csv' );
		$report = get_option( self::REPORT );
		if ( ! is_array( $report ) ) {
			wp_safe_redirect( $this->url() );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=php-' . sanitize_file_name( $report['target'] ) . '-compatibility.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download to the browser.
		fputcsv( $out, array( 'component', 'type', 'version', 'level', 'file', 'line', 'issue' ), ',', '"', '\\' );
		foreach ( $report['comps'] as $c ) {
			foreach ( $c['items'] as $it ) {
				list( $level, $file, $line, $rule, $name ) = $it;
				fputcsv( $out, array( self::csv_safe( $c['label'] ), $c['type'], $c['version'], $level, self::csv_safe( $file ), $line, self::message( $level, $rule, $name ) ), ',', '"', '\\' );
			}
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the output stream.
		exit;
	}

	/**
	 * Stop spreadsheet apps from treating a value as a formula.
	 */
	protected static function csv_safe( $value ) {
		return preg_match( '/^[=+\-@\t\r]/', (string) $value ) ? "'" . $value : $value;
	}
}
