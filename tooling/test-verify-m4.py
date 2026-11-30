"""Regression-first controls for M4 acceptance, without changing source files."""
from pathlib import Path
import json
import os
import subprocess
import sys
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


class ExperimentEvidenceTest(unittest.TestCase):
    E = runpy.run_path(str(HERE / "profile-experiment-evidence.py"))

    def fixture(self):
        return (self.E["PROFILE"] / "evidence/a3-a5-run.txt").read_text()

    def test_missing_cli_and_false_static_outcome(self):
        fixture = self.fixture()
        for bad in (
            fixture.replace("A3 page static PASS 2", "A3 page static PASS 0", 1),
            fixture.replace("Property 'trim' does not exist", "Property 'other' does not exist", 1),
            fixture.replace("before=0 failed=1 after=0", "before=0 failed=1 after=1", 1),
            fixture.replace("PASS a4-restart browser", "", 1),
            "\n".join(line for line in fixture.splitlines() if not line.startswith("A5 CLI ")),
            fixture.replace("src/CreateTaskInput.php", "invented.php", 1),
        ):
            with self.assertRaises(AssertionError):
                self.E["verify_output"](bad)

    def test_unrelated_diagnostic_after_blank_rejected(self):
        fixture = self.fixture()
        bad = fixture.replace(
            "Property 'trim' does not exist on type 'number'.",
            "Property 'trim' does not exist on type 'number'.\n\nOther.vue(1,1): error TS2307: unrelated", 1)
        self.assertNotEqual(bad, fixture)
        with self.assertRaisesRegex(AssertionError, "diagnostic"):
            self.E["verify_output"](bad)

    def test_scenario_stage_order_rejected(self):
        fixture = self.fixture()
        marker = self.E["FUNCTIONAL"][1]
        bad = fixture.replace(marker, "", 1).replace(self.E["FUNCTIONAL"][3], self.E["FUNCTIONAL"][3] + "\n" + marker, 1)
        with self.assertRaisesRegex(AssertionError, "stage"):
            self.E["verify_output"](bad)

    def test_missing_scenario_and_duplicate_rejected(self):
        fixture = self.fixture()
        self.E["verify_output"](fixture)
        marker = self.E["FUNCTIONAL"][0]
        for malformed in (fixture.replace(marker, "", 1), fixture.replace(marker, marker + "\n" + marker, 1)):
            with self.assertRaisesRegex(AssertionError, "scenario"):
                self.E["verify_output"](malformed)

    def test_static_false_pass_rejected(self):
        check = self.E["require_diag"]
        message = "src/Show.vue(3,2): error TS2339: Property 'trim' does not exist on type 'number'."
        check(2, message, "Show.vue", {"2339"}, "trim")
        for code, output in ((0,message),(2,"unrelated"),(2,message.replace("Show.vue","Other.vue")),(2,message.replace("2339","2345")),(2,message+"\nOther.vue(1,1): error TS2307: unrelated"),(2,message.replace("trim","other")+"\n$ unrelated trim")):
            with self.assertRaises(AssertionError):
                check(code, output, "Show.vue", {"2339"}, "trim")

    def test_missing_guarantee_and_broken_digest_rejected(self):
        fixture = self.fixture()
        with self.assertRaisesRegex(AssertionError, "missing parameter"):
            self.E["verify_output"]("\n".join(line for line in fixture.splitlines() if not line.startswith("A4 missing parameter static PASS")))
        lines = fixture.splitlines()
        for index,line in enumerate(lines):
            if line.startswith("EVIDENCE "):
                record = json.loads(line.removeprefix("EVIDENCE "))
                record["startDigest"] = "f"*64
                lines[index] = "EVIDENCE "+json.dumps(record)
                break
        with self.assertRaisesRegex(AssertionError,"digest chain"):
            self.E["verify_output"]("\n".join(lines))


class CaptureCleanupTest(unittest.TestCase):
    def test_timeout_and_cancel_stop_descendants(self):
        # The child creates a real descendant in the same process group.
        # Its SIGTERM handler proves group cleanup reached it.
        R = runpy.run_path(str(HERE / "replay-profile-a3.py"))
        gate = runpy.run_path(str(HERE.parent / "research/spikes/m4/gate_runner.py"))
        descendant = """import pathlib, signal, sys, time
root = pathlib.Path(sys.argv[1])
def stop(*args):
    (root / 'stopped').touch()
    sys.exit(0)
signal.signal(signal.SIGTERM, stop)
(root / 'ready').touch()
time.sleep(60)
"""
        child = """import signal, subprocess, sys, time
proc = subprocess.Popen([sys.executable, '-c', sys.argv[1], sys.argv[2]])
def stop(*args):
    proc.wait(timeout=3)
    sys.exit(0)
signal.signal(signal.SIGTERM, stop)
time.sleep(60)
"""
        for cancel in (False, True):
            with self.subTest(cancel=cancel), tempfile.TemporaryDirectory() as d:
                cmd = [sys.executable, "-c", child, descendant, d]
                with self.assertRaises(subprocess.TimeoutExpired):
                    if cancel:
                        wrapper = "import runpy,sys,os; r=runpy.run_path(sys.argv[1]); r['V']['M1']['run_cli'](lambda: r['capture'](sys.argv[2],sys.argv[3:],os.environ.copy(),60))"
                        gate["run_gate"]([sys.executable, "-B", "-c", wrapper, str(HERE / "replay-profile-a3.py"), d, *cmd], timeout=3, grace=15)
                    else:
                        R["capture"](d, cmd, os.environ.copy(), 3)
                self.assertTrue(Path(d, "ready").exists(), "Descendant did not start")
                self.assertTrue(Path(d, "stopped").exists(), "Descendant did not receive cleanup")



if __name__ == "__main__":
    unittest.main()
