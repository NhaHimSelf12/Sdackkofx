# SdachKoFX — Institutional Forex & XAUUSD Trading Management System

**SdachKoFX** is a Laravel 12 trading intelligence, market analysis, journaling, and EA automation platform focused on institutional price action concepts (**SMC**, **ICT**, and **MSNR**) across Gold (`XAUUSD`), major Forex pairs, Crypto, and Indices.

## Core Features

- **Institutional Signal Engine (`SMC` · `ICT` · `MSNR`)**:
  - Selective Two-Mode analysis: **NOW** (immediate zone entry when price is currently reacting inside an active Order Block / FVG / Key S&R level) and **LIMIT** (pre-analyzed limit setups waiting for price to reach institutional POIs).
  - HTF trend confluence and anti-contradiction filtering so markets don't emit conflicting simultaneous Buy/Sell signals.
  - Live signal tracking (`forex:track-signals`) with Entry, TP1, TP2, Full TP (`won`), and SL (`lost`) updates plus Telegram alerts.
- **Gemini 4 Neon Chart & Breaking News Vision Analyzer**:
  - Upload, drag-and-drop, or paste (`Ctrl+V`) any screenshot directly on the Signals page — TradingView/MT5 charts, breaking economic news (NFP, CPI, FOMC, Forex Factory), or any image.
  - Powered by `gemini-4-neon` (with automatic live Gemini vision fallback), delivering BUY/SELL decisions, Entry/SL/TP1/TP2/TP3 plans, Khmer + English Entry Reasons, and persisted analysis history in Neon PostgreSQL.
- **Live Market News & Forex Factory Calendar**:
  - Daily XAUUSD & USD news aggregation with **Forex Factory** weekly economic calendar integration (`High` / `Medium` / `Low` impact events).
  - Sentiment tagging (`bullish` / `bearish` / `neutral`) and Khmer (`km`) translation support with automatic rate-limit resilience.
- **Trading Terminal, Journal & Risk Calculator**:
  - Live multi-timeframe chart terminal, AI market analysis (Gemini / OpenAI with deterministic fallback), and watchlist pinning.
  - Full Trade Journal CRUD with automatic R-multiple calculation, execution scoring, and 1-click **`+ Plan`** import from Signals.
  - Contract-accurate Risk & Position Size Calculator (`EURUSD`, JPY pairs, `XAUUSD` 100 oz, `XAGUSD` 5,000 oz, Crypto, Indices).
- **EA Bot Engine & Admin Control Center**:
  - Configurable automated strategy bot engine (`forex:ea-run`), Public Strategies / Lessons library with image upload, role-based access control, user search, and live system telemetry.
  - Synchronized Dark/Light mode (`SdachKoFX`), Email/Password + Google OAuth + Forgot/Reset Password, and custom branded error pages (`403`, `404`, `500`).

---

## Local Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Optional frontend build (Vite / Tailwind — script named `vite:build` so Vercel PHP deployment does not expect a static `dist/` folder):

```bash
npm run dev
# or for local Vite build:
npm run vite:build
```

---

## Environment Variables

| Variable | Description |
| :--- | :--- |
| `APP_NAME` | Application brand name (`SdachKoFX`) |
| `DB_CONNECTION` / `DB_URL` | `sqlite`, `mysql`, or `pgsql` (e.g., Neon PostgreSQL) |
| `TWELVEDATA_API_KEY` | Live market candles via Twelve Data (falls back to public feeds if omitted) |
| `GEMINI_API_KEY` / `GEMINI_MODEL` / `GEMINI_VISION_MODEL` | Primary AI & Multimodal Vision provider (`gemini-4-neon` with automatic fallback) |
| `OPENAI_API_KEY` / `OPENAI_MODEL` | Secondary AI analysis provider (`gpt-4o-mini`) |
| `NEWSAPI_KEY` | Optional extra financial news source alongside Forex Factory & RSS feeds |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` / `GOOGLE_REDIRECT_URI` | Google OAuth sign-in |
| `TELEGRAM_BOT_TOKEN` / `TELEGRAM_CHAT_ID` | Telegram alerts for live XAUUSD signal tracking |
| `IMGBB_API_KEY` | Image hosting for Public Strategies & Lessons uploads |
| `CRON_SECRET` | Shared secret token required for `/api/cron/*` endpoints |
| `MAIL_MAILER` / `MAIL_*` | SMTP/mail settings for password reset emails |

---

## Artisan Commands & External Cron Endpoints

For serverless deployments (such as Vercel + Neon PostgreSQL), configure an external cron service to call the secured endpoints with header `X-Cron-Secret: <CRON_SECRET>` (or `?token=<CRON_SECRET>`):

| Endpoint | Artisan Command | Purpose |
| :--- | :--- | :--- |
| `GET /api/cron/scan?symbol=XAUUSD` | `php artisan forex:scan` | Scan markets (`XAUUSD`, specific symbol, or `ALL`) for SMC / ICT / MSNR setups |
| `GET /api/cron/track` | `php artisan forex:track-signals` | Track active signals against live prices (`won` / `lost` + Telegram alerts) |
| `GET /api/cron/ea-run` | `php artisan forex:ea-run` | Run active EA Bot instances |

---

## Running Tests

```bash
php vendor/phpunit/phpunit/phpunit
```

The test suite uses an in-memory SQLite database (`phpunit.xml`) and covers strategy signal generation (`SMC` / `ICT` / `MSNR`), Risk Calculator math, auth/password-reset flows, Admin security & self-demotion guards, Trade Journal CRUD, live signal tracking, and Forex Factory / XAUUSD news refresh.
