#!/usr/bin/env python3
"""Regression tests for the local distribution builder."""
import json
import os
from pathlib import Path
import runpy
import subprocess
import tempfile
import unittest
from unittest.mock import patch
import zipfile

D = runpy.run_path(str(Path(__file__).with_name("build-sloyka-dist.py")))


class DistributionTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="sloyka-test-")
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.repo = self.root / "repo"
        self.repo.mkdir()
        self.git("init", "-q")
        for name in D["MODULES"]:
            module = self.repo / "packages" / ("sloyka-" + name)
            (module / "src").mkdir(parents=True)
            (module / "src/Example.php").write_text("<?php // committed\n")
            (module / "composer.json").write_text(json.dumps({
                "name": D["PREFIX"] + name, "type": "library", "require": {"php": "^8.5"}
            }))
        self.git("add", "packages")
        self.commit()

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.repo), *args], text=True).strip()

    def commit(self):
        self.git("-c", "user.name=Fixture", "-c", "user.email=fixture@example.test",
                 "commit", "-qm", "snapshot")

    def test_auth_is_an_independent_opt_in(self):
        for name in ("console", "auth"):
            module = self.repo / "packages" / ("sloyka-" + name)
            (module / "src").mkdir(parents=True)
            (module / "src/Example.php").write_text("<?php // optional\\n")
            (module / "composer.json").write_text(json.dumps({
                "name": D["PREFIX"] + name, "type": "library", "require": {"php": "^8.5"}
            }))
        self.git("add", "packages")
        self.commit()
        for console, auth in ((False, False), (True, False), (False, True), (True, True)):
            out = self.root / f"dist-{console}-{auth}"
            index = D["build"](self.repo, out, "0.1.0", include_console=console, include_auth=auth)
            self.assertEqual(D["PREFIX"] + "console" in index, console)
            self.assertEqual(D["PREFIX"] + "auth" in index, auth)

    def test_route_helper_template_is_a_committed_resource(self):
        module = self.repo / "packages/sloyka-types"
        (module / "src/RouteGenerator.php").write_text("<?php\\n")
        helper = module / "resources/templates/route-helper.ts.tpl"
        helper.parent.mkdir(parents=True)
        helper.write_text("export type RouteName = keyof typeof routeData;\\n")
        (helper.parent / "ignored.ts.tpl").write_text("not shipped")
        self.git("add", "packages")
        self.commit()
        expected = helper.read_bytes()
        helper.write_text("dirty")
        out = self.root / "dist"
        D["build"](self.repo, out, "0.1.0")
        with zipfile.ZipFile(out / "sloyka-types-0.1.0.zip") as archive:
            self.assertEqual(archive.read("resources/templates/route-helper.ts.tpl"), expected)
            self.assertNotIn("resources/templates/ignored.ts.tpl", archive.namelist())
            self.assertNotIn("src/route-helper.ts", archive.namelist())
        helper.unlink()
        self.git("add", "-A")
        self.commit()
        with self.assertRaisesRegex(ValueError, "route helper template"):
            D["build"](self.repo, self.root / "missing", "0.1.0")

    def test_only_committed_snapshot(self):
        source = self.repo / "packages/sloyka-core/src"
        (source / "Example.php").write_text("<?php // dirty\n")
        (source / "Untracked.php").write_text("<?php // untracked\n")
        out = self.root / "dist"
        D["build"](self.repo, out, "0.1.0")
        with zipfile.ZipFile(out / "sloyka-core-0.1.0.zip") as archive:
            self.assertNotIn("src/Untracked.php", archive.namelist())
            self.assertEqual(archive.read("src/Example.php"), b"<?php // committed\n")

    def test_bundled_skills_are_versioned_snapshot_resources(self):
        module = self.repo / "packages/sloyka-core"
        skill = module / "resources/ai/skills/sloyka-development/SKILL.md"
        skill.parent.mkdir(parents=True)
        skill.write_text("---\\nname: sloyka-development\\ndescription: Development\\n---\\n")
        ignored = skill.parent / "notes.txt"
        ignored.write_text("not shipped")
        self.git("add", "packages")
        self.commit()
        committed = skill.read_bytes()
        skill.write_text("dirty")
        out = self.root / "dist"
        D["build"](self.repo, out, "0.1.0")
        with zipfile.ZipFile(out / "sloyka-core-0.1.0.zip") as archive:
            relative = skill.relative_to(module).as_posix()
            self.assertEqual(archive.read(relative), committed)
            self.assertNotIn(ignored.relative_to(module).as_posix(), archive.namelist())

    def test_verification_fixtures_use_commit(self):
        verify = runpy.run_path(str(Path(__file__).with_name("verify-sloyka-dist.py")))
        fixture = self.repo / "fixture.json"
        fixture.write_text('{"value": "committed"}')
        self.git("add", "fixture.json")
        self.commit()
        commit = D["snapshot"](self.repo)
        fixture.write_text('{"value": "dirty"}')
        out = self.root / "fixtures"
        verify["extract_fixtures"](self.repo, commit, out, ["fixture.json"])
        self.assertEqual(json.loads((out / "fixture.json").read_text()), {"value": "committed"})

    def test_isolated_composer_drops_inherited_application_configuration(self):
        isolated = runpy.run_path(str(Path(__file__).with_name("sloyka-composer-env.py")))["isolated_composer"]
        inherited = {
            "TASKS_DB_NAME": "fixture",
            "TASKS_DB_MARKER": "fixture",
            "SLOYKA_DB_NAME": "fixture",
            "SLOYKA_DB_PORT": "5432",
            "TASKS_VITE_ORIGIN": "http://127.0.0.1:5173",
            "TASKS_SESSION_DIR": "/fixture/legacy",
            "SLOYKA_VITE_ORIGIN": "http://127.0.0.1:5174",
            "SLOYKA_SESSION_DIR": "/fixture/current",
            "SLOYKA_APP_DEBUG": "1",
            "SLOYKA_PHP_BINARY": "/fixture/php",
            "SLOYKA_PHP_PORT": "8000",
            "SLOYKA_VITE_PORT": "5174",
            "COMPOSER_VENDOR_DIR": "/fixture/vendor",
            "COMPOSER_HOME": "/fixture/composer",
        }
        baseline = {"PATH": "/fixture/bin", "HOME": "/fixture/home"}
        with patch.dict(os.environ, baseline | inherited, clear=True):
            with patch("subprocess.check_output", side_effect=[str(self.root / "cache"), "true"]) as composer:
                env = isolated(self.repo, self.root / "home")
            self.assertEqual(dict(os.environ), baseline | inherited)
        forbidden = set(inherited) - {"COMPOSER_HOME"}
        for candidate in [env, *(call.kwargs["env"] for call in composer.call_args_list)]:
            self.assertFalse(forbidden.intersection(candidate))
            self.assertEqual(candidate["PATH"], baseline["PATH"])
            self.assertEqual(candidate["HOME"], baseline["HOME"])
        self.assertEqual(env["COMPOSER_HOME"], str(self.root / "home"))
        self.assertEqual(env["COMPOSER_DISABLE_NETWORK"], "1")

    def test_legacy_dependency_rejected(self):
        path = self.repo / "packages/sloyka-core/composer.json"
        data = json.loads(path.read_text())
        data["require"].update({"pepperfm/framework-http": "^0.1", "pepperfm/sloyka-http": "^9.9"})
        path.write_text(json.dumps(data))
        self.git("add", str(path))
        self.commit()
        with self.assertRaises(ValueError):
            D["build"](self.repo, self.root / "dist", "0.1.0")
        self.assertFalse((self.root / "dist").exists())

    def test_committed_symlink_rejected(self):
        (self.repo / "packages/sloyka-core/src/Linked.php").symlink_to("Example.php")
        self.git("add", "packages")
        self.commit()
        with self.assertRaises(ValueError):
            D["build"](self.repo, self.root / "dist", "0.1.0")
        self.assertFalse((self.root / "dist").exists())


if __name__ == "__main__":
    unittest.main()
