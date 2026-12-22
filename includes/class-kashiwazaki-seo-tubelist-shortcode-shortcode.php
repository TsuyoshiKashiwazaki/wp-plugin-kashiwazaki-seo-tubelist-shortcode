<?php
/**
 * ショートコードハンドラ
 *
 * @package Kashiwazaki_SEO_TubeList_Shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Kashiwazaki_SEO_TubeList_Shortcode_Shortcode {

    const SHORTCODE_TAG = 'ks_tubelist';

    /**
     * order 属性に指定できる値
     */
    const ORDERS = array( 'newest', 'oldest', 'popular', 'likes', 'comments', 'random', 'manual' );

    /**
     * 取得元の全部の動画から選ぶ並び順。同じ動画は 1 回だけ出す
     */
    const ALL_POOL_ORDERS = array( 'oldest', 'popular', 'likes', 'comments', 'random' );

    /**
     * order="random" で保存しておく候補の件数の下限と上限（表示のたびに、この中から選び直す）。
     * 詳細は 1 回の API で 50 件まで取れるため、50 件までは候補を増やしても API の回数は変わらない
     */
    const RANDOM_POOL_MIN = 50;
    const RANDOM_POOL_MAX = 200;

    /**
     * 取得元の動画が多く、まだ全部を読み終わっていないときの結果をキャッシュする秒数の上限
     */
    const PARTIAL_CACHE_SECONDS = 300;

    private static $instance = null;

    /**
     * fetch_videos() が全部を読み終わる前の結果を返したとき、そこまでに読んだ件数（読み終わっていれば 0）
     */
    private $partial = 0;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_shortcode( self::SHORTCODE_TAG, array( $this, 'render' ) );
    }

    /**
     * ショートコード描画
     */
    public function render( $atts ) {
        $settings         = get_option( KSTLS_OPTION_KEY, array() );
        $default_mode     = isset( $settings['default_mode'] ) ? $settings['default_mode'] : 'grid';
        $default_per_page = isset( $settings['default_per_page'] ) ? (int) $settings['default_per_page'] : 12;

        // video 指定時の count / order 既定値切替に「属性が明示されたか」が必要なため、マージ前の生属性を保持
        $raw_atts = is_array( $atts ) ? $atts : array();

        $atts = shortcode_atts( array(
            'channel'        => '',
            'playlist'       => '',
            'handle'         => '',
            'video'          => '',
            'count'          => 12,
            'cols'           => 3,
            'order'          => 'newest',
            'type'           => 'all',
            'show'           => 'title,date',
            'cache'          => 3600,
            'excerpt_length' => 120,
            'mode'           => $default_mode,
            'per_page'       => $default_per_page,
            'heading_level'  => 3,
            'title_lines'    => 2,
            'date_format'    => '',
            'jsonld'         => 'no',
        ), $atts, self::SHORTCODE_TAG );

        $channel        = sanitize_text_field( $atts['channel'] );
        $playlist       = sanitize_text_field( $atts['playlist'] );
        // ブラウザからコピーしたハンドルは、日本語などの文字が %E3%81%82 の形になっている。
        // sanitize_text_field() はその形の文字を消すため、先に元の文字へ戻す
        $handle         = sanitize_text_field( rawurldecode( $atts['handle'] ) );
        $video          = sanitize_text_field( $atts['video'] );
        $count          = max( 1, min( 200, (int) $atts['count'] ) );
        $cols           = max( 1, min( 8, (int) $atts['cols'] ) );
        $order          = strtolower( trim( (string) $atts['order'] ) );
        $order          = in_array( $order, self::ORDERS, true ) ? $order : 'newest';
        $type           = $this->parse_type( $atts['type'] );
        $show           = $this->parse_show_field( $atts['show'] );
        $cache          = max( 0, (int) $atts['cache'] );
        $excerpt_length = max( 0, (int) $atts['excerpt_length'] );
        $mode           = strtolower( trim( (string) $atts['mode'] ) );
        $mode           = in_array( $mode, array( 'grid', 'paginate', 'loadmore', 'carousel' ), true ) ? $mode : 'grid';
        $per_page       = max( 1, min( $count, (int) $atts['per_page'] ) );
        $heading_level  = max( 2, min( 6, (int) $atts['heading_level'] ) );
        $title_lines    = max( 1, min( 6, (int) $atts['title_lines'] ) );
        $date_format    = sanitize_text_field( $atts['date_format'] );
        $jsonld_enable  = in_array( strtolower( trim( (string) $atts['jsonld'] ) ), array( 'yes', '1', 'true' ), true );

        // F2: 取得元の優先順位は video > playlist > handle > channel。
        // video が指定された場合は他取得元を無視するため、それらの形式チェックも行わない
        // （ドキュメントの「優先順で解決」と実挙動を一致させ、video + 不正な channel 等の
        //  同時指定で channel エラーが先に出る不整合を防ぐ）。
        $video_ids = array();
        if ( ! empty( $video ) ) {
            $video_ids = $this->parse_video_ids( $video );
            if ( is_wp_error( $video_ids ) ) {
                return $this->error_message( $video_ids->get_error_message() );
            }
            // video 優先のため他取得元は無視
            $channel  = '';
            $playlist = '';
            $handle   = '';

            // count 未指定なら指定動画を全件表示、order 未指定なら記述順を維持
            if ( ! array_key_exists( 'count', $raw_atts ) ) {
                $count    = count( $video_ids );
                $per_page = max( 1, min( $count, (int) $atts['per_page'] ) );
            }
            if ( ! array_key_exists( 'order', $raw_atts ) ) {
                $order = 'manual';
            }
        }

        // B16: ID 形式の妥当性チェック（video 未指定時のみ。video 指定時は上で各値を空にしている）
        if ( ! empty( $channel ) && ! preg_match( '/^UC[A-Za-z0-9_-]{20,30}$/', $channel ) ) {
            return $this->error_message( __( 'チャンネルIDの形式が不正です。UC で始まる識別子を指定してください。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }
        if ( ! empty( $playlist ) && ! preg_match( '/^(PL|UU|FL|RD|OL|LL)[A-Za-z0-9_-]+$/', $playlist ) ) {
            return $this->error_message( __( 'プレイリストIDの形式が不正です。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }
        if ( ! empty( $handle ) ) {
            $handle = '@' . ltrim( $handle, '@' );
            // 日本語など、英数字以外の文字のハンドルもある（漢字・ハングルは 1 文字から）。記号は _ - . · だけ
            if ( ! preg_match( '/^@[\p{L}\p{M}\p{N}._\x{00B7}-]{1,30}$/u', $handle ) ) {
                return $this->error_message( __( 'ハンドルの形式が不正です。@ で始まる識別子を指定してください。', 'kashiwazaki-seo-tubelist-shortcode' ) );
            }
        }

        if ( empty( $channel ) && empty( $playlist ) && empty( $handle ) && empty( $video_ids ) ) {
            return $this->error_message( __( 'channel / playlist / handle / video のいずれかを指定してください。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }

        $api_key = isset( $settings['api_key'] ) ? trim( $settings['api_key'] ) : '';
        if ( empty( $api_key ) ) {
            return $this->error_message( __( 'YouTube Data API キーが設定されていません。管理画面の Kashiwazaki SEO TubeList Shortcode で設定してください。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }

        $cache_key = KSTLS_TRANSIENT_PREFIX . md5( wp_json_encode( array(
            'channel'  => $channel,
            'playlist' => $playlist,
            'handle'   => $handle,
            'video'    => implode( ',', $video_ids ),
            'count'    => $count,
            'order'    => $order,
            'type'     => $type,
            // 取得や並べ方が変わった更新のあとに、前のバージョンが作った結果を使わない
            'version'  => KSTLS_VERSION,
            // 「キャッシュをすべてクリア」で新しくなる印
            'generation' => get_option( KSTLS_GENERATION_KEY, '' ),
        ) ) );

        $this->partial = 0;
        $videos        = false;
        if ( $cache > 0 ) {
            $videos = $this->read_cache( $cache_key );
        }

        if ( false === $videos ) {
            $videos = $this->fetch_videos( $api_key, $channel, $playlist, $handle, $video_ids, $count, $order, $type );
            if ( is_wp_error( $videos ) ) {
                return $this->error_message( $videos->get_error_message() );
            }
            if ( $cache > 0 ) {
                $this->write_cache( $cache_key, $videos, $this->partial > 0 ? min( $cache, self::PARTIAL_CACHE_SECONDS ) : $cache );
            }
        }

        // ランダムは、保存した候補の中から表示のたびに選び直す（API は呼ばない）
        if ( 'random' === $order ) {
            shuffle( $videos );
            $videos = array_slice( $videos, 0, $count );
        }

        $notice = $this->partial > 0 ? $this->partial_notice( $this->partial ) : '';
        if ( empty( $videos ) ) {
            return $notice . $this->error_message( __( '表示する動画がありません。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }

        wp_enqueue_style( 'kashiwazaki-seo-tubelist-shortcode' );
        if ( in_array( $mode, array( 'paginate', 'loadmore', 'carousel' ), true ) ) {
            wp_enqueue_script( 'kashiwazaki-seo-tubelist-shortcode' );
        }

        $html = $notice . $this->build_html(
            $videos,
            $cols,
            $show,
            $excerpt_length,
            $mode,
            $per_page,
            $heading_level,
            $title_lines,
            $date_format
        );

        if ( $jsonld_enable ) {
            $html .= $this->build_jsonld( $videos );
        }

        return $html;
    }

    /**
     * キャッシュを読む（write_cache() は JSON 文字列で保存する）
     *
     * @return array|false 動画の配列。キャッシュが無ければ false
     */
    private function read_cache( $cache_key ) {
        $cached  = get_transient( $cache_key );
        $decoded = is_string( $cached ) ? json_decode( $cached, true ) : null;
        if ( ! is_array( $decoded ) || ! isset( $decoded['videos'] ) || ! is_array( $decoded['videos'] ) ) {
            return false;
        }
        $this->partial = isset( $decoded['partial'] ) ? (int) $decoded['partial'] : 0;
        return $decoded['videos'];
    }

    /**
     * キャッシュを書く
     *
     * 文字コードが utf8（3 バイト）のデータベースには絵文字などの 4 バイト文字を保存できず、
     * 配列のまま set_transient() すると保存に失敗する（毎回 API を呼ぶことになる）。
     * JSON にすると 4 バイト文字は \uXXXX の形の ASCII 文字になるため、どの文字コードでも保存できる。
     */
    private function write_cache( $cache_key, $videos, $cache ) {
        $json = wp_json_encode( array(
            'videos'  => $videos,
            'partial' => $this->partial,
        ) );
        if ( false !== $json ) {
            set_transient( $cache_key, $json, $cache );
        }
    }

    /**
     * 動画取得（チャンネル / プレイリスト / ハンドル / 単発動画）
     */
    private function fetch_videos( $api_key, $channel, $playlist, $handle, $video_ids, $count, $order, $type = 'all' ) {
        $api = new Kashiwazaki_SEO_TubeList_Shortcode_Api( $api_key );

        // 単発動画指定はプレイリスト解決をスキップして直接詳細を取得
        if ( ! empty( $video_ids ) ) {
            $videos = $api->get_videos_details( $video_ids );
            if ( is_wp_error( $videos ) ) {
                return $videos;
            }
            // videos.list の返却順は保証されないため、属性の記述順に並べ直す
            $videos = $this->reorder_by_ids( $videos, $video_ids );
            $videos = $this->filter_by_type( $videos, $type );
            if ( 'random' === $order ) {
                return $videos; // render() が表示のたびに count 件を選ぶ
            }
            $videos = $this->sort_videos( $videos, $order );
            return array_slice( $videos, 0, $count );
        }

        if ( ! empty( $playlist ) ) {
            $playlist_id = $playlist;
        } elseif ( ! empty( $handle ) ) {
            $channel_id = $api->resolve_handle( $handle );
            if ( is_wp_error( $channel_id ) ) {
                return $channel_id;
            }
            $playlist_id = $api->get_uploads_playlist_id( $channel_id );
            if ( is_wp_error( $playlist_id ) ) {
                return $playlist_id;
            }
        } else {
            $playlist_id = $api->get_uploads_playlist_id( $channel );
            if ( is_wp_error( $playlist_id ) ) {
                return $playlist_id;
            }
        }

        // 再生回数・いいね数・コメント数の多い順・古い順・ランダムは、取得元の全部の動画から選ぶ。
        // 新しい順は、チャンネルのアップロード一覧（UU + 22 文字）なら新しい順に並んでいるので先頭から読めばよく、
        // それ以外のプレイリストでは全部の動画から選ぶ
        $from_all = in_array( $order, self::ALL_POOL_ORDERS, true )
            || ( 'newest' === $order && ! preg_match( '/^UU[A-Za-z0-9_-]{22}$/', $playlist_id ) );

        if ( $from_all ) {
            $list = Kashiwazaki_SEO_TubeList_Shortcode_Index::get( $api, $playlist_id );
        } else {
            // 取得元の並びのまま、見られる動画が count 件そろうか最後の動画まで探す
            $list = Kashiwazaki_SEO_TubeList_Shortcode_Index::find( $api, $playlist_id, $count, $type );
        }
        if ( is_wp_error( $list ) ) {
            return $list;
        }
        $this->partial = $list['partial'];

        $ids  = $from_all ? Kashiwazaki_SEO_TubeList_Shortcode_Index::rank( $list['rows'], $order, $type ) : $list['ids'];
        $need = $count;
        if ( 'random' === $order ) {
            $need = max( $count, min( self::RANDOM_POOL_MAX, max( self::RANDOM_POOL_MIN, (int) ceil( $count * 2 / 50 ) * 50 ) ) );
        }
        $videos = $api->collect_in_order( $ids, $need, $type );
        if ( is_wp_error( $videos ) ) {
            return $videos;
        }
        return $this->sort_videos( $videos, $order );
    }

    /**
     * ソート
     */
    private function sort_videos( $videos, $order ) {
        switch ( $order ) {
            case 'oldest':
                $videos = $this->sort_by_published( $videos, false );
                break;
            case 'popular':
                $videos = $this->sort_by_count( $videos, 'view_count' );
                break;
            case 'likes':
                $videos = $this->sort_by_count( $videos, 'like_count' );
                break;
            case 'comments':
                $videos = $this->sort_by_count( $videos, 'comment_count' );
                break;
            case 'random':
                // render() が表示のたびに並べ替える
                break;
            case 'manual':
                // 取得元の並び順（video は記述順、playlist はプレイリストの並び順）を維持
                break;
            case 'newest':
            default:
                $videos = $this->sort_by_published( $videos, true );
                break;
        }
        return $videos;
    }

    /**
     * 数値の多い順に並べる（数値を取得できない動画は、0 件の動画より後ろに置く）
     *
     * 同じ数値の動画と、数値を取得できない動画どうしは、取得したときの並びのままにする
     * （PHP 8.0 より前の usort() は同じ値の並びを保たないため、元の位置を比べる）。
     *
     * @param array  $videos 動画の配列
     * @param string $key    'view_count' / 'like_count' / 'comment_count'
     * @return array
     */
    private function sort_by_count( $videos, $key ) {
        $rows = array();
        foreach ( array_values( $videos ) as $position => $video ) {
            $rows[] = array(
                'count'    => isset( $video[ $key ] ) ? (int) $video[ $key ] : -1,
                'position' => $position,
                'video'    => $video,
            );
        }
        usort( $rows, function( $a, $b ) {
            if ( $a['count'] !== $b['count'] ) {
                return ( $a['count'] < $b['count'] ) ? 1 : -1;
            }
            return $a['position'] - $b['position'];
        } );
        return array_column( $rows, 'video' );
    }

    /**
     * 公開日の順に並べる（公開日が分からない動画は後ろ。同じ日時は元の並びのまま）
     *
     * @param array $videos       動画の配列
     * @param bool  $newest_first true なら新しい順、false なら古い順
     * @return array
     */
    private function sort_by_published( $videos, $newest_first ) {
        $rows = array();
        foreach ( array_values( $videos ) as $position => $video ) {
            $rows[] = array(
                'published' => isset( $video['published_at'] ) ? (string) $video['published_at'] : '',
                'position'  => $position,
                'video'     => $video,
            );
        }
        usort( $rows, function( $a, $b ) use ( $newest_first ) {
            if ( $a['published'] !== $b['published'] ) {
                if ( '' === $a['published'] ) {
                    return 1;
                }
                if ( '' === $b['published'] ) {
                    return -1;
                }
                $compared = strcmp( $a['published'], $b['published'] );
                return $newest_first ? -$compared : $compared;
            }
            return $a['position'] - $b['position'];
        } );
        return array_column( $rows, 'video' );
    }

    /**
     * type 属性（表示する動画の種類）を正規化
     *
     * @return string 'all'（両方）/ 'video'（ショート以外の動画だけ）/ 'shorts'（ショートだけ）
     */
    private function parse_type( $type ) {
        $type = strtolower( trim( (string) $type ) );
        if ( in_array( $type, array( 'video', 'videos' ), true ) ) {
            return 'video';
        }
        if ( in_array( $type, array( 'shorts', 'short' ), true ) ) {
            return 'shorts';
        }
        return 'all';
    }

    /**
     * 種類（type）に合う動画だけを残す
     */
    private function filter_by_type( $videos, $type ) {
        if ( 'all' === $type ) {
            return $videos;
        }
        $filtered = array();
        foreach ( $videos as $video ) {
            if ( Kashiwazaki_SEO_TubeList_Shortcode_Api::matches_type( $video, $type ) ) {
                $filtered[] = $video;
            }
        }
        return $filtered;
    }

    /**
     * show 属性をパース
     */
    private function parse_show_field( $show ) {
        $allowed = array( 'title', 'date', 'duration', 'views', 'description' );
        $parts   = array_filter( array_map( 'trim', explode( ',', strtolower( $show ) ) ) );
        $parts   = array_values( array_intersect( $parts, $allowed ) );
        if ( empty( $parts ) ) {
            $parts = array( 'title', 'date' );
        }
        return $parts;
    }

    /**
     * video 属性（動画ID または URL のカンマ区切り）を動画ID配列へ変換
     *
     * @param string $raw video 属性の値
     * @return array|WP_Error 動画IDの配列（記述順・重複除去・最大200件）
     */
    private function parse_video_ids( $raw ) {
        // エディタ経由で & が &amp; / &#038; にエスケープされた URL に対応
        $raw   = wp_specialchars_decode( $raw, ENT_QUOTES );
        $parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
        $ids   = array();

        foreach ( $parts as $part ) {
            $id = $this->extract_video_id( $part );
            if ( '' === $id ) {
                return new WP_Error( 'kstls_invalid_video', sprintf(
                    /* translators: %s: 不正な動画ID/URL */
                    __( '動画IDまたは動画URLの形式が不正です: %s', 'kashiwazaki-seo-tubelist-shortcode' ),
                    $part
                ) );
            }
            $ids[] = $id;
        }

        $ids = array_values( array_unique( $ids ) );
        return array_slice( $ids, 0, 200 );
    }

    /**
     * 動画ID（11文字）または YouTube URL から動画IDを抽出
     *
     * 対応URL: watch?v= / youtu.be/ / shorts/ / embed/ / live/
     *
     * @return string 動画ID。抽出できなければ空文字
     */
    private function extract_video_id( $value ) {
        if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $value ) ) {
            return $value;
        }
        if ( preg_match( '#^https?://#i', $value ) ) {
            // F5: ホストが YouTube 系のときのみ URL から抽出する（channel/playlist/handle と
            // 同様に取得元を厳格に検証し、非 YouTube ドメインから ID を拾わないようにする）。
            $host = wp_parse_url( $value, PHP_URL_HOST );
            if ( ! $this->is_youtube_host( $host ) ) {
                return '';
            }
            if ( preg_match( '#youtu\.be/([A-Za-z0-9_-]{11})(?:[?&/]|$)#', $value, $m ) ) {
                return $m[1];
            }
            if ( preg_match( '#[?&]v=([A-Za-z0-9_-]{11})(?:[?&/]|$)#', $value, $m ) ) {
                return $m[1];
            }
            if ( preg_match( '#/(?:shorts|embed|live)/([A-Za-z0-9_-]{11})(?:[?&/]|$)#', $value, $m ) ) {
                return $m[1];
            }
        }
        return '';
    }

    /**
     * F5: ホスト名が YouTube 系（youtube.com / youtu.be とそのサブドメイン）か判定
     *
     * @param string|null $host wp_parse_url で取得したホスト名
     * @return bool
     */
    private function is_youtube_host( $host ) {
        if ( empty( $host ) ) {
            return false;
        }
        $host = strtolower( $host );
        foreach ( array( 'youtube.com', 'youtu.be' ) as $domain ) {
            if ( $host === $domain || substr( $host, - ( strlen( $domain ) + 1 ) ) === '.' . $domain ) {
                return true;
            }
        }
        return false;
    }

    /**
     * 取得結果を指定IDの順に並べ直す（非公開等で取得できなかったIDは除外）
     */
    private function reorder_by_ids( $videos, $video_ids ) {
        $by_id = array();
        foreach ( $videos as $video ) {
            if ( ! empty( $video['id'] ) ) {
                $by_id[ $video['id'] ] = $video;
            }
        }
        $ordered = array();
        foreach ( $video_ids as $id ) {
            if ( isset( $by_id[ $id ] ) ) {
                $ordered[] = $by_id[ $id ];
            }
        }
        return $ordered;
    }

    /**
     * HTML 構築
     */
    private function build_html( $videos, $cols, $show, $excerpt_length, $mode, $per_page, $heading_level, $title_lines, $date_format ) {
        $cols        = (int) $cols;
        $total       = count( $videos );
        $page_size   = max( 1, min( $total, (int) $per_page ) );
        $total_pages = (int) ceil( $total / $page_size );
        $wrap_class  = 'kstls-tubelist kstls-mode-' . $mode;
        $instance_id = $this->generate_unique_id();

        $style_parts = array(
            sprintf( '--kstls-cols: %d;', $cols ),
            sprintf( '--kstls-title-lines: %d;', (int) $title_lines ),
        );
        $style = implode( ' ', $style_parts );

        $data_attrs = '';
        if ( in_array( $mode, array( 'paginate', 'loadmore', 'carousel' ), true ) ) {
            $data_attrs = sprintf(
                ' data-mode="%s" data-per-page="%d" data-total="%d"',
                esc_attr( $mode ),
                (int) $page_size,
                (int) $total
            );
        }

        // NV16: role + aria-label でスクリーンリーダーに動画一覧と認識させる
        $region_label = esc_attr__( '動画一覧', 'kashiwazaki-seo-tubelist-shortcode' );

        $html = sprintf(
            '<div id="%s" class="%s" style="%s" role="region" aria-label="%s"%s>',
            esc_attr( $instance_id ),
            esc_attr( $wrap_class ),
            esc_attr( $style ),
            $region_label,
            $data_attrs
        );

        if ( 'carousel' === $mode ) {
            $html .= '<div class="kstls-carousel-viewport" tabindex="0">';
        }

        $html .= '<ul class="kstls-grid">';

        $index = 0;
        foreach ( $videos as $video ) {
            $item_attrs = '';
            if ( 'paginate' === $mode || 'loadmore' === $mode ) {
                $hidden     = $index >= $page_size ? ' hidden' : '';
                $page_num   = (int) floor( $index / $page_size ) + 1;
                $item_attrs = sprintf( ' data-page="%d"%s', $page_num, $hidden );
            }
            $html .= $this->render_item( $video, $show, $excerpt_length, $heading_level, $date_format, $index, $page_size, $item_attrs );
            $index++;
        }

        $html .= '</ul>';

        if ( 'carousel' === $mode ) {
            $html .= '</div>';
            // B7: aria-hidden 削除（フォーカス可能要素を SR から隠さない）
            $html .= '<div class="kstls-carousel-controls">';
            $html .= '<button type="button" class="kstls-carousel-prev" aria-label="' . esc_attr__( '前へスクロール', 'kashiwazaki-seo-tubelist-shortcode' ) . '" aria-controls="' . esc_attr( $instance_id ) . '" disabled>&larr;</button>';
            $html .= '<button type="button" class="kstls-carousel-next" aria-label="' . esc_attr__( '次へスクロール', 'kashiwazaki-seo-tubelist-shortcode' ) . '" aria-controls="' . esc_attr( $instance_id ) . '">&rarr;</button>';
            $html .= '</div>';
        }

        if ( 'paginate' === $mode && $total_pages > 1 ) {
            $html .= '<nav class="kstls-pagination" aria-label="' . esc_attr__( 'ページ送り', 'kashiwazaki-seo-tubelist-shortcode' ) . '">';
            $html .= '<button type="button" class="kstls-page-prev" data-action="prev" aria-label="' . esc_attr__( '前のページ', 'kashiwazaki-seo-tubelist-shortcode' ) . '" disabled>&larr; ' . esc_html__( '前へ', 'kashiwazaki-seo-tubelist-shortcode' ) . '</button>';
            $html .= '<ul class="kstls-page-numbers">';

            // U1: 大量ページ時は省略記号で短縮表示
            $pages_to_show = $this->compute_pagination_pages( 1, $total_pages );
            foreach ( $pages_to_show as $p ) {
                if ( '...' === $p ) {
                    $html .= '<li><span class="kstls-page-ellipsis" aria-hidden="true">…</span></li>';
                    continue;
                }
                $current_attr = ( 1 === $p ) ? ' aria-current="page"' : '';
                $aria_label   = sprintf(
                    /* translators: %d: ページ番号 */
                    esc_attr__( 'ページ %d', 'kashiwazaki-seo-tubelist-shortcode' ),
                    $p
                );
                $html .= sprintf(
                    '<li><button type="button" class="kstls-page-number%s" data-page="%d" aria-label="%s"%s>%d</button></li>',
                    ( 1 === $p ? ' is-current' : '' ),
                    (int) $p,
                    $aria_label,
                    $current_attr,
                    (int) $p
                );
            }
            $html .= '</ul>';
            $html .= '<button type="button" class="kstls-page-next" data-action="next" aria-label="' . esc_attr__( '次のページ', 'kashiwazaki-seo-tubelist-shortcode' ) . '"' . ( $total_pages <= 1 ? ' disabled' : '' ) . '>' . esc_html__( '次へ', 'kashiwazaki-seo-tubelist-shortcode' ) . ' &rarr;</button>';
            $html .= '</nav>';
        }

        if ( 'loadmore' === $mode && $total > $page_size ) {
            $remaining = $total - $page_size;
            // NV8: aria-live で残数変化をスクリーンリーダーに通知
            $html .= '<div class="kstls-loadmore" aria-live="polite">';
            $html .= '<button type="button" class="kstls-loadmore-button" data-remaining="' . (int) $remaining . '">';
            $html .= esc_html__( 'もっと見る', 'kashiwazaki-seo-tubelist-shortcode' );
            $html .= ' <span class="kstls-loadmore-count">(' . (int) $remaining . ')</span>';
            $html .= '</button>';
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * U1: ページ番号の省略表示計算
     */
    private function compute_pagination_pages( $current, $total ) {
        $pages = array();
        if ( $total <= 7 ) {
            for ( $p = 1; $p <= $total; $p++ ) {
                $pages[] = $p;
            }
            return $pages;
        }

        $pages[] = 1;
        $start = max( 2, $current - 1 );
        $end   = min( $total - 1, $current + 1 );

        if ( $start > 2 ) {
            $pages[] = '...';
        }
        for ( $p = $start; $p <= $end; $p++ ) {
            $pages[] = $p;
        }
        if ( $end < $total - 1 ) {
            $pages[] = '...';
        }
        $pages[] = $total;
        return $pages;
    }

    /**
     * 1動画の描画
     */
    private function render_item( $video, $show, $excerpt_length, $heading_level, $date_format, $index, $page_size, $item_attrs = '' ) {
        $video_id  = isset( $video['id'] ) ? $video['id'] : '';
        $title     = isset( $video['title'] ) ? $video['title'] : '';
        $thumbnail = isset( $video['thumbnail'] ) ? $video['thumbnail'] : '';
        $url       = $video_id ? 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id ) : '';

        $html  = '<li class="kstls-item"' . $item_attrs . '>';
        $html .= '<a class="kstls-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">';

        $html .= '<div class="kstls-thumb">';
        if ( $thumbnail ) {
            // NV13: 初回バッチは eager + 高優先度（LCP 改善）
            $loading_attr  = ( $index < $page_size ) ? 'eager' : 'lazy';
            $priority_attr = ( $index < $page_size ) ? ' fetchpriority="high"' : '';
            $html .= sprintf(
                '<img class="kstls-thumb-img" src="%s" alt="%s" loading="%s" decoding="async"%s />',
                esc_url( $thumbnail ),
                esc_attr( $title ),
                esc_attr( $loading_attr ),
                $priority_attr
            );
        }
        $labels = '';
        if ( in_array( 'duration', $show, true ) && ! empty( $video['duration'] ) ) {
            $labels = '<span class="kstls-duration">' . esc_html( $video['duration'] ) . '</span>';
        }
        // ショートは、クリックする前に分かるように左上へ示す（再生時間は右下）。
        // 幅で文字の大きさを切り替える入れ物は、一覧の幅の計算に影響しないようサムネイルに重ねる
        if ( ! empty( $video['is_short'] ) ) {
            $labels = '<span class="kstls-short-labels"><span class="kstls-short-badge">' . esc_html__( 'ショート', 'kashiwazaki-seo-tubelist-shortcode' ) . '</span>' . $labels . '</span>';
        }
        $html .= $labels;
        $html .= '</div>';

        $html .= '<div class="kstls-meta">';

        if ( in_array( 'title', $show, true ) && $title ) {
            // NV14: heading_level でタグ階層を制御
            $tag = 'h' . (int) $heading_level;
            $html .= '<' . $tag . ' class="kstls-title">' . esc_html( $title ) . '</' . $tag . '>';
        }

        $sub_parts = array();
        if ( in_array( 'date', $show, true ) && ! empty( $video['published_at'] ) ) {
            $timestamp = strtotime( $video['published_at'] );
            if ( $timestamp ) {
                // B10: wp_date で WP タイムゾーン適用
                // F10: 属性で date_format 上書き可
                $fmt = ! empty( $date_format ) ? $date_format : get_option( 'date_format' );
                if ( function_exists( 'wp_date' ) ) {
                    $display   = wp_date( $fmt, $timestamp );
                    $date_attr = wp_date( 'Y-m-d', $timestamp );
                } else {
                    $local     = $timestamp + (int) ( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
                    $display   = date_i18n( $fmt, $local );
                    $date_attr = gmdate( 'Y-m-d', $local );
                }
                $sub_parts[] = '<time class="kstls-date" datetime="' . esc_attr( $date_attr ) . '">' . esc_html( $display ) . '</time>';
            }
        }
        if ( in_array( 'views', $show, true ) && isset( $video['view_count'] ) ) {
            $sub_parts[] = '<span class="kstls-views">' . esc_html( sprintf(
                /* translators: %s: 視聴回数 */
                __( '%s 回視聴', 'kashiwazaki-seo-tubelist-shortcode' ),
                number_format_i18n( $video['view_count'] )
            ) ) . '</span>';
        }
        if ( ! empty( $sub_parts ) ) {
            $html .= '<div class="kstls-sub">' . implode( '<span class="kstls-sep" aria-hidden="true">・</span>', $sub_parts ) . '</div>';
        }

        $html .= '</div>';
        $html .= '</a>';

        if ( in_array( 'description', $show, true ) && ! empty( $video['description'] ) ) {
            $full = $this->normalize_text( $video['description'] );
            if ( '' !== $full ) {
                $excerpt  = $this->build_excerpt( $full, $excerpt_length );
                $has_more = ( $excerpt_length > 0 ) && $this->is_truncated( $full, $excerpt_length );

                if ( $has_more ) {
                    $html .= '<p class="kstls-description kstls-description-excerpt">' . esc_html( $excerpt ) . '</p>';
                    $html .= '<details class="kstls-details">';
                    $html .= '<summary class="kstls-details-summary"><span class="kstls-details-label-closed">' . esc_html__( '詳細を表示', 'kashiwazaki-seo-tubelist-shortcode' ) . '</span><span class="kstls-details-label-open">' . esc_html__( '詳細を閉じる', 'kashiwazaki-seo-tubelist-shortcode' ) . '</span></summary>';
                    $html .= '<p class="kstls-description kstls-description-full">' . nl2br( esc_html( $full ) ) . '</p>';
                    $html .= '</details>';
                } else {
                    $html .= '<p class="kstls-description">' . esc_html( $full ) . '</p>';
                }
            }
        }

        $html .= '</li>';

        return $html;
    }

    /**
     * F1: JSON-LD ItemList + VideoObject 構造化データ
     */
    private function build_jsonld( $videos ) {
        $items = array();
        foreach ( $videos as $video ) {
            if ( empty( $video['id'] ) ) {
                continue;
            }
            $entry = array(
                '@type'        => 'VideoObject',
                'name'         => isset( $video['title'] ) ? $video['title'] : '',
                'thumbnailUrl' => isset( $video['thumbnail'] ) ? $video['thumbnail'] : '',
                'embedUrl'     => 'https://www.youtube.com/embed/' . rawurlencode( $video['id'] ),
            );
            if ( ! empty( $video['published_at'] ) ) {
                $entry['uploadDate'] = $video['published_at'];
            }
            if ( ! empty( $video['description'] ) ) {
                $desc = $video['description'];
                if ( function_exists( 'mb_substr' ) ) {
                    $desc = mb_substr( $desc, 0, 5000 );
                } else {
                    $desc = substr( $desc, 0, 5000 );
                }
                $entry['description'] = $desc;
            }
            if ( ! empty( $video['duration_iso'] ) ) {
                $entry['duration'] = $video['duration_iso'];
            }
            if ( isset( $video['view_count'] ) ) {
                $entry['interactionStatistic'] = array(
                    '@type'                => 'InteractionCounter',
                    'interactionType'      => array( '@type' => 'WatchAction' ),
                    'userInteractionCount' => (int) $video['view_count'],
                );
            }
            $items[] = $entry;
        }
        if ( empty( $items ) ) {
            return '';
        }
        $list = array(
            '@context'        => 'https://schema.org',
            '@type'           => 'ItemList',
            'itemListElement' => array(),
        );
        foreach ( $items as $i => $entry ) {
            $list['itemListElement'][] = array(
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'item'     => $entry,
            );
        }
        // F1: JSON_UNESCAPED_SLASHES を付けない（既定の `<\/script>` エスケープを維持し、
        // 動画説明文中の </script> による script コンテキスト突破＝stored XSS を防ぐ）。
        return '<script type="application/ld+json">' . wp_json_encode( $list, JSON_UNESCAPED_UNICODE ) . '</script>';
    }

    /**
     * B3: wp_unique_id 互換ラッパ（古い WP でも動作）
     */
    private function generate_unique_id() {
        if ( function_exists( 'wp_unique_id' ) ) {
            return 'kstls-' . wp_unique_id( 'list-' );
        }
        static $counter = 0;
        $counter++;
        return 'kstls-list-' . $counter . '-' . wp_rand( 1000, 9999 );
    }

    /**
     * 改行を空白に圧縮（抜粋判定用の正規化）
     */
    private function normalize_text( $text ) {
        $text = preg_replace( '/[\r\n]+/', "\n", $text );
        $text = preg_replace( "/[ \t]+/", ' ', $text );
        return trim( $text );
    }

    /**
     * 文字数が制限を超えるか
     */
    private function is_truncated( $text, $length ) {
        $flat = preg_replace( '/\s+/', ' ', $text );
        if ( function_exists( 'mb_strlen' ) ) {
            return mb_strlen( $flat ) > $length;
        }
        return strlen( $flat ) > $length;
    }

    /**
     * 動画説明文を整形（改行を空白に変換し、文字数で抜粋）
     */
    private function build_excerpt( $description, $length ) {
        $text = preg_replace( '/\s+/', ' ', $description );
        $text = trim( $text );

        if ( '' === $text ) {
            return '';
        }

        if ( $length <= 0 ) {
            return $text;
        }

        if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
            if ( mb_strlen( $text ) <= $length ) {
                return $text;
            }
            return mb_substr( $text, 0, $length ) . '…';
        }

        if ( strlen( $text ) <= $length ) {
            return $text;
        }
        return substr( $text, 0, $length ) . '…';
    }

    /**
     * 動画が多い取得元で、まだ全部を読み終わっていないことを編集者にだけ知らせる
     */
    private function partial_notice( $read ) {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return '';
        }
        $message = sprintf(
            /* translators: %s: 読み終わった動画の件数 */
            __( '動画が多いため、続きを裏で読み込んでいます（いま %s 件目まで）。読み終わるまでは、そこまでの動画の中から選んで表示します。この知らせは編集者にだけ表示されます。', 'kashiwazaki-seo-tubelist-shortcode' ),
            number_format_i18n( $read )
        );
        return '<div class="kstls-notice" style="padding:8px 12px;border:1px solid #c3c4c7;background:#fff;color:#3c3c3c;">' . esc_html( $message ) . '</div>';
    }

    /**
     * U10: 訪問者にはエラーを露出しない（編集者のみに表示）
     */
    private function error_message( $message ) {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return '';
        }
        return '<div class="kstls-error" style="padding:8px 12px;border-left:4px solid #d63638;background:#fff7f7;color:#3c3c3c;">' . esc_html( $message ) . '</div>';
    }
}
