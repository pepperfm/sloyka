"""Regression-first controls for M4 acceptance, without changing source files."""
from pathlib import Path
import json
import runpy
import tempfile
import unittest

HERE = Path(__file__).resolve().parent
G = runpy.run_path(str(HERE / "verify-m4-graphs.py"))
M1 = G["M1"]


class GateTest(unittest.TestCase):
    def test_db_only_version_drift_even_if_manifest_agrees(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            for path in (G["GRAPH"], G["BASE"]):
                (root / path).parent.mkdir(parents=True, exist_ok=True)
                (root / path).write_bytes((G["ROOT"] / path).read_bytes())
            manifest = json.loads((root / G["GRAPH"]).read_text())
            for path in manifest["locks"]:
                (root / path).parent.mkdir(parents=True, exist_ok=True)
                (root / path).write_bytes((G["ROOT"] / path).read_bytes())
            lock = root / G["DB"]
            source = json.loads(lock.read_text())
            for package in source["packages"]:
                if package["name"] == "php-di/php-di":
                    package["version"] = "0.0.0"
            lock.write_text(json.dumps(source))
            manifest["locks"][G["DB"]]["runtime"]["php-di/php-di"] = "0.0.0"
            (root / G["GRAPH"]).write_text(json.dumps(manifest))
            with self.assertRaisesRegex(AssertionError, "version drift"):
                G["verify"](root)

    def test_independent_graph_comparison(self):
        with self.assertRaisesRegex(AssertionError, "version drift"):
            M1["verify_consumer_versions"]({"shared": "1"}, {"shared": "0"}, {"shared": "1"})

    def test_cached_advisories_rejected(self):
        with self.assertRaisesRegex(AssertionError, "fresh"):
            M1["verify_audit_output"]("https://repo.packagist.org could not be fully loaded (curl error 28), package information was loaded from the local cache and may be out of date\nNo security vulnerability advisories found.\n")

    def test_audit_success_and_missing_evidence(self):
        M1["verify_audit_output"]("No security vulnerability advisories found.\n")
        with self.assertRaisesRegex(AssertionError, "fresh"):
            M1["verify_audit_output"]("")


if __name__ == "__main__":
    unittest.main()
