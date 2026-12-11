# rustybar

```sh
docker run -d --name rustybar -p 8080:8080 -v rustybar:/data ghcr.io/amedina068/rustybar
docker logs -f rustybar
#   ✓ rustybar is ready (5s)
#   → Open http://localhost:8080/setup?token=...
```

rustybar is a self-hosted error tracker. It replaces Rollbar and Sentry for teams that want their errors on their own server. The official Sentry SDKs and Rollbar SDKs send errors to rustybar: change only the DSN or the endpoint. Laravel serves the dashboard, and a Rust binary receives the events. One container runs everything with SQLite. Postgres 17 is an option for high volume (`docker-compose.yml`, `postgres` profile). The license is MIT.

rustybar is at milestone M0: the image, the schema, and the setup. The ingest of events comes in v0.1. `docs/schema.md` is the database contract between Laravel and the Rust ingest. `docs/event-model.md` is the contract for the event JSON in `events.payload`.
