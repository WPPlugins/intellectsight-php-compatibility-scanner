<?php
/**
 * Compatibility rules: what was removed or deprecated in which PHP version.
 *
 * @package IntellectSight_PHP_Compatibility_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISPCS_Rules {

	/**
	 * PHP versions a site can be checked against.
	 */
	public static function targets() {
		return array( '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5' );
	}

	/**
	 * Removed or deprecated functions.
	 *
	 * Format: lowercase name => array( since version, 'removed'|'deprecated', replacement hint ).
	 */
	public static function functions() {
		static $rules = null;
		if ( null !== $rules ) {
			return $rules;
		}
		$rules = array();

		$mysql = array( 'mysql_affected_rows', 'mysql_client_encoding', 'mysql_close', 'mysql_connect', 'mysql_create_db', 'mysql_data_seek', 'mysql_db_name', 'mysql_db_query', 'mysql_drop_db', 'mysql_errno', 'mysql_error', 'mysql_escape_string', 'mysql_fetch_array', 'mysql_fetch_assoc', 'mysql_fetch_field', 'mysql_fetch_lengths', 'mysql_fetch_object', 'mysql_fetch_row', 'mysql_field_flags', 'mysql_field_len', 'mysql_field_name', 'mysql_field_seek', 'mysql_field_table', 'mysql_field_type', 'mysql_free_result', 'mysql_get_client_info', 'mysql_get_host_info', 'mysql_get_proto_info', 'mysql_get_server_info', 'mysql_info', 'mysql_insert_id', 'mysql_list_dbs', 'mysql_list_fields', 'mysql_list_processes', 'mysql_list_tables', 'mysql_num_fields', 'mysql_num_rows', 'mysql_pconnect', 'mysql_ping', 'mysql_query', 'mysql_real_escape_string', 'mysql_result', 'mysql_select_db', 'mysql_set_charset', 'mysql_stat', 'mysql_tablename', 'mysql_thread_id', 'mysql_unbuffered_query' );
		foreach ( $mysql as $f ) {
			$rules[ $f ] = array( '7.0', 'removed', 'mysqli or $wpdb' );
		}
		foreach ( array( 'ereg', 'eregi', 'ereg_replace', 'eregi_replace', 'split', 'spliti', 'sql_regcase' ) as $f ) {
			$rules[ $f ] = array( '7.0', 'removed', 'preg_* functions' );
		}
		foreach ( array( 'call_user_method' => 'call_user_func', 'call_user_method_array' => 'call_user_func_array', 'set_magic_quotes_runtime' => '', 'magic_quotes_runtime' => '', 'set_socket_blocking' => 'stream_set_blocking', 'datefmt_set_timezone_id' => 'datefmt_set_timezone', 'imagepsbbox' => '', 'imagepsencodefont' => '', 'imagepsextendfont' => '', 'imagepsfreefont' => '', 'imagepsloadfont' => '', 'imagepsslantfont' => '', 'imagepstext' => '' ) as $f => $alt ) {
			$rules[ $f ] = array( '7.0', 'removed', $alt );
		}
		foreach ( array( 'mcrypt_cbc', 'mcrypt_cfb', 'mcrypt_create_iv', 'mcrypt_decrypt', 'mcrypt_ecb', 'mcrypt_enc_get_block_size', 'mcrypt_enc_get_iv_size', 'mcrypt_enc_get_key_size', 'mcrypt_encrypt', 'mcrypt_generic', 'mcrypt_generic_deinit', 'mcrypt_generic_end', 'mcrypt_generic_init', 'mcrypt_get_block_size', 'mcrypt_get_cipher_name', 'mcrypt_get_iv_size', 'mcrypt_get_key_size', 'mcrypt_list_algorithms', 'mcrypt_list_modes', 'mcrypt_module_close', 'mcrypt_module_open', 'mcrypt_ofb', 'mdecrypt_generic' ) as $f ) {
			$rules[ $f ] = array( '7.2', 'removed', 'openssl_* or sodium_* functions' );
		}
		foreach ( array( 'wddx_add_vars', 'wddx_deserialize', 'wddx_packet_end', 'wddx_packet_start', 'wddx_serialize_value', 'wddx_serialize_vars', 'recode_string', 'recode_file', 'recode', 'ibase_connect', 'ibase_query', 'ibase_fetch_assoc', 'ibase_close' ) as $f ) {
			$rules[ $f ] = array( '7.4', 'removed', '' );
		}
		$removed80 = array(
			'create_function'                     => 'an anonymous function',
			'each'                                => 'foreach',
			'money_format'                        => 'NumberFormatter',
			'get_magic_quotes_gpc'                => 'remove the call; it always returned false since PHP 5.4',
			'get_magic_quotes_runtime'            => 'remove the call; it always returned false since PHP 5.4',
			'fgetss'                              => 'fgets() with strip_tags()',
			'gzgetss'                             => 'gzgets() with strip_tags()',
			'restore_include_path'                => 'ini_restore( \'include_path\' )',
			'hebrevc'                             => 'nl2br( hebrev() )',
			'convert_cyr_string'                  => 'mb_convert_encoding() or iconv()',
			'ezmlm_hash'                          => '',
			'image2wbmp'                          => 'imagewbmp()',
			'png2wbmp'                            => '',
			'jpeg2wbmp'                           => '',
			'read_exif_data'                      => 'exif_read_data()',
			'gmp_random'                          => 'gmp_random_bits() or gmp_random_range()',
			'ldap_sort'                           => '',
			'ldap_control_paged_result'           => 'ldap_search() controls',
			'ldap_control_paged_result_response'  => 'ldap_search() controls',
			'is_real'                             => 'is_float()',
			'mbregex_encoding'                    => 'mb_regex_encoding()',
			'mbereg'                              => 'mb_ereg()',
			'mberegi'                             => 'mb_eregi()',
			'mbereg_replace'                      => 'mb_ereg_replace()',
			'mberegi_replace'                     => 'mb_eregi_replace()',
			'mbsplit'                             => 'mb_split()',
			'mbereg_match'                        => 'mb_ereg_match()',
			'mbereg_search'                       => 'mb_ereg_search()',
			'imap_header'                         => 'imap_headerinfo()',
			'xmlrpc_encode'                       => '',
			'xmlrpc_decode'                       => '',
			'xmlrpc_encode_request'               => '',
			'xmlrpc_server_create'                => '',
			'xmlrpc_server_call_method'           => '',
		);
		foreach ( $removed80 as $f => $alt ) {
			$rules[ $f ] = array( '8.0', 'removed', $alt );
		}
		foreach ( array( 'strftime' => 'date() or IntlDateFormatter', 'gmstrftime' => 'gmdate() or IntlDateFormatter', 'strptime' => 'date_parse_from_format()', 'date_sunrise' => 'date_sun_info()', 'date_sunset' => 'date_sun_info()', 'mhash' => 'hash()', 'mhash_count' => 'hash_algos()', 'mhash_get_block_size' => 'hash_*', 'mhash_get_hash_name' => 'hash_*', 'mhash_keygen_s2k' => 'hash_pbkdf2()', 'odbc_result_all' => '' ) as $f => $alt ) {
			$rules[ $f ] = array( '8.1', 'deprecated', $alt );
		}
		foreach ( array( 'utf8_encode' => 'mb_convert_encoding()', 'utf8_decode' => 'mb_convert_encoding()' ) as $f => $alt ) {
			$rules[ $f ] = array( '8.2', 'deprecated', $alt );
		}
		$rules['assert_options'] = array( '8.3', 'deprecated', 'ini settings' );
		foreach ( array( 'mysqli_ping' => '', 'mysqli_kill' => 'a KILL query', 'mysqli_refresh' => 'a FLUSH query', 'lcg_value' => 'random_int() or mt_rand()', 'xml_set_object' => 'callables with the object' ) as $f => $alt ) {
			$rules[ $f ] = array( '8.4', 'deprecated', $alt );
		}
		foreach ( array( 'curl_close', 'curl_share_close', 'finfo_close', 'imagedestroy', 'xml_parser_free' ) as $f ) {
			$rules[ $f ] = array( '8.5', 'deprecated', 'remove the call; it has done nothing since PHP 8.0' );
		}
		return $rules;
	}

	/**
	 * Deprecated constants: name => array( since, replacement ).
	 */
	public static function constants() {
		return array(
			'FILTER_SANITIZE_STRING'   => array( '8.1', 'htmlspecialchars() or sanitize_text_field()' ),
			'FILTER_SANITIZE_STRIPPED' => array( '8.1', 'htmlspecialchars() or sanitize_text_field()' ),
			'E_STRICT'                 => array( '8.4', 'remove it, PHP no longer raises E_STRICT' ),
			'DATE_RFC7231'             => array( '8.4', 'DATE_RFC1123 or \'D, d M Y H:i:s \\G\\M\\T\'' ),
		);
	}

	/**
	 * Messages for syntax rules: id => array( since, type, message ).
	 */
	public static function syntax() {
		return array(
			'curly_offset'      => array( '8.0', 'removed', __( 'Curly brace string/array offset like $str{0}. Use $str[0].', 'intellectsight-php-compatibility-scanner' ) ),
			'real_cast'         => array( '8.0', 'removed', __( 'The (real) cast. Use (float).', 'intellectsight-php-compatibility-scanner' ) ),
			'unset_cast'        => array( '8.0', 'removed', __( 'The (unset) cast. Assign null instead.', 'intellectsight-php-compatibility-scanner' ) ),
			'autoload'          => array( '8.0', 'removed', __( 'A global __autoload() function. Use spl_autoload_register().', 'intellectsight-php-compatibility-scanner' ) ),
			'dollar_brace'      => array( '8.2', 'deprecated', __( '"${var}" string interpolation. Use "{$var}".', 'intellectsight-php-compatibility-scanner' ) ),
			'get_class_noargs'  => array( '8.3', 'deprecated', __( 'get_class() / get_parent_class() without an argument. Pass $this or use self::class.', 'intellectsight-php-compatibility-scanner' ) ),
			'implicit_nullable' => array( '8.4', 'deprecated', __( 'Implicitly nullable parameter (typed parameter with a null default). Add ? before the type.', 'intellectsight-php-compatibility-scanner' ) ),
			'user_error'        => array( '8.4', 'deprecated', __( 'trigger_error() with E_USER_ERROR. Throw an exception or call exit instead.', 'intellectsight-php-compatibility-scanner' ) ),
			'cast_name'         => array( '8.5', 'deprecated', __( 'Non-standard cast name: (integer), (boolean), (double) or (binary). Use (int), (bool), (float) or (string).', 'intellectsight-php-compatibility-scanner' ) ),
			'backtick'          => array( '8.5', 'deprecated', __( 'Backtick operator for shell commands. Use shell_exec().', 'intellectsight-php-compatibility-scanner' ) ),
			'case_semicolon'    => array( '8.5', 'deprecated', __( 'switch case ending with a semicolon. Use a colon.', 'intellectsight-php-compatibility-scanner' ) ),
			'http_resp_header'  => array( '8.5', 'deprecated', __( 'The magic $http_response_header variable. Use http_get_last_response_headers().', 'intellectsight-php-compatibility-scanner' ) ),
		);
	}
}
