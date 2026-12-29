DC  = docker compose
RUN = $(DC) run --rm app

.PHONY: help build install test coverage stan cs cs-check check repl shell

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

build: ## Build the Docker image and install Composer dependencies
	$(DC) build
	$(RUN) composer install --no-interaction --prefer-dist

install: ## Install Composer dependencies
	$(RUN) composer install --no-interaction --prefer-dist

test: ## Run the full test suite
	$(RUN) vendor/bin/phpunit

coverage: ## Run the test suite with a text coverage report (pcov)
	$(RUN) vendor/bin/phpunit --coverage-text

stan: ## Run static analysis (PHPStan, max level)
	$(RUN) vendor/bin/phpstan analyse

cs: ## Fix code style (PHP-CS-Fixer)
	$(RUN) vendor/bin/php-cs-fixer fix

cs-check: ## Check code style without modifying files
	$(RUN) vendor/bin/php-cs-fixer fix --dry-run --diff

check: cs-check stan test ## Run every quality gate (style, static analysis, tests)

repl: ## Start the interactive vending machine REPL
	$(RUN) php bin/vending

shell: ## Open a shell inside the container
	$(RUN) sh
