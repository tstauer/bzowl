.PHONY: up install help

build: ## Build the images
	docker compose build

up: ## Start the project
	docker compose up -d

down: ## End the project
	docker compose down

install: ## Install dependencies
	docker compose exec php bash -c 'composer install'

php-shell:
	docker compose exec php bash

run-tests: ## Run all tests (Backend & E2E)
	docker compose exec php bash -c './bin/phpunit'
	docker compose exec playwright npx playwright test

help: ## Show this help
	@grep -E '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'
