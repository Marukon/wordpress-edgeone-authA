<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function edgeone_parse_domains( $domains_str ) {
    if ( empty( $domains_str ) || ! is_string( $domains_str ) ) {
        return array();
    }
    $parts = preg_split( '/[\s,;]+/', strtolower( trim( $domains_str ) ) );
    if ( ! is_array( $parts ) ) {
        return array();
    }
    $domains = array();
    foreach ( $parts as $item ) {
        if ( $item !== '' ) {
            $domains[] = $item;
        }
    }
    return array_values( array_unique( $domains ) );
}

function edgeone_should_sign_url( $url, $allowed_domains = array() ) {
    if ( empty( $allowed_domains ) ) {
        return true;
    }
    $host = parse_url( $url, PHP_URL_HOST );
    if ( empty( $host ) ) {
        return false;
    }
    $host = strtolower( $host );
    foreach ( $allowed_domains as $domain ) {
        if ( $domain === $host ) {
            return true;
        }
        if ( strpos( $domain, '*.' ) === 0 ) {
            $suffix = substr( $domain, 1 );
            if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
                return true;
            }
        }
    }
    return false;
}

function edgeone_encode_path( $path ) {
    if ( $path === '' || $path === null ) {
        return '/';
    }
    if ( $path[0] !== '/' ) {
        $path = '/' . $path;
    }
    return preg_replace_callback( '/%[0-9A-Fa-f]{2}|[^A-Za-z0-9\-._~\/]+/', function( $matches ) {
        $token = $matches[0];
        if ( strlen( $token ) === 3 && $token[0] === '%' && ctype_xdigit( substr( $token, 1 ) ) ) {
            return $token;
        }
        return rawurlencode( $token );
    }, $path );
}

function edgeone_generate_rand( $length = 16 ) {
    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $max   = strlen( $chars ) - 1;
    $out   = '';
    for ( $i = 0; $i < $length; $i++ ) {
        if ( function_exists( 'random_int' ) ) {
            $out .= $chars[ random_int( 0, $max ) ];
        } else {
            $out .= $chars[ mt_rand( 0, $max ) ];
        }
    }
    return $out;
}

function edgeone_get_settings( $refresh = false ) {
    static $cached = null;
    if ( $cached !== null && ! $refresh ) {
        return $cached;
    }
    $param = trim( (string) get_option( 'edgeone_auth_param', 'token' ) );
    if ( $param === '' ) {
        $param = 'token';
    }
    $ttl = absint( get_option( 'edgeone_auth_ttl', 900 ) );
    if ( $ttl < 60 ) {
        $ttl = 900;
    }
    $mode = (string) get_option( 'edgeone_auth_mode', 'hybrid' );
    if ( $mode !== 'hybrid' && $mode !== 'client' ) {
        $mode = 'hybrid';
    }
    $home_server_sign = get_option( 'edgeone_home_server_sign', '1' ) === '1' ? '1' : '0';
    $cached = array(
        'secret'           => (string) get_option( 'edgeone_secret_key', '' ),
        'param'            => $param,
        'ttl'              => $ttl,
        'allowed_domains'  => edgeone_parse_domains( get_option( 'edgeone_allowed_domains', '' ) ),
        'mode'             => $mode,
        'home_server_sign' => $home_server_sign,
    );
    return $cached;
}

function edgeone_get_ticket_key( $secret ) {
    $salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'edgeone-auth-salt';
    return hash( 'sha256', 'edgeone_ticket|' . $secret . '|' . $salt, true );
}

function edgeone_make_ticket( $url, $secret ) {
    return hash_hmac( 'sha256', (string) $url, edgeone_get_ticket_key( $secret ) );
}

function edgeone_verify_ticket( $url, $sig, $secret ) {
    if ( $url === '' || $sig === '' || $secret === '' ) {
        return false;
    }
    $expected = edgeone_make_ticket( $url, $secret );
    return hash_equals( $expected, (string) $sig );
}

