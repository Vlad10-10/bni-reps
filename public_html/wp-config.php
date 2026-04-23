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
define( 'DB_NAME', 'regiontorunski_wp_eh7sg' );

/** Database username */
define( 'DB_USER', 'regiontorunski_wp_1avc1' );

/** Database password */
define( 'DB_PASSWORD', 'unw_h34BN6B%kju?' );

/** Database hostname */
define( 'DB_HOST', 'localhost:3306' );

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
define('AUTH_KEY', 'VYZf7bg;[51BP;nO5Q#J@T@&30*_M9O@&7U7)dd6-ZOVP4]2W6LFd4_5d7[pFMfz');
define('SECURE_AUTH_KEY', ':JA7*zJC+wB8DrYMKT&]CN_*)!Lm8-xmd7gbkjZ80z0V]6_DAu35fUq5M9hKp!R9');
define('LOGGED_IN_KEY', ';W7U6_9IJM4s:KXD2:BJ51ppX%l4KC;Kb++Yr0@97irqo60d&X~%yeT&j2pV%&mg');
define('NONCE_KEY', 'U9_~BECCQANoh:8(uQ78g9j8_dR&#7y4ESlXR-8@PL4Y9o&[9i]1Y4_RU6;W##Ml');
define('AUTH_SALT', '5PgDIJ(nj9oX:1q_~u8I4a*pEoA3As88_Dr!-q(Ytew2zTd_+49M%TKg:eoo7s0[');
define('SECURE_AUTH_SALT', '3t:wJp290[GIO8asf])~@ehUz1#mz9fpKt*IC2|qxb3L2V1-2!(8*7/64xU@TS6O');
define('LOGGED_IN_SALT', '_+dqm](0_6HS/9P2*-_Gij|WFn62U8X0#6Yw3VH:9jdW_Q52CJ6#MJI&n+;;:vxw');
define('NONCE_SALT', 'IrK!@43A9Y7[k5~F+pFhWq87V_4*@6msT42E:Mc92H85%zagh3uMd6Y4KV__Rps)');


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'iEVETilf_';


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
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', false );
}

/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
