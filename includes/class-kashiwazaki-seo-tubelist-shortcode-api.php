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
                'part' => 'snippet,contentDetails,statistics',
                'id'   => implode( ',', $chunk ),
            ) );

            if ( is_wp_error( $response ) ) {
                return $response;
            }

            if ( empty( $response['items'] ) ) {
                continue;
            }

            foreach ( $response['items'] as $item ) {
                $results[] = array(
                    'id'           => isset( $item['id'] ) ? $item['id'] : '',
                    'title'        => isset( $item['snippet']['title'] ) ? $item['snippet']['title'] : '',
                    'description'  => isset( $item['snippet']['description'] ) ? $item['snippet']['description'] : '',
                    'published_at' => isset( $item['snippet']['publishedAt'] ) ? $item['snippet']['publishedAt'] : '',
                    'thumbnail'    => $this->pick_thumbnail( isset( $item['snippet']['thumbnails'] ) ? $item['snippet']['thumbnails'] : array() ),
                    'duration_iso' => isset( $item['contentDetails']['duration'] ) ? $item['contentDetails']['duration'] : '',
                    'duration'     => isset( $item['contentDetails']['duration'] ) ? self::format_duration( $item['contentDetails']['duration'] ) : '',
                    'view_count'   => isset( $item['statistics']['viewCount'] ) ? (int) $item['statistics']['viewCount'] : 0,
                );
            }
        }

        return $results;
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
