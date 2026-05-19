# Changelog

このプロジェクトに対するすべての注目すべき変更は、このファイルに記録されます。

形式は [Keep a Changelog](https://keepachangelog.com/ja/1.0.0/) に準拠し、バージョニングは [Semantic Versioning](https://semver.org/lang/ja/) に従います。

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
- 21 個の CSS カスタムプロパティ（配色 / 余白 / 角丸 / 行数 / スクロールオフセット）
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

[1.0.0]: https://github.com/TsuyoshiKashiwazaki/wp-plugin-kashiwazaki-seo-tubelist-shortcode/releases/tag/v1.0.0
