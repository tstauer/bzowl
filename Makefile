.PHONY: build up down install php-shell migrate fixtures-load db-reset phpstan run-tests test-plugin trial-plugin theme-shots lint-docs help

build: ## Build the images
	docker compose build

up: ## Start the project
	docker compose up -d

down: ## End the project
	docker compose down

install: ## Install dependencies (composer in PHP container, npm in playwright container)
	docker compose exec php bash -c 'composer install'
	docker compose exec playwright npm ci

php-shell: ## Open a bash shell in the PHP container
	docker compose exec php bash

migrate: ## Run pending Doctrine migrations
	docker compose exec php bash -c './bin/console doctrine:migrations:migrate -n'

fixtures-load: ## Load demo fixtures (dev only; purges existing data)
	docker compose exec php bash -c './bin/console doctrine:fixtures:load -n'

db-reset: ## Drop, recreate, migrate, and load fixtures (DEV ONLY — destroys all data)
	docker compose exec php bash -c './bin/console doctrine:database:drop --force --if-exists && ./bin/console doctrine:database:create --if-not-exists && ./bin/console doctrine:migrations:migrate -n && ./bin/console doctrine:fixtures:load -n'

phpstan: ## Static analysis of src/ and tests/ (level and rules: phpstan.dist.neon)
	docker compose exec php bash -c './bin/console cache:warmup --env=dev && vendor/bin/phpstan analyse --no-progress'

run-tests: phpstan ## Static analysis, then all tests (Backend & E2E)
	docker compose exec php bash -c './bin/phpunit'
	docker compose exec playwright npx playwright test

test-plugin: ## Build and test the core of the game server plugin, in a container
	docker build -q -f gameserver/Dockerfile --target tests -t bzowl-plugin-tests . && docker run --rm bzowl-plugin-tests

trial-plugin: ## Play matches with the game server plugin on a real game server, in containers (needs ./bzflag)
	gameserver/trial/run.sh

theme-shots: ## Regenerate per-theme screenshots and composites into var/theme-shots/{desktop,mobile}
	docker compose exec playwright node tests/e2e/tools/theme-shots.mjs

lint-docs: ## Verify that paths and links cited in docs/ exist in the repository
	bash bin/lint-docs.sh

help: ## Show this help
	@grep -E '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'
