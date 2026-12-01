#!/usr/bin/env python3
"""Installer allowlist regression tests; never modify the real templates."""
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile
import unittest
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PACK = runpy.run_path(str(ROOT / "tooling/sloyka-installer-dist.py"))
PHP = r'''
require $argv[1] . '/src/Template.php';
require $argv[1] . '/src/Project.php';
try {
    $project = new Sloyka\Installer\Project();
    $method = new ReflectionMethod($project, 'copyTemplate');
    $method->invoke($project, $argv[1], 'vue', $argv[2]);
} catch (Throwable $e) {
    exit(2);
}
'''


class InstallerDistributionTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory(prefix="sloyka-template-test-")
        self.addCleanup(temp.cleanup)
        self.work = Path(temp.name).resolve()
        self.source = self.work / "sloyka-installer"
        self.source.mkdir()
        # Copy reviewed entries only, not the developer's ignored files.
        for path in PACK["entries"](ROOT / "sloyka-installer"):
            dest = self.source / path
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(ROOT / "sloyka-installer" / path, dest)
        self.target = self.work / "app"
        self.target.mkdir()

    def copy(self, expected):
        result = subprocess.run(["php", "-r", PHP, str(self.source), str(self.target)],
                                capture_output=True, timeout=15)
        self.assertEqual(result.returncode, expected)

    def test_ignored_files_never_package_or_copy(self):
        extras = ("config/database.local.php", ".env", "auth.json", "vendor/extra.php",
                  "node_modules/extra.js", "public/build/extra.js", "app/Unexpected.php",
                  "router.php", "bin/migrate", "bin/types-generate")
        for path in extras:
            dest = self.source / "templates/vue" / path
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_text("synthetic sentinel")
        archive = self.work / "installer.zip"
        paths = PACK["build"](self.source, archive)
        with zipfile.ZipFile(archive) as z:
            self.assertEqual(sorted(z.namelist()), paths)
            for path in extras:
                self.assertNotIn("templates/vue/" + path, z.namelist())
        self.copy(0)
        actual = sorted(p.relative_to(self.target).as_posix() for p in self.target.rglob("*") if p.is_file())
        expected = json.loads((self.source / "distribution.json").read_text())["templates"]["vue"]
        self.assertEqual(actual, sorted(expected))

    def test_clean_templates_and_permissions(self):
        manifest = json.loads((self.source / "distribution.json").read_text())
        archive = self.work / "clean.zip"
        PACK["build"](self.source, archive)
        with zipfile.ZipFile(archive) as z:
            for preset, files in manifest["templates"].items():
                self.assertIn("app/Http/Controllers/HomeController.php", files)
                self.assertIn(".gitignore", files)
                self.assertNotIn("router.php", files)
                self.assertFalse(any(path.startswith("bin/") for path in files))
                self.assertNotIn("src/", {p.split("/")[0] + "/" for p in files})
                self.assertFalse(any("Tasks" in p or "TaskController" in p for p in files))
                for path in files:
                    mode = z.getinfo("templates/" + preset + "/" + path).external_attr >> 16
                    expected = 0o755 if (self.source / "templates" / preset / path).stat().st_mode & 0o111 else 0o644
                    self.assertEqual(mode & 0o777, expected)
                self.assertEqual(z.getinfo("templates/" + preset + "/bake").external_attr >> 16 & 0o777, 0o755)
            self.assertIn("templates/vue/database/migrations/.gitkeep", z.namelist())
            self.assertFalse(any("tests/Fixtures/InstalledStarter" in p for p in z.namelist()))
        self.copy(0)
        self.assertEqual(list((self.target / "database/migrations").iterdir()), [self.target / "database/migrations/.gitkeep"])
        self.assertEqual((self.target / "bake").stat().st_mode & 0o777, 0o700)
        self.assertFalse((self.target / "bin").exists())
        self.assertFalse((self.target / "router.php").exists())

    def test_installer_subprocess_environment_does_not_inherit_app_profile(self):
        env = dict(__import__("os").environ)
        for key in ("TASKS_DB_NAME", "TASKS_DB_MARKER", "SLOYKA_DB_NAME", "SLOYKA_DB_PORT",
                    "TASKS_VITE_ORIGIN", "TASKS_SESSION_DIR", "SLOYKA_VITE_ORIGIN",
                    "SLOYKA_SESSION_DIR", "SLOYKA_APP_DEBUG"):
            env[key] = "fixture"
        env["SLOYKA_PHP_BINARY"] = "fixture-runner"
        env["SLOYKA_PHP_PORT"] = "45174"
        env["SLOYKA_VITE_PORT"] = "45173"
        code = r"""
require $argv[1] . '/src/Project.php';
$project = new Sloyka\Installer\Project();
$method = new ReflectionMethod($project, 'environment');
foreach ([true, false] as $composer) {
    $values = $method->invoke($project, $argv[2], $composer);
    foreach (array_keys($values) as $key) {
        if (str_starts_with($key, 'TASKS_DB_') || str_starts_with($key, 'SLOYKA_DB_')
            || in_array($key, ['TASKS_VITE_ORIGIN','TASKS_SESSION_DIR','SLOYKA_VITE_ORIGIN',
                'SLOYKA_SESSION_DIR','SLOYKA_APP_DEBUG'], true)) exit(2);
    }
    if ($values['SLOYKA_PHP_BINARY'] !== 'fixture-runner'
        || $values['SLOYKA_PHP_PORT'] !== '45174'
        || $values['SLOYKA_VITE_PORT'] !== '45173') exit(3);
}
"""
        result = subprocess.run(["php", "-r", code, str(self.source), str(self.target)],
                                env=env, capture_output=True, timeout=15)
        self.assertEqual(result.returncode, 0)

    def test_missing_allowed_file_fails_before_copy(self):
        (self.source / "templates/vue/app/Http/Controllers/HomeController.php").unlink()
        with self.assertRaises((ValueError, OSError)):
            PACK["build"](self.source, self.work / "installer.zip")
        self.copy(2)
        self.assertEqual(list(self.target.iterdir()), [])

    def test_symlink_file_rejected(self):
        file = self.source / "templates/vue/app/Http/Controllers/HomeController.php"
        file.unlink()
        file.symlink_to("../../../../README.md")
        with self.assertRaises(ValueError):
            PACK["entries"](self.source)
        self.copy(2)
        self.assertEqual(list(self.target.iterdir()), [])

    def test_symlink_directory_rejected(self):
        directory = self.source / "templates/vue/app"
        external = self.work / "external"
        directory.rename(external)
        directory.symlink_to(external, target_is_directory=True)
        with self.assertRaises(ValueError):
            PACK["entries"](self.source)
        self.copy(2)

    def test_manifest_duplicate_or_traversal_rejected(self):
        path = self.source / "distribution.json"
        original = json.loads(path.read_text())
        for entry in ("app/Http/Controllers/HomeController.php", "../composer.json", "/composer.json"):
            with self.subTest(entry=entry):
                data = json.loads(json.dumps(original))
                data["templates"]["vue"].append(entry)
                path.write_text(json.dumps(data))
                with self.assertRaises(ValueError):
                    PACK["entries"](self.source)
                self.copy(2)
                self.assertEqual(list(self.target.iterdir()), [])

    def test_archive_reproducible(self):
        first, second = self.work / "first.zip", self.work / "second.zip"
        PACK["build"](self.source, first)
        PACK["build"](self.source, second)
        self.assertEqual(first.read_bytes(), second.read_bytes())


if __name__ == "__main__":
    unittest.main()
