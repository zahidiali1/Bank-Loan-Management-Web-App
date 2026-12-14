.PHONY: help up down build logs ps shell-api install-backend install-frontend migrate test-backend test-frontend build-frontend lint-backend cs-fix

help: ## Show available commands
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

up: ## Start Docker services
	docker compose up -d

down: ## Stop Docker services
	docker compose down

build: ## Build and start Docker services
	docker compose up -d --build

logs: ## Tail Docker logs
	docker compose logs -f

ps: ## Show Docker service status
	docker compose ps

shell-api: ## Open a shell in the PHP container
	docker compose exec php sh

install-backend: ## Install backend dependencies
	cd backend && composer install

install-frontend: ## Install frontend dependencies
	cd frontend && npm install

migrate: ## Run Doctrine migrations
	docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction

test-backend: ## Run backend tests
	cd backend && php bin/phpunit

lint-backend: ## Lint Symfony container and check code style
	cd backend && php bin/console lint:container && vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: ## Fix backend code style
	cd backend && vendor/bin/php-cs-fixer fix

test-frontend: ## Run frontend tests
	cd frontend && npm test -- --watch=false

build-frontend: ## Build frontend for production
	cd frontend && npm run build
