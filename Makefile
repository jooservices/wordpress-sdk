.PHONY: precheck verify validate test test-integration smoke e2e lint test-coverage coverage-check audit

precheck: validate lint test

verify: validate lint audit coverage-check e2e

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

test-integration:
	vendor/bin/phpunit --testsuite Integration --no-coverage

smoke:
	vendor/bin/phpunit --testsuite Smoke --no-coverage

e2e:
	tools/consumer-e2e

test-coverage:
	composer test:coverage

coverage-check: test-coverage
	composer coverage:check

audit:
	composer audit --locked
