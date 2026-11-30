"""Negative controls for the final M3 gate; no working-tree mutations."""
from pathlib import Path
import json
import runpy
import tempfile
import unittest

GATE = runpy.run_path(str(Path(__file__).with_name("verify-m3.py")))
M1 = GATE["M1"]
HISTORICAL = Path(__file__).with_name("verify-historical-m3.py")


class GateTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory(prefix="m3-gate-test-")
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)
        if HISTORICAL.is_file():
            runpy.run_path(str(HISTORICAL))["extract"](self.root)
        else:
            M1["copy_source"](self.root)

    def test_baseline_and_snapshot(self):
        GATE["verify_frozen_graphs"](self.root)
        GATE["verify_snapshot"](self.root, GATE["snapshot"](self.root))

    def test_runtime_version_drift(self):
        file = self.root / M1["TASKS"] / "composer.lock"
        lock = json.loads(file.read_text())
        lock["packages"][0]["version"] = "0.0.0"
        file.write_text(json.dumps(lock))
        with self.assertRaisesRegex(AssertionError, "Frozen runtime graph drift"):
            GATE["verify_frozen_graphs"](self.root)

    def test_dev_version_drift(self):
        file = self.root / M1["TASKS"] / "composer.lock"
        lock = json.loads(file.read_text())
        lock["packages-dev"][0]["version"] = "0.0.0"
        file.write_text(json.dumps(lock))
        with self.assertRaisesRegex(AssertionError, "Frozen dev graph drift"):
            GATE["verify_frozen_graphs"](self.root)

    def test_generator_runtime_leak(self):
        file = self.root / M1["TASKS"] / "composer.lock"
        lock = json.loads(file.read_text())
        package = next(p for p in lock["packages-dev"] if p["name"] == "pepperfm/framework-types")
        lock["packages-dev"].remove(package)
        lock["packages"].append(package)
        file.write_text(json.dumps(lock))
        with self.assertRaisesRegex(AssertionError, "Frozen runtime graph drift"):
            GATE["verify_frozen_graphs"](self.root)
        with self.assertRaisesRegex(AssertionError, "Dev-only types in runtime lock"):
            M1["verify_manifest_paths"](file.parent, self.root)

    def test_changed_generated_artifact(self):
        before = GATE["snapshot"](self.root)
        file = self.root / GATE["GENERATED"][0]
        file.write_text(file.read_text() + "// changed\n")
        with self.assertRaisesRegex(AssertionError, "Source artifact drift"):
            GATE["verify_snapshot"](self.root, before)

    def test_missing_and_extra_generated_artifacts(self):
        before = GATE["snapshot"](self.root)
        file = self.root / GATE["GENERATED"][0]
        original = file.read_bytes()
        file.unlink()
        with self.assertRaisesRegex(AssertionError, "Missing or linked source artifact"):
            GATE["verify_snapshot"](self.root, before)
        file.write_bytes(original)
        (file.parent / "unrelated.ts").write_text("extra")
        with self.assertRaisesRegex(AssertionError, "Unexpected generated source file"):
            GATE["verify_snapshot"](self.root, before)


if __name__ == "__main__":
    M1["run_cli"](unittest.main)
