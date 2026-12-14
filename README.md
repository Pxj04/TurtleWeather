<div align="center">

<img src="docs/readme/logo.svg" width="96" alt="TurtleWeather">

# TurtleWeather

**Pogoda dla Polski, Czech i Grecji.**

<br>

<img src="docs/readme/hero.webp" alt="TurtleWeather na komputerze i telefonie" width="100%">

</div>

<br>

TurtleWeather to mapa pogody, na której od razu widzisz, gdzie jest ciepło, gdzie pada i gdzie mocno wieje. Kliknij dowolną miejscowość, a żółw pokaże prognozę na 5 dni i podpowie, jak się ubrać.

Działa na komputerze i telefonie, po polsku i po angielsku. Prognozy odświeżają się same co 3 godziny.

## Co dostajesz

- 🗺️ **Interaktywna mapa** — warstwy temperatury, opadów i wiatru oraz oś czasu na 5 dni do przodu.
- 🐢 **Prognoza dla każdej miejscowości** — co 3 godziny i dzień po dniu, liczona z najbliższych stacji pomiarowych. Widać, skąd pochodzą dane.
- ⚠️ **Ostrzeżenia pogodowe** — podświetlone regiony na mapie i komunikat w okienku miejscowości.
- 🏆 **Ranking** — miejscowości z najlepszą pogodą na wybrany dzień.
- ⭐ **Ulubione** — do 10 miejscowości przypiętych na mapie.
- 🔔 **Alerty** — np. „powiadom mnie, gdy w Krakowie spadnie poniżej 0 °C”. Powiadomienia trafiają do dzwonka w aplikacji.
- 🎨 **Twój żółw** — imię i kolor skorupy, do tego wybór jednostek (°C/°F, km/h, m/s) i języka.
- 🔌 **Publiczne API** — prognozy, stacje, ostrzeżenia i ranking w JSON. Własny klucz API daje wyższy limit zapytań.
- 🛠️ **Panel administratora** — zarządzanie miejscowościami, stacjami, prognozami, ostrzeżeniami i użytkownikami. Jest też historia zmian (kto, kiedy i co zmienił) oraz raporty importów.

## Technologie

<table align="center">
  <tr>
    <td align="center" width="96"><img src="https://skillicons.dev/icons?i=php" width="44" alt=""><br><sub>PHP 8.3</sub></td>
    <td align="center" width="96"><img src="https://skillicons.dev/icons?i=symfony" width="44" alt=""><br><sub>Symfony 7.4</sub></td>
    <td align="center" width="96"><img src="https://cdn.simpleicons.org/doctrine" width="44" alt=""><br><sub>Doctrine ORM</sub></td>
    <td align="center" width="96"><img src="https://skillicons.dev/icons?i=postgres" width="44" alt=""><br><sub>PostgreSQL 16</sub></td>
    <td align="center" width="96"><img src="https://skillicons.dev/icons?i=docker" width="44" alt=""><br><sub>Docker</sub></td>
  </tr>
  <tr>
    <td align="center" width="96"><img src="https://skillicons.dev/icons?i=js" width="44" alt=""><br><sub>JavaScript</sub></td>
    <td align="center" width="96"><img src="https://cdn.simpleicons.org/stimulus" width="44" alt=""><br><sub>Stimulus</sub></td>
    <td align="center" width="96"><img src="https://cdn.simpleicons.org/hotwire" width="44" alt=""><br><sub>Turbo</sub></td>
    <td align="center" width="96"><img src="https://cdn.simpleicons.org/leaflet" width="44" alt=""><br><sub>Leaflet</sub></td>
    <td align="center" width="96"><img src="https://cdn.simpleicons.org/swagger" width="44" alt=""><br><sub>Swagger UI</sub></td>
  </tr>
</table>

Serwer to FrankenPHP w Dockerze. Widoki są w Twigu, a JavaScript i CSS ładuje AssetMapper, więc projekt nie potrzebuje Node.js ani bundlera.

## Uruchomienie

Potrzebujesz tylko **Docker Desktop** (albo Docker Engine z Compose).

**1. Pobierz repozytorium**

```bash
git clone https://github.com/Pxj04/TurtleWeather.git
cd TurtleWeather
```

**2. (Opcjonalnie) dodaj klucz OpenWeatherMap**

Bez klucza aplikacja też działa: brakujące prognozy uzupełnia wtedy generator losowej pogody. Żeby mieć prawdziwe prognozy, utwórz plik `.env.local`:

```bash
cp .env.local.example .env.local
```

Na Windowsie w PowerShellu:

```powershell
Copy-Item .env.local.example .env.local
```

