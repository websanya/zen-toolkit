.PHONY: check lint test site-check secrets clean

check: lint test site-check secrets

lint:
	find . -path ./.git -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
	find . -path ./.git -prune -o -name '*.js' -print0 | xargs -0 -n1 node --check

test:
	php tests/unified-modules.php
	php tests/updater.php
	php tests/csp-report.php
	php examples/csp-report.php

site-check:
	python3 scripts/build-site.py --check
	node --check site/theme-init.js
	node --check site/app.js
	if grep -rn "innerHTML" assets/ site/; then echo "ERROR: innerHTML found"; exit 1; fi
	grep -q "Content-Security-Policy" site/index.html
	grep -q "Content-Security-Policy" site/ru/index.html
	grep -q "Content-Security-Policy" site/404.html

secrets:
	if betterleaks version | grep -q '^1\.'; then \
		betterleaks git --no-banner --redact .; \
	else \
		betterleaks config check .betterleaks.toml && betterleaks git --no-banner --redact --config=.betterleaks.toml .; \
	fi

clean:
	rm -rf dist
