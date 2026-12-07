.PHONY: test php-lint php-test php-token-test php-api-test php-download-test php-messages-test php-lexicon-test php-cache-test php-notifier-test php-bootstrap-test php-settings-test js-check js-test diff-check

PHP_FILES := $(shell git ls-files '*.php')
JS_FILES := $(shell git ls-files '*.js')

test: php-lint php-test php-token-test php-api-test php-download-test php-messages-test php-lexicon-test php-cache-test php-notifier-test php-bootstrap-test php-settings-test js-check js-test diff-check

php-lint:
	@php -v | head -1
	@for f in $(PHP_FILES); do php -l "$$f" || exit 1; done
	@echo "php -l: OK"

php-test:
	php tests/logpath-test.php

php-token-test:
	php tests/token-test.php

php-api-test:
	php tests/api-test.php

php-download-test:
	php tests/download-test.php

php-messages-test:
	php tests/messages-test.php

php-lexicon-test:
	php tests/lexicon-test.php

php-cache-test:
	php tests/cache-test.php

php-notifier-test:
	php tests/notifier-test.php

php-bootstrap-test:
	php tests/bootstrap-test.php

php-settings-test:
	php tests/settings-test.php

js-check:
	@for f in $(JS_FILES); do node --check "$$f" || exit 1; done
	@echo "node --check: OK"

js-test:
	node tests/controlerrorlog-global-test.js

DIFF_BASE ?= $(shell git merge-base origin/master HEAD 2>/dev/null || echo HEAD)

diff-check:
	git diff --check $(DIFF_BASE)
