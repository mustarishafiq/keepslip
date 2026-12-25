# Keepslip

> Snap a receipt. Find it later. Get reminded before the warranty ends.

**Status: Phase 0.** Before building the app, this repo answers one question: can an AI model read receipts well enough?

## Result

30 Malaysian receipts, read twice: as clean scans, and as copies made to look like tilted, faded, shadowed phone photos.

| Model | Condition | Read | Date | Currency | Total | Wrong but not flagged | Cost each | Time each |
|---|---|---|---|---|---|---|---|---|
| `google/gemini-4-hydrogen` | clean | 30/30 | 30 | 30 | 30 | 0 | $0.0098 | 6.9 s |
| | worn | 30/30 | 30 | 30 | 30 | 0 | $0.0129 | 10.1 s |
| `mistralai/mistral-5-flash` | clean | 30/30 | 30 | 30 | 30 | 0 | $0.0006 | 10.9 s |
| | worn | 29/30 | 28 | 29 | 29 | 1 | $0.0009 | 15.7 s |
| `qwen/qwen4-35b-a3b` | clean | 30/30 | 29 | 28 | 26 | 0 | $0.0004 | 4.4 s |
| | worn | 29/30 | 25 | 28 | 23 | 1 | $0.0004 | 6.3 s |

"Wrong but not flagged" covers date, currency and total. It is the number that matters most, because nobody is told to look. Measured on 25 December 2026, one run each.

**Shop names** matched the label for 79% to 87% of receipts. Most misses are not reading errors: the receipt shows a brand (`DAISO JAPAN`) and the label has the company (`BAIFU (M) SDN BHD`).

### Read this with care

- Every receipt is Malaysian. Nothing here shows how well other countries or languages work.
- The receipts have been public since 2019, so models may have seen them in training.
- The worn copies are made by a script. Real crumpled receipts will differ.
- 30 receipts is a small sample.
- Three labels were corrected after checking the images, because they gave a figure other than the amount payable. They are listed in `bin/fetch-samples`.
- Two rules were added after a trial on two of these receipts: use the country's currency when none is printed, and ignore a symbol in front of an amount.

## How it decides

The model copies what is printed. Plain code decides what it means, so the same text always gives the same answer.

- `03/04/2026` is read by the receipt's country. If the country is unknown, it is flagged instead of guessed.
- Money is stored in the currency's smallest unit: none for JPY, two decimals for MYR, three for KWD.
- Missing fields, future dates, hard-to-read print and items that do not add up are flagged for a person.

## Run it

Needs PHP 8.3 and an [OpenRouter](https://openrouter.ai) key. `make-worn` also needs Python with Pillow.

```sh
composer install
composer test
bin/fetch-samples 30
bin/make-worn
export OPENROUTER_API_KEY=...
bin/benchmark --set=public --model=google/gemini-4-hydrogen
```

Answers are saved in `data/runs`, so scoring again is free. A run stops once it has spent `--max-cost` (default $1).

### Test your own receipts

Put each photo (JPEG, PNG or WebP) in `data/mine` with a label of the same name, such as `shop.jpg` and `shop.json`:

```json
{ "merchant": "Shop name", "date": "2026-12-25", "currency": "MYR", "total": "10.60" }
```

Then run `bin/benchmark --set=mine --model=...`. `data/` is never committed. Photos go to OpenRouter, which is asked to use only providers that do not keep or train on them.

## Data

Sample receipts come from ICDAR 2019 SROIE, through [zzzDavid/ICDAR-2019-SROIE](https://github.com/zzzDavid/ICDAR-2019-SROIE). They are downloaded, not included here.

## License

Copyright (C) 2026 Mustari Shafiq. Licensed under the [GNU AGPL v3.0](LICENSE): if you change Keepslip and let others use it over a network, you must offer them your source code.
