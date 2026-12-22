=== Kashiwazaki SEO TubeList Shortcode ===
Contributors: tsuyoshikashiwazaki
Tags: youtube, shortcode, video, playlist, channel
Requires at least: 5.0
Tested up to: 6.7
Stable tag: 1.0.4
Requires PHP: 7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

YouTube のチャンネルIDまたはプレイリストIDを指定し、固定ページや投稿内にレスポンシブな動画一覧グリッドをショートコードで表示します。

== Description ==

Kashiwazaki SEO TubeList Shortcode は、YouTube Data API v3 を利用して、固定ページや投稿内にチャンネル動画 / プレイリストの一覧をショートコードで埋め込めるプラグインです。

= 主な機能 =

* ショートコード `[ks_tubelist]` による動画一覧の表示
* チャンネルID / プレイリストID / @ハンドル / 単発動画（動画ID・URL）指定に対応
* 動画ID・動画URL はカンマ区切りで複数指定可（watch / youtu.be / shorts / embed / live 形式）
* 表示する動画の種類を選択可能（ショートを除いた普通の動画だけ / ショートだけ / 両方）
* ショートの動画には、サムネイルの左上に「ショート」の目印を自動で表示
* 表示モード: グリッド / ページネーション / もっと見る / カルーセル
* 表示件数 / 列数 / 並び順 / 表示項目をショートコード属性で制御
* 並び順は新しい順 / 古い順 / 人気順（視聴回数）/ いいね数順 / コメント数順 / ランダム / 取得元の並び順（manual）から選択。どれも、チャンネルやプレイリストの全部の動画から選びます
* 表示項目はタイトル / 公開日 / 再生時間 / 視聴回数 / 概要（説明文）から選択
* 管理画面でデフォルト表示モード／ページサイズを保存可能
* レスポンシブ対応のグリッドレイアウト
* CSS カスタムプロパティで配色・余白を簡単に上書き可能
* transient による API レスポンスキャッシュ
* 管理画面からキャッシュをワンクリックでクリア
* プラグイン一覧から設定画面へのリンク

= ショートコード例 =

`[ks_tubelist playlist="PLxxxx" count="12" cols="3" order="newest" show="title,date"]`

`[ks_tubelist channel="UCxxxx" count="8" cols="4" order="popular" show="title,date,duration"]`

`[ks_tubelist video="dQw4w9WgXcQ, https://youtu.be/xxxxxxxxxxx" cols="2"]`

`[ks_tubelist channel="UCxxxx" count="12" cols="3" type="video"]`

== Installation ==

1. プラグインフォルダを `/wp-content/plugins/` にアップロード
2. 管理画面の「プラグイン」から有効化
3. メニュー「Kashiwazaki SEO TubeList Shortcode」から YouTube Data API キーを設定

== Frequently Asked Questions ==

= YouTube Data API キーはどこで取得しますか？ =

Google Cloud Console でプロジェクトを作成し、「YouTube Data API v3」を有効化したうえで認証情報から API キーを発行してください。

= 表示が反映されません =

設定変更後はキャッシュをクリアしてください。設定ページの「キャッシュをすべてクリア」ボタンから一括削除できます。

== Changelog ==

= 1.0.4 =
* 再生回数・いいね数・コメント数の多い順と、古い順・ランダムが、新しい動画など一部の中からしか選んでいなかったのを修正。チャンネルやプレイリストの全部の動画から選びます
* 動画の種類（`type`）で絞り込むとき、先頭の 200 件までしか探さなかったのを修正
* プレイリストを新しい順で表示すると、先頭のほうの動画の中だけで並べていたのを修正
* 非公開・削除済みの動画があると、表示する件数が `count` より少なくなるのを修正
* 日本語などのハンドルを使えなかったのを修正
* `order` / `mode` を大文字で書いたり、`order` / `mode` / `jsonld` の値の前後に空白が入ったりすると、指定が無視されるのを修正
* ランダムを、表示のたびに選び直すように変更
* 同じ動画が 2 回登録されたプレイリストで、同じ動画が 2 回並ぶのを修正
* 日付の HTML の `datetime` が、画面の日付と 1 日ずれることがあったのを修正
* 構造化データの `contentUrl` に、動画ファイルではなく視聴ページの URL を入れていたのを修正
* Redis などを使うサイトで「キャッシュをすべてクリア」が効かないのを修正

= 1.0.3 =
* 並び順に、いいね数の多い順（`order="likes"`）とコメント数の多い順（`order="comments"`）を追加
* ショートの動画のサムネイルの左上に「ショート」の目印を表示
* YouTube Data API が動画の詳細を要求と違う順で返すと、プレイリストの並びが崩れることがあったのを修正
* ショートコードを囲む要素に `kstls-no-dark` クラスを付けても、ダークモードの配色が無効にならなかったのを修正
* ページネーションのページ数が 8 以上のとき、ページを進めても数字ボタンが変わらず、表示中のページの印が消えていたのを修正

= 1.0.2 =
* 表示する動画の種類を選ぶ `type` 属性を追加（`video` でショート以外の動画だけ、`shorts` でショートだけ）
* データベースの文字コードが utf8 のとき、絵文字を含む動画の一覧がキャッシュされず、表示のたびに API を呼んでいた不具合を修正

= 1.0.1 =
* 単発動画指定に対応（`video` 属性に動画ID・動画URLをカンマ区切りで複数指定可）
* 並び順 `manual`（取得元の並び順を維持）を追加

= 1.0.0 =
* 初回リリース
