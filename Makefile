.PHONY: precheck verify validate test test-tools lint test-coverage coverage-check audit consumer-smoke

precheck: validate lint test test-tools

verify: validate lint audit coverage-check test-tools consumer-smoke

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --testsuite Unit --no-coverage

test-tools:
	PYTHONDONTWRITEBYTECODE=1 python3 -m unittest discover -s tests/Tools -p 'test_*.py'

test-coverage:
	composer test:coverage

coverage-check: test-coverage
	composer coverage:check

audit:
	composer audit --locked

consumer-smoke:
	tools/consumer-autoload
