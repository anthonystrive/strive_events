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
define( 'DB_NAME', 'local' );

/** Database username */
define( 'DB_USER', 'root' );

/** Database password */
define( 'DB_PASSWORD', 'root' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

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
define( 'AUTH_KEY',          '.:^+.3c!56%aLZUVOwc1UuGy=O@C_]s|9vwn$.O`za9G)P.(@c~,`&HSx%k;UBAt' );
define( 'SECURE_AUTH_KEY',   '$}|hL=]%#s,GdK&P$l.zoD:3Ad5,_x4mfWeY-RyCHGW{hmQk<Gw$%RmKZT 9l@WD' );
define( 'LOGGED_IN_KEY',     'uwv[)ooXElQxzS[SL[/>%, <qfB)Xlx)s(V42aV_>L9:32D)A|lk0!e.RC{pjW-y' );
define( 'NONCE_KEY',         'Qp=LDI3<]Clc2 ,Phz5$rKBG;OC,~8^rg[BH}0ybx^;EiD)qoC87xc~2ok>*#)LE' );
define( 'AUTH_SALT',         '?z[.s][!%ddfQAi^>$*0c]p]<~8[/!C-DhvyLs/)!}7Nty{DJ11P[1H-82F<N!b:' );
define( 'SECURE_AUTH_SALT',  ':r=b+#_?>#+V)!#N3;2w jp8@;?3ntI)w0r4}|4~7ETlYwtiezkdFa!-UH=F|vyy' );
define( 'LOGGED_IN_SALT',    '[>`E=)/tnC*ikG:vlqh][#$*oZH`ew=<yK.POD^9ZW4{egz|]3{#pyFRTtP>Ydz6' );
define( 'NONCE_SALT',        'g00a,b>sUNMD80y;|DB|X?x`o7}YK=FWBFxOT!=;9H$[!qk.icBsw+|&(/)85|?Z' );
define( 'WP_CACHE_KEY_SALT', 'cwj+~2F7R6~BMS+5Ef7rOZxvQm:_KDYGsP9cj:=]^P4IT*wCo9=&apa{rNAl6A/3' );


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'wp_';


/* Add any custom values between this line and the "stop editing" line. */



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
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', false );
}

define( 'WP_ENVIRONMENT_TYPE', 'local' );
/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
