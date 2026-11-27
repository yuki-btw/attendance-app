# 勤怠管理アプリ（attendance-app）

一般ユーザーが出勤・休憩・退勤を打刻し、勤怠の修正を申請できる勤怠管理アプリです。
管理者はスタッフ全員の勤怠を日別・スタッフ別に確認し、勤怠の直接修正や修正申請の承認ができます。

## 主な機能

- 一般ユーザー：会員登録／ログイン／打刻（出勤・休憩入・休憩戻・退勤）／月別勤怠一覧／勤怠詳細と修正申請／申請一覧
- 管理者：ログイン／日次勤怠一覧／勤怠詳細と直接修正／スタッフ一覧／スタッフ別月次勤怠一覧／修正申請の一覧と承認
- ★応用：メール認証（Mailpit）／スタッフ別勤怠の CSV 出力／マイ勤怠レポート（/attendance/report）／公開 API（Sanctum 認証）

## 使用技術

| 項目 | バージョン |
|---|---|
| PHP | 8.2 |
| Laravel | 10.x |
| MySQL | 8.4 |
| Laravel Fortify | 1.x（認証・メール認証） |
| Laravel Sanctum | 3.x（公開 API の認証。Laravel 10 標準） |
| Laravel Sail | Docker 開発環境 |
| Mailpit | メール確認 |
| phpMyAdmin | DB 確認 |
| Vite | フロントエンドのビルド（手書き CSS） |

## 環境構築

Docker（Docker Desktop など）が使える環境で、以下を順に実行してください。

```bash
# 1. リポジトリをクローン
git clone https://github.com/yuki-btw/attendance-app.git
cd attendance-app

# 2. Composer パッケージをインストール（Docker で実行）
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" -w /var/www/html \
  -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
  laravelsail/php82-composer:latest \
  composer install

# 3. 環境変数ファイルを作成
cp .env.example .env

# 4. コンテナを起動
./vendor/bin/sail up -d

# 5. アプリケーションキーを生成
./vendor/bin/sail artisan key:generate

# 6. マイグレーションと初期データの投入
./vendor/bin/sail artisan migrate --seed

# 7. フロントエンド
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

- Apple Silicon（M1〜M4 など）の場合は、compose.yaml の mysql に `platform: 'linux/amd64'` を追記してください。
- エイリアスを設定すると `sail` だけで実行できます：`alias sail='[ -f sail ] && bash sail || bash vendor/bin/sail'`
- `.env` の DB・メール設定は `.env.example` の値（`DB_HOST=mysql` / `DB_DATABASE=laravel` / `DB_USERNAME=sail` / `DB_PASSWORD=password`、`MAIL_HOST=mailpit` / `MAIL_PORT=1025`）のままで動きます。

### テストの実行

```bash
./vendor/bin/sail artisan test
```

テストは MySQL の `testing` データベースを使います（Sail の MySQL コンテナ初回起動時に自動で作成されます）。

## ログイン情報（シーダーで作成）

| 種別 | メールアドレス | パスワード | ログイン画面 |
|---|---|---|---|
| 一般ユーザー | user1@example.com | password | http://localhost/login |
| 一般ユーザー | user2@example.com | password | http://localhost/login |
| 管理者 | user3@example.com | password | http://localhost/admin/login |

- 一般ユーザーは `/login`、管理者は `/admin/login` からのみログインできます。
- シーダーのユーザーはメール認証済みです。自分で会員登録したユーザーは、Mailpit に届くメールで認証するまで打刻画面に入れません。
- user1 には過去 6 か月分の勤怠データ（休憩付き）、user2・user3 には直近 3 か月分の勤怠データが入っています。

## URL

| 用途 | URL |
|---|---|
| アプリ（一般ユーザー） | http://localhost/ |
| アプリ（管理者ログイン） | http://localhost/admin/login |
| phpMyAdmin | http://localhost:8080 |
| Mailpit | http://localhost:8025 |


## 公開 API（★）

ベース URL：`http://localhost/api/v1`（常に JSON を返します）

