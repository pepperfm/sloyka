PHP ?= php
COMPOSER ?= composer
PYTHON ?= python3
TEST_ARGS ?=
STAN_ARGS ?=

.DEFAULT_GOAL := help

.PHONY: help install test stan lint style style-hard check verify dist-check installer-check

help:
	@printf '%s\n' \
	  'make install          Install root development dependencies' \
	  'make test             PHPUnit (TEST_ARGS=...)' \
	  'make stan             PHPStan level 8 (STAN_ARGS=...)' \
	  'make lint             Check Pun and local PHP style (read-only)' \
	  'make style            Format and fix PHP with Pun and local rules' \
	  'make style-hard       Alias for make style' \
	  'make check            Style, static analysis, tests' \
	  'make verify           Full strict gate (clean committed checkout)' \
	  'make dist-check       Verify split archives from committed HEAD' \
	  'make installer-check  Verify installer from committed HEAD'

install:
	$(COMPOSER) install

test:
	$(PHP) -d memory_limit=1024M vendor/bin/phpunit $(TEST_ARGS)

stan:
	$(PHP) vendor/bin/phpstan analyse --no-progress $(STAN_ARGS)

lint:
	$(PHP) tooling/php-style/check.php

style:
	$(PHP) tooling/php-style/check.php --fix

style-hard: style

check: lint stan test

verify:
	$(PYTHON) -B tooling/verify-m4-2.py

dist-check:
	$(PYTHON) -B tooling/verify-sloyka-dist.py

installer-check:
	$(PYTHON) -B tooling/verify-sloyka-installer.py
