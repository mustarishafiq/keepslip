# How well can AI models read receipts?

Measured before building the app, to decide whether it was worth building.

## Result

30 Malaysian receipts, read twice: as clean scans, and as copies made to look like tilted, faded, shadowed phone photos.

| Model | Condition | Read | Date | Currency | Total | Wrong but not flagged | Cost each | Time each |
|---|---|---|---|---|---|---|---|---|
| `google/gemini-4-hydrogen` | clean | 30/30 | 30 | 30 | 30 | 0 | $0.0112 | 7.4 s |
| | worn | 30/30 | 30 | 30 | 30 | 0 | $0.0152 | 11.5 s |
| `mistralai/mistral-5-flash` | clean | 30/30 | 30 | 30 | 30 | 0 | $0.0006 | 10.9 s |
| | worn | 29/30 | 28 | 29 | 29 | 1 | $0.0009 | 15.7 s |
| `qwen/qwen4-35b-a3b` | clean | 30/30 | 29 | 28 | 26 | 0 | $0.0004 | 4.4 s |
| | worn | 29/30 | 25 | 28 | 23 | 1 | $0.0004 | 6.3 s |

"Wrong but not flagged" covers date, currency and total. It is the number that matters most, because nobody is told to look. Measured on 25 December 2026, one run each. The Gemini rows use a question to the model that also asks for the registered company name. The other two were measured just before that was added. Later the same day the question gained the kind of item. Gemini then read the worn copies again: date, currency and total were still right on all 30, at $0.0130 each. The clean copies were not read again.

**Shop names:** the brand or the company matched the label for 26 of 30 receipts with Gemini. Some labels hold neither in full, such as `CT281 - TEALIVE SHELL KEPONG OTTOGO ENTERPRISE`.

### Outside Malaysia

24 invented receipts from 21 countries, in 12 languages and 5 scripts, read by `google/gemini-4-hydrogen` on 25 December 2026, one run each. They are in [`demo/receipts`](../demo/receipts).

| Condition | Read | Date | Currency | Total | Wrong but not flagged | Cost each | Time each |
|---|---|---|---|---|---|---|---|
| clean | 24/24 | 23 | 24 | 24 | 0 | $0.0091 | 5.4 s |
| worn | 24/24 | 23 | 24 | 24 | 0 | $0.0080 | 4.8 s |

- The missing date is meant to be missing. A Canadian receipt says `03/11/2026`, which can be 3 November or March 11, so Keepslip asks.
- At first the Thai date was also flagged, as being in the future: Thailand writes 2026 as 2569. The code now knows this. The table is after that change, scored on the same answers.
- One shop name differs from the label. The receipt has it in Arabic and in English, and the model gave the English one.

### Read this with care

- The 30 receipts in the first table are all Malaysian.
- The receipts from other countries are drawn by a script. They are tidier than real ones, so they test languages, dates and number formats, not photo quality. There is one or a few per country, which is too little to judge any country.
- The Malaysian receipts have been public since 2019, so models may have seen them in training.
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
bin/benchmark --set=world --model=google/gemini-4-hydrogen   # demo/receipts
```

Answers are saved in `data/runs`, so scoring again is free. A run stops once it has spent `--max-cost` (default $1).

### Test your own receipts

Put each photo (JPEG, PNG or WebP) in `data/mine` with a label of the same name, such as `shop.jpg` and `shop.json`:

```json
{ "merchant": "Shop name", "date": "2026-12-25", "currency": "MYR", "total": "10.60" }
```

Then run `bin/benchmark --set=mine --model=...`. `data/` is never committed. Photos go to OpenRouter, which is asked to use only providers that do not keep or train on them.

## Data

Sample receipts come from ICDAR 2019 SROIE, through [zzzDavid/ICDAR-2019-SROIE](https://github.com/zzzDavid/ICDAR-2019-SROIE). They are downloaded, not included here. The receipts in `demo/receipts` are invented and drawn by `demo/make.cjs`.