Potem wpisz w nim swój klucz z [openweathermap.org](https://home.openweathermap.org/api_keys):

```dotenv
OWM_API_KEY=twój_klucz
```

**3. Uruchom kontenery**

```bash
docker compose up -d --build
```

**4. Zainstaluj zależności**

```bash
docker compose exec app composer install
```

**5. Przygotuj bazę danych i wczytaj miejscowości oraz stacje**

```bash
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console app:import-locations
```

**6. Pobierz pierwsze prognozy**

```bash
docker compose exec app php bin/console app:refresh-weather
```

Dalej prognozy odświeża już sam serwis `scheduler`, co 3 godziny.

**7. Utwórz konto administratora**

```bash
docker compose exec app php bin/console app:create-admin twoj@email.pl
```

Gotowe! Aplikacja działa pod adresem **http://localhost:8095**.

## Przydatne komendy

Każdą komendę można wpisać przez `make` albo bezpośrednio przez `docker compose`.

| Co chcesz zrobić | `make` | Bezpośrednio |
|---|---|---|
| Włączyć aplikację | `make up` | `docker compose up -d` |
| Wyłączyć aplikację | `make down` | `docker compose down` |
| Zobaczyć logi serwera | `make logs` | `docker compose logs -f app` |
| Wejść do kontenera PHP | `make shell` | `docker compose exec app sh` |
| Zaktualizować bazę po `git pull` | `make migrate` | `docker compose exec app php bin/console doctrine:migrations:migrate` |
| Doinstalować paczki po `git pull` | `make composer ARGS=install` | `docker compose exec app composer install` |
| Odświeżyć pogodę teraz | — | `docker compose exec app php bin/console app:refresh-weather` |
| Zobaczyć logi harmonogramu | — | `docker compose logs -f scheduler` |
| Uruchomić dowolną komendę Symfony | `make console ARGS="about"` | `docker compose exec app php bin/console about` |

### Gdy coś nie działa

- **Port 8095 albo 5432 jest zajęty.** Uruchom aplikację na innych portach:
  ```bash
  APP_PORT=8098 POSTGRES_PORT=5433 docker compose up -d
  ```
  W PowerShellu:
  ```powershell
  $env:APP_PORT=8098; $env:POSTGRES_PORT=5433; docker compose up -d
  ```
- **Na Windowsie strony ładują się bardzo wolno.** Najlepiej sklonować repozytorium wewnątrz WSL2, a nie na dysk `C:\`.
- **Na Linuksie pliki z kontenera należą do `root`.** Napraw właściciela:
  ```bash
  sudo chown -R $USER:$USER .
  ```

## API

Dokumentacja (Swagger UI) jest pod adresem **http://localhost:8095/api/doc**.

API zwraca listę miejscowości i stacji, prognozę dla miejscowości (co 3 h albo dzienną), aktywne ostrzeżenia i ranking. Działa bez logowania z podstawowym limitem zapytań. Wyższy limit daje klucz API, który wygenerujesz w ustawieniach konta.

## Skąd bierzemy pogodę

Co 3 godziny aplikacja pobiera z OpenWeatherMap prognozy 5-dniowe dla około 60 stacji pomiarowych w Polsce, Czechach i Grecji. Pogodę w miejscowości liczymy z maks. 3 najbliższych stacji w promieniu 150 km: im bliżej stacja, tym większy ma wpływ.

Gdy import się nie uda, brakujące godziny uzupełnia generator losowej pogody. Prognozę może też poprawić ręcznie administrator. Przy każdej prognozie widać, z którego z tych trzech źródeł pochodzi.

> ⚠️ Prognozy mają charakter orientacyjny. W razie zagrożenia korzystaj z oficjalnych komunikatów (np. IMGW).

### Źródła danych i licencje

| Dane | Źródło | Licencja |
|---|---|---|
| Prognozy pogody | [OpenWeatherMap](https://openweathermap.org/forecast5) | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/), baza danych [ODbL](https://opendatacommons.org/licenses/odbl/) |
| Miejscowości i regiony | [GeoNames](https://www.geonames.org/) | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| Podkład mapy | © [OpenStreetMap](https://www.openstreetmap.org/copyright) contributors | [ODbL](https://opendatacommons.org/licenses/odbl/) |
| Granice państw | [Natural Earth](https://www.naturalearthdata.com/) | domena publiczna |
| Biblioteka mapy | [Leaflet](https://leafletjs.com/) | [BSD-2-Clause](https://github.com/Leaflet/Leaflet/blob/main/LICENSE) |

<div align="center">
<br>
<sub>🐢 Projekt grupowy · Zachodniopomorski Uniwersytet Technologiczny w Szczecinie</sub>
</div>
