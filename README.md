# atiw-sync-hub

Laravel-/Vue-Anwendung zur Validierung, Dokumentation und Delta-Erkennung von Fehlzeiten. Die produktive WebUntis-Schnittstelle wird ausschließlich lesend abgebildet; für Entwicklung und Tests steht eine OpenUntis-Mock-API mit synthetischen Daten zur Verfügung.

## Architektur

- PHP 8.3 / Laravel 12 Backend
- Vue 3 / Vite Frontend
- SQLite-Datenbank
- OpenUntis-Mock für synthetische Stammdaten und Fehlzeiten
- Docker Compose für reproduzierbare lokale Ausführung

## Lokales Deployment mit Docker

```powershell
# Optional: festen Schlüssel zwischen Restarts verwenden
$env:APP_KEY = "base64:..."

docker compose up --build -d
```

Die Container erstellen ihre SQLite-Datenbanken automatisch und führen Migrationen aus. Der Sync-Hub und WebUntis verwenden die Moodle-Fehlzeiten des Moodle-Mock-Dienstes. Dessen Datenbank ist flüchtig; die Datenbank und der Storage des lokalen Sync-Hubs liegen in benannten Docker-Volumes.

Bei einer bestehenden Installation vor dem erstmaligen Umstellen die bisherige Moodle-Datenbank sichern: Der Moodle-Container hatte zuvor kein persistentes Volume. Bereits im Sync-Hub separat gespeicherte Moodle-Einträge werden nicht automatisch in den Moodle-Dienst übernommen.

Nach dem Start:

- Sync-Hub: <http://localhost:8080>
- WebUntis Mock: <http://localhost:8081>
- Moodle Mock: <http://localhost:8082>
- Mock-API: <http://localhost:8000>

Stoppen:

```powershell
docker compose down
```

Die Daten bleiben bei `docker compose down` erhalten. Für eine vollständige Bereinigung:

```powershell
docker compose down -v
```

## Lokale Entwicklung ohne Docker

Voraussetzungen: PHP 8.2+, Composer und Node.js 20+.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve
```

In einem zweiten Terminal:

```powershell
$env:MOCK_PORT="8001"
node openuntis-mock/mock-server.cjs
```

## Produktionsumgebung

Für einen produktiven Host müssen `APP_URL`, `APP_KEY` und `MOCK_API_URL` gesetzt werden. Die SQLite-Datenbank muss persistent gemountet oder durch eine andere Laravel-kompatible Datenbank ersetzt werden.

Bei getrennten Diensten muss `MOODLE_MOCK_URL` im Sync-Hub und WebUntis auf den Moodle-Mock zeigen. Im Moodle-Dienst selbst bleibt die Variable leer, damit er seine eigene Datenbank verwendet. Ohne diese Einstellung nutzt ein einzelner Dienst weiterhin seine lokale Datenbank.

## Online bereitstellen

Das Repository enthält `render.yaml` mit separaten Services für Sync-Hub, WebUntis-Mock, Moodle-Mock und OpenUntis-Mock.

Deploy-Schritte:

1. In Render: **New +** -> **Blueprint** wählen.
2. Das GitHub-Repository verbinden.
3. `render.yaml` auswählen und das Deployment starten.

Hinweis zum Free-Tier:

- Render Free unterstützt keine Persistent Disks. SQLite-Daten können bei Redeploy/Neustart verloren gehen.
- Der Sync-Hub muss `MOCK_API_URL` auf die öffentliche Mock-URL setzen (`https://openuntis-mock.onrender.com`).
- Für die Laravel-Services sollte `SESSION_DRIVER=file` verwendet werden.
- `APP_KEY` muss im Laravel-Format `base64:...` vorliegen.

## Sync-Container in Render testen

Der Service `untis-sync-runner` ruft alle 5 Minuten (`SYNC_INTERVAL_MS=300000`) den Endpunkt `/api/sync-hub/sync` des Sync-Hubs auf.

## Swagger API-Dokumentation

Swagger-UI ist unter `/swagger` verfügbar und lädt die OpenAPI-Spezifikation aus `/openapi.json`.

## Projektpraesentation

Die Praesentation liegt als statische Datei unter:

- `/atiw_sync_hub_praesentation_v2.html`
- Kurzlink: `/praesentation`

## Live-Demo Fahrplan (2 Minuten)

1. Sync-Hub oeffnen (`http://localhost:8080`) und offene Deltas zeigen.
2. In WebUntis oder Moodle einen Datensatzstatus aendern.
3. Sync im Hub triggern und Delta-Erkennung demonstrieren.
4. Ueber den Zielverweis in die Plattform springen, Datensatz angleichen, Re-Sync starten.
5. Abschluss mit Nachweis in `SYNC_LOG` und optional Swagger (`/swagger`).

Fallback fuer Render Free Tier:

- Dienste zuerst per Health-/Root-URL "aufwecken" und 20-40 Sekunden warten.
