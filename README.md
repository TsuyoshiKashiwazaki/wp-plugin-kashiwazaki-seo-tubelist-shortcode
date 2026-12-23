# Kashiwazaki SEO TubeList Shortcode

![WordPress](https://img.shields.io/badge/WordPress-5.0%2B-blue.svg)
![PHP](https://img.shields.io/badge/PHP-7.2%2B-purple.svg)
![License](https://img.shields.io/badge/License-GPL--2.0--or--later-green.svg)
![Version](https://img.shields.io/badge/version-1.0.4-blue.svg)

YouTube のチャンネルID / プレイリストID / @ハンドルを指定して、固定ページや投稿内にレスポンシブな動画一覧をショートコード `[ks_tubelist]` で表示する WordPress プラグインです。YouTube Data API v3 を利用し、取得結果は WordPress の transient でキャッシュします。表示モード 4 種、JSON-LD 構造化データ、アクセシビリティ、ダークモード自動対応まで標準装備しています。

## 動画で見る

自分のチャンネルのハンドルを書いた１行を固定ページに貼り、新しい動画を３本並べます。並んだ中からショートだけを外して、普通の動画に入れ替わる様子もご覧ください。

<a href="https://youtu.be/Jwf_HDxCGfM"><img src="docs/images/youtube-demo.jpg" alt="Kashiwazaki SEO TubeList Shortcode でYouTubeの動画をWordPressに並べる実演を YouTube で見る（5分10秒）" width="640"></a>

▶ [YouTubeで動画を見る（5分10秒）](https://youtu.be/Jwf_HDxCGfM)

## 主な機能

- ショートコード `[ks_tubelist]` による動画一覧の埋め込み
- 取得元: チャンネルID (`UC...`) / プレイリストID (`PL/UU/FL/RD/OL/LL...`) / @ハンドル (`@MyChannel`) / 単発動画 (`video` 属性に動画ID・URL をカンマ区切りで複数指定可) に対応
- 表示する動画の種類: ショートを除いた普通の動画だけ / ショートだけ / 両方（`type` 属性）
- ショートの動画には、サムネイルの左上に「ショート」の目印を自動で表示
- 表示モード: グリッド / ページネーション（数字ボタン）/ もっと見る / カルーセル（横スクロール）
- 並び順: 新しい順 / 古い順 / 人気順（視聴回数）/ いいね数順 / コメント数順 / ランダム / 取得元の並び順を維持（`manual`）。どれも、チャンネルやプレイリストの全部の動画から選びます
- 表示項目: タイトル / 公開日 / 再生時間 / 視聴回数 / 概要（説明文）
- 概要文の `<details>` ベースのアコーディオン展開（JS不要、`:has()` 非対応ブラウザは JS フォールバック。グリッドだけのページは JS を読み込まないためフォールバックなし）
- 見出しレベル制御（`heading_level` 属性で h2-h6 を選択、目次プラグイン対策）
- タイトルの行数クランプ（`title_lines` 属性）
- 日付フォーマット個別指定（`date_format` 属性）
- JSON-LD `ItemList` + `VideoObject` 構造化データ出力（SEO 用、`jsonld="yes"`）
- 管理画面でデフォルト表示モード／ページサイズを保存
- API キーは password 型入力 + 「表示」「テスト」ボタン
- API キー変更時に transient キャッシュを自動破棄
- 管理画面からのキャッシュ手動クリア + admin_notice 通知
- アクセシビリティ: ARIA region / aria-label / aria-live / aria-controls / aria-current
- `prefers-reduced-motion` で smooth scroll / transition を自動無効化
- `prefers-color-scheme: dark` でダークモード自動対応（`kstls-no-dark` クラスで opt-out 可）
- カルーセルのキーボード操作（ArrowLeft / ArrowRight / Home / End）
- レスポンシブ対応（900px / 640px / 420px ブレークポイントで自動列調整）
- CSS カスタムプロパティで配色・余白などを調整可能
- 初回バッチ画像の `loading="eager"` + `fetchpriority="high"` で LCP 改善
- アセットの `filemtime()` ベース cache busting（CDN キャッシュ自動切替）
- 本文にショートコード検出時に `wp_head` で先行 enqueue（FOUC 防止）
- transient による API レスポンスキャッシュ（秒数指定可）
- プラグイン一覧からワンクリックで設定画面へ
- アンインストール時にオプション・transient を完全削除（マルチサイト対応）

## インストール

1. `wp-plugin-kashiwazaki-seo-tubelist-shortcode` ディレクトリを `wp-content/plugins/` にアップロード
2. WordPress 管理画面の「プラグイン」画面で「Kashiwazaki SEO TubeList Shortcode」を有効化
3. 管理画面メニュー「Kashiwazaki SEO TubeList Shortcode」から YouTube Data API キーを設定

## YouTube Data API キーの取得

1. [Google Cloud Console](https://console.cloud.google.com/) でプロジェクトを作成
2. 「APIとサービス」→「ライブラリ」から **YouTube Data API v3** を有効化
3. 「APIとサービス」→「認証情報」から API キーを発行
4. 取得した API キーを本プラグインの設定画面に貼り付け

## 使い方

### プレイリストから取得

```
[ks_tubelist playlist="PLxxxx" count="12" cols="3" order="newest" show="title,date"]
```

### チャンネルから取得

```
[ks_tubelist channel="UCxxxx" count="8" cols="4" order="popular" show="title,date,duration"]
```

### @ハンドルから取得

```
[ks_tubelist handle="@MyChannel" count="6" cols="3" mode="loadmore" per_page="6"]
```

### 単発動画・動画URLから取得

動画ID または動画URL（`watch?v=` / `youtu.be` / `shorts` / `embed` / `live` 形式）をカンマ区切りで指定できます。`count` 未指定なら指定した動画を全件表示、`order` 未指定なら記述順のまま表示します。

```
[ks_tubelist video="dQw4w9WgXcQ" cols="1"]
[ks_tubelist video="dQw4w9WgXcQ, https://youtu.be/xxxxxxxxxxx, https://www.youtube.com/watch?v=yyyyyyyyyyy" cols="3"]
```

### もっと見る + 説明文 + JSON-LD 出力

```
[ks_tubelist channel="UCxxxx" count="60" cols="3" mode="loadmore" per_page="6"
             show="title,date,description" excerpt_length="160" jsonld="yes"]
```

### ショートを除く / ショートだけを表示

```
[ks_tubelist channel="UCxxxx" count="12" cols="3" type="video"]
[ks_tubelist channel="UCxxxx" count="12" cols="4" type="shorts"]
```

`type="video"` でショート以外の動画だけ、`type="shorts"` でショートだけを表示します。何も書かなければ、これまでどおり両方を表示します。ショートの動画には、サムネイルの左上に「ショート」の目印が付くため、両方を表示していてもクリックする前に見分けられます（設定は不要です）。

正方形か縦長で 3 分以内（2024年10月15日より前に公開された動画は 1 分以内）の動画をショートとみなします。YouTube ヘルプ「[3 分間の YouTube ショートについて](https://support.google.com/youtube/answer/15424877)」の分類に合わせ、動画の縦横比と長さで判定しています。`channel` / `handle` / `playlist` から絞り込むときは、`count` 件そろうか最後の動画まで探します。`video` で動画を直接指定したときは、指定した動画の中から探します。

### 属性一覧

| 属性 | 初期値 | 説明 |
|------|--------|------|
| `channel` | ― | YouTube チャンネルID（`UC` で始まる識別子） |
| `playlist` | ― | プレイリストID（`PL` / `UU` / `FL` / `RD` / `OL` / `LL` 始まり）。非公開のプレイリストや「高く評価した動画」（`LL`）など、本人しか見られないものは表示できません |
| `handle` | ― | @ハンドル（例: `@MyChannel`）。日本語などのハンドルも指定可。ブラウザからコピーした `%E3%81...` の形でも可。内部で API がチャンネルIDに解決 |
| `video` | ― | 動画ID（11文字）または動画URL。カンマ区切りで複数指定可（最大200件） |
| `count` | `12` | 取得する動画件数（1〜200）。`video` 指定時に未指定なら指定した動画を全件表示。`type` で絞り込むときは絞り込んだあとの件数 |
| `type` | `all` | 表示する動画の種類。`all`（両方）/ `video`（ショート以外の動画だけ）/ `shorts`（ショートだけ） |
| `mode` | 管理画面の既定値 | 表示モード。`grid` / `paginate` / `loadmore` / `carousel` |
| `per_page` | 管理画面の既定値 | `paginate` の1ページ、または `loadmore` の1回で表示する件数。`carousel` の1画面に並ぶ枚数は `cols` で決まる。先に読み込むサムネイルの枚数にも使う（全モード） |
| `cols` | `3` | グリッドの列数（1〜8）。画面幅に応じて自動で減少 |
| `order` | `newest` | 並び順。`newest`（新しい順）/ `oldest`（古い順）/ `popular`（視聴回数の多い順）/ `likes`（いいね数の多い順）/ `comments`（コメント数の多い順）/ `random`（表示のたびに選び直す）/ `manual`（取得元の並びを維持。`video` 指定時に未指定なら記述順 = `manual` 扱い） |
| `show` | `title,date` | 表示項目をカンマ区切りで指定。`title` / `date` / `duration` / `views` / `description` |
| `excerpt_length` | `120` | `description` を表示する際の最大文字数。`0` で全文表示 |
| `cache` | `3600` | 取得結果のキャッシュ秒数。`0` で無効化 |
| `heading_level` | `3` | タイトルの見出しレベル（2〜6） |
| `title_lines` | `2` | タイトルの行数クランプ（1〜6） |
| `date_format` | WP 設定値 | PHP 日付フォーマット文字列（例: `Y/m/d`） |
| `jsonld` | `no` | `yes` で `ItemList` + `VideoObject` の JSON-LD を出力（SEO 用） |

> `popular` / `likes` / `comments` / `oldest` / `random` は、取得元の全部の動画の中から選びます（`type` で絞るときは、その種類の全部の動画の中から）。`newest` は、チャンネルでもプレイリストでも、公開日の新しい順です。非公開・削除済みの動画は飛ばして、見られる動画を `count` 件並べます。プレイリストに同じ動画が 2 回登録されていても、1 回だけ並べます。いいね数・コメント数を取得できない動画（公開していない、コメントを受け付けていないなど）は、0 件の動画より後ろに並びます。

> 動画が 500 本までの取得元は、表示のときに全部を読みます。500 本を超えると、続きを WordPress の定期処理（WP-Cron）が裏で読みます（6,000 本で数分が目安）。読み終わるまでは、そこまでに読めた動画の中から選び、編集できる人にだけ、読み込み中の知らせを出します。読み終わった一覧は 1 日 1 回読み直すため、500 本を超える取得元の順位は、最大で約 1 日前の再生回数などで決まります。YouTube Data API が返すのはチャンネルの新しいほうから 20,000 本までなので、それより多いチャンネルでは、その 20,000 本の中から選びます。

> 全部の動画を読むため、50 本ごとに約 2 ユニットの API の枠を使います（無料の枠は 1 日 10,000 ユニット）。500 本のチャンネルなら 1 回の取得で約 20 ユニットです。取得した結果は `cache` の時間だけ使い回します。

> 取得元（`channel` / `playlist` / `handle` / `video`）は通常いずれか 1 つを指定します。複数同時指定した場合は `video` > `playlist` > `handle` > `channel` の優先順で 1 つだけが採用されます。`video` を指定しないときは、採用されない方の値も形式を確かめるので、形式が違うとエラーになります。

## CSS カスタマイズ

主要な見た目は 18 個の CSS カスタムプロパティで決まります。配色や余白は、次のように上書きできます。列数とタイトルの行数は、ショートコードの `cols` / `title_lines` 属性で指定してください（CSS で上書きしても、属性の値が優先されます）。

```css
.kstls-tubelist {
    --kstls-gap: 24px;
    --kstls-radius: 10px;
    --kstls-title-color: #111;
    --kstls-sub-color: #888;
    --kstls-link-color: inherit;
    --kstls-control-bg: #ffffff;
    --kstls-control-active-bg: #1d2327;
    --kstls-duration-bg: rgba(0, 0, 0, 0.8);
    --kstls-short-bg: #cc0000;
    --kstls-short-color: #ffffff;
    --kstls-scroll-offset: 80px;
}
```

ダークモードは `@media (prefers-color-scheme: dark)` で自動的に色変数を切り替えます。無効化したい場合はショートコードを囲む要素に `kstls-no-dark` クラスを付与してください。

## ドキュメント

利用者向けの完全マニュアルは `docs/` に同梱しています。GitHub Pages で公開する場合は `Settings → Pages → Source: Deploy from a branch → main / docs` を選択してください。

## 動作環境

- WordPress 5.0 以上 (Tested up to 6.7)
- PHP 7.2 以上
- YouTube Data API v3 のキー
- mbstring 拡張（推奨。description の文字数カウントに使用）

## ライセンス

GPL v2 or later
