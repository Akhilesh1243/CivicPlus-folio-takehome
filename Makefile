.PHONY: up test down

up: ## Start the app (builds image, seeds DB, starts server on :8000)
	docker compose up --build

test: ## Run the test suite inside the container
	docker compose exec app php tests/test.php

down: ## Stop and remove containers
	docker compose down
