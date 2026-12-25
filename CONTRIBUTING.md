# Contributing

Thank you for helping. The most useful things right now, easiest first:

1. **Try it and say what went wrong.** Open an issue with what you did and what you expected.
2. **Add your country's tax pack.** It is one data file: see [docs/tax-packs.md](docs/tax-packs.md).
3. **Tell us about a receipt that is read wrongly.** Describe what is printed and what Keepslip made of it.

**Never share a real receipt.** Photos can show names, card digits and addresses, and an issue is public. Type the lines that matter instead, or make an invented receipt like those in [`demo/make.cjs`](demo/make.cjs).

## Changing the code

Follow [Develop](README.md#develop) in the README, then:

- Run `composer test` and `vendor/bin/pint` before you open a pull request. CI also starts the whole thing in Docker.
- Add a test for what you change. If you fix how a date or an amount is read, add the printed text to the list in `tests/Unit/KeepslipTest.php`.
- Check pages at 320, 390, 820 and 1440 pixels wide. Below 1080 pixels a dialog is a panel, not a window.
- Never edit an old migration. Add a new one.
- For anything large, open an issue first, so nobody does work that can't be merged.

## Two rules for features

- **Never save a guess.** If something is unclear, ask the person.
- **Never send more than needed.** Photos go only to the model that reads them, and there is no tracking.

By contributing, you agree that your work is licensed under the [GNU AGPL v3.0](LICENSE).
