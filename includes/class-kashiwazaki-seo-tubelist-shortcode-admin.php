<?php
/**
 * 管理画面
 *
 * @package Kashiwazaki_SEO_TubeList_Shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Kashiwazaki_SEO_TubeList_Shortcode_Admin {

    const NONCE_CLEAR_CACHE = 'kashiwazaki_seo_tubelist_shortcode_clear_cache';
    const NONCE_API_TEST    = 'kashiwazaki_seo_tubelist_shortcode_api_test';

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_post_kashiwazaki_seo_tubelist_shortcode_clear_cache', array( $this, 'handle_clear_cache' ) );
        add_action( 'wp_ajax_kashiwazaki_seo_tubelist_shortcode_api_test', array( $this, 'handle_api_test' ) );
        add_action( 'admin_notices', array( $this, 'maybe_show_cache_notice' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_filter( 'plugin_action_links_' . KSTLS_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
    }

    /**
     * 管理メニュー追加
     */
    public function add_admin_menu() {
        add_menu_page(
            __( 'Kashiwazaki SEO TubeList Shortcode', 'kashiwazaki-seo-tubelist-shortcode' ),
            __( 'Kashiwazaki SEO TubeList Shortcode', 'kashiwazaki-seo-tubelist-shortcode' ),
            'manage_options',
            KSTLS_MENU_SLUG,
            array( $this, 'render_admin_page' ),
            'dashicons-video-alt3',
            81
        );
    }

    /**
     * 管理画面用 JS 読込み（APIキーテストボタン）
     */
    public function enqueue_admin_assets( $hook ) {
        if ( false === strpos( (string) $hook, KSTLS_MENU_SLUG ) ) {
            return;
        }
        wp_add_inline_script( 'jquery-core', $this->get_admin_inline_js() );
    }

    /**
     * F5: APIキーテストの inline JS
     */
    private function get_admin_inline_js() {
        $ajax_url = admin_url( 'admin-ajax.php' );
        $nonce    = wp_create_nonce( self::NONCE_API_TEST );
        $i18n     = wp_json_encode( array(
            'testing'  => __( 'テスト中…', 'kashiwazaki-seo-tubelist-shortcode' ),
            'test_btn' => __( 'APIキーをテスト', 'kashiwazaki-seo-tubelist-shortcode' ),
            'success'  => __( 'API接続に成功しました。', 'kashiwazaki-seo-tubelist-shortcode' ),
            'failure'  => __( 'API接続に失敗:', 'kashiwazaki-seo-tubelist-shortcode' ),
            'show'     => __( '表示', 'kashiwazaki-seo-tubelist-shortcode' ),
            'hide'     => __( '隠す', 'kashiwazaki-seo-tubelist-shortcode' ),
        ) );

        $script  = "(function($){";
        $script .= "  var i18n = $i18n;";
        $script .= "  var ajaxUrl = " . wp_json_encode( $ajax_url ) . ";";
        $script .= "  var nonce = " . wp_json_encode( $nonce ) . ";";
        $script .= "  $(function(){";
        $script .= "    var \$key = $('#kstls-api-key');";
        $script .= "    $('#kstls-toggle-key').on('click', function(e){";
        $script .= "      e.preventDefault();";
        $script .= "      if (\$key.attr('type') === 'password') {";
        $script .= "        \$key.attr('type', 'text');";
        $script .= "        $(this).text(i18n.hide);";
        $script .= "      } else {";
        $script .= "        \$key.attr('type', 'password');";
        $script .= "        $(this).text(i18n.show);";
        $script .= "      }";
        $script .= "    });";
        $script .= "    $('#kstls-test-key').on('click', function(e){";
        $script .= "      e.preventDefault();";
        $script .= "      var \$btn = $(this);";
        $script .= "      var \$result = $('#kstls-test-result');";
        $script .= "      var key = \$key.val();";
        $script .= "      \$btn.prop('disabled', true).text(i18n.testing);";
        $script .= "      \$result.removeClass('notice-success notice-error').hide();";
        $script .= "      $.post(ajaxUrl, {action: 'kashiwazaki_seo_tubelist_shortcode_api_test', _wpnonce: nonce, api_key: key}, function(res){";
        $script .= "        \$btn.prop('disabled', false).text(i18n.test_btn);";
        $script .= "        if (res && res.success) {";
        $script .= "          \$result.text(i18n.success).addClass('notice notice-success').show();";
        $script .= "        } else {";
        $script .= "          var msg = (res && res.data && res.data.message) ? res.data.message : '';";
        $script .= "          \$result.text(i18n.failure + ' ' + msg).addClass('notice notice-error').show();";
        $script .= "        }";
        $script .= "      }).fail(function(){";
        $script .= "        \$btn.prop('disabled', false).text(i18n.test_btn);";
        $script .= "        \$result.text(i18n.failure).addClass('notice notice-error').show();";
        $script .= "      });";
        $script .= "    });";
        $script .= "  });";
        $script .= "})(jQuery);";
        return $script;
    }

    /**
     * 設定登録
     */
    public function register_settings() {
        register_setting(
            'kashiwazaki_seo_tubelist_shortcode_group',
            KSTLS_OPTION_KEY,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
                'default'           => array(
                    'api_key'          => '',
                    'default_mode'     => 'grid',
                    'default_per_page' => 12,
                ),
            )
        );

        add_settings_section(
            'kashiwazaki_seo_tubelist_shortcode_main_section',
            __( 'YouTube Data API 設定', 'kashiwazaki-seo-tubelist-shortcode' ),
            array( $this, 'render_main_section' ),
            KSTLS_MENU_SLUG
        );

        add_settings_field(
            'kashiwazaki_seo_tubelist_shortcode_api_key',
            __( 'APIキー', 'kashiwazaki-seo-tubelist-shortcode' ),
            array( $this, 'render_api_key_field' ),
            KSTLS_MENU_SLUG,
            'kashiwazaki_seo_tubelist_shortcode_main_section'
        );

        add_settings_section(
            'kashiwazaki_seo_tubelist_shortcode_display_section',
            __( 'デフォルト表示設定', 'kashiwazaki-seo-tubelist-shortcode' ),
            array( $this, 'render_display_section' ),
            KSTLS_MENU_SLUG
        );

        add_settings_field(
            'kashiwazaki_seo_tubelist_shortcode_default_mode',
            __( 'デフォルト表示モード', 'kashiwazaki-seo-tubelist-shortcode' ),
            array( $this, 'render_default_mode_field' ),
            KSTLS_MENU_SLUG,
            'kashiwazaki_seo_tubelist_shortcode_display_section'
        );

        add_settings_field(
            'kashiwazaki_seo_tubelist_shortcode_default_per_page',
            __( 'デフォルトページサイズ', 'kashiwazaki-seo-tubelist-shortcode' ),
            array( $this, 'render_default_per_page_field' ),
            KSTLS_MENU_SLUG,
            'kashiwazaki_seo_tubelist_shortcode_display_section'
        );
    }

    /**
     * 設定サニタイズ + B5: APIキー変更時にキャッシュ自動破棄
     */
    public function sanitize_settings( $input ) {
        $sanitized            = array();
        $sanitized['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( trim( $input['api_key'] ) ) : '';

        $allowed_modes              = array( 'grid', 'paginate', 'loadmore', 'carousel' );
        $mode                       = isset( $input['default_mode'] ) ? sanitize_key( $input['default_mode'] ) : 'grid';
        $sanitized['default_mode']  = in_array( $mode, $allowed_modes, true ) ? $mode : 'grid';

        $per_page                       = isset( $input['default_per_page'] ) ? (int) $input['default_per_page'] : 12;
        $sanitized['default_per_page']  = max( 1, min( 200, $per_page ) );

        // B5: APIキーが変更されたらキャッシュを全消去
        $existing = get_option( KSTLS_OPTION_KEY, array() );
        $old_key  = isset( $existing['api_key'] ) ? $existing['api_key'] : '';
        if ( $old_key !== $sanitized['api_key'] ) {
            Kashiwazaki_SEO_TubeList_Shortcode::flush_transient_cache();
        }

        return $sanitized;
    }

    /**
     * セクション説明
     */
    public function render_main_section() {
        echo '<p>' . esc_html__( 'YouTube Data API v3 のAPIキーを設定してください。Google Cloud Console から取得できます。', 'kashiwazaki-seo-tubelist-shortcode' ) . '</p>';
    }

    /**
     * 表示設定セクション説明
     */
    public function render_display_section() {
        echo '<p>' . esc_html__( 'ショートコードで mode 属性が指定されなかった場合のデフォルト動作を設定します。ショートコードに mode="grid" 等を書けば個別に上書きできます。', 'kashiwazaki-seo-tubelist-shortcode' ) . '</p>';
    }

    /**
     * デフォルト表示モードフィールド
     */
    public function render_default_mode_field() {
        $options = get_option( KSTLS_OPTION_KEY, array() );
        $current = isset( $options['default_mode'] ) ? $options['default_mode'] : 'grid';
        $choices = array(
            'grid'     => __( 'グリッド（全件表示）', 'kashiwazaki-seo-tubelist-shortcode' ),
            'paginate' => __( 'ページネーション（数字ボタン）', 'kashiwazaki-seo-tubelist-shortcode' ),
            'loadmore' => __( 'もっと見るボタン', 'kashiwazaki-seo-tubelist-shortcode' ),
            'carousel' => __( 'カルーセル（横スクロール）', 'kashiwazaki-seo-tubelist-shortcode' ),
        );
        ?>
        <select name="<?php echo esc_attr( KSTLS_OPTION_KEY ); ?>[default_mode]">
            <?php foreach ( $choices as $value => $label ) : ?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>>
                    <?php echo esc_html( $label ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e( 'ショートコードの mode 属性が未指定の場合に適用されます。', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
        </p>
        <?php
    }

    /**
     * デフォルトページサイズフィールド
     */
    public function render_default_per_page_field() {
        $options = get_option( KSTLS_OPTION_KEY, array() );
        $value   = isset( $options['default_per_page'] ) ? (int) $options['default_per_page'] : 12;
        ?>
        <input type="number"
               name="<?php echo esc_attr( KSTLS_OPTION_KEY ); ?>[default_per_page]"
               value="<?php echo esc_attr( $value ); ?>"
               min="1"
               max="200"
               step="1"
               class="small-text" />
        <p class="description">
            <?php esc_html_e( 'ページネーションの1ページ、または「もっと見る」1回で表示する件数。1〜200。カルーセルの1画面に並ぶ枚数は cols 属性で決まります。', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
        </p>
        <?php
    }

    /**
     * B1: APIキーフィールド（type=password + 表示切替 + テストボタン）
     */
    public function render_api_key_field() {
        $options = get_option( KSTLS_OPTION_KEY, array() );
        $api_key = isset( $options['api_key'] ) ? $options['api_key'] : '';
        ?>
        <input type="password"
               id="kstls-api-key"
               name="<?php echo esc_attr( KSTLS_OPTION_KEY ); ?>[api_key]"
               value="<?php echo esc_attr( $api_key ); ?>"
               class="regular-text code"
               autocomplete="off"
               spellcheck="false"
               placeholder="AIzaSy..." />
        <button type="button" id="kstls-toggle-key" class="button button-secondary" style="margin-left:4px;">
            <?php esc_html_e( '表示', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
        </button>
        <button type="button" id="kstls-test-key" class="button button-secondary" style="margin-left:4px;">
            <?php esc_html_e( 'APIキーをテスト', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
        </button>
        <div id="kstls-test-result" style="display:none;margin-top:8px;padding:8px 12px;"></div>
        <p class="description">
            <?php esc_html_e( 'Google Cloud Console で「YouTube Data API v3」を有効化し、発行したAPIキーを貼り付けてください。キーを変更するとキャッシュは自動的に破棄されます。', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
        </p>
        <?php
    }

    /**
     * 管理画面ページ（タブ切替）
     */
    public function render_admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
        if ( ! in_array( $active_tab, array( 'settings', 'usage' ), true ) ) {
            $active_tab = 'settings';
        }

        $settings_url = admin_url( 'admin.php?page=' . KSTLS_MENU_SLUG . '&tab=settings' );
        $usage_url    = admin_url( 'admin.php?page=' . KSTLS_MENU_SLUG . '&tab=usage' );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Kashiwazaki SEO TubeList Shortcode', 'kashiwazaki-seo-tubelist-shortcode' ); ?></h1>

            <h2 class="nav-tab-wrapper">
                <a href="<?php echo esc_url( $settings_url ); ?>" class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( '設定', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
                </a>
                <a href="<?php echo esc_url( $usage_url ); ?>" class="nav-tab <?php echo 'usage' === $active_tab ? 'nav-tab-active' : ''; ?>">
                    <?php esc_html_e( '使い方', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
                </a>
            </h2>

            <?php
            if ( 'settings' === $active_tab ) {
                $this->render_settings_tab();
            } else {
                $this->render_usage_tab();
            }
            ?>
        </div>
        <?php
    }

    /**
     * 設定タブ
     */
    private function render_settings_tab() {
        $clear_url = wp_nonce_url(
            admin_url( 'admin-post.php?action=kashiwazaki_seo_tubelist_shortcode_clear_cache' ),
            self::NONCE_CLEAR_CACHE
        );
        ?>
        <?php settings_errors(); ?>

        <form method="post" action="options.php">
            <?php
            settings_fields( 'kashiwazaki_seo_tubelist_shortcode_group' );
            do_settings_sections( KSTLS_MENU_SLUG );
            submit_button();
            ?>
        </form>

        <hr />

        <h2><?php esc_html_e( 'キャッシュ管理', 'kashiwazaki-seo-tubelist-shortcode' ); ?></h2>
        <p><?php esc_html_e( 'ショートコードの取得結果は transient でキャッシュされています。手動でクリアできます（APIキー変更時は自動で破棄されます）。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></p>
        <p>
            <a href="<?php echo esc_url( $clear_url ); ?>" class="button button-secondary">
                <?php esc_html_e( 'キャッシュをすべてクリア', 'kashiwazaki-seo-tubelist-shortcode' ); ?>
            </a>
        </p>
        <?php
    }

    /**
     * 使い方タブ
     */
    private function render_usage_tab() {
        ?>
        <h2><?php esc_html_e( 'ショートコード', 'kashiwazaki-seo-tubelist-shortcode' ); ?></h2>
        <p><code>[ks_tubelist playlist="PLxxxx" count="12" cols="3" order="newest" show="title,date"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="8" cols="4" order="popular" show="title,date,duration"]</code></p>
        <p><code>[ks_tubelist handle="@MyChannel" count="8" cols="3" order="newest"]</code></p>
        <p><code>[ks_tubelist video="dQw4w9WgXcQ, https://youtu.be/xxxxxxxxxxx" cols="2"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="6" cols="2" show="title,date,description" excerpt_length="160"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="60" cols="3" mode="paginate" per_page="12"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="30" cols="4" mode="carousel" per_page="4"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="50" cols="3" mode="loadmore" per_page="9"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="12" cols="3" heading_level="4" date_format="Y/m/d" jsonld="yes"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="12" cols="3" type="video"]</code></p>
        <p><code>[ks_tubelist channel="UCxxxx" count="12" cols="4" type="shorts"]</code></p>

        <h2><?php esc_html_e( '属性一覧', 'kashiwazaki-seo-tubelist-shortcode' ); ?></h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( '属性', 'kashiwazaki-seo-tubelist-shortcode' ); ?></th>
                    <th><?php esc_html_e( '初期値', 'kashiwazaki-seo-tubelist-shortcode' ); ?></th>
                    <th><?php esc_html_e( '説明', 'kashiwazaki-seo-tubelist-shortcode' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>channel</code></td>
                    <td>―</td>
                    <td><?php esc_html_e( 'YouTube チャンネルID（UC で始まる文字列）。複数取得元の同時指定時は video > playlist > handle > channel の優先順で1つ採用。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>playlist</code></td>
                    <td>―</td>
                    <td><?php esc_html_e( 'プレイリストID（PL / UU 等で始まる文字列）。非公開のものは表示できません。複数取得元の同時指定時は video > playlist > handle > channel の優先順で1つ採用。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>handle</code></td>
                    <td>―</td>
                    <td><?php esc_html_e( 'ハンドル（例: @MyChannel）。日本語などのハンドルも指定できます。API で内部的にチャンネルIDへ解決。複数取得元の同時指定時は video > playlist > handle > channel の優先順で1つ採用。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>video</code></td>
                    <td>―</td>
                    <td><?php esc_html_e( '動画ID（11文字）または動画URL（watch / youtu.be / shorts / embed / live）。カンマ区切りで複数指定可。複数取得元の同時指定時は video > playlist > handle > channel の優先順で1つ採用。count 未指定なら全件表示、order 未指定なら記述順。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>count</code></td>
                    <td>12</td>
                    <td><?php esc_html_e( '表示する動画数（1〜200）。非公開・削除済みの動画は飛ばして数えます。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>type</code></td>
                    <td>all</td>
                    <td><?php esc_html_e( '表示する動画の種類。all（両方）/ video（ショート以外の動画だけ）/ shorts（ショートだけ）。正方形か縦長で 3 分以内（2024年10月15日より前の動画は 1 分以内）をショートとみなし、サムネイルの左上に「ショート」の目印を付けます。絞り込むときは、count 件そろうか最後の動画まで探します。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>mode</code></td>
                    <td><?php esc_html_e( '管理画面の既定値', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                    <td><?php esc_html_e( '表示モード。grid（全件表示）/ paginate（ページネーション）/ loadmore（もっと見るボタン）/ carousel（横スクロール）。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>per_page</code></td>
                    <td><?php esc_html_e( '管理画面の既定値', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                    <td><?php esc_html_e( 'paginate の1ページ、または loadmore の1回で表示する件数。carousel の1画面に並ぶ枚数は cols で決まります。先に読み込むサムネイルの枚数にも使います（全モード）。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>cols</code></td>
                    <td>3</td>
                    <td><?php esc_html_e( 'グリッドの列数（1〜8）。レスポンシブで縮小時は自動調整。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>order</code></td>
                    <td>newest</td>
                    <td><?php esc_html_e( '並び順。newest（新しい順）/ oldest（古い順）/ popular（再生数の多い順）/ likes（いいね数の多い順）/ comments（コメント数の多い順）/ random（ランダム。表示のたびに選び直す）/ manual。どれも取得元の全部の動画から選びます。動画が 500 本を超えるときは続きを裏で読み込み、読み終わるまでは読めた分の中から選びます。いいね数・コメント数を取得できない動画は最後。manual は取得元の並び（video は記述順、playlist はプレイリストの並び順）を維持。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>show</code></td>
                    <td>title,date</td>
                    <td><?php esc_html_e( '表示項目をカンマ区切りで指定。title / date / duration / views / description。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>excerpt_length</code></td>
                    <td>120</td>
                    <td><?php esc_html_e( 'description を表示する際の最大文字数。0 で全文表示。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>cache</code></td>
                    <td>3600</td>
                    <td><?php esc_html_e( 'キャッシュ秒数。0 で無効化。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>heading_level</code></td>
                    <td>3</td>
                    <td><?php esc_html_e( 'タイトルの見出しレベル（2〜6）。目次プラグインの拾い具合を調整できる。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>title_lines</code></td>
                    <td>2</td>
                    <td><?php esc_html_e( 'タイトルを何行で省略するか（1〜6）。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>date_format</code></td>
                    <td><?php esc_html_e( 'WP の設定値', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                    <td><?php esc_html_e( 'PHP 日付フォーマット文字列（例: Y/m/d）。未指定なら WordPress の日付形式設定を使用。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
                <tr>
                    <td><code>jsonld</code></td>
                    <td>no</td>
                    <td><?php esc_html_e( 'yes/no。yes で schema.org VideoObject の JSON-LD を出力（SEO 用）。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></td>
                </tr>
            </tbody>
        </table>

        <h2><?php esc_html_e( 'CSS カスタマイズ', 'kashiwazaki-seo-tubelist-shortcode' ); ?></h2>
        <p><?php esc_html_e( '以下の CSS カスタムプロパティで配色や余白を上書きできます。', 'kashiwazaki-seo-tubelist-shortcode' ); ?></p>
        <pre style="background:#f6f7f7;padding:12px;border:1px solid #dcdcde;">
.kstls-tubelist {
    --kstls-gap: 20px;
    --kstls-radius: 6px;
    --kstls-title-color: #1d2327;
    --kstls-sub-color: #646970;
    --kstls-link-color: inherit;
    --kstls-bg: transparent;
    --kstls-control-bg: #ffffff;
    --kstls-control-color: #1d2327;
    --kstls-control-border: #d0d4d9;
    --kstls-duration-bg: rgba(0, 0, 0, 0.75);
    --kstls-duration-color: #fff;
    --kstls-short-bg: #cc0000;
    --kstls-short-color: #fff;
    --kstls-scroll-offset: 80px;
}</pre>
        <?php
    }

    /**
     * B12: キャッシュクリアハンドラ（DRY 化）
     */
    public function handle_clear_cache() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( '権限がありません。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }
        check_admin_referer( self::NONCE_CLEAR_CACHE );

        Kashiwazaki_SEO_TubeList_Shortcode::flush_transient_cache();

        wp_safe_redirect( add_query_arg(
            array(
                'page'              => KSTLS_MENU_SLUG,
                'tab'               => 'settings',
                'kstls_cache_clear' => '1',
            ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    /**
     * U5: キャッシュクリア完了 admin_notice
     */
    public function maybe_show_cache_notice() {
        if ( ! isset( $_GET['kstls_cache_clear'] ) ) {
            return;
        }
        if ( '1' !== (string) $_GET['kstls_cache_clear'] ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        printf(
            '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
            esc_html__( 'Kashiwazaki SEO TubeList Shortcode のキャッシュをすべてクリアしました。', 'kashiwazaki-seo-tubelist-shortcode' )
        );
    }

    /**
     * F5: APIキー疎通テスト（AJAX）
     */
    public function handle_api_test() {
        check_ajax_referer( self::NONCE_API_TEST );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( '権限がありません。', 'kashiwazaki-seo-tubelist-shortcode' ) ), 403 );
        }
        $api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
        if ( empty( $api_key ) ) {
            wp_send_json_error( array( 'message' => __( 'APIキーが空です。', 'kashiwazaki-seo-tubelist-shortcode' ) ) );
        }
        if ( ! preg_match( '/^[A-Za-z0-9_-]{20,60}$/', $api_key ) ) {
            wp_send_json_error( array( 'message' => __( 'APIキーの形式が不正です。', 'kashiwazaki-seo-tubelist-shortcode' ) ) );
        }
        $api    = new Kashiwazaki_SEO_TubeList_Shortcode_Api( $api_key );
        $result = $api->test_connection();
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }
        wp_send_json_success( array( 'message' => __( 'OK', 'kashiwazaki-seo-tubelist-shortcode' ) ) );
    }

    /**
     * プラグイン一覧の設定リンク
     */
    public function add_plugin_action_links( $links ) {
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=' . KSTLS_MENU_SLUG ) ) . '">' .
            esc_html__( '設定', 'kashiwazaki-seo-tubelist-shortcode' ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }
}
