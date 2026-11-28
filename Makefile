.PHONY: up down build logs shell console migrate import composer

up:
	docker compose up -d

down:
	docker compose down

build:
	docker compose up -d --build

logs:
	docker compose logs -f app

shell:
	docker compose exec app sh

console:
	docker compose exec app php bin/console $(ARGS)

migrate:
	docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction

import:
	docker compose exec app php bin/console app:import-locations

composer:
	docker compose exec app composer $(ARGS)
