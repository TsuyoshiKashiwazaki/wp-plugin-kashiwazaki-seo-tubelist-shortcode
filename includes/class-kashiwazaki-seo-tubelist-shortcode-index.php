<?php
/**
 * 取得元（チャンネルのアップロード一覧・プレイリスト）の全部の動画を読み、並べ替えと絞り込みに使う一覧
 *
 * 1 回の API で読めるのは 50 件までで、次の 50 件は前の応答を待ってから読む。そのため
 *  - SYNC_MAX_ITEMS 本までの取得元は、表示のときにその場で全部を読む（何も保存しない）
 *  - それより多い取得元は、続きを WP-Cron で最後まで読んで保存し、表示では保存した一覧を使う。
 *    読み終わるまでの間は、そこまでに読めた動画の中から選ぶ
 *
 * @package Kashiwazaki_SEO_TubeList_Shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Kashiwazaki_SEO_TubeList_Shortcode_Index {

    const CRON_HOOK = 'kstls_read_playlist';

    /**
     * 表示のときにその場で読む本数と時間（秒）の上限
     */
    const SYNC_MAX_ITEMS   = 500;
    const SYNC_MAX_SECONDS = 8;

    /**
     * WP-Cron の 1 回で読む時間（秒）と、途中経過を保存する間隔（本数・秒）
     */
    const CRON_SECONDS      = 40;
    const CRON_STEP_ITEMS   = 500;
    const CRON_STEP_SECONDS = 10;

    /**
     * 読む本数の上限。YouTube Data API は、これより多い動画があるチャンネルでも、
     * 一覧の新しいほうから 20,000 本までしか返さない
     */
    const ITEMS_MAX = 20000;

    /**
     * 保存した一覧を読み直す間隔・保存しておく期間・途中経過を保存しておく期間（秒）
     */
    const REFRESH_SECONDS = 86400;
    const KEEP_SECONDS    = 2592000;
    const STATE_SECONDS   = 86400;

    /**
     * WP-Cron が動かないときに、表示の側で続きを読むまでの時間（秒）
     */
    const STUCK_SECONDS = 600;

    /**
     * 1 件の並び。動画ID、公開日時（UNIX 時刻。不明は 0）、再生回数、いいね数、コメント数（取得できない数は -1）、ショートか（1 / 0）
     */
    const COL_ID       = 0;
    const COL_DATE     = 1;
    const COL_VIEWS    = 2;
    const COL_LIKES    = 3;
    const COL_COMMENTS = 4;
    const COL_SHORT    = 5;

    /**
     * 同じ表示の中で同じページを 2 回読まないための控え
     */
    private static $page_memo = array();

    /**
     * WP-Cron の処理を登録する
     */
    public static function register() {
        add_action( self::CRON_HOOK, array( __CLASS__, 'run_cron' ) );
    }

    /**
     * 取得元の全部の動画の一覧を返す
     *
     * 保存した一覧を使うときも、先頭の 1 ページは毎回読んで重ねる（先頭に加わった新しい動画をすぐ反映するため）。
     *
     * @param Kashiwazaki_SEO_TubeList_Shortcode_Api $api
     * @param string     $playlist_id プレイリストID
     * @param array|null $head        先頭から読み終わっている途中経過（find() から渡す。無ければここで読む）
     * @return array|WP_Error array( 'rows' => 一覧, 'partial' => 読み終わっていなければ、そこまでに読んだ件数（読み終わっていれば 0） )
     */
    public static function get( $api, $playlist_id, $head = null ) {
        $full = self::load_full( $playlist_id );
        if ( false !== $full ) {
            if ( time() - $full['done_at'] >= self::REFRESH_SECONDS ) {
                self::schedule( $playlist_id, 0 );
                // WP-Cron が動かないサイトでは、表示の側で少しずつ読み直す
                if ( time() - $full['done_at'] >= self::REFRESH_SECONDS + self::STUCK_SECONDS && ! self::is_locked( $playlist_id ) ) {
                    $state = self::load_state( $playlist_id );
                    if ( false === $state || time() - $state['updated_at'] >= self::STUCK_SECONDS ) {
                        $state = self::step( $api, $playlist_id, $state, self::SYNC_MAX_ITEMS, self::SYNC_MAX_SECONDS );
                        if ( ! is_wp_error( $state ) && self::store( $playlist_id, $state ) ) {
                            return array( 'rows' => $state['rows'], 'partial' => 0 );
                        }
                    }
                }
            }
            $first = ( null !== $head ) ? $head : self::step( $api, $playlist_id, false, 50, self::SYNC_MAX_SECONDS );
            if ( is_wp_error( $first ) ) {
                return $first;
            }
            return array( 'rows' => self::merge_rows( $first['rows'], $full['rows'] ), 'partial' => 0 );
        }

        $state = self::load_state( $playlist_id );
        if ( false === $state ) {
            $state = ( null !== $head ) ? $head : self::step( $api, $playlist_id, false, self::SYNC_MAX_ITEMS, self::SYNC_MAX_SECONDS );
            if ( is_wp_error( $state ) ) {
                return $state;
            }
            if ( $state['complete'] ) {
                // その場で全部を読めた取得元は保存しない（次の取得でまた全部を読む）
                return array( 'rows' => $state['rows'], 'partial' => 0 );
            }
            self::store( $playlist_id, $state );
        } elseif ( time() - $state['updated_at'] >= self::STUCK_SECONDS && ! self::is_locked( $playlist_id ) ) {
            $next = self::step( $api, $playlist_id, $state, self::SYNC_MAX_ITEMS, self::SYNC_MAX_SECONDS );
            if ( ! is_wp_error( $next ) ) {
                $state = $next;
                if ( self::store( $playlist_id, $state ) ) {
                    return array( 'rows' => $state['rows'], 'partial' => 0 );
                }
            }
        }

        self::schedule( $playlist_id, 0 );
        return array( 'rows' => $state['rows'], 'partial' => $state['read'] );
    }

    /**
     * 種類（type）に合う動画の ID を、取得元の並び順のまま、need 件そろうか最後の動画まで探す
     *
     * 新しい動画をすぐ反映するため、先頭から SYNC_MAX_ITEMS 本までは毎回読む（そろった時点でやめる）。
     * それでも足りないときだけ、保存した一覧の続きを使う。
     *
     * @param Kashiwazaki_SEO_TubeList_Shortcode_Api $api
     * @param string $playlist_id プレイリストID
     * @param int    $need        探す件数
     * @param string $type        'all' / 'video' / 'shorts'
     * @return array|WP_Error array( 'ids' => 動画IDの配列, 'partial' => get() と同じ )
     */
    public static function find( $api, $playlist_id, $need, $type ) {
        $head = self::step( $api, $playlist_id, false, self::SYNC_MAX_ITEMS, self::SYNC_MAX_SECONDS, $need, $type );
        if ( is_wp_error( $head ) ) {
            return $head;
        }
        $ids = self::ids_of_type( $head['rows'], $type );
        if ( count( $ids ) >= $need || $head['complete'] ) {
            return array( 'ids' => $ids, 'partial' => 0 );
        }

        $list = self::get( $api, $playlist_id, $head );
        if ( is_wp_error( $list ) ) {
            return $list;
        }
        $ids = array_values( array_unique( array_merge( $ids, self::ids_of_type( $list['rows'], $type ) ) ) );
        return array(
            'ids'     => $ids,
            'partial' => count( $ids ) >= $need ? 0 : $list['partial'],
        );
    }

    /**
     * 一覧を並び順（order）に並べ、種類（type）に合う動画の ID を返す
     *
     * 同じ値の動画と、値が分からない動画どうしは、取得元の並びのままにする
     * （PHP 8.0 より前の usort() は同じ値の並びを保たないため、元の位置を比べる）。
     *
     * @param array  $rows  get() の 'rows'
     * @param string $order 'newest' / 'oldest' / 'popular' / 'likes' / 'comments' / 'random'
     * @param string $type  'all' / 'video' / 'shorts'
     * @return array 動画IDの配列
     */
    public static function rank( $rows, $order, $type ) {
        if ( 'random' === $order ) {
            $ids = self::ids_of_type( $rows, $type );
            shuffle( $ids );
            return $ids;
        }

        $columns = array(
            'newest'   => self::COL_DATE,
            'popular'  => self::COL_VIEWS,
            'likes'    => self::COL_LIKES,
            'comments' => self::COL_COMMENTS,
        );
        $oldest = ! isset( $columns[ $order ] );
        $column = $oldest ? self::COL_DATE : $columns[ $order ];

        $keys = array();
        foreach ( array_values( $rows ) as $position => $row ) {
            if ( self::row_matches( $row, $type ) ) {
                $value = $row[ $column ];
                if ( $oldest ) {
                    // 公開日が分からない動画は最後
                    $value = ( $value > 0 ) ? -$value : -PHP_INT_MAX;
                }
                $keys[] = array( $value, $position, $row[ self::COL_ID ] );
            }
        }
        usort( $keys, function( $a, $b ) {
            if ( $a[0] !== $b[0] ) {
                return ( $a[0] < $b[0] ) ? 1 : -1;
            }
            return $a[1] - $b[1];
        } );
        return array_column( $keys, 2 );
    }

    /**
     * WP-Cron: 取得元の続きを読む（1 回に CRON_SECONDS 秒まで。終わらなければ次の回へ）
     *
     * @param string $playlist_id プレイリストID
     */
    public static function run_cron( $playlist_id ) {
        $settings = get_option( KSTLS_OPTION_KEY, array() );
        $api      = new Kashiwazaki_SEO_TubeList_Shortcode_Api( isset( $settings['api_key'] ) ? trim( $settings['api_key'] ) : '' );
        if ( ! is_string( $playlist_id ) || '' === $playlist_id || ! $api->has_api_key() || self::is_locked( $playlist_id ) ) {
            return;
        }

        self::lock( $playlist_id );
        // 途中で止められても続きを読めるように、次の回を先に予約しておく
        self::schedule( $playlist_id, MINUTE_IN_SECONDS );

        $started = microtime( true );
        $state   = self::load_state( $playlist_id );
        while ( microtime( true ) - $started < self::CRON_SECONDS ) {
            $next = self::step( $api, $playlist_id, $state, self::CRON_STEP_ITEMS, self::CRON_STEP_SECONDS );
            if ( is_wp_error( $next ) ) {
                self::handle_error( $playlist_id, $state, $next );
                break;
            }
            $state           = $next;
            self::$page_memo = array();
            if ( self::store( $playlist_id, $state ) ) {
                break;
            }
        }
        self::unlock( $playlist_id );
    }

    /**
     * 予約した処理をすべて消す（保存した一覧は transient なので、呼び出し側がキャッシュと一緒に消す）
     */
    public static function unschedule_all() {
        wp_unschedule_hook( self::CRON_HOOK );
    }

    /**
     * 続きを読む。最大 max_items 件・max_seconds 秒で区切る
     *
     * @param array|false $state 途中経過。false なら先頭から
     * @param int         $need  種類（type）に合う動画がこの件数そろったらやめる（0 なら数えない）
     * @return array|WP_Error 進めた途中経過
     */
    private static function step( $api, $playlist_id, $state, $max_items, $max_seconds, $need = 0, $type = 'all' ) {
        if ( false === $state ) {
            $state = array(
                'rows'       => array(),
                'read'       => 0,
                'token'      => '',
                'complete'   => false,
                'updated_at' => time(),
            );
        }
        $seen = array();
        foreach ( $state['rows'] as $row ) {
            $seen[ $row[ self::COL_ID ] ] = true;
        }

        $started = microtime( true );
        $read    = 0;
        $matched = 0;
        while ( ! $state['complete'] && $read < $max_items && microtime( true ) - $started < $max_seconds ) {
            $page = self::read_page( $api, $playlist_id, $state['token'] );
            if ( is_wp_error( $page ) ) {
                return $page;
            }
            foreach ( $page['rows'] as $row ) {
                if ( isset( $seen[ $row[ self::COL_ID ] ] ) ) {
                    continue;
                }
                $seen[ $row[ self::COL_ID ] ] = true;
                $state['rows'][]              = $row;
                if ( self::row_matches( $row, $type ) ) {
                    $matched++;
                }
            }
            $read              += $page['read'];
            $state['read']     += $page['read'];
            $state['token']     = $page['next'];
            $state['complete']  = ( '' === $page['next'] || 0 === $page['read'] || $state['read'] >= self::ITEMS_MAX );
            if ( $need > 0 && $matched >= $need ) {
                break;
            }
        }
        $state['updated_at'] = time();
        return $state;
    }

    /**
     * 1 ページ（50 件）の動画と、その再生回数・いいね数・コメント数・ショートかを読む
     *
     * 非公開・削除済みの動画は、詳細が返らないので含めない。
     *
     * @return array|WP_Error array( 'rows' => 一覧, 'read' => 読んだ件数, 'next' => 次ページのトークン )
     */
    private static function read_page( $api, $playlist_id, $token ) {
        $memo_key = $playlist_id . '|' . $token;
        if ( isset( self::$page_memo[ $memo_key ] ) ) {
            return self::$page_memo[ $memo_key ];
        }

        $page = $api->get_playlist_page( $playlist_id, 50, $token );
        if ( is_wp_error( $page ) ) {
            return $page;
        }
        $dates = array();
        foreach ( $page['items'] as $item ) {
            $dates[ $item['id'] ] = $item['published_at'];
        }
        $stats = $api->get_videos_stats( array_keys( $dates ) );
        if ( is_wp_error( $stats ) ) {
            return $stats;
        }

        $rows = array();
        foreach ( $dates as $id => $published_at ) {
            $id = (string) $id;
            if ( ! isset( $stats[ $id ] ) ) {
                continue;
            }
            $video     = $stats[ $id ];
            $timestamp = ( '' !== $published_at ) ? strtotime( $published_at ) : false;
            $rows[]    = array(
                $id,
                false !== $timestamp ? (int) $timestamp : 0,
                $video['view_count'],
                $video['like_count'],
                $video['comment_count'],
                Kashiwazaki_SEO_TubeList_Shortcode_Api::is_short_video( $video['duration_iso'], $published_at, $video['width'], $video['height'] ) ? 1 : 0,
            );
        }

        self::$page_memo[ $memo_key ] = array(
            'rows' => $rows,
            'read' => $page['read'],
            'next' => $page['next'],
        );
        return self::$page_memo[ $memo_key ];
    }

    /**
     * WP-Cron の中で API が失敗したとき
     *
     * 失敗を裏で繰り返さないよう、予約を消す（次の表示で必要になったときに、また予約する）。
     */
    private static function handle_error( $playlist_id, $state, $error ) {
        wp_clear_scheduled_hook( self::CRON_HOOK, array( $playlist_id ) );

        $data   = $error->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;
        if ( 404 === $status ) {
            // 取得元が無くなった
            delete_transient( self::key( 'full', $playlist_id ) );
            delete_transient( self::key( 'state', $playlist_id ) );
        } elseif ( 400 === $status ) {
            // 続きの位置が使えなくなった: 途中経過を捨てて、次は先頭から読む
            delete_transient( self::key( 'state', $playlist_id ) );
        } elseif ( false !== $state ) {
            $state['updated_at'] = time();
            self::store( $playlist_id, $state );
        }
    }

    private static function schedule( $playlist_id, $delay ) {
        if ( ! wp_next_scheduled( self::CRON_HOOK, array( $playlist_id ) ) ) {
            wp_schedule_single_event( time() + $delay, self::CRON_HOOK, array( $playlist_id ) );
        }
    }

    /**
     * 途中経過を保存する。読み終わっていれば、全部の一覧として保存し、予約を消す
     *
     * @return bool 読み終わっていれば true
     */
    private static function store( $playlist_id, $state ) {
        if ( $state['complete'] ) {
            set_transient( self::key( 'full', $playlist_id ), array(
                'done_at' => time(),
                'rows'    => self::pack( $state['rows'] ),
            ), self::KEEP_SECONDS );
            delete_transient( self::key( 'state', $playlist_id ) );
            wp_clear_scheduled_hook( self::CRON_HOOK, array( $playlist_id ) );
            return true;
        }
        $state['rows'] = self::pack( $state['rows'] );
        set_transient( self::key( 'state', $playlist_id ), $state, self::STATE_SECONDS );
        return false;
    }

    private static function load_full( $playlist_id ) {
        $full = get_transient( self::key( 'full', $playlist_id ) );
        if ( ! is_array( $full ) || ! isset( $full['rows'], $full['done_at'] ) || ! is_string( $full['rows'] ) ) {
            return false;
        }
        $full['rows'] = self::unpack( $full['rows'] );
        return $full;
    }

    private static function load_state( $playlist_id ) {
        $state = get_transient( self::key( 'state', $playlist_id ) );
        if ( ! is_array( $state ) || ! isset( $state['rows'], $state['read'], $state['token'], $state['updated_at'] ) || ! is_string( $state['rows'] ) ) {
            return false;
        }
        $state['rows']     = self::unpack( $state['rows'] );
        $state['complete'] = false;
        return $state;
    }

    /**
     * 一覧を 1 件 1 行の文字列にして保存する（配列のまま保存するより小さく、20,000 件で 1MB ほど）
     */
    private static function pack( $rows ) {
        $lines = array();
        foreach ( $rows as $row ) {
            $lines[] = implode( ',', $row );
        }
        return implode( "\n", $lines );
    }

    private static function unpack( $text ) {
        $rows = array();
        if ( '' === $text ) {
            return $rows;
        }
        foreach ( explode( "\n", $text ) as $line ) {
            $row = explode( ',', $line );
            if ( 6 === count( $row ) ) {
                $rows[] = array( $row[0], (int) $row[1], (int) $row[2], (int) $row[3], (int) $row[4], (int) $row[5] );
            }
        }
        return $rows;
    }

    private static function row_matches( $row, $type ) {
        if ( 'shorts' === $type ) {
            return 1 === $row[ self::COL_SHORT ];
        }
        if ( 'video' === $type ) {
            return 0 === $row[ self::COL_SHORT ];
        }
        return true;
    }

    private static function ids_of_type( $rows, $type ) {
        $ids = array();
        foreach ( $rows as $row ) {
            if ( self::row_matches( $row, $type ) ) {
                $ids[] = $row[ self::COL_ID ];
            }
        }
        return $ids;
    }

    /**
     * 2 つの一覧を 1 つにする（前の一覧を優先し、後ろの一覧からは前に無い動画だけを足す）
     */
    private static function merge_rows( $first, $second ) {
        $seen = array();
        foreach ( $first as $row ) {
            $seen[ $row[ self::COL_ID ] ] = true;
        }
        foreach ( $second as $row ) {
            if ( ! isset( $seen[ $row[ self::COL_ID ] ] ) ) {
                $first[] = $row;
            }
        }
        return $first;
    }

    private static function is_locked( $playlist_id ) {
        return false !== get_transient( self::key( 'lock', $playlist_id ) );
    }

    private static function lock( $playlist_id ) {
        set_transient( self::key( 'lock', $playlist_id ), 1, self::CRON_SECONDS + 2 * self::CRON_STEP_SECONDS );
    }

    private static function unlock( $playlist_id ) {
        delete_transient( self::key( 'lock', $playlist_id ) );
    }

    /**
     * 保存に使う名前。キャッシュと同じ接頭辞と印を使うので、キャッシュの全消去・無効化・削除で一緒に消える
     */
    private static function key( $kind, $playlist_id ) {
        return KSTLS_TRANSIENT_PREFIX . $kind . '_' . md5( $playlist_id . '|' . get_option( KSTLS_GENERATION_KEY, '' ) );
    }
}
