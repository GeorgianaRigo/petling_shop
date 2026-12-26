<?php
/**
 * Plugin Name: Petling Security Hardening (MU)
 * Description: Security headers, απενεργοποίηση XML-RPC & προστασία από διαρροή usernames για Nginx.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// 1. HTTP Security Headers (συμβατά με Elementor & WooCommerce/Viva)
add_action( 'send_headers', function() {
    if ( headers_sent() ) return;

    header( 'X-Content-Type-Options: nosniff' );
    header( 'X-Frame-Options: SAMEORIGIN' );
    header( 'Referrer-Policy: strict-origin-when-cross-origin' );
    header( 'Permissions-Policy: geolocation=(), microphone=(), camera=()' );

    if ( is_ssl() ) {
        header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
    }
} );

// 2. Απενεργοποίηση XML-RPC & Pingbacks
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', function( $methods ) {
    unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
    return $methods;
} );
add_filter( 'wp_headers', function( $headers ) {
    unset( $headers['X-Pingback'] );
    return $headers;
} );

// 3. Απόκρυψη έκδοσης WordPress
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

// 4. Μπλοκάρισμα διαρροής usernames από REST API (/wp-json/wp/v2/users)
add_filter( 'rest_endpoints', function( $endpoints ) {
    if ( ! current_user_can( 'list_users' ) ) {
        unset( $endpoints['/wp/v2/users'] );
        unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
    }
    return $endpoints;
} );

// 5. Μπλοκάρισμα σάρωσης usernames μέσω /?author=1
add_action( 'template_redirect', function() {
    if ( ! is_admin() && isset( $_GET['author'] ) && is_numeric( $_GET['author'] ) ) {
        wp_safe_redirect( home_url( '/' ), 301 );
        exit;
    }
}, 1 );