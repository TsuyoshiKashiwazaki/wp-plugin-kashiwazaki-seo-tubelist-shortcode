<?php
/**
 * YouTube Data API v3 クライアント
 *
 * @package Kashiwazaki_SEO_TubeList_Shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Kashiwazaki_SEO_TubeList_Shortcode_Api {

    const ENDPOINT_BASE = 'https://www.googleapis.com/youtube/v3/';

    /**
     * ショートの見分けに使う値。
     *
     * YouTube ヘルプ「3 分間の YouTube ショートについて」
     * (https://support.google.com/youtube/answer/15424877) の分類に合わせ、
     * 正方形か縦長で、2024-10-15 以降の動画は 3 分以内、それより前の動画は 1 分以内をショートとする。
     */
    const SHORTS_MAX_SECONDS        = 180;
    const SHORTS_LEGACY_MAX_SECONDS = 60;
    const SHORTS_THREE_MINUTE_SINCE = '2024-10-15T00:00:00Z';

    /**
     * 縦横比を得るために videos.list へ渡す埋め込みプレーヤーの最大寸法（API の許容範囲は 72〜8192）。
     * maxWidth と maxHeight の両方を渡すと、player.embedWidth / embedHeight が縦横比を保ったまま
     * この枠に収まる値で返る（縦横比が分からない動画では返らない）。
     */
    const PLAYER_BOX = 1000;

    private $api_key = '';

    public function __construct( $api_key ) {
        $this->api_key = $api_key;
    }

    /**
     * APIキーが設定されているか
     */
    public function has_api_key() {
        return ! empty( $this->api_key );
    }

    /**
     * F4: @handle からチャンネルIDを解決
     *
     * @param string $handle '@' を含むハンドル
     * @return string|WP_Error チャンネルID
     */
    public function resolve_handle( $handle ) {
        $handle = ltrim( $handle, '@' );
        $response = $this->request( 'channels', array(
            'part'         => 'id',
            'forHandle'    => '@' . $handle,
        ) );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        if ( empty( $response['items'][0]['id'] ) ) {
            return new WP_Error( 'kstls_no_handle', __( 'ハンドルからチャンネルを解決できませんでした。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }
        return $response['items'][0]['id'];
    }

    /**
     * チャンネルIDから "uploads" プレイリストIDを取得
     */
    public function get_uploads_playlist_id( $channel_id ) {
        $response = $this->request( 'channels', array(
            'part' => 'contentDetails',
            'id'   => $channel_id,
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        if ( empty( $response['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ) ) {
            return new WP_Error( 'kstls_no_channel', __( 'チャンネルが見つかりませんでした。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }

        return $response['items'][0]['contentDetails']['relatedPlaylists']['uploads'];
    }

    /**
     * プレイリスト内の動画IDリストを取得
     */
    public function get_playlist_video_ids( $playlist_id, $max = 50 ) {
        $videos     = array();
        $page_token = '';
        $max        = max( 1, min( 200, (int) $max ) );

        while ( count( $videos ) < $max ) {
            $remaining = $max - count( $videos );
            $page_size = min( 50, $remaining );

            $params = array(
                'part'       => 'snippet,contentDetails',
                'playlistId' => $playlist_id,
                'maxResults' => $page_size,
            );
            if ( $page_token ) {
                $params['pageToken'] = $page_token;
            }

            $response = $this->request( 'playlistItems', $params );

            if ( is_wp_error( $response ) ) {
                return $response;
            }

            if ( empty( $response['items'] ) ) {
                break;
            }

            foreach ( $response['items'] as $item ) {
                if ( empty( $item['contentDetails']['videoId'] ) ) {
                    continue;
                }
                $videos[] = array(
                    'id'           => $item['contentDetails']['videoId'],
                    'published_at' => isset( $item['contentDetails']['videoPublishedAt'] ) ? $item['contentDetails']['videoPublishedAt'] : ( isset( $item['snippet']['publishedAt'] ) ? $item['snippet']['publishedAt'] : '' ),
                );

                if ( count( $videos ) >= $max ) {
                    break;
                }
            }

            if ( empty( $response['nextPageToken'] ) ) {
                break;
            }
            $page_token = $response['nextPageToken'];
        }

        return $videos;
    }

    /**
     * 動画ID群の詳細情報を取得
     */
    public function get_videos_details( $video_ids ) {
        if ( empty( $video_ids ) ) {
            return array();
        }

        $results = array();
        $chunks  = array_chunk( $video_ids, 50 );

        foreach ( $chunks as $chunk ) {
            $response = $this->request( 'videos', array(
                'part'      => 'snippet,contentDetails,statistics,player',
                'id'        => implode( ',', $chunk ),
                'maxWidth'  => self::PLAYER_BOX,
                'maxHeight' => self::PLAYER_BOX,
            ) );

            if ( is_wp_error( $response ) ) {
                return $response;
            }

            if ( empty( $response['items'] ) ) {
                continue;
            }

            foreach ( $response['items'] as $item ) {
                $duration_iso = isset( $item['contentDetails']['duration'] ) ? $item['contentDetails']['duration'] : '';
                $published_at = isset( $item['snippet']['publishedAt'] ) ? $item['snippet']['publishedAt'] : '';
                $results[] = array(
                    'id'           => isset( $item['id'] ) ? $item['id'] : '',
                    'title'        => isset( $item['snippet']['title'] ) ? $item['snippet']['title'] : '',
                    'description'  => isset( $item['snippet']['description'] ) ? $item['snippet']['description'] : '',
                    'published_at' => isset( $item['snippet']['publishedAt'] ) ? $item['snippet']['publishedAt'] : '',
                    'thumbnail'    => $this->pick_thumbnail( isset( $item['snippet']['thumbnails'] ) ? $item['snippet']['thumbnails'] : array() ),
                    'duration_iso' => isset( $item['contentDetails']['duration'] ) ? $item['contentDetails']['duration'] : '',
                    'duration'     => isset( $item['contentDetails']['duration'] ) ? self::format_duration( $item['contentDetails']['duration'] ) : '',
                    'view_count'   => isset( $item['statistics']['viewCount'] ) ? (int) $item['statistics']['viewCount'] : 0,
                    // いいね数やコメント数を公開していない動画では項目ごと返らない。0 件と区別するため null にする
                    'like_count'   => isset( $item['statistics']['likeCount'] ) ? (int) $item['statistics']['likeCount'] : null,
                    'comment_count' => isset( $item['statistics']['commentCount'] ) ? (int) $item['statistics']['commentCount'] : null,
                    'is_short'     => self::is_short_video(
                        $duration_iso,
                        $published_at,
                        isset( $item['player']['embedWidth'] ) ? $item['player']['embedWidth'] : 0,
                        isset( $item['player']['embedHeight'] ) ? $item['player']['embedHeight'] : 0
                    ),
                );
            }
        }

        return $results;
    }

    /**
     * プレイリストの先頭から読み進め、種類（type）に合う動画の詳細を need 件まで集める
     *
     * 種類で絞ると、読んだ件数より表示できる件数が少なくなる。そこで 50 件ずつ読んでは
     * 詳細を取り、足りなければ次の 50 件へ進む。読むのは先頭から scan_max 件まで。
     * 同じ動画が何回登録されていても 1 回だけ数える。
     *
     * @param string $playlist_id プレイリストID
     * @param int    $need        集める件数
     * @param string $type        'all'（両方）/ 'video'（ショート以外）/ 'shorts'（ショートだけ）
     * @param int    $scan_max    先頭から読む件数の上限（1〜200）
     * @return array|WP_Error 動画詳細の配列（プレイリストの並び順）
     */
    public function collect_playlist_videos( $playlist_id, $need, $type, $scan_max = 200 ) {
        $need       = max( 1, (int) $need );
        $scan_max   = max( 1, min( 200, (int) $scan_max ) );
        $collected  = array();
        $seen       = array();
        $page_token = '';
        $read       = 0;

        while ( count( $collected ) < $need && $read < $scan_max ) {
            $page = $this->get_playlist_page( $playlist_id, min( 50, $scan_max - $read ), $page_token );
            if ( is_wp_error( $page ) ) {
                return $page;
            }
            if ( 0 === $page['read'] ) {
                break;
            }
            $read += $page['read'];

            $ids = array();
            foreach ( $page['ids'] as $id ) {
                if ( ! isset( $seen[ $id ] ) ) {
                    $seen[ $id ] = true;
                    $ids[]       = $id;
                }
            }

            if ( ! empty( $ids ) ) {
                $details = $this->get_videos_details( $ids );
                if ( is_wp_error( $details ) ) {
                    return $details;
                }
                foreach ( self::order_by_ids( $details, $ids ) as $video ) {
                    if ( ! self::matches_type( $video, $type ) ) {
                        continue;
                    }
                    $collected[] = $video;
                    if ( count( $collected ) >= $need ) {
                        break;
                    }
                }
            }

            if ( '' === $page['next'] ) {
                break;
            }
            $page_token = $page['next'];
        }

        return $collected;
    }

    /**
     * プレイリストを 1 ページ（最大 50 件）読む
     *
     * @return array|WP_Error array( 'ids' => 動画IDの配列, 'read' => 読んだ件数, 'next' => 次ページのトークン )
     */
    private function get_playlist_page( $playlist_id, $page_size, $page_token ) {
        $params = array(
            'part'       => 'contentDetails',
            'playlistId' => $playlist_id,
            'maxResults' => max( 1, min( 50, (int) $page_size ) ),
        );
        if ( $page_token ) {
            $params['pageToken'] = $page_token;
        }

        $response = $this->request( 'playlistItems', $params );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $items = ( isset( $response['items'] ) && is_array( $response['items'] ) ) ? $response['items'] : array();
        $ids   = array();
        foreach ( $items as $item ) {
            if ( ! empty( $item['contentDetails']['videoId'] ) ) {
                $ids[] = $item['contentDetails']['videoId'];
            }
        }

        return array(
            'ids'  => $ids,
            'read' => count( $items ),
            'next' => ! empty( $response['nextPageToken'] ) ? (string) $response['nextPageToken'] : '',
        );
    }

    /**
     * 動画詳細を指定IDの順に並べる（videos.list の返却順は保証されないため）
     */
    private static function order_by_ids( $videos, $ids ) {
        $by_id = array();
        foreach ( $videos as $video ) {
            if ( ! empty( $video['id'] ) ) {
                $by_id[ $video['id'] ] = $video;
            }
        }
        $ordered = array();
        foreach ( $ids as $id ) {
            if ( isset( $by_id[ $id ] ) ) {
                $ordered[] = $by_id[ $id ];
            }
        }
        return $ordered;
    }

    /**
     * 種類（type）に合う動画か
     *
     * @param array  $video get_videos_details() の 1 件
     * @param string $type  'all'（両方）/ 'video'（ショート以外）/ 'shorts'（ショートだけ）
     * @return bool
     */
    public static function matches_type( $video, $type ) {
        if ( 'shorts' === $type ) {
            return ! empty( $video['is_short'] );
        }
        if ( 'video' === $type ) {
            return empty( $video['is_short'] );
        }
        return true;
    }

    /**
     * ショートか（正方形か縦長で、決まった長さ以内）
     *
     * 縦横比が分からない動画（player.embedWidth / embedHeight が返らない動画）と、
     * 長さが分からない動画（配信予定・配信中など）はショートとみなさない。
     *
     * @param string     $duration_iso contentDetails.duration（ISO 8601）
     * @param string     $published_at snippet.publishedAt（ISO 8601）
     * @param int|string $width        player.embedWidth
     * @param int|string $height       player.embedHeight
     * @return bool
     */
    public static function is_short_video( $duration_iso, $published_at, $width, $height ) {
        $width  = (int) $width;
        $height = (int) $height;
        if ( $width <= 0 || $height <= 0 || $height < $width ) {
            return false;
        }

        $seconds = self::duration_seconds( $duration_iso );
        if ( $seconds <= 0 ) {
            return false;
        }

        $limit     = self::SHORTS_MAX_SECONDS;
        $published = $published_at ? strtotime( $published_at ) : false;
        if ( false !== $published && $published < strtotime( self::SHORTS_THREE_MINUTE_SINCE ) ) {
            $limit = self::SHORTS_LEGACY_MAX_SECONDS;
        }

        return $seconds <= $limit;
    }

    /**
     * ISO 8601 duration（PT#H#M#S）を秒へ。読めなければ 0
     */
    public static function duration_seconds( $iso ) {
        if ( empty( $iso ) || ! preg_match( '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $iso, $m ) ) {
            return 0;
        }
        $h = isset( $m[1] ) && '' !== $m[1] ? (int) $m[1] : 0;
        $i = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
        $s = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;
        return $h * 3600 + $i * 60 + $s;
    }

    /**
     * F9: 候補から最適なサムネイルURL選択
     * （maxres → standard → high → medium → default の順）
     */
    private function pick_thumbnail( $thumbnails ) {
        foreach ( array( 'maxres', 'standard', 'high', 'medium', 'default' ) as $size ) {
            if ( ! empty( $thumbnails[ $size ]['url'] ) ) {
                return $thumbnails[ $size ]['url'];
            }
        }
        return '';
    }

    /**
     * F5: APIキー疎通テスト（管理画面の「テスト」ボタンから呼ばれる）
     *
     * @return true|WP_Error
     */
    public function test_connection() {
        // 軽量な i18nLanguages を叩いて疎通確認
        $response = $this->request( 'i18nLanguages', array(
            'part' => 'snippet',
            'hl'   => 'ja',
        ) );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        if ( empty( $response['items'] ) ) {
            return new WP_Error( 'kstls_empty_response', __( 'API応答が空でした。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }
        return true;
    }

    /**
     * ISO 8601 duration を「H:MM:SS」または「M:SS」形式へ
     */
    public static function format_duration( $iso ) {
        if ( empty( $iso ) || ! preg_match( '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $iso, $m ) ) {
            return '';
        }
        $h = isset( $m[1] ) && '' !== $m[1] ? (int) $m[1] : 0;
        $i = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
        $s = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;

        if ( $h > 0 ) {
            return sprintf( '%d:%02d:%02d', $h, $i, $s );
        }
        return sprintf( '%d:%02d', $i, $s );
    }

    /**
     * APIリクエスト共通
     */
    private function request( $endpoint, $params ) {
        if ( ! $this->has_api_key() ) {
            return new WP_Error( 'kstls_no_api_key', __( 'YouTube Data API キーが設定されていません。', 'kashiwazaki-seo-tubelist-shortcode' ) );
        }

        $params['key'] = $this->api_key;
        $url           = self::ENDPOINT_BASE . $endpoint . '?' . http_build_query( $params );

        $response = wp_remote_get( $url, array(
            'timeout' => 15,
            'headers' => array( 'Accept' => 'application/json' ),
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== $code ) {
            $message = __( 'YouTube API リクエストに失敗しました。', 'kashiwazaki-seo-tubelist-shortcode' );
            if ( isset( $body['error']['message'] ) ) {
                $message = $body['error']['message'];
            }
            return new WP_Error( 'kstls_api_error', $message, array( 'status' => $code ) );
        }

        return is_array( $body ) ? $body : array();
    }
}
