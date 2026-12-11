import gzip
import json
import sqlite3
import unittest
import zlib
from pathlib import Path

from harness import store
from harness.store import EventView


def sentry_like_payload():
    return {
        "title": "RuntimeException: compat boom",
        "level": "error",
        "environment": "compat",
        "release": "compat@1.0.0",
        "exception": {
            "values": [
                {
                    "type": "RuntimeException",
                    "value": "compat boom",
                    "stacktrace": {
                        "frames": [
                            {"function": "vendorCall", "filename": "vendor/lib.php", "in_app": False},
                            {
                                "function": "compatThrow",
                                "filename": "app/Compat.php",
                                "lineno": 12,
                                "in_app": True,
                                "context_line": "throw new RuntimeException('compat boom');",
                                "pre_context": ["{"],
                            },
                        ]
                    },
                }
            ]
        },
        "breadcrumbs": {"values": [{"category": "console", "message": "compat crumb"}]},
        "tags": [["compat_case", "php"], ["other", "x"]],
        "user": {"id": "compat-user-1"},
        "request": {
            "url": "http://app.example.com/compat",
            "method": "POST",
            "headers": {"Authorization": "[Filtered]", "Cookie": "[Filtered]"},
            "data": {"password": "[Filtered]"},
        },
    }


class DecodeTest(unittest.TestCase):
    def test_decodes_gzip_json(self):
        blob = gzip.compress(json.dumps({"a": 1}).encode())
        self.assertEqual(store.decode_payload(blob), {"a": 1})

    def test_decodes_zlib_and_plain_json(self):
        self.assertEqual(store.decode_payload(zlib.compress(b'{"b":2}')), {"b": 2})
        self.assertEqual(store.decode_payload(b'{"c":3}'), {"c": 3})

    def test_decodes_hex_text_from_the_sqlite_cli(self):
        blob = gzip.compress(b'{"d":4}')
        self.assertEqual(store.decode_payload(blob.hex().upper()), {"d": 4})

    def test_names_the_format_when_it_cannot_decode(self):
        with self.assertRaisesRegex(store.PayloadError, "first bytes"):
            store.decode_payload(b"\x01\x02\x03garbage")


class EventViewTest(unittest.TestCase):
    def setUp(self):
        self.event = store.EventView(sentry_like_payload(), row={"user_id": None}, tags=[])

    def test_reads_the_frames_with_the_in_app_flag_and_the_context(self):
        frames = self.event.frames()
        self.assertEqual([f["function"] for f in frames], ["vendorCall", "compatThrow"])
        self.assertTrue(frames[1]["in_app"])
        self.assertIn("throw new", frames[1]["context_line"])

    def test_reads_breadcrumbs_tags_user_and_request(self):
        self.assertEqual(self.event.breadcrumb_messages(), ["console compat crumb"])
        self.assertEqual(self.event.tags()["compat_case"], "php")
        self.assertEqual(self.event.user_id(), "compat-user-1")
        self.assertEqual(self.event.request()["method"], "POST")

    def test_tags_from_the_event_tags_table_win(self):
        event = store.EventView({}, row={}, tags=[{"key": "k", "value": "v"}])
        self.assertEqual(event.tags(), {"k": "v"})

    def test_reads_a_flat_exceptions_list_and_dict_tags(self):
        payload = {
            "exceptions": [{"type": "E", "frames": [{"function": "f", "in_app": True}]}],
            "tags": {"a": "b"},
            "breadcrumbs": [{"message": "m"}],
        }
        event = store.EventView(payload, row={}, tags=[])
        self.assertEqual(event.frames()[0]["function"], "f")
        self.assertEqual(event.tags(), {"a": "b"})
        self.assertEqual(event.breadcrumb_messages(), ["m"])

    def test_breadcrumb_text_includes_the_url_of_a_fetch_crumb(self):
        payload = {"breadcrumbs": [{"category": "fetch", "data": {"url": "/compat-fetch", "method": "GET"}}]}
        event = store.EventView(payload, row={}, tags=[])
        self.assertIn("/compat-fetch", event.breadcrumb_messages()[0])


REPO = Path(__file__).resolve().parents[3]
FIXTURES = REPO / "tests" / "fixtures"


