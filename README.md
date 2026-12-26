# Keepslip

[![Tests](https://github.com/mustarishafiq/keepslip/actions/workflows/tests.yml/badge.svg)](https://github.com/mustarishafiq/keepslip/actions/workflows/tests.yml)

> Snap a receipt. Find it later. Get reminded before the warranty ends.

Send a photo of a receipt to your own Telegram bot. Keepslip keeps the photo, reads the shop, total and date, and asks you to check them before saving. Later, find it on a web page made for phones, tablets and computers.

![Keepslip on a computer and a phone: warranties that end soon, a receipt waiting for its date, and tax receipts](docs/images/cover.jpg)

<p>
  <a href="https://ko-fi.com/mustarishafiq"><img src="docs/images/ko-fi.png" alt="Support on Ko-fi" width="160"></a>
  <a href="https://buymeacoffee.com/mustarishafiq"><img src="docs/images/buy-me-a-coffee.png" alt="Buy me a coffee" width="160"></a>
</p>

**Status: early.** Everything below works, but it is new. Keep your paper receipts for now.

## Look around first

With [Docker](https://docs.docker.com/get-docker/), this opens a demo full of invented receipts. It needs no bot, key or password.

```sh
git clone https://github.com/mustarishafiq/keepslip && cd keepslip
docker compose -f compose.demo.yaml up --build
```

Open <http://localhost:8088>. Press **Add receipt**, then **Use a sample photo**. The demo shows what a real model answered for that photo, so it works offline. To remove it, press Ctrl+C and run `docker compose -f compose.demo.yaml down`.

## What it does today

- Keeps the original photo first, then reads it. If reading fails, the photo is safe and you can try again or type the details.
- Never saves a guess. You press **Save receipt** or **Fix something**.
- Asks when a date is unclear: `03/04/2026` can be 3 April or 4 March.
- Points out a receipt you already saved.
- Reminds you in Telegram 30 days and 7 days before a warranty ends, at an hour you choose.
- Finds a receipt by its shop or by anything printed on it, and shows what is still under warranty.
- Collects receipts for tax: suggests which ones may count, applies the limits, and puts the list and photos in one ZIP file. Malaysia 2026 is included, and [adding a country](docs/tax-packs.md) takes one file.
- Handles any currency, and never mixes them.
- Reads receipts in many languages. In [our test](docs/reading-test.md), date, currency and total were right or flagged on all 24 invented receipts from 21 countries.

| Find it | Check it | Claim it |
|---|---|---|
| ![List of receipts on a phone](docs/images/receipts.jpg) | ![A receipt that was just read, with its photo](docs/images/check.jpg) | ![Tax page on a phone](docs/images/tax.jpg) |

## Run it

In the `keepslip` folder:

```sh
docker compose up -d --build
```

Open <http://localhost:8080> and choose a password. The page then takes you through three steps:

1. **Connect a bot.** Make one with [@BotFather](https://t.me/BotFather) and paste its reply.
2. **Add an [OpenRouter](https://openrouter.ai) key** with a spending limit. Reading a receipt cost about $0.01 to $0.02 in [our test](docs/reading-test.md).
3. **Link your Telegram** by scanning a code. You can invite other people the same way.

Then send the bot a photo of a receipt, or add one on the page. There are no settings files to edit.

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
- Each photo goes to OpenRouter to be read. One sent to the bot also passes through Telegram. OpenRouter is asked to use only providers that do not keep or train on it.
- The bot token and OpenRouter key are stored encrypted and never shown again.
- Only people you invite can use the bot, and each person sees only their own receipts. The web page shows the receipts of the first person who linked Telegram; the others use the bot, so tax packs are only for that first person.
- Deleting a receipt deletes its photo from your machine. A copy in your Telegram chat stays until you delete it there.

## How it works

| Part | Job |
|---|---|
| Web page | Finding, adding and correcting receipts, and settings |
| `keepslip:bot` | Listens to Telegram, stores the photo, handles buttons and answers |
| `queue:work` | Reads photos in the background and tries again after a passing fault |
| `schedule:work` | Sends the reminders. One missed while the computer was off is sent when it is back |
| PostgreSQL | Receipts, and the queue |
| [`src/`](src) | Turns what the model read into dates and amounts. Plain code, so the same text always gives the same answer |

Each file in [`tax/`](tax) holds what one country lets you claim for one year. See [how to add one](docs/tax-packs.md).

To use another AI provider, write a class that implements [`ReceiptReader`](src/ReceiptReader.php).

## Develop

Needs PHP 8.3 with `pdo_pgsql`, `pcntl` and `zip`, Node 22, and PostgreSQL databases named `keepslip` and `keepslip_test`.

```sh
composer install
cp .env.example .env   # set DB_USERNAME and DB_PASSWORD
npm ci && npm run build
composer test
php artisan keepslip:install && php artisan serve
```

In three more terminals, run the bot, the reader and the reminders:

```sh
php artisan keepslip:bot
php artisan queue:work --timeout=150
php artisan schedule:work
```

## Help out

Try the demo, add your country's [tax pack](docs/tax-packs.md), or tell us about a receipt that is read wrongly. See [CONTRIBUTING.md](CONTRIBUTING.md).

## Support Keepslip

Keepslip is free and has no ads. If it saved you a warranty claim, a coffee helps keep it going.

<p>
  <a href="https://ko-fi.com/mustarishafiq"><img src="docs/images/ko-fi.png" alt="Support on Ko-fi" width="160"></a>
  <a href="https://buymeacoffee.com/mustarishafiq"><img src="docs/images/buy-me-a-coffee.png" alt="Buy me a coffee" width="160"></a>
</p>

## License

Copyright (C) 2026 Mustari Shafiq. Licensed under the [GNU AGPL v3.0](LICENSE): if you change Keepslip and let others use it over a network, you must offer them your source code.
