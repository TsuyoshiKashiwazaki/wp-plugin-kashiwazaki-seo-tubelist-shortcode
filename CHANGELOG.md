# Changelog

このプロジェクトに対するすべての注目すべき変更は、このファイルに記録されます。

形式は [Keep a Changelog](https://keepachangelog.com/ja/1.0.0/) に準拠し、バージョニングは [Semantic Versioning](https://semver.org/lang/ja/) に従います。

## [1.0.3] - 2026-12-21

### Added

- 並び順 `order="likes"`（いいね数の多い順）と `order="comments"`（コメント数の多い順）を追加。`popular` と同じく、取得元の先頭から `count` の 3 倍（最大 200 件）を取得した中で並べる
- いいね数・コメント数を取得できない動画（公開していない、コメントを受け付けていないなど）は、0 件の動画より後ろに置く
- 同じ動画が 2 回登録されたプレイリストでは、`likes` / `comments` は 1 回だけ並べる（ほかの並び順の扱いは変わらない）
- ショートの動画に、サムネイルの左上の目印「ショート」を追加。どの表示モードでも、設定なしで表示する。右下の再生時間とは重ならない
- 目印の色を変える CSS カスタムプロパティ `--kstls-short-bg` / `--kstls-short-color` を追加

### Changed

- プラグインを更新したあとは、前のバージョンが作った取得結果のキャッシュを使わず、取り直すように変更

### Fixed

- YouTube Data API が動画の詳細を要求と違う順で返すと、プレイリストの並び（`manual` で使う順）が崩れることがあったのを修正
- ページネーションのページ数が 8 以上のとき、ページを進めても数字ボタンが変わらず、表示中のページの印（`aria-current` を含む）が消えていたのを修正
- マニュアル（`docs/`）をスマートフォンの幅で見ると、表や長いコードが画面の横にはみ出していたのを修正
- ショートコードを囲む要素に `kstls-no-dark` クラスを付けても、ダークモードの配色が無効にならなかったのを修正
- マニュアルと README の CSS カスタムプロパティの説明の誤り（個数・用途・列数とタイトルの行数の指定方法）を修正
- 説明の誤り（カルーセルの 641〜900px の幅、`type` で絞り込むときに読む順、`manual` のプレイリストの順、カルーセルでの `per_page` の働きと矢印ボタンの位置、グリッドの概要文の動作）を修正

### Removed

- 指定しても表示に反映されなかった CSS カスタムプロパティ `--kstls-error-bg` / `--kstls-error-border` を削除（エラー表示の見た目は変わらない）

## [1.0.2] - 2026-12-15

### Added

- 表示する動画の種類を選ぶ属性 `type` を追加。`all`（両方・既定）/ `video`（ショート以外の動画だけ）/ `shorts`（ショートだけ）
- ショートの判定: 正方形か縦長で 3 分以内（2024年10月15日より前に公開された動画は 1 分以内）。YouTube ヘルプ「3 分間の YouTube ショートについて」の分類に合わせ、YouTube Data API の `player.embedWidth` / `player.embedHeight`（縦横比）と `contentDetails.duration`（長さ）で判定
- `type` で絞り込むときは、絞り込んだあとに `count` 件そろうまで、プレイリストの先頭から 50 件ずつ読み進める（最大 200 件）

### Changed

- 動画の詳細の取得（`videos.list`）で `player` パートも取得するように変更（クォータの消費は 1 回 1 ユニットのまま）

### Fixed

- データベースの文字コードが utf8（utf8mb3）のとき、題名や説明に絵文字などの 4 バイト文字を含む一覧のキャッシュが保存できず、表示のたびに YouTube Data API を呼んでいた不具合を修正（キャッシュを JSON 文字列で保存するように変更）

## [1.0.1] - 2026-06-10

### Added

- 単発動画指定に対応: 取得元属性 `video` を追加。動画ID（11文字）または動画URL（`watch?v=` / `youtu.be` / `shorts` / `embed` / `live` 形式）をカンマ区切りで複数指定可能（最大200件、重複は自動除去）
- `video` 指定時のスマートデフォルト: `count` 未指定なら指定した動画を全件表示、`order` 未指定なら記述順を維持
- 並び順 `order="manual"` を追加（取得元の並び順を維持。`video` は記述順、`playlist` は登録順）
- エディタ経由で `&` が `&amp;` にエスケープされた動画URLにも対応

### Changed

- 取得元の優先順位（`video` > `playlist` > `handle` > `channel`）を実装とドキュメントで統一。`video` 指定時は他の取得元の形式チェックをスキップし、宣言した優先順位どおりに解決するよう修正

### Security

- JSON-LD 構造化データ出力時のスラッシュエスケープを有効化し、動画説明文に含まれる `</script>` によるスクリプト挿入（クロスサイトスクリプティング）を防止
- `video` 属性の動画URLに YouTube ドメイン（`youtube.com` / `youtu.be`）のホスト検証を追加し、非 YouTube ホストからの動画ID抽出を防止

## [1.0.0] - 2026-05-19

### Added

#### ショートコード機能
- ショートコード `[ks_tubelist]` の実装
- YouTube Data API v3 を用いたチャンネル / プレイリスト / @ハンドルからの動画取得
- 取得元属性: `channel` (UC...) / `playlist` (PL/UU/FL/RD/OL/LL...) / `handle` (@MyChannel)
- 表示モード: `grid` / `paginate`（数字ボタン + 省略記号）/ `loadmore`（もっと見る）/ `carousel`（横スクロール）
- 並び順: `newest` / `oldest` / `popular`（視聴回数順）/ `random`
- 表示項目: `title` / `date` / `duration` / `views` / `description`
- 概要文の `<details>` ベースのアコーディオン展開（CSS `:has()` + JS フォールバック）
- 見出しレベル制御 `heading_level`（h2-h6、目次プラグイン対策）
- タイトル行数クランプ `title_lines`（1-6）
- 日付フォーマット `date_format`（PHP date 形式）
- JSON-LD `ItemList` + `VideoObject` 構造化データ出力 `jsonld="yes"`
- 取得元形式の妥当性チェック（UC / PL / @ プレフィックス検証）

#### 管理画面
- 管理画面メニュー（メニュー位置 81）からの API キー設定
- API キー入力欄を `type="password"` + 「表示」切替ボタン
- 「API キーをテスト」ボタンで疎通確認（AJAX）
- 管理画面でデフォルト表示モードとページサイズを保存
- 管理画面からのキャッシュ手動クリア + `admin_notice` 通知
- API キー変更時に transient キャッシュを自動破棄
- プラグイン一覧からの設定リンク

#### アクセシビリティ
- `role="region"` + `aria-label="動画一覧"`
- ページネーション数字に `aria-label="ページ N"` と `aria-current="page"`
- カルーセル prev/next に `aria-label` + `aria-controls`
- もっと見るラッパーに `aria-live="polite"`
- カルーセルのキーボード操作（ArrowLeft / ArrowRight / Home / End）
- `prefers-reduced-motion` で smooth scroll / transition を無効化

#### デザイン / レスポンシブ
- 18 個の CSS カスタムプロパティ（配色 / 余白 / 角丸 / 行数 / スクロールオフセット）
- `prefers-color-scheme: dark` でダークモード自動対応（`kstls-no-dark` で opt-out 可）
- 900px / 640px / 420px のブレークポイントで自動列調整
- カルーセルの `scroll-snap-type: x mandatory` と端到達検知 disabled

#### パフォーマンス / SEO
- 初回バッチ画像の `loading="eager"` + `fetchpriority="high"`（LCP 改善）
- 後続画像の `loading="lazy"` + `decoding="async"`
- アセットの `filemtime()` ベース cache busting
- 本文にショートコード検出時に `wp_head` で先行 enqueue（FOUC 防止）
- transient による API レスポンスキャッシュ（デフォルト 3600 秒、属性で個別指定可）
- サムネイル選択は `maxres` → `standard` → `high` → `medium` → `default` の優先順位

#### その他
- `uninstall.php`: オプション + transient の完全削除（マルチサイト対応）
- マニュアル `docs/` 一式（HTML 7 ページ + スクリーンショット 14 枚 + メインビジュアル + 図解 2 枚）

[1.0.3]: https://github.com/TsuyoshiKashiwazaki/wp-plugin-kashiwazaki-seo-tubelist-shortcode/releases/tag/v1.0.3
[1.0.2]: https://github.com/TsuyoshiKashiwazaki/wp-plugin-kashiwazaki-seo-tubelist-shortcode/releases/tag/v1.0.2
[1.0.1]: https://github.com/TsuyoshiKashiwazaki/wp-plugin-kashiwazaki-seo-tubelist-shortcode/releases/tag/v1.0.1
[1.0.0]: https://github.com/TsuyoshiKashiwazaki/wp-plugin-kashiwazaki-seo-tubelist-shortcode/releases/tag/v1.0.0
