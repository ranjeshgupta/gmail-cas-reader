# Gmail CAS Reader — POC

A PHP proof-of-concept that fetches **Consolidated Account Statement (CAS)** emails from Gmail, stores email metadata locally in a CSV file, and queues them into a **Redis list** for downstream processing.

Built for the VRO (Value Research Online) portfolio ingestion pipeline.

---

## What It Does

```
Gmail Inbox
    │  (OAuth2, read-only)
    ▼
EmailFetcher  ──filters by domain + subject──►  matched emails
    │
    ▼
Storage (CSV)  ──deduplicates by gmail_msg_id──►  storage/emails.csv
    │
    ▼
Redis Queue  (portfolio:cas:queue)  ──►  downstream processor
```

1. User authorizes read-only Gmail access via OAuth2.
2. "Fetch Emails" queries Gmail using configurable domain/subject filters.
3. New emails are deduplicated and saved to a local CSV file.
4. Each new email is automatically pushed (as JSON) to a Redis list.
5. Already-seen emails are skipped (idempotent fetches).

---

## CAS Sources Detected

| Source | Matched by |
|---|---|
| **CAMS** | `camsonline` in sender |
| **KFinTech** | `kfintech` or `karvy` in sender |
| **NSDL** | `nsdl` in sender |
| **CDSL** | `cdsl` in sender |
| **BSE_STAR_MF** | `bsestarmf` in sender |

---

## Tech Stack

| Layer | Technology |
|---|---|
| Language | PHP ≥ 7.4 |
| Gmail API | `google/apiclient ^2.15` |
| Redis client | `predis/predis ^2.2` |
| Config | `vlucas/phpdotenv ^5.6` |
| HTTP server | PHP built-in / Apache / Nginx |
| Storage | Flat CSV file (`storage/emails.csv`) |
| Queue | Redis list |

---

## Project Structure

```
gmail-cas-reader/
├── src/
│   ├── bootstrap.php       # Autoload, dotenv, timezone (Asia/Kolkata)
│   ├── GmailAuth.php       # OAuth2 client — multi-account token management
│   ├── EmailFetcher.php    # Gmail search, message parsing, source detection
│   ├── Storage.php         # CSV persistence + Redis queue push/repush
│   └── AuthException.php   # Custom auth exception
├── public/
│   └── index.php           # Web dashboard (account login → fetch → table view)
├── oauth/
│   ├── setup.php           # OAuth setup wizard (one-time)
│   └── callback.php        # OAuth redirect handler
├── api/
│   ├── fetch.php           # POST — trigger Gmail fetch + Redis push
│   └── push.php            # POST — manually push email(s) to Redis
├── storage/
│   ├── emails.csv          # Email metadata store (auto-created)
│   └── tokens/             # Per-account OAuth tokens ({email}.json)
├── .env.example
└── composer.json
```

---

## Setup

### 1. Install dependencies

```bash
composer install
```

### 2. Configure environment

```bash
cp .env.example .env
```

Edit `.env`:

```env
APP_URL=http://localhost:8080
APP_ENV=development

# From Google Cloud Console → APIs & Services → Credentials
GMAIL_CLIENT_ID=your_client_id
GMAIL_CLIENT_SECRET=your_client_secret
GMAIL_REFRESH_TOKEN=        # leave empty; set after OAuth

# Redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=
REDIS_DB=0
REDIS_QUEUE_KEY=portfolio:cas:queue

# Email filters (comma-separated)
FILTER_FROM_DOMAINS=camsonline.com,kfintech.com,nsdl.co.in,cdslindia.com,bsestarmf.com
FILTER_SUBJECTS="Consolidated Account Statement,CAS Statement,Account Statement,Portfolio Statement"
FETCH_DAYS_BACK=30
```

### 3. Google Cloud setup

1. Go to [console.cloud.google.com](https://console.cloud.google.com) → APIs & Services → Credentials
2. Create an **OAuth 2.0 Client ID** (Web Application type)
3. Add Authorized Redirect URI: `{APP_URL}/oauth/callback.php`
4. Enable the **Gmail API** for the project
5. Copy Client ID and Secret into `.env`

### 4. Start the server

```bash
php -S localhost:8080 -t public
```

Or configure Apache/Nginx to point the document root at `public/`.

---

## Usage

### Web Dashboard

1. Open `http://localhost:8080`
2. Enter your Gmail address and click **Continue**
3. Click **Authorize with Google** to complete OAuth (one-time per account)
4. Select a date range and click **Fetch Emails** to pull matching emails
5. Emails are automatically pushed to the Redis queue on fetch
6. Use **Push All Pending** or the per-row `↑` button to re-push if needed

### API Endpoints

All endpoints return JSON.

#### `POST /api/fetch.php`

Fetch emails from Gmail, store new ones in CSV, and auto-push to Redis.

```json
{ "account": "you@gmail.com", "days": 30 }
```

Response:
```json
{ "success": true, "new_count": 3, "skip_count": 10, "push_count": 3, "total": 13 }
```

#### `POST /api/push.php`

Push a single email by its CSV row ID:
```json
{ "id": 5 }
```

Push all un-pushed emails:
```json
{ "all_pending": true }
```

---

## Redis Queue Payload

Each message pushed to the Redis list is a JSON object:

```json
{
  "job_id":       "cas_64a1b2_unique",
  "gmail_msg_id": "1234abcd",
  "source":       "CAMS",
  "from":         "noreply@camsonline.com",
  "subject":      "Consolidated Account Statement - June 2025",
  "attachment":   "CAS_June2025.pdf",
  "size_bytes":   245760,
  "queued_at":    "2025-06-01T10:30:00+05:30"
}
```

The downstream processor should `BRPOP portfolio:cas:queue` (or `RPOP`) to consume jobs.

---

## CSV Schema

`storage/emails.csv` columns:

| Column | Description |
|---|---|
| `id` | Auto-increment row ID |
| `gmail_msg_id` | Gmail message ID (deduplication key) |
| `from_email` | Sender address |
| `subject` | Email subject |
| `email_date` | Email date header |
| `attachment_name` | First attachment filename |
| `attachment_size` | Attachment size in bytes |
| `mime_type` | Attachment MIME type |
| `source` | Detected source (CAMS, KFinTech, etc.) |
| `redis_pushed` | `0` = pending, `1` = pushed |
| `fetched_at` | Timestamp when fetched |

---

## Multi-Account Support

Multiple Gmail accounts can be authorized independently. Tokens are stored as `storage/tokens/{email}.json`. Pass the `account` field in API requests to target a specific authorized account.

---

## Limitations (POC)

- CSV storage is read-in-full on every write — not suitable for large volumes.
- No authentication on the web UI or API endpoints.
- Attachment content is not downloaded; only metadata is stored.
- Timezone is hardcoded to `Asia/Kolkata`.
