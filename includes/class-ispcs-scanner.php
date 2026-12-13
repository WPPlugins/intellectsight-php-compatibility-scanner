<?php
/**
 * Token-based scanner. Reads PHP source with the tokenizer, never runs it.
 *
 * @package IntellectSight_PHP_Compatibility_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISPCS_Scanner {

	/**
	 * Scan PHP source.
	 *
	 * @param string $code   PHP source.
	 * @param string $target PHP version to check against, e.g. "8.4".
	 * @return array {findings: list of [line, rule, name, guarded], defines: list of global function names}
	 */
	public static function scan( $code, $target ) {
		$toks = self::normalize( $code );
		$n    = count( $toks );

		$funcs   = ISPCS_Rules::functions();
		$consts  = ISPCS_Rules::constants();
		$syntax  = ISPCS_Rules::syntax();
		$found   = array();
		$defines = array();
		$guarded = self::guarded_names( $toks );

		$on = function ( $since ) use ( $target ) {
			return version_compare( $since, $target, '<=' );
		};

		$depth    = 0;
		$stack    = array(); // Class-like bodies: list of array( depth, kind ).
		$pending  = null;
		$backtick = false;

		$name_ids  = self::ids( array( 'T_STRING', 'T_NAME_FULLY_QUALIFIED' ) );
		$no_call   = self::ids( array( 'T_OBJECT_OPERATOR', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_DOUBLE_COLON', 'T_FUNCTION', 'T_NEW', 'T_CONST', 'T_GOTO', 'T_INSTANCEOF' ) );
		$class_ids = self::ids( array( 'T_CLASS', 'T_INTERFACE', 'T_TRAIT', 'T_ENUM' ) );
		$decl_name = array(); // Token indexes that are function names in declarations.

		for ( $i = 0; $i < $n; $i++ ) {
			list( $id, $text, $line ) = $toks[ $i ];
			$prev                     = $i > 0 ? $toks[ $i - 1 ][0] : null;
			$next                     = $i + 1 < $n ? $toks[ $i + 1 ][0] : null;

			// Brace depth and class-like bodies.
			if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
				++$depth;
				if ( null !== $pending && '{' === $id ) {
					$stack[] = array( $depth, $pending );
					$pending = null;
				}
			} elseif ( '}' === $id ) {
				if ( $stack && end( $stack )[0] === $depth ) {
					array_pop( $stack );
				}
				$depth = max( 0, $depth - 1 );
			}

			if ( in_array( $id, $class_ids, true ) && T_DOUBLE_COLON !== $prev ) {
				$pending = ( defined( 'T_ENUM' ) && T_ENUM === $id ) ? 'enum' : 'class';
			} elseif ( T_STRING === $id && 'enum' === strtolower( $text ) && T_STRING === $next && T_DOUBLE_COLON !== $prev && T_OBJECT_OPERATOR !== $prev ) {
				$pending = 'enum'; // Tokenizers older than PHP 8.1.
			}
			$in_class = ! empty( $stack );
			$in_enum  = $in_class && 'enum' === end( $stack )[1];

			// Function declarations.
			if ( T_FUNCTION === $id || ( defined( 'T_FN' ) && T_FN === $id ) ) {
				$j = $i + 1;
				if ( $j < $n && ( '&' === $toks[ $j ][0] || self::is( $toks[ $j ][0], 'T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG' ) ) ) {
					++$j;
				}
				if ( T_FUNCTION === $id && $j < $n && T_STRING === $toks[ $j ][0] && T_USE !== $prev ) {
					$decl_name[ $j ] = true;
					$fname           = strtolower( $toks[ $j ][1] );
					if ( ! $in_class ) {
						$defines[ $fname ] = true;
						if ( '__autoload' === $fname && $on( '8.0' ) ) {
							$found[] = array( $line, 'autoload', '__autoload', false );
						}
					}
				}
				if ( $on( '8.4' ) && T_USE !== $prev ) {
					foreach ( self::implicit_nullable( $toks, $i ) as $hit ) {
						$found[] = array( $hit[0], 'implicit_nullable', $hit[1], false );
					}
				}
				continue;
			}

			// Function calls and constants.
			if ( in_array( $id, $name_ids, true ) && ! in_array( $prev, $no_call, true ) && ! isset( $decl_name[ $i ] ) ) {
				$lname = strtolower( ltrim( $text, '\\' ) );
				if ( '(' === $next ) {
					if ( isset( $funcs[ $lname ] ) && $on( $funcs[ $lname ][0] ) ) {
						$found[] = array( $line, 'func', $lname, isset( $guarded[ $lname ] ) );
					} elseif ( ( 'get_class' === $lname || 'get_parent_class' === $lname ) && $i + 2 < $n && ')' === $toks[ $i + 2 ][0] && $on( '8.3' ) ) {
						$found[] = array( $line, 'get_class_noargs', $lname, false );
					} elseif ( 'trigger_error' === $lname && $on( '8.4' ) && self::args_have( $toks, $i + 1, 'E_USER_ERROR' ) ) {
						$found[] = array( $line, 'user_error', 'trigger_error', false );
					}
				} else {
					$uname = strtoupper( ltrim( $text, '\\' ) );
					if ( isset( $consts[ $uname ] ) && $on( $consts[ $uname ][0] ) && T_DOUBLE_COLON !== $next ) {
						$found[] = array( $line, 'const', $uname, false );
					}
				}
				continue;
			}

			if ( T_VARIABLE === $id ) {
				if ( '{' === $next && $on( '8.0' ) && ! self::is_property_hook( $toks, $i + 1 ) ) {
					$found[] = array( $line, 'curly_offset', $text, false );
				}
				if ( '$http_response_header' === $text && $on( '8.5' ) ) {
					$found[] = array( $line, 'http_resp_header', $text, false );
				}
				continue;
			}

			if ( T_DOLLAR_OPEN_CURLY_BRACES === $id && $on( '8.2' ) ) {
				$found[] = array( $line, 'dollar_brace', '${', false );
				continue;
			}

			if ( '`' === $id ) {
				if ( ! $backtick && $on( '8.5' ) ) {
					$found[] = array( $line, 'backtick', '`', false );
				}
				$backtick = ! $backtick;
				continue;
			}

			if ( T_CASE === $id && ! $in_enum && $on( '8.5' ) && self::case_ends_with_semicolon( $toks, $i ) ) {
				$found[] = array( $line, 'case_semicolon', 'case', false );
				continue;
			}

			// Casts.
			$cast = self::cast_name( $toks, $i );
			if ( $cast ) {
				if ( 'real' === $cast && $on( '8.0' ) ) {
					$found[] = array( $line, 'real_cast', '(real)', false );
				} elseif ( 'unset' === $cast && $on( '8.0' ) ) {
					$found[] = array( $line, 'unset_cast', '(unset)', false );
				} elseif ( in_array( $cast, array( 'integer', 'boolean', 'double', 'binary' ), true ) && $on( '8.5' ) ) {
					$found[] = array( $line, 'cast_name', '(' . $cast . ')', false );
				}
			}
		}

		return array(
			'findings' => $found,
			'defines'  => array_keys( $defines ),
		);
	}

	/**
	 * Token list without whitespace and comments: list of array( id, text, line ).
	 */
	protected static function normalize( $code ) {
		$out  = array();
		$line = 1;
		$skip = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );
		foreach ( token_get_all( $code ) as $t ) {
			if ( is_array( $t ) ) {
				$line = $t[2];
				if ( ! in_array( $t[0], $skip, true ) ) {
					$out[] = array( $t[0], $t[1], $line );
				}
				$line += substr_count( $t[1], "\n" );
			} else {
				$out[] = array( $t, $t, $line );
			}
		}
		return $out;
	}

	/**
	 * Token ids for the given names that exist on this PHP version.
	 */
	protected static function ids( $names ) {
		$ids = array();
		foreach ( $names as $name ) {
			if ( defined( $name ) ) {
				$ids[] = constant( $name );
			}
		}
		return $ids;
	}

	protected static function is( $id, $name ) {
		return defined( $name ) && constant( $name ) === $id;
	}

	/**
	 * Function names checked with function_exists( 'name' ) in this file.
	 */
	protected static function guarded_names( $toks ) {
		$names = array();
		$n     = count( $toks );
		for ( $i = 0; $i + 2 < $n; $i++ ) {
			if ( T_STRING === $toks[ $i ][0] && in_array( strtolower( $toks[ $i ][1] ), array( 'function_exists', 'is_callable' ), true ) && '(' === $toks[ $i + 1 ][0] && T_CONSTANT_ENCAPSED_STRING === $toks[ $i + 2 ][0] ) {
				$names[ strtolower( trim( $toks[ $i + 2 ][1], '\'"\\' ) ) ] = true;
			}
		}
		return $names;
	}

	/**
	 * Does the call starting at the "(" at $open contain the given constant?
	 */
	protected static function args_have( $toks, $open, $const ) {
		$level = 0;
		$n     = count( $toks );
		for ( $j = $open; $j < $n; $j++ ) {
			$id = $toks[ $j ][0];
			if ( '(' === $id ) {
				++$level;
			} elseif ( ')' === $id ) {
				--$level;
				if ( 0 === $level ) {
					return false;
				}
			} elseif ( T_STRING === $id && strtoupper( $toks[ $j ][1] ) === $const ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * PHP 8.4 property hooks look like $var { get ... } and are not offsets.
	 */
	protected static function is_property_hook( $toks, $brace ) {
		if ( ! isset( $toks[ $brace + 1 ] ) ) {
			return false;
		}
		$t = $toks[ $brace + 1 ];
		if ( T_STRING === $t[0] && in_array( strtolower( $t[1] ), array( 'get', 'set' ), true ) ) {
			return true;
		}
		return self::is( $t[0], 'T_ATTRIBUTE' ) || T_FINAL === $t[0] || '&' === $t[0] || self::is( $t[0], 'T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG' );
	}

	protected static function case_ends_with_semicolon( $toks, $i ) {
		$level = 0;
		$n     = count( $toks );
		for ( $j = $i + 1; $j < $n && $j < $i + 200; $j++ ) {
			$id = $toks[ $j ][0];
			if ( '(' === $id || '[' === $id ) {
				++$level;
			} elseif ( ')' === $id || ']' === $id ) {
				--$level;
			} elseif ( 0 === $level && '?' === $id ) {
				return false; // Ternary inside the case label; stop guessing.
			} elseif ( 0 === $level && ':' === $id ) {
				return false;
			} elseif ( 0 === $level && ';' === $id ) {
				return true;
			} elseif ( '{' === $id || '}' === $id ) {
				return false;
			}
		}
		return false;
	}

	/**
	 * Name inside a cast at $i, lowercased, or ''.
	 */
	protected static function cast_name( $toks, $i ) {
		$id    = $toks[ $i ][0];
		$casts = self::ids( array( 'T_INT_CAST', 'T_BOOL_CAST', 'T_DOUBLE_CAST', 'T_STRING_CAST', 'T_UNSET_CAST', 'T_ARRAY_CAST', 'T_OBJECT_CAST' ) );
		if ( in_array( $id, $casts, true ) ) {
			return strtolower( preg_replace( '/[\s()]+/', '', $toks[ $i ][1] ) );
		}
		// Newer tokenizers no longer know (real) and (unset) as casts: "(" name ")" value.
		if ( '(' === $id && isset( $toks[ $i + 3 ] ) && ')' === $toks[ $i + 2 ][0] ) {
			$word = strtolower( $toks[ $i + 1 ][1] );
			$prev = $i > 0 ? $toks[ $i - 1 ][0] : null;
			$val  = $toks[ $i + 3 ][0];
			if ( in_array( $word, array( 'real', 'unset' ), true ) && in_array( $val, array( T_VARIABLE, T_LNUMBER, T_DNUMBER, T_CONSTANT_ENCAPSED_STRING, '(' ), true ) && ! in_array( $prev, array( T_STRING, T_VARIABLE, ')', ']', T_UNSET, T_ISSET, T_EMPTY, T_ARRAY ), true ) ) {
				return $word;
			}
		}
		return '';
	}

	/**
	 * Parameters of the function at $fn that are typed, not nullable and default to null.
	 *
	 * @return array list of array( line, '$param' )
	 */
	protected static function implicit_nullable( $toks, $fn ) {
		$n    = count( $toks );
		$open = null;
		for ( $j = $fn + 1; $j < $n && $j < $fn + 6; $j++ ) {
			if ( '(' === $toks[ $j ][0] ) {
				$open = $j;
				break;
			}
			if ( ';' === $toks[ $j ][0] || '{' === $toks[ $j ][0] ) {
				return array();
			}
		}
		if ( null === $open ) {
			return array();
		}

		// Split parameters on top-level commas.
		$params = array();
		$cur    = array();
		$level  = 0;
		for ( $j = $open + 1; $j < $n; $j++ ) {
			$id = $toks[ $j ][0];
			if ( 0 === $level && ( ')' === $id || ',' === $id ) ) {
				if ( $cur ) {
					$params[] = $cur;
				}
				$cur = array();
				if ( ')' === $id ) {
					break;
				}
				continue;
			}
			if ( '(' === $id || '[' === $id || '{' === $id || self::is( $id, 'T_ATTRIBUTE' ) ) {
				++$level;
			} elseif ( ')' === $id || ']' === $id || '}' === $id ) {
				--$level;
			}
			$cur[] = $toks[ $j ];
		}

		$type_ids = self::ids( array( 'T_STRING', 'T_ARRAY', 'T_CALLABLE', 'T_STATIC', 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE' ) );
		$hits     = array();
		foreach ( $params as $p ) {
			$var = null;
			foreach ( $p as $k => $t ) {
				if ( T_VARIABLE === $t[0] ) {
					$var = $k;
					break;
				}
			}
			if ( null === $var || ! isset( $p[ $var + 2 ] ) || '=' !== $p[ $var + 1 ][0] || count( $p ) !== $var + 3 ) {
				continue;
			}
			$def     = $p[ $var + 2 ];
			$is_name = T_STRING === $def[0] || self::is( $def[0], 'T_NAME_FULLY_QUALIFIED' );
			if ( ! $is_name || 'null' !== strtolower( ltrim( $def[1], '\\' ) ) ) {
				continue;
			}
			$has_type = false;
			$nullable = false;
			$attr     = 0;
			for ( $k = 0; $k < $var; $k++ ) {
				$id = $p[ $k ][0];
				if ( self::is( $id, 'T_ATTRIBUTE' ) ) {
					++$attr;
					continue;
				}
				if ( $attr > 0 ) {
					if ( '[' === $id ) {
						++$attr;
					} elseif ( ']' === $id ) {
						--$attr;
					}
					continue;
				}
				if ( '?' === $id ) {
					$nullable = true;
				} elseif ( in_array( $id, $type_ids, true ) ) {
					$has_type = true;
					if ( in_array( strtolower( ltrim( $p[ $k ][1], '\\' ) ), array( 'null', 'mixed' ), true ) ) {
						$nullable = true;
					}
				}
			}
			if ( $has_type && ! $nullable ) {
				$hits[] = array( $p[ $var ][2], $p[ $var ][1] );
			}
		}
		return $hits;
	}
}
