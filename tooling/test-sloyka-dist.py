#!/usr/bin/env python3
"""Regression tests for the local distribution builder."""
import json
from pathlib import Path
import runpy
import subprocess
import tempfile
import unittest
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
            module = self.repo / "packages" / name
            (module / "src").mkdir(parents=True)
            (module / "src/Example.php").write_text("<?php // committed\n")
            (module / "composer.json").write_text(json.dumps({
                "name": D["OLD"] + name, "type": "library", "require": {"php": "^8.5"}
            }))
        self.git("add", "packages")
        self.commit()

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.repo), *args], text=True).strip()

    def commit(self):
        self.git("-c", "user.name=Fixture", "-c", "user.email=fixture@example.test",
                 "commit", "-qm", "snapshot")

    def test_only_committed_snapshot(self):
        source = self.repo / "packages/core/src"
        (source / "Example.php").write_text("<?php // dirty\n")
        (source / "Untracked.php").write_text("<?php // untracked\n")
        out = self.root / "dist"
        D["build"](self.repo, out, "0.1.0")
        with zipfile.ZipFile(out / "sloyka-core-0.1.0.zip") as archive:
            self.assertNotIn("src/Untracked.php", archive.namelist())
            self.assertEqual(archive.read("src/Example.php"), b"<?php // committed\n")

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

    def test_collision_rejected(self):
        path = self.repo / "packages/core/composer.json"
        data = json.loads(path.read_text())
        data["require"].update({"pepperfm/framework-http": "^0.1", "pepperfm/sloyka-http": "^9.9"})
        path.write_text(json.dumps(data))
        self.git("add", str(path))
        self.commit()
        with self.assertRaises(ValueError):
            D["build"](self.repo, self.root / "dist", "0.1.0")
        self.assertFalse((self.root / "dist").exists())

    def test_committed_symlink_rejected(self):
        (self.repo / "packages/core/src/Linked.php").symlink_to("Example.php")
        self.git("add", "packages")
        self.commit()
        with self.assertRaises(ValueError):
            D["build"](self.repo, self.root / "dist", "0.1.0")
        self.assertFalse((self.root / "dist").exists())


if __name__ == "__main__":
    unittest.main()
