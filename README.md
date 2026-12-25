# Keepslip

> Snap a receipt. Find it later. Get reminded before the warranty ends.

Send a photo of a receipt to your own Telegram bot. Keepslip keeps the photo, reads the shop, total and date, and asks you to check them before saving.

**Status: early.** Capturing receipts works. The web app for finding them, and the warranty reminders, come next.

## What it does today

- Keeps the original photo first, then reads it. If reading fails, the photo is safe and you can try again or type the details.
- Never saves a guess. You press **Save receipt** or **Fix something**.
- Asks when a date is unclear: `03/04/2026` can be 3 April or 4 March.
- Points out a receipt you already saved.
- Records when the warranty ends.
- Handles any currency, and never mixes them.

## Run it

You need [Docker](https://docs.docker.com/get-docker/), a Telegram bot token from [@BotFather](https://t.me/BotFather), and an [OpenRouter](https://openrouter.ai) key with a spending limit. Reading a receipt cost about $0.01 to $0.02 in [our test](docs/reading-test.md).

```sh
git clone https://github.com/mustarishafiq/keepslip && cd keepslip
cp .env.example .env
```

1. In `.env`, fill in `TELEGRAM_BOT_TOKEN`, `OPENROUTER_API_KEY` and `DB_PASSWORD` (any long password).
2. Run `docker compose up -d --build`.
3. Send your bot a message. It replies with your Telegram ID.
4. Put that ID in `TELEGRAM_ALLOWED_IDS` and run `docker compose up -d` again.
5. Send a photo of a receipt.

The bot asks Telegram for messages, so it works at home without a domain or open ports. If something is wrong, look at `docker compose logs bot worker`.

## Your data

- Photos and details stay on your machine, in the `photos` and `db` Docker volumes. Back up both.
- Each photo passes through Telegram, and goes to OpenRouter to be read. OpenRouter is asked to use only providers that do not keep or train on it.
- Only the Telegram IDs you list can use the bot, and each person sees only their own receipts.
- Deleting a receipt deletes its photo from your machine. The copy in your Telegram chat stays until you delete it there.

## How it works

| Part | Job |
|---|---|
| `keepslip:bot` | Listens to Telegram, stores the photo, handles buttons and answers |
| `queue:work` | Reads photos in the background and tries again after a passing fault |
| PostgreSQL | Receipts, and the queue |
| [`src/`](src) | Turns what the model read into dates and amounts. Plain code, so the same text always gives the same answer |

To use another AI provider, write a class that implements [`ReceiptReader`](src/ReceiptReader.php).

## Develop

Needs PHP 8.3 with `pdo_pgsql` and `pcntl`, and a PostgreSQL database named `keepslip_test`.

```sh
composer install
cp .env.example .env   # set DB_USERNAME and DB_PASSWORD
composer test
```

## License

Copyright (C) 2026 Mustari Shafiq. Licensed under the [GNU AGPL v3.0](LICENSE): if you change Keepslip and let others use it over a network, you must offer them your source code.
