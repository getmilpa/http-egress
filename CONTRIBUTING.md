# Contributing to Milpa HTTP Egress

Use PHP 8.3 or later, cURL and Xdebug for coverage.
Install the hooks with `git config core.hooksPath .githooks`.

```sh
composer install
vendor/bin/php-cs-fixer fix --dry-run --diff
vendor/bin/phpstan analyse
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-clover=build/clover.xml
php tools/coverage-floor.php build/clover.xml 98
php tools/validate-docblocks.php
php tools/verify-attribution.php
bash scripts/ci/run-gates.sh
```

Use the isolated loopback fixture for the raw transport and synthetic markers
for headers. Exercise both address families, mixed answers and each hop.
Keep names and examples independent of application domains.

Contributions are licensed under the [Apache License 2.0](LICENSE).
Copyright 2026 Rodrigo Vicente - TeamX Agency.
