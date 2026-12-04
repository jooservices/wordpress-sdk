.PHONY: precheck verify validate test test-tools test-http-safety lint test-coverage coverage-check audit consumer-smoke inventory-check inventory-fixture smoke fixture-up fixture-test fixture-down

precheck: validate lint test test-tools inventory-check

verify: validate lint audit coverage-check test-tools consumer-smoke inventory-check

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

test-tools:
	PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/Tools -p 'test_*.py'

test-http-safety:
	vendor/bin/phpunit --testsuite Integration --filter LocalHttpSafetyTest --no-coverage

test-coverage:
	composer test:coverage

coverage-check: test-coverage
	composer coverage:check

audit:
	composer audit --locked

consumer-smoke:
	tools/consumer-autoload

inventory-check:
	python3 tools/check-inventory
	python3 tools/check-rest-contract

# Rebuild the versioned external-API inventory against a disposable WordPress
# fixture (needs Docker and network; not part of the offline precheck gate).
inventory-fixture:
	tools/test-wordpress up $(VERSION)
	tools/export-live-inventory $(VERSION)
	tools/export-rest-contract
	tools/export-core-source-map
	python3 tools/check-operation-ledger --write
	tools/test-wordpress down

fixture-up:
	tools/disposable-wordpress up

fixture-test:
	tools/disposable-wordpress test

fixture-down:
	tools/disposable-wordpress down

smoke:
	tools/disposable-wordpress smoke
