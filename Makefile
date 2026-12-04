.PHONY: test php-lint php-test js-check js-test diff-check

PHP_FILES := $(shell git ls-files '*.php')
JS_FILES := $(shell git ls-files '*.js')

test: php-lint php-test js-check js-test diff-check

php-lint:
	@for f in $(PHP_FILES); do php -l "$$f" >/dev/null || exit 1; done
	@echo "php -l: OK"

php-test:
	php tests/logpath-test.php

js-check:
	@for f in $(JS_FILES); do node --check "$$f" || exit 1; done
	@echo "node --check: OK"

js-test:
	node tests/controlerrorlog-global-test.js

DIFF_BASE ?= $(shell git merge-base origin/master HEAD 2>/dev/null || echo HEAD)

diff-check:
	git diff --check $(DIFF_BASE)
