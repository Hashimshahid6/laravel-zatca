# Contributing

Thanks for helping. Bug reports, spec corrections and pull requests are welcome.

## Before you start
- Open an issue first for anything larger than a small fix, so we agree on the approach.
- For ZATCA behaviour, link the section of ZATCA's official technical specification your change follows. Invoices must match the spec, not guesses.

## Setup
```bash
git clone https://github.com/Hashimshahid6/laravel-zatca.git
cd laravel-zatca
composer install
vendor/bin/phpunit --testsuite core
```

## Pull request checklist
- [ ] Tests added or updated, and `vendor/bin/phpunit --testsuite core` passes
- [ ] `vendor/bin/phpstan analyse` passes (needs `orchestra/testbench`, see CI)
- [ ] Public behaviour changes are described in `CHANGELOG.md` under "Unreleased"
- [ ] PHP 8.1 compatible, with `declare(strict_types=1)`

## Security
Do not report vulnerabilities in public issues. See [SECURITY.md](SECURITY.md).