function edgeone_sign_url( $url, $key = null, $param_name = null, $allowed_domains = null ) {
    if ( $key === null || $param_name === null || $allowed_domains === null ) {
        $cfg = edgeone_get_settings();
        if ( $key === null ) {
            $key = $cfg['secret'];
        }
        if ( $param_name === null ) {
            $param_name = $cfg['param'];
        }
        if ( $allowed_domains === null ) {
            $allowed_domains = $cfg['allowed_domains'];
        }
    }

    if ( empty( $key ) || empty( $url ) ) {
        return $url;
    }
    if ( ! edgeone_should_sign_url( $url, $allowed_domains ) ) {
        return $url;
    }

    $p = parse_url( $url );
    if ( $p === false ) {
        return $url;
    }

    $raw_path = isset( $p['path'] ) ? $p['path'] : '/';
    $path     = edgeone_encode_path( $raw_path );
    $ts       = time();
    $rand     = edgeone_generate_rand( 16 );
    $uid      = 0;

    $sign  = md5( "$path-$ts-$rand-$uid-$key" );
    $token = "$ts-$rand-$uid-$sign";

    $host = isset( $p['host'] ) ? $p['host'] : '';
    $port = isset( $p['port'] ) ? ':' . $p['port'] : '';
    $user = '';
    if ( isset( $p['user'] ) ) {
        $user = $p['user'];
        if ( isset( $p['pass'] ) ) {
            $user .= ':' . $p['pass'];
        }
        $user .= '@';
    }

    if ( isset( $p['scheme'] ) ) {
        $authority = $p['scheme'] . '://' . $user . $host . $port;
    } elseif ( $host !== '' ) {
        $authority = '//' . $user . $host . $port;
    } else {
        $authority = '';
    }

    $query         = isset( $p['query'] ) ? $p['query'] : '';
    $encoded_param = rawurlencode( $param_name );
    $query         = ( $query !== '' ) ? "$query&$encoded_param=$token" : "$encoded_param=$token";
    $fragment      = isset( $p['fragment'] ) ? '#' . $p['fragment'] : '';

    return "$authority$path?$query$fragment";
}

function edgeone_merge_style( $existing_style, $style_parts, $override_w, $override_h ) {
    $kept = array();
    if ( is_string( $existing_style ) && trim( $existing_style ) !== '' ) {
        $decls = explode( ';', $existing_style );
        foreach ( $decls as $decl ) {
            $decl = trim( $decl );
            if ( $decl === '' || strpos( $decl, ':' ) === false ) {
                continue;
            }
            list( $prop ) = explode( ':', $decl, 2 );
            $prop_l = strtolower( trim( $prop ) );
            if ( $override_w && $prop_l === 'width' ) {
                continue;
            }
            if ( $override_h && $prop_l === 'height' ) {
                continue;
            }
            $kept[] = $decl;
        }
    }
    $merged = array_merge( $kept, $style_parts );
    return implode( '; ', $merged ) . ';';
}

function edgeone_parse_srcset_entries( $srcset ) {
    $entries = array();
    if ( ! is_string( $srcset ) || trim( $srcset ) === '' ) {
        return $entries;
    }
    $raw_list = preg_split( '/,\s+/', trim( $srcset ) );
    if ( ! is_array( $raw_list ) ) {
        return $entries;
    }
    foreach ( $raw_list as $item ) {
        $item = trim( $item );
        if ( $item === '' ) {
            continue;
        }
        $parts = preg_split( '/\s+/', $item, 2 );
        $entries[] = array(
            'url'        => $parts[0],
            'descriptor' => isset( $parts[1] ) ? trim( $parts[1] ) : '',
        );
    }
    return $entries;
}

function edgeone_sign_srcset_string( $srcset, $cfg ) {
    $entries = edgeone_parse_srcset_entries( $srcset );
    if ( empty( $entries ) ) {
        return $srcset;
    }
    $out = array();
    foreach ( $entries as $entry ) {
        $signed = edgeone_sign_url( $entry['url'], $cfg['secret'], $cfg['param'], $cfg['allowed_domains'] );
        $out[]  = $entry['descriptor'] !== '' ? ( $signed . ' ' . $entry['descriptor'] ) : $signed;
    }
    return implode( ', ', $out );
}
