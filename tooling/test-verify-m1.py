"""Negative controls for the M1 verification runner; never modify the working tree."""
from pathlib import Path
import contextlib
import io
import json
import runpy
import tempfile
import unittest

GATE = runpy.run_path(str(Path(__file__).with_name("verify-m1.py")))


class GateTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory(prefix="m1-gate-test-")
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name) / "project"
        self.root.mkdir()
        GATE["copy_source"](self.root)

    def test_isolated_copy_includes_formatter_dependencies_and_installer(self):
        for name in (
            "pun.toml",
            "tooling/php-style/check.php",
            "tooling/php-style/BlockCommentsFixer.php",
            "tooling/php-style/GlobalScriptClassesFixer.php",
            "sloyka-installer/bin/sloyka",
            "sloyka-installer/templates/http/bake",
            "sloyka-installer/templates/vue/config/database.local.example.php",
            "packages/sloyka-console/src/Runtime/types-generate.php",
            "packages/sloyka-console/src/Runtime/migrate.php",
            "packages/sloyka-console/src/Runtime/http-server.php",
            "packages/sloyka-console/src/Runtime/vue-server.php",
        ):
            with self.subTest(path=name):
                self.assertTrue((self.root / name).is_file(), name)
                self.assertEqual((self.root / name).read_bytes(), (GATE["ROOT"] / name).read_bytes())
        self.assertFalse((self.root / "sloyka-installer/vendor").exists())
        self.assertFalse((self.root / "sloyka-installer/templates/vue/node_modules").exists())
        self.assertFalse((self.root / "sloyka-installer/templates/vue/config/database.local.php").exists())

    def verify_paths(self, consumer):
        GATE["verify_manifest_paths"](self.root / consumer, self.root)

    def change_manifest(self, package, edit):
        path = self.root / "packages" / ("sloyka-" + package) / "composer.json"
        manifest = json.loads(path.read_text())
        edit(manifest)
        path.write_text(json.dumps(manifest, indent=4) + "\n")

    def test_http_dependency_drift_rejected_in_both_locks(self):
        self.change_manifest("http", lambda d: d["require"].update({"symfony/console": "^8.2"}))
        for consumer in (Path("."), GATE["HTTP"]):
            with self.subTest(consumer=consumer), self.assertRaisesRegex(AssertionError, r"sloyka-http.*require"):
                self.verify_paths(consumer)

    def test_core_constraint_drift_rejected_in_all_locks(self):
        self.change_manifest("core", lambda d: d["require"].update({"php-di/php-di": "^7.2"}))
        for consumer in (Path("."), GATE["CORE"], GATE["HTTP"]):
            with self.subTest(consumer=consumer), self.assertRaisesRegex(AssertionError, r"sloyka-core.*require"):
                self.verify_paths(consumer)

    def test_removed_requirement_is_drift(self):
        self.change_manifest("routing", lambda d: d["require"].pop("symfony/routing"))
        with self.assertRaisesRegex(AssertionError, r"sloyka-routing.*require"):
            self.verify_paths(GATE["HTTP"])

    def test_autoload_drift_is_rejected(self):
        self.change_manifest("http", lambda d: d["autoload"]["psr-4"].update({"Sloyka\\Http\\": "lib/"}))
        with self.assertRaisesRegex(AssertionError, r"sloyka-http.*autoload"):
            self.verify_paths(GATE["HTTP"])

    def test_future_optional_imports_are_rejected(self):
        cases = [
            ("core", "use Sloyka\\Database\\DatabaseModule;"),
            ("core", "use Sloyka\\Console\\ConsoleModule;"),
            ("core", "use Sloyka\\Frontend\\FrontendModule;"),
            ("http", "use Sloyka\\Queue\\QueueModule;"),
            ("routing", "use Sloyka\\Auth\\AuthModule;"),
            ("routing", "use Sloyka\\Frontend\\FrontendModule;"),
            ("http", "use Sloyka\\Frontend\\FrontendModule;"),
            ("frontend", "use Sloyka\\Session\\SessionModule;"),
            ("session", "use Sloyka\\Frontend\\Page;"),
            ("http", "use Sloyka\\Session\\Lifecycle\\SessionBoundary;"),
            ("core", "use Sloyka\\{Core\\Application, Database\\DatabaseModule};"),
            ("core", "use Sloyka as F;"),
            ("core", "use DI\\Container, Sloyka as F;"),
            ("core", "use Symfony as S;"),
            ("core", r"$service = new \Sloyka\Database\DatabaseModule();"),
            ("http", "use sloyka\\ROUTING\\Router;"),
            ("core", "use Sloyka\\CoreExtra\\Service;"),
        ]
        for package, declaration in cases:
            path = next((self.root / "packages" / ("sloyka-" + package) / "src").glob("*.php"))
            original = path.read_text()
            try:
                path.write_text(original + "\n" + declaration + "\n")
                with self.subTest(package=package, declaration=declaration), self.assertRaisesRegex(AssertionError, "Forbidden import"):
                    GATE["verify_architecture"](self.root)
            finally:
                path.write_text(original)

    def test_lock_path_and_mirror_policy_drift_are_rejected(self):
        path = self.root / GATE["HTTP"] / "composer.lock"
        original = json.loads(path.read_text())
        for field in ("path", "mirror"):
            lock = json.loads(json.dumps(original))
            package = next(p for p in lock["packages"] if p["name"] == "pepperfm/sloyka-http")
            if field == "path":
                package["dist"]["url"] = "../../packages/sloyka-routing"
                message = "path repository drift"
            else:
                package["transport-options"]["symlink"] = True
                message = "mirror policy drift"
            path.write_text(json.dumps(lock))
            with self.subTest(field=field), self.assertRaisesRegex(AssertionError, message):
                self.verify_paths(GATE["HTTP"])

    def test_optional_package_dependencies_are_rejected(self):
        self.change_manifest("http", lambda d: d["require"].update({"pepperfm/sloyka-queue": "^0.1"}))
        with self.assertRaisesRegex(AssertionError, "Forbidden package dependency"):
            GATE["verify_architecture"](self.root)

    def test_allowed_namespace_group_imports_and_aliases_pass(self):
        path = self.root / "packages/sloyka-core/src/Application.php"
        path.write_text(path.read_text() + "\nuse Sloyka\\Core as C;\nuse Sloyka\\Core\\{ApplicationBuilder, Registration};\n")
        with contextlib.redirect_stdout(io.StringIO()):
            GATE["verify_architecture"](self.root)

    def test_runtime_and_dev_graphs_are_checked_separately(self):
        consumer = self.root / GATE["TASKS"]
        lock = json.loads((consumer / "composer.lock").read_text())
        self.assertIn("pepperfm/sloyka-types", GATE["lock_graph"](consumer))
        runtime = GATE["lock_graph"](consumer, include_dev=False)
        self.assertEqual(set(runtime), GATE["TASKS_GRAPH"])
        installed = consumer / "vendor/composer/installed.json"
        installed.parent.mkdir(parents=True)
        for packages, dev, expected, message in (
            (lock["packages"], False, GATE["TASKS_GRAPH"], None),
            (lock["packages"] + lock["packages-dev"], False, GATE["TASKS_GRAPH"], "installed graph"),
            (lock["packages"][:-1], False, GATE["TASKS_GRAPH"], "installed graph"),
            (lock["packages"], True, GATE["TASKS_GRAPH"], "dev dependencies installed"),
            (lock["packages"] + lock["packages-dev"], True, None, None),
        ):
            installed.write_text(json.dumps({"packages": packages, "dev": dev}))
            if message:
                with self.assertRaisesRegex(AssertionError, message):
                    GATE["verify_installed_graph"](consumer, expected)
            else:
                GATE["verify_installed_graph"](consumer, expected)

    def test_types_manifest_drift_rejected_in_both_dev_locks(self):
        self.change_manifest("types", lambda d: d["require"].update({"spatie/typescript-transformer": "^4.0"}))
        for consumer in (Path("."), GATE["TASKS"]):
            with self.subTest(consumer=consumer), self.assertRaisesRegex(AssertionError, r"sloyka-types.*require"):
                self.verify_paths(consumer)

    def test_valid_graph_and_imports_pass(self):
        for consumer in (Path("."), GATE["CORE"], GATE["HTTP"]):
            self.verify_paths(consumer)
        with contextlib.redirect_stdout(io.StringIO()):
            GATE["verify_architecture"](self.root)


if __name__ == "__main__":
    GATE["run_cli"](unittest.main)
