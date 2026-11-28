# TurtleWeather 🐢

Aplikacja pogodowa (Polska, Czechy, Grecja) tworzona w ramach projektu grupowego.

## Stos technologiczny

- **PHP 8.3 + FrankenPHP** (Docker)
- **Symfony 7.4** (Twig, Stimulus + Turbo przez AssetMapper — bez Node.js)
- **Doctrine ORM + PostgreSQL 16**

---

## Szybki start (dla zespołu)

Wymagany jest tylko **Docker Desktop** (lub Docker Engine + Compose).

```bash
# 1. (Opcjonalnie) utwórz plik na lokalny klucz OpenWeatherMap
cp .env.local.example .env.local
# PowerShell (Windows): Copy-Item .env.local.example .env.local

# 2. Uruchom kontenery (app + PostgreSQL)
docker compose up -d --build

# 3. Zainstaluj zależności PHP i AssetMapper
docker compose exec app composer install

# 4. Uruchom migracje i zaimportuj miasta + stacje
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console app:import-locations

# 5. (Opcjonalnie, po wpisaniu OWM_API_KEY w .env.local) pobierz prognozy
docker compose exec app php bin/console app:import-forecasts
```

Aplikacja działa pod adresem: **http://localhost:8095**

### Przydatne komendy

Można używać `make` (albo bezpośrednio `docker compose ...`):

| Cel | `make` | Bezpośrednio |
|---|---|---|
| Start kontenerów | `make up` | `docker compose up -d` |
| Stop kontenerów | `make down` | `docker compose down` |
| Logi serwera | `make logs` | `docker compose logs -f app` |
| Shell w kontenerze PHP | `make shell` | `docker compose exec app sh` |
| Migracje bazy | `make migrate` | `docker compose exec app php bin/console doctrine:migrations:migrate` |
| Import miast i stacji | `make import` | `docker compose exec app php bin/console app:import-locations` |
| Import prognoz (OWM) | `make forecasts` | `docker compose exec app php bin/console app:import-forecasts` |
| Dowolna komenda Symfony | `make console ARGS="about"` | `docker compose exec app php bin/console about` |

**Uwagi środowiskowe:**
- **Zajęte porty (`8095` lub `5432`):**
  - macOS / Linux: `APP_PORT=8098 POSTGRES_PORT=5433 docker compose up -d`
  - Windows PowerShell: `$env:APP_PORT=8098; $env:POSTGRES_PORT=5433; docker compose up -d`
- **Plik `.env.local`:** służy głównie do klucza `OWM_API_KEY`. Zmienne `APP_ENV` i `DATABASE_URL` są przekazywane bezpośrednio przez `compose.yaml`.
- **Windows:** najlepiej sklonować repo wewnątrz WSL2 (zamiast bezpośrednio na `C:\`), wtedy Symfony w Dockerze działa szybko.
- **Linux:** jeśli pliki wygenerowane w kontenerze (`make:entity`, `make:migration`) należą do `root`, napraw właściciela poleceniem `sudo chown -R $USER:$USER .`.

---

## Organizacja pracy (Git + Jira)

Trzymamy prosty przepływ bez zbędnej biurokracji:

1. **Jira:** przed startem zadania przerzuć swój ticket na **In Progress**.
2. **Zawsze startuj od świeżego `main`:**
   ```bash
   git checkout main
   git pull
   git checkout -b KAN-XX-krotki-opis
   ```
3. **Commity:** prosto z numerem ticketa na początku, np.:
   ```text
   KAN-14: podstawowy layout i przełącznik PL/EN
   ```
4. **Pull Request:** po zakończeniu wrzuć branch na GitHub (`git push -u origin KAN-XX-krotki-opis`), otwórz PR do `main`, wrzuć link na grupkę i zmień ticket na **In Review**. Po szybkim sprawdzeniu przez drugą osobę → merge do `main` i ticket na **Done**.
5. **Po `git pull` na `main`:** jeśli doszły nowe paczki lub migracje, odpal:
   ```bash
   docker compose exec app composer install
   docker compose exec app php bin/console doctrine:migrations:migrate
   ```
6. **Sekrety:** klucze API (np. `OWM_API_KEY`) trzymamy wyłącznie w `.env.local` (jest w `.gitignore`).