| メソッド | パス | 認証 | 内容 | 成功時 |
|---|---|---|---|---|
| GET | /attendance-records | 不要 | 勤怠一覧（`user_id`・`date`・`month`・`page`・`per_page`（既定 20・最大 100）） | 200 |
| GET | /attendance-records/{attendanceRecord} | 不要 | 勤怠詳細（ユーザー・休憩・修正申請を含む） | 200 |
| POST | /attendance-records | 必要 | 認証ユーザーの勤怠を登録 | 201 |
| PUT / PATCH | /attendance-records/{attendanceRecord} | 必要（本人または管理者） | 勤怠を部分更新 | 200 |
| DELETE | /attendance-records/{attendanceRecord} | 必要（本人または管理者） | 勤怠を削除 | 204 |

エラー応答：存在しない ID は 404 `{"error": "勤怠情報が見つかりませんでした。"}`、他人の勤怠の更新・削除は 403 `{"error": "この操作を実行する権限がありません。"}`、未認証は 401 `{"message": "Unauthenticated."}`、入力不正は 422（`errors` に日本語メッセージ）。

書き込み系は Sanctum のトークンが必要です。トークンは次のように発行し、`Authorization: Bearer <トークン>` ヘッダーで送ります。

```bash
./vendor/bin/sail artisan tinker --execute="echo App\Models\User::where('email', 'user1@example.com')->first()->createToken('api')->plainTextToken;"

curl -X POST http://localhost/api/v1/attendance-records \
  -H "Authorization: Bearer <トークン>" -H "Accept: application/json" \
  -d "date=2026-12-01" -d "clock_in=09:00:00" -d "clock_out=18:00:00"
```

## その他の応用機能（★）

| 機能 | URL | 内容 |
|---|---|---|
| メール認証 | /email/verify | 会員登録後・未認証ログイン時に表示。「認証メールを再送する」で再送。メールは Mailpit で確認 |
| マイ勤怠レポート | /attendance/report | 過去 6 か月の総労働・総残業・平均、月次推移、今月の遅刻・早退・長時間労働（一般ユーザー） |
| CSV 出力 | POST /export | スタッフ別勤怠一覧の「CSV出力」。BOM 付き UTF-8、列は 日付・出勤・退勤・休憩・合計 |

user1 のレポート期待値：総労働 744 時間／総残業 10 時間／平均 8 時間 5 分／今月の遅刻 2 回・早退 1 回・長時間労働 1 日。

## ER 図

```mermaid
erDiagram
    users ||--o{ attendance_records : "1人が複数の勤怠を持つ"
    users ||--o{ personal_access_tokens : "1人が複数のAPIトークンを持つ（tokenable）"
    users ||--o{ applications : "1人が複数の修正申請を持つ"
    attendance_records ||--o{ breaks : "1件の勤怠が複数の休憩を持つ"
    attendance_records ||--o{ applications : "1件の勤怠が複数の修正申請を持つ"
    applications ||--o{ proposal_breaks : "1件の申請が複数の申請休憩を持つ"

    users {
        unsigned_bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        boolean admin_status
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }

    attendance_records {
        unsigned_bigint id PK
        unsigned_bigint user_id FK
        date date "user_id と組み合わせて UNIQUE"
        time clock_in
        time clock_out
        time total_break_time
        time total_time
        varchar comment
        timestamp created_at
        timestamp updated_at
    }

    breaks {
        unsigned_bigint id PK
        unsigned_bigint attendance_record_id FK
        time break_in
        time break_out
        timestamp created_at
        timestamp updated_at
    }

    applications {
        unsigned_bigint id PK
        unsigned_bigint user_id FK
        unsigned_bigint attendance_record_id FK
        varchar approval_status "承認待ち / 承認済み"
        date application_date
        date new_date
        time new_clock_in
        time new_clock_out
        varchar comment
        timestamp created_at
        timestamp updated_at
    }

    proposal_breaks {
        unsigned_bigint id PK
        unsigned_bigint application_id FK
        time break_in
        time break_out
        timestamp created_at
        timestamp updated_at
    }

    personal_access_tokens {
        unsigned_bigint id PK
        varchar tokenable_type "morphs（users を指す）"
        unsigned_bigint tokenable_id
        varchar name
        varchar token UK "64文字"
        text abilities
        timestamp last_used_at
        timestamp expires_at
        timestamp created_at
        timestamp updated_at
    }
```
