# Tax packs

A tax pack is one file in [`tax/`](../tax): one country, one year. It says what people can claim from receipts, how much, and where that is written. Adding a country or a year needs no other code.

Keepslip uses the pack to suggest receipts, add up what the person chose, apply the limits, and make the download. The person always decides what counts.

## Add one

1. Copy [`tax/MY-2026.json`](../tax/MY-2026.json) to `tax/<country>-<year>.json`, using the two-letter ISO country code.
2. Fill it in from the tax office's own pages. News sites and calculators often show old figures.
3. Run `composer test`. It checks every file and says what is wrong.

## Fields

| Field | Meaning |
|---|---|
| `starts`, `ends` | The first and last day of buying that this pack covers. A tax year does not have to be a calendar year |
| `currency` | All limits, and the amounts people claim, are in this currency |
| `checked` | The day you compared the file with the sources |
| `keep` | How long receipts must be kept |
| `missing` | What people can claim that does not come from a receipt |
| `sources` | Official pages, each with a short name used by the parts |
| `reliefs` | Each has an `id`, a `name`, a `limit` in whole units of the currency, a picture (`art`, from [`Art.jsx`](../resources/js/Art.jsx)) and one or more `parts` |

A receipt belongs to a part. Each part has:

| Field | Meaning |
|---|---|
| `id` | Saved with each receipt, so never change it once the pack is in use |
| `name`, `covers` | In plain words, for someone who has never read the rules |
| `limit` | Only if it is lower than the limit of the relief |
| `excludes`, `condition` | Optional |
| `source` | The source that states the limit |
| `words` | A receipt line or shop with one of these whole words is suggested. Use the languages printed on receipts there |
| `except` | A line with one of these is not suggested, such as `shoes` for sports equipment |
| `kinds` | Kinds of item that are suggested even without a matching word |

Suggestions come from these words and not from an AI model, so they cost nothing and the page can say why it asks. A missed receipt can still be chosen by hand. Leave a word out if it would often be wrong.

## Not covered yet

- A receipt goes to one part. If it has things for two, choose the larger one and type its amount.
- Claims allowed once every few years are described, but earlier years are not checked.
- Keepslip does not work out tax. It only adds up receipts.

## Malaysia 2026

Checked on 25 December 2026 using text from LHDN's own documents as shown by a search engine, because the documents could not be opened directly. Two points where LHDN's documents differ:

- **Childcare:** the TP1 notes say children aged 12 or under; the specification for monthly deductions says 6. The pack follows the TP1 notes.
- **Food waste composter:** the TP1 notes say once every two years; Public Ruling 5/2026 says once every three. The pack follows the ruling.
