import json
import tempfile
import unittest
from pathlib import Path

from harness import plan

COMPAT = Path(__file__).resolve().parents[2]


class VersionsTest(unittest.TestCase):
    def test_parses_the_lock_lines(self):
        text = "# comment\n\ncomposer  sentry/sentry  5.0.0  php-sentry\nnpm  @sentry/node  11.27.0  node-sentry browser\n"
        entries = plan.parse_versions(text)
        self.assertEqual(entries[0], plan.Pin("composer", "sentry/sentry", "5.0.0", ["php-sentry"]))
        self.assertEqual(entries[1].cases, ["node-sentry", "browser"])

    def test_reads_the_version_from_each_lock_format(self):
        with tempfile.TemporaryDirectory() as folder:
            case = Path(folder)
            (case / "composer.lock").write_text(json.dumps({"packages": [{"name": "sentry/sentry", "version": "v5.0.0"}]}))
            (case / "package-lock.json").write_text(
                json.dumps({"packages": {"node_modules/@sentry/node": {"version": "11.27.0"}}})
            )
            (case / "requirements.txt").write_text("Flask==3.1.3\nsentry-sdk[flask]==3.1.0 \\\n    --hash=sha256:abc\n")
            self.assertEqual(plan.locked_version(case, "composer", "sentry/sentry"), "5.0.0")
            self.assertEqual(plan.locked_version(case, "npm", "@sentry/node"), "11.27.0")
            self.assertEqual(plan.locked_version(case, "pypi", "flask"), "3.1.3")
            self.assertEqual(plan.locked_version(case, "pypi", "sentry-sdk"), "3.1.0")
            self.assertIsNone(plan.locked_version(case, "pypi", "django"))

    def test_reads_an_image_or_a_package_version_from_a_dockerfile(self):
        with tempfile.TemporaryDirectory() as folder:
            case = Path(folder)
            (case / "Dockerfile").write_text(
                "FROM mcr.microsoft.com/playwright:v1.66.0-noble\n"
                "RUN composer create-project laravel/laravel:13.11.0 /app\n"
                "RUN pip install brotli==1.2.1\n"
            )
            self.assertEqual(plan.locked_version(case, "docker", "mcr.microsoft.com/playwright"), "v1.66.0-noble")
            self.assertEqual(plan.locked_version(case, "docker", "laravel/laravel"), "13.11.0")
            self.assertEqual(plan.locked_version(case / "Dockerfile", "docker", "brotli"), "1.2.1")
            self.assertIsNone(plan.locked_version(case, "docker", "php"))

    def test_each_pin_matches_the_lock_file_of_its_cases(self):
        """versions.lock and the lock files of the cases name the same versions."""
        pins = plan.parse_versions((COMPAT / "versions.lock").read_text())
        self.assertTrue(pins)
        problems = []
        for pin in pins:
            for case in pin.cases:
                # A name with a slash is a file path in compat/, for example harness/proxy.Dockerfile.
                folder = COMPAT / case if "/" in case else COMPAT / "cases" / case
                actual = plan.locked_version(folder, pin.ecosystem, pin.package)
                if actual != pin.version:
                    problems.append(f"{case}: {pin.package} is {actual} in the lock file, {pin.version} in versions.lock")
        self.assertEqual(problems, [])


class TargetsTest(unittest.TestCase):
    def case(self, **extra):
        data = {"name": "browser", "sdk": "x", "scenarios": [{"id": "a"}], "rate_limit": True}
        data.update(extra)
        return plan.Case.from_dict(data, Path("/cases/browser"))

    def test_a_case_with_no_matrix_has_one_target(self):
        targets = plan.expand(self.case())
        self.assertEqual([t.id for t in targets], ["browser"])
        self.assertTrue(targets[0].rate_limit)
        self.assertEqual(targets[0].tag, "browser")

    def test_a_matrix_makes_one_target_for_each_combination(self):
        case = self.case(
            matrix={"sdk": ["sentry-browser", "rollbar-js"], "browser": ["chromium", "firefox"], "variant": ["plain", "gzip"]},
            rate_limit_on={"browser": "chromium", "variant": "plain"},
            sdk_scenarios={"sentry-browser": [{"id": "s"}], "rollbar-js": [{"id": "r"}]},
        )
        targets = plan.expand(case)
        self.assertEqual(len(targets), 8)
        first = targets[0]
        self.assertEqual(first.id, "browser/sentry-browser/chromium/plain")
        self.assertEqual(first.tag, "browser.sentry-browser.chromium.plain")
        self.assertEqual(first.mode, "plain")
        self.assertEqual(first.axes["browser"], "chromium")
        self.assertEqual([s["id"] for s in first.scenarios], ["s"])
        self.assertEqual(sum(t.rate_limit for t in targets), 2)
        self.assertEqual(targets[1].mode, "gzip")

    def test_a_known_sdk_gap_can_name_one_sdk_of_the_matrix(self):
        case = self.case(
            matrix={"sdk": ["sentry-browser", "rollbar-js"], "browser": ["chromium"], "variant": ["plain"]},
            sdk_ignores_retry_after={"rollbar-js": "no 429 handling"},
        )
        gaps = {t.axes["sdk"]: t.sdk_gap for t in plan.expand(case)}
        self.assertEqual(gaps, {"sentry-browser": "", "rollbar-js": "no 429 handling"})
        self.assertEqual(plan.expand(self.case(sdk_ignores_retry_after="all"))[0].sdk_gap, "all")

    def test_filters_select_targets_by_case_or_by_prefix(self):
        case = self.case(matrix={"sdk": ["a", "b"], "browser": ["chromium"], "variant": ["plain"]})
        targets = plan.expand(case)
        self.assertEqual([t.id for t in plan.select(targets, ["browser/b"])], ["browser/b/chromium/plain"])
        self.assertEqual(len(plan.select(targets, ["browser"])), 2)
        self.assertEqual(len(plan.select(targets, [])), 2)


class RealCasesTest(unittest.TestCase):
    def test_every_case_file_loads_and_has_a_dockerfile(self):
        cases = plan.load_cases(COMPAT / "cases")
        self.assertTrue(cases)
        for case in cases:
            if case.kind == "container":
                self.assertTrue((case.folder / "Dockerfile").is_file(), case.name)
            for target in plan.expand(case):
                self.assertTrue(target.scenarios or case.kind == "builtin", target.id)


if __name__ == "__main__":
    unittest.main()
