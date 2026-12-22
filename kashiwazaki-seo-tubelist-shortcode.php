<?php
/**
 * Plugin Name: Kashiwazaki SEO TubeList Shortcode
 * Plugin URI: https://www.tsuyoshikashiwazaki.jp
 * Description: YouTubeのチャンネルIDまたはプレイリストIDを指定し、固定ページや投稿内にレスポンシブな動画一覧グリッドをショートコード [ks_tubelist] で表示するプラグイン。YouTube Data API v3 を使用し、結果は transient でキャッシュします。
 * Version: 1.0.4
 * Author: 柏崎剛 (Tsuyoshi Kashiwazaki)
 * Author URI: https://www.tsuyoshikashiwazaki.jp/profile/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kashiwazaki-seo-tubelist-shortcode
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'KSTLS_VERSION', '1.0.4' );
define( 'KSTLS_PLUGIN_FILE', __FILE__ );
define( 'KSTLS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KSTLS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KSTLS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'KSTLS_MENU_SLUG', 'kashiwazaki-seo-tubelist-shortcode' );
define( 'KSTLS_OPTION_KEY', 'kashiwazaki_seo_tubelist_shortcode_settings' );
define( 'KSTLS_TRANSIENT_PREFIX', 'kstls_cache_' );
define( 'KSTLS_GENERATION_KEY', 'kashiwazaki_seo_tubelist_shortcode_cache_generation' );

class Kashiwazaki_SEO_TubeList_Shortcode {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    private function load_dependencies() {
        require_once KSTLS_PLUGIN_DIR . 'includes/class-kashiwazaki-seo-tubelist-shortcode-api.php';
        require_once KSTLS_PLUGIN_DIR . 'includes/class-kashiwazaki-seo-tubelist-shortcode-index.php';
        require_once KSTLS_PLUGIN_DIR . 'includes/class-kashiwazaki-seo-tubelist-shortcode-shortcode.php';
        if ( is_admin() ) {
            require_once KSTLS_PLUGIN_DIR . 'includes/class-kashiwazaki-seo-tubelist-shortcode-admin.php';
        }
    }

    private function init_hooks() {
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

        add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
        add_action( 'init', array( $this, 'init' ) );

        Kashiwazaki_SEO_TubeList_Shortcode_Index::register();
    }

    public function init() {
        Kashiwazaki_SEO_TubeList_Shortcode_Shortcode::get_instance();

        if ( is_admin() ) {
            Kashiwazaki_SEO_TubeList_Shortcode_Admin::get_instance();
        }

        add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_on_post' ), 20 );
    }

    /**
     * 投稿本文にショートコードがあれば head で先行 enqueue (NV15: FOUC 防止)
     */
    public function maybe_enqueue_on_post() {
        if ( is_admin() ) {
            return;
        }
        global $post;
        if ( ! $post ) {
            return;
        }
        if ( has_shortcode( $post->post_content, 'ks_tubelist' ) ) {
            wp_enqueue_style( 'kashiwazaki-seo-tubelist-shortcode' );
        }
    }

    public function register_frontend_assets() {
        $css_path = KSTLS_PLUGIN_DIR . 'assets/css/kashiwazaki-seo-tubelist-shortcode.css';
        $js_path  = KSTLS_PLUGIN_DIR . 'assets/js/kashiwazaki-seo-tubelist-shortcode.js';
        $css_ver  = file_exists( $css_path ) ? KSTLS_VERSION . '.' . filemtime( $css_path ) : KSTLS_VERSION;
        $js_ver   = file_exists( $js_path ) ? KSTLS_VERSION . '.' . filemtime( $js_path ) : KSTLS_VERSION;

        $css_url = set_url_scheme( KSTLS_PLUGIN_URL . 'assets/css/kashiwazaki-seo-tubelist-shortcode.css', is_ssl() ? 'https' : null );
        $js_url  = set_url_scheme( KSTLS_PLUGIN_URL . 'assets/js/kashiwazaki-seo-tubelist-shortcode.js', is_ssl() ? 'https' : null );

        wp_register_style(
            'kashiwazaki-seo-tubelist-shortcode',
            $css_url,
            array(),
            $css_ver
        );
        wp_register_script(
            'kashiwazaki-seo-tubelist-shortcode',
            $js_url,
            array(),
            $js_ver,
            true
        );
    }

    public function load_textdomain() {
        load_plugin_textdomain(
            'kashiwazaki-seo-tubelist-shortcode',
            false,
            dirname( KSTLS_PLUGIN_BASENAME ) . '/languages'
        );
    }

    public function activate() {
        if ( false === get_option( KSTLS_OPTION_KEY ) ) {
            add_option( KSTLS_OPTION_KEY, array(
                'api_key'          => '',
                'default_mode'     => 'grid',
                'default_per_page' => 12,
            ) );
        }
    }

    public function deactivate() {
        self::flush_transient_cache();
    }

    /**
     * B12: transient キャッシュを全消去（admin / deactivate / uninstall から共通利用）
     * 裏で読んでいる途中の一覧も消えるため、その続きの予約も消す。
     *
     * Redis や Memcached を transient の保存先にしているサイトでは、下の SQL では消えない。
     * そこで、キャッシュの名前に入れている印を新しくし、前のキャッシュを使わないようにする
     * （使われなくなった前のキャッシュは、それぞれの期限で消える）。
     */
    public static function flush_transient_cache() {
        global $wpdb;
        $like_data    = $wpdb->esc_like( '_transient_' . KSTLS_TRANSIENT_PREFIX ) . '%';
        $like_timeout = $wpdb->esc_like( '_transient_timeout_' . KSTLS_TRANSIENT_PREFIX ) . '%';
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_data ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_timeout ) );
        update_option( KSTLS_GENERATION_KEY, uniqid( '', true ) );
        Kashiwazaki_SEO_TubeList_Shortcode_Index::unschedule_all();
    }
}

Kashiwazaki_SEO_TubeList_Shortcode::get_instance();
