<?php
/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the web site, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * Localized language
 * * ABSPATH
 *
 * @link https://wordpress.org/support/article/editing-wp-config-php/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define('WP_CACHE', true);
define( 'WPCACHEHOME', '/home/petling1/www/wp-content/plugins/wp-super-cache/' );
define( 'DB_NAME', 'petling1' );

/** Database username */
define( 'DB_USER', 'petling1' );

/** Database password */
define( 'DB_PASSWORD', '' );

/** Database hostname */
define( 'DB_HOST', '/run/mysqld/mysqld.sock' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define('AUTH_KEY', 'Q1#;*+VKSu6l4pR3~cD:zNJTD-PnHJo@|aXTl2)![#86t:[:CO#VM(8H_0A%DA91');
define('SECURE_AUTH_KEY', 'l!T*h~x_)oo#dqh@ta|a5XtaocihN7U7hWWGn98x@T%*K4Iu-gOA61&7x4)6s/|7');
define('LOGGED_IN_KEY', '#%8/LG4F7#)bFkezjRr7n5;y;O)zew5Au29&tTTWL9/3~m@*%fu37:N5u1O4l*~3');
define('NONCE_KEY', 'w8fPUJyrnt3~U-/cZ%e-19E3bL7-O%:-2uA6v!l)]93f_79rm!7KKFG3zi+)6nLV');
define('AUTH_SALT', '2dF9-*[6iS242k%u)99a|_uph3Pr0+)7kb]TzOX2/u8(C6WoQ687:ABg5]3*xxp!');
define('SECURE_AUTH_SALT', 'LfD&D#D081!J_j6@aF1s7&M-)mYj439@@7O5+x3/!O!r58nC7XJ117C3r57(2%kW');
define('LOGGED_IN_SALT', '07+z2j~1:;&/]_MP&LhU]ncR4h@mc7xU%8b*E)ghfm&FcUd21clE102n4iW7XKN(');
define('NONCE_SALT', 'p%(1Y*3[i35:6@QQSN]m6xH1#-D~6@u&lk1@%X+Va2fg+[#QRpa29Y7oau/&8%UC');


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'qovKBjdE_';


/* Add any custom values between this line and the "stop editing" line. */

define('WP_ALLOW_MULTISITE', true);
/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://wordpress.org/support/article/debugging-in-wordpress/
 */
define('WP_DEBUG', false);

if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', false );
}

define( 'WP_MEMORY_LIMIT', '1024M' );
define( 'WP_DEBUG_DISPLAY', false );
define('CONCATENATE_SCRIPTS', false);
define( 'WP_AUTO_UPDATE_CORE', false );
///* That's all, stop editing! Happy publishing. */

// --- Petling Security Hardening ---
define( 'DISALLOW_FILE_EDIT', true );
define( 'WP_DEBUG_DISPLAY', false );
@ini_set( 'display_errors', 0 );
define( 'FORCE_SSL_ADMIN', true );

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
