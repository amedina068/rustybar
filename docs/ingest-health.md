# The health route of the ingest

The Rust ingest answers `GET /healthz` on `RUSTYBAR_INGEST_ADDR` (`127.0.0.1:8081` in the image). NGINX serves the same route as `/ingest/healthz`. Laravel reads it for `/up` (`App\Listeners\CheckIngestHealth`). The `get-ingest-health` command of the agent stream reads it too.

## Who gets the full JSON

Only a client on the loopback (`127.0.0.1` or `::1`) gets the full JSON. Laravel (`/up`, `rustybar:status`, `rustybar:doctor`) and `get-ingest-health` call `127.0.0.1:8081` directly, so they get it.

Every other client gets only the status: `{"status":"ok"}` with `200`, or `{"status":"fail"}` with `503`. NGINX sends `/ingest/healthz` with the client address in `X-Forwarded-For`. So a remote client gets only the status, and the counters and the version stay private. Inside the container, `curl http://127.0.0.1:8080/ingest/healthz` gets the full JSON.

## Status codes

| Code | Meaning |
|---|---|
| `200` | The database answers. `status` is `ok`. |
| `503` | The database does not answer. `status` is `fail`. |

A full spool does not change the status code. The ingest answers `429` to the SDKs, and `ingest.spool.full` is `true`.

## The JSON

```json
{
  "status": "ok",
  "version": "0.1.0",
  "database": { "driver": "sqlite", "status": "ok" },
  "ingest": {
    "spool": {
      "bytes": 48213,
      "max_bytes": 536870912,
      "pending_events": 12,
      "full": false
    },
    "last_minute": {
      "accepted": 1200,
      "processed": 1188,
      "dropped": 3,
      "duplicates": 2,
      "rate_limited": 5,
      "items_dropped": 40,
      "client_discarded": 0
    },
    "totals": {
      "accepted": 98000,
      "processed": 97950,
      "dropped": 38,
      "duplicates": 30,
      "rate_limited": 120,
      "items_dropped": 4100,
      "client_discarded": 7
    },
    "worker": {
      "lag_seconds": 0.4,
      "batches": 4211,
      "last_batch_at": "2026-12-11T10:00:01.250000Z",
      "last_error": null
    }
  }
}
```

## The fields of `ingest`

The counters start at 0 when the process starts. `last_minute` counts the last 60 seconds. `totals` counts since the start.

| Field | Type | Meaning |
|---|---|---|
| `spool.bytes` | integer | The size of the spool files on the disk, in bytes. |
| `spool.max_bytes` | integer | The spool limit (`RUSTYBAR_SPOOL_MAX_MB` × 1,048,576). The default is 512 MiB. |
| `spool.pending_events` | integer | The events in the spool that the worker did not write to the database. |
| `spool.full` | boolean | True when `bytes` is equal to or more than `max_bytes`. Then the routes answer `429`. |
| `accepted` | integer | The events that a route wrote to the spool. |
| `processed` | integer | The events that the worker wrote to the database. |
| `dropped` | integer | The events that the worker did not write: duplicates, events of a deleted project, events that are not valid JSON, and events that stay larger than 1 MiB. |
| `duplicates` | integer | The events with an `event_id` that the project already has. `dropped` includes them. |
| `rate_limited` | integer | The requests that got `429`: a key or a project over its limit, a full spool, a project over its share of the spool, an address with too many keys that are not valid, or no free decode slot. |
| `items_dropped` | integer | The envelope items that the ingest accepts and drops: attachments, sessions, transactions, client reports, and the other types that v0.1 does not use. |
| `client_discarded` | integer | The sum of `quantity` in the `discarded_events` of the `client_report` items. The SDKs dropped these events before they sent them. |
| `worker.lag_seconds` | number | The age of the oldest event that the worker did not write, in seconds. The value is `0` when the spool has no pending event. |
| `worker.batches` | integer | The batches that the worker wrote. One batch is one transaction. |
| `worker.last_batch_at` | string or null | The time of the last batch, RFC 3339 in UTC. |
| `worker.last_error` | string or null | The last database error of the worker. It is null after the next good batch. |

## How to read the values

- If `worker.lag_seconds` increases and `last_error` is null, the database is slower than the events. Use Postgres, or use faster hardware.
- If `last_error` is set, the worker cannot write. The events stay in the spool, and the worker tries again.
- If `spool.full` is true, the SDKs get `429` and send again later.

## The abuse limits

A DSN is public, so the ingest limits the cost of each request before it trusts the key.

| Limit | Default | Answer |
|---|---|---|
| The key check comes before the decode. The ingest checks a key in `X-Sentry-Auth`, in `sentry_key`, or in `X-Rollbar-Access-Token` before it decodes the body. With the key only in the DSN, the ingest decodes only the envelope header (at most 64 KiB). | | `403` or `401`, with no decode |
| The body of an envelope, before and after decompression. | 20 MiB | `413` |
| The items of one envelope. | 100 | `413` |
| The body of `/store/` and of a Rollbar item, before and after decompression. | 1 MiB | `413` |
| The decodes that run at the same time, on the blocking threads. A request waits at most 1 second for a slot. | 2 for each CPU | `429`, `Retry-After: 1` |
| The rate limit of a project when its key and the project have no limit (`RUSTYBAR_DEFAULT_RATE_LIMIT`). `0` turns it off. | 1,000 events each minute | `429` (`::project`) |
| The requests with a key that is not valid, for each client IP address. | 60 each minute | `429` |
| The share of the spool of one project (`RUSTYBAR_SPOOL_PROJECT_MAX_PERCENT`). The other projects can still write. | 50 % | `429` (`10::project`) |

Before an early answer, the ingest reads the body to the end and discards it, with no decode. Then NGINX gives the status code to the SDK, not `502`.

## Test the routes through NGINX

`ingest/scripts/test-image.sh <image>` starts the image, sends large bodies through NGINX, and checks the `401`, `403`, `413` and `429` answers. It also sends a gzip bomb with no key, and checks that `/ingest/healthz` shows only the status.
