.PHONY: precheck verify validate test lint test-coverage coverage-check audit consumer-smoke

precheck: validate lint test

verify: validate lint audit test-coverage coverage-check consumer-smoke

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

test-coverage:
	composer test:coverage

coverage-check:
	composer coverage:check

audit:
	composer audit --locked

consumer-smoke:
	tools/consumer-autoload
