.PHONY: precheck verify validate test test-integration test-tools smoke smoke-disposable e2e lint lint-compat test-coverage coverage-check audit inventory-check source-map-check operation-ledger-check scan-secrets scan-sast scan-workflows

precheck: validate lint test scan-secrets

verify: validate lint audit scan-secrets scan-sast scan-workflows coverage-check test-tools inventory-check source-map-check operation-ledger-check e2e

validate:
	composer validate --strict

lint:
	composer lint

lint-compat:
	composer lint:compat

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

test-integration:
	vendor/bin/phpunit --testsuite Integration --no-coverage

test-tools:
	PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/Tools -p 'test_*.py'

smoke:
	vendor/bin/phpunit --testsuite Smoke --no-coverage

smoke-disposable:
	tools/smoke-disposable

e2e:
	tools/consumer-e2e

test-coverage:
	composer test:coverage

coverage-check: test-coverage
	composer coverage:check

audit:
	composer audit --locked

inventory-check:
	tools/check-fixture-inventory

source-map-check:
	tools/check-core-source-map

operation-ledger-check:
	tools/check-operation-ledger

scan-secrets:
	tools/scan-secrets

scan-sast:
	tools/scan-sast

scan-workflows:
	tools/scan-workflows