@unittest.skipUnless(FIXTURES.is_dir(), "the contract fixtures are not in this checkout")
class ContractFixturesTest(unittest.TestCase):
    """EventView reads the normalized events of docs/event-model.md."""

    def view(self, name):
        payload = json.loads((FIXTURES / "events" / f"{name}.json").read_text())
        return EventView(payload, row={"user_id": None}, tags=[])

    def test_decodes_the_payload_that_rust_and_php_wrote(self):
        for name in ("message-only.php.json.gz", "message-only.rust.json.gz"):
            payload = store.decode_payload((FIXTURES / "payload" / name).read_bytes())
            self.assertIn("event_id", payload, name)

    def test_reads_a_browser_event(self):
        event = self.view("js-browser-breadcrumbs")
        self.assertEqual(event.frames()[-1]["function"], "submitOrder")
        self.assertTrue(event.frames()[-1]["in_app"])
        crumbs = event.breadcrumb_messages()
        self.assertIn("fetch /api/orders", crumbs)
        self.assertTrue(any(c.startswith("console Order form invalid") for c in crumbs))

    def test_reads_a_rollbar_event_with_telemetry(self):
        event = self.view("rollbar-js-trace-telemetry")
        self.assertEqual(event.frames()[-1]["function"], "renderInvoices")
        self.assertTrue(any("api/invoices" in c for c in event.breadcrumb_messages()))
        self.assertIsNotNone(event.user_id())

    def test_reads_a_laravel_queue_event(self):
        event = self.view("php-laravel-queue-job")
        self.assertIn("InvoiceMailer::send", event.frames()[-1]["function"])
        self.assertTrue(event.tags())

    def test_reads_the_request_of_a_scrubbed_event(self):
        event = self.view("pii-scrubbed")
        self.assertTrue(event.request().get("method"))
        self.assertIn("[Filtered]", event.text())


class DbStoreTest(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(":memory:")
        self.db.executescript(
            """
            create table organizations (id integer primary key, name varchar, slug varchar, created_at datetime, updated_at datetime);
            create table projects (id integer primary key, organization_id integer, team_id integer, name varchar, slug varchar,
              platform varchar, grouping_version integer default 1, scrub_defaults tinyint(1) default 1, scrub_rules text,
              rate_limit_per_minute integer, event_retention_days integer default 90, created_at datetime, updated_at datetime);
            create table project_keys (id integer primary key, project_id integer, name varchar, kind varchar, public_key varchar,
              scope varchar, is_active tinyint(1) default 1, rate_limit_per_minute integer, last_used_at datetime,
              created_at datetime, updated_at datetime);
            create table issues (id integer primary key, project_id integer, title varchar, culprit varchar, level varchar,
              platform varchar, times_seen integer, first_release varchar, last_release varchar);
            create table events (id integer primary key, project_id integer, issue_id integer, event_id varchar, environment varchar,
              release varchar, level varchar, platform varchar, user_id varchar, payload blob, received_at datetime);
            create table event_tags (id integer primary key, event_id integer, project_id integer, issue_id integer, key varchar, value varchar);
            insert into organizations (id, name, slug) values (1, 'Compat', 'compat');
            """
        )
        self.store = store.DbStore(store.LocalSqlite(self.db))

    def test_creates_a_project_with_a_sentry_key_and_two_rollbar_tokens(self):
        project = self.store.create_project("php-sentry")
        self.assertEqual(len(project.sentry_key), 32)
        self.assertEqual(len(project.rollbar_token), 32)
        self.assertEqual(len(project.rollbar_client_token), 32)
        kinds = self.db.execute(
            "select kind, scope from project_keys where project_id = ? order by kind, scope", (project.id,)
        ).fetchall()
        self.assertEqual(kinds, [("rollbar", "post_client_item"), ("rollbar", "post_server_item"), ("sentry", None)])

    def test_project_slugs_are_unique(self):
        first = self.store.create_project("same name")
        second = self.store.create_project("same name")
        self.assertNotEqual(first.id, second.id)

    def test_sets_the_rate_limit_of_the_keys(self):
        project = self.store.create_project("limited")
        self.store.set_key_rate_limit(project.id, 2)
        limits = {
            row[0]
            for row in self.db.execute(
                "select rate_limit_per_minute from project_keys where project_id = ?", (project.id,)
            )
        }
        self.assertEqual(limits, {2})

    def test_finds_issues_by_title_and_reads_their_events(self):
        project = self.store.create_project("p")
        payload = gzip.compress(json.dumps(sentry_like_payload()).encode())
        self.db.execute(
            "insert into issues (id, project_id, title, times_seen) values (7, ?, 'RuntimeException: compat boom', 2)",
            (project.id,),
        )
        self.db.execute("insert into issues (id, project_id, title, times_seen) values (8, ?, 'Other: x', 1)", (project.id,))
        self.db.execute(
            "insert into events (id, project_id, issue_id, event_id, environment, release, level, payload)"
            " values (1, ?, 7, 'e1', 'compat', 'r', 'error', ?)",
            (project.id, payload),
        )
        self.db.execute(
            "insert into event_tags (event_id, project_id, issue_id, key, value) values (1, ?, 7, 'compat_case', 'php')",
            (project.id,),
        )

        issues = self.store.issues(project.id, title_contains="compat boom")
        self.assertEqual([i["id"] for i in issues], [7])
        self.assertEqual(self.store.event_count(7), 1)
        events = self.store.events(7)
        self.assertEqual(events[0].row["environment"], "compat")
        self.assertEqual(events[0].tags(), {"compat_case": "php"})
        self.assertEqual(events[0].frames()[1]["function"], "compatThrow")

    def test_quotes_text_values(self):
        project = self.store.create_project("p")
        self.assertEqual(self.store.issues(project.id, title_contains="it's"), [])


if __name__ == "__main__":
    unittest.main()
