# WP Agent Access

**Author:** [Moein Mollaee](https://moeinmollaee.com)  
**License:** GPL-2.0-or-later  
**Requires:** WordPress 5.8+, PHP 7.4+

Secure remote access for AI agents (and tools) to a WordPress site: files, database, options, and site internals — authenticated with a rotatable API key from wp-admin.

---

## English

### What it does

After you install the plugin, WordPress exposes a protected REST API under:

`https://YOUR-SITE/wp-json/wp-agent-access/v1/`

You generate (or rotate) an API key in **Settings → WP Agent Access**, then give that key to an AI assistant so it can inspect and change the site safely through authenticated requests.

### Language (admin UI)

- If the **logged-in user’s language** in the dashboard is Persian (`fa*`), the plugin UI is Persian.
- For any other user language, the UI is English.

### Install

1. Download the plugin folder `wp-agent-access/` (or a release ZIP whose root is that folder).
2. In WordPress: **Plugins → Add New → Upload Plugin** → activate.
3. Open **Settings → WP Agent Access**.
4. Copy the API key (or click **Rotate API key** to create a new one).
5. Keep **Enable remote API access** on only while you need the agent.

### Quick usage

Send the key on every request, preferably as a header:

```http
GET /wp-json/wp-agent-access/v1/ping
X-Agent-Key: YOUR_KEY
```

Other accepted auth methods:

- `X-Secret-Key: YOUR_KEY`
- `Authorization: Bearer YOUR_KEY`
- `?key=YOUR_KEY` (less preferred — key may appear in logs)

Useful endpoints (all require the key):

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/ping` | Connection test |
| GET | `/wp` | Site / paths / env report |
| GET | `/list?path=wp-content` | List directory |
| GET | `/read?path=...` | Read file |
| POST | `/write` | Write file (`path`, `content` or `content_b64`) |
| POST | `/upload` | Upload file |
| GET | `/db` | DB info |
| GET | `/db/tables` | List tables |
| POST | `/db/query` | Run SQL (`sql`, optional `allow_write=1`) |
| GET/POST | `/option` | Get / update WP options |

### Security

- Treat the API key like a password. Rotate it after sharing.
- Disable the API when you are not using an agent.
- Do not commit real keys, site URLs with keys, or hosting credentials to Git.
- This plugin is powerful (files + DB). Use only on sites you control.

### Prompt for AI assistants (English)

Copy, fill in, and paste to your AI:

```text
I installed the WordPress plugin "WP Agent Access" on my site.

Site URL: https://YOUR-SITE.COM
API key: YOUR_KEY_HERE

Connect using the REST API base:
https://YOUR-SITE.COM/wp-json/wp-agent-access/v1/

Authenticate every request with header:
X-Agent-Key: YOUR_KEY_HERE

First call GET /ping and confirm ok:true.
Then help me with WordPress tasks using the available endpoints (files, database, options, /wp report).
Do not rotate or disable the key unless I ask.
Do not print the full API key in replies unless I ask.
```

---

## فارسی

### این افزونه چه می‌کند؟

بعد از نصب، یک REST API محافظت‌شده روی سایت فعال می‌شود:

`https://YOUR-SITE/wp-json/wp-agent-access/v1/`

از مسیر **تنظیمات ← WP Agent Access** کلید API می‌سازی (یا عوض می‌کنی) و آن را به دستیار هوش مصنوعی می‌دهی تا از طریق درخواست‌های احرازهویت‌شده بتواند سایت را بررسی و اصلاح کند.

### زبان پیشخوان

- اگر **زبان کاربر لاگین‌شده** در پیشخوان فارسی باشد (`fa*`)، رابط افزونه فارسی است.
- برای هر زبان دیگر کاربر، رابط انگلیسی نمایش داده می‌شود.

### نصب

1. پوشهٔ `wp-agent-access/` (یا ZIP انتشار که ریشهٔ آن همین پوشه است) را آپلود کن.
2. در وردپرس: **افزونه‌ها ← افزودن ← بارگذاری افزونه** → فعال‌سازی.
3. برو به **تنظیمات ← WP Agent Access**.
4. کلید API را کپی کن (یا با **تعویض کلید API** کلید جدید بساز).
5. گزینهٔ **فعال‌سازی دسترسی API از راه دور** را فقط وقتی لازم است روشن بگذار.

### استفاده سریع

کلید را در هر درخواست بفرست؛ ترجیحاً با هدر:

```http
GET /wp-json/wp-agent-access/v1/ping
X-Agent-Key: YOUR_KEY
```

روش‌های دیگر:

- `X-Secret-Key: YOUR_KEY`
- `Authorization: Bearer YOUR_KEY`
- `?key=YOUR_KEY` (کمتر توصیه‌شده)

### امنیت

- کلید را مثل رمز عبور نگه دار و بعد از اشتراک‌گذاری عوض کن.
- وقتی به عامل نیاز نداری API را خاموش کن.
- کلید واقعی، آدرس+کلید، یا اطلاعات هاست را در گیت کامیت نکن.
- این افزونه دسترسی قوی دارد؛ فقط روی سایت‌هایی که کنترل می‌کنی استفاده کن.

### پرامپت برای هوش مصنوعی (فارسی)

این متن را پر کن و برای دستیار بفرست:

```text
افزونه وردپرس «WP Agent Access» را روی سایتم نصب کردم.

آدرس سایت: https://YOUR-SITE.COM
کلید API: YOUR_KEY_HERE

از این REST base استفاده کن:
https://YOUR-SITE.COM/wp-json/wp-agent-access/v1/

در هر درخواست این هدر را بفرست:
X-Agent-Key: YOUR_KEY_HERE

اول GET /ping بزن و تأیید کن که ok:true است.
بعد با endpointهای موجود (فایل، دیتابیس، option، گزارش /wp) کارهای وردپرسی‌ام را انجام بده.
کلید را عوض یا غیرفعال نکن مگر خودم بگویم.
کلید کامل را در پاسخ‌ها چاپ نکن مگر خودم بخواهم.
```

---

## Repository layout

```text
wp-agent-access/          # installable WordPress plugin
  wp-agent-access.php
  includes/
  languages/              # fa_IR + pot
  assets/
tools/                    # local build helpers (po→mo)
build-release.ps1         # builds installable ZIP with forward-slash paths
LICENSE
README.md
```

## Build a release ZIP (Windows)

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\build-release.ps1
```

Output goes to `releases/` (ignored by git).

## Author

**Moein Mollaee** — [moeinmollaee.com](https://moeinmollaee.com)
