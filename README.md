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

You need [Docker](https://docs.docker.com/get-docker/) with Compose.

```sh
git clone https://github.com/mustarishafiq/keepslip && cd keepslip
docker compose up -d --build
```

Open <http://localhost:8080> and choose a password. The page then takes you through three steps:

1. **Connect a bot.** Make one with [@BotFather](https://t.me/BotFather) and paste its reply.
2. **Add an [OpenRouter](https://openrouter.ai) key** with a spending limit. Reading a receipt cost about $0.01 to $0.02 in [our test](docs/reading-test.md).
3. **Link your Telegram** by scanning a code. You can invite other people the same way.

Then send the bot a photo of a receipt. There are no settings files to edit.

The bot asks Telegram for messages, so it works at home without a domain or open ports. If something is wrong, the page says what. For more, see `docker compose logs`.

### On a server, or from another device

The page only opens on the computer that runs it. To reach it from elsewhere, put a reverse proxy with HTTPS in front of port 8080. Choose the password first: whoever opens the page first gets to choose it.

To use another port, start with `KEEPSLIP_PORT=9000 docker compose up -d`.

### Update

```sh
git pull && docker compose up -d --build
```

## Your data

- Photos and details stay on your machine, in the `photos` and `db` Docker volumes. Back up both together: the key that decrypts your settings is in `photos`.
- Each photo passes through Telegram, and goes to OpenRouter to be read. OpenRouter is asked to use only providers that do not keep or train on it.
- The bot token and OpenRouter key are stored encrypted and never shown again.
- Only people you invite can use the bot, and each person sees only their own receipts.
- Deleting a receipt deletes its photo from your machine. The copy in your Telegram chat stays until you delete it there.

## How it works

| Part | Job |
|---|---|
| Web page | Setup and settings |
| `keepslip:bot` | Listens to Telegram, stores the photo, handles buttons and answers |
| `queue:work` | Reads photos in the background and tries again after a passing fault |
| PostgreSQL | Receipts, and the queue |
| [`src/`](src) | Turns what the model read into dates and amounts. Plain code, so the same text always gives the same answer |

To use another AI provider, write a class that implements [`ReceiptReader`](src/ReceiptReader.php).

## Develop

Needs PHP 8.3 with `pdo_pgsql` and `pcntl`, Node 22, and PostgreSQL databases named `keepslip` and `keepslip_test`.

```sh
composer install
cp .env.example .env   # set DB_USERNAME and DB_PASSWORD
npm ci && npm run build
composer test
php artisan keepslip:install && php artisan serve
```

In two more terminals, run the bot and the reader:

```sh
php artisan keepslip:bot
php artisan queue:work --timeout=150
```

## License

Copyright (C) 2026 Mustari Shafiq. Licensed under the [GNU AGPL v3.0](LICENSE): if you change Keepslip and let others use it over a network, you must offer them your source code.
