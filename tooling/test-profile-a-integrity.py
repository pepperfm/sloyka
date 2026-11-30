"""Regression checks for profile A provenance guards (no application or DB mutation)."""
from pathlib import Path
import hashlib
import json
import runpy
import tempfile
import unittest
from unittest.mock import patch

I=runpy.run_path(str(Path(__file__).with_name("profile-a-integrity.py")))
sha=I["sha"]


class IntegrityTests(unittest.TestCase):
    def test_outer_snapshot_digest_rejects_rehashed_content(self):
        with tempfile.TemporaryDirectory() as d:
            snapshot=Path(d)/"a1.json"
            def write(value):
                snapshot.write_text(json.dumps({"test.txt":{"text":value,"sha256":hashlib.sha256(value.encode()).hexdigest(),"mode":420}}))
            write("original")
            expected=sha(snapshot)
            I["verify_snapshot"](snapshot,expected)
            write("mutated") # valid internal hash, wrong frozen snapshot
            with self.assertRaisesRegex(AssertionError,"Snapshot digest drift"):
                I["verify_snapshot"](snapshot,expected)

    def test_source_guard_rejects_changed_and_extra_files(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            profile=root/"research/profile-a"
            (profile/"baselines").mkdir(parents=True)
            starter=profile/"starter-sources.json"
            starter.write_text("{}")
            (profile/"manifest.json").write_text(json.dumps({"starterSourcesSha256":sha(starter)}))
            manifest={}
            files=[]
            for variant in ("framework","laravel","nuxt"):
                prefix="examples/tasks/" if variant=="framework" else "research/controls/"+variant+"/"
                name=prefix+"app.txt"
                file=root/name
                file.parent.mkdir(parents=True)
                file.write_text("original")
                files.append(name)
                entries={"app.txt":sha(file)}
                entry={"files":entries,"sourceDigest":hashlib.sha256(json.dumps(entries,sort_keys=True).encode()).hexdigest()}
                if variant!="framework":
                    snapshot=profile/"baselines"/(variant+"-a1.json")
                    snapshot.write_text("{}")
                    entry["a1SnapshotSha256"]=sha(snapshot)
                manifest[variant]=entry
            (profile/"baselines/a2-manifest.json").write_text(json.dumps(manifest))
            def git(args,**kwargs):
                return ("\n".join(files)+"\n").encode() if args==["git","ls-files"] else b""
            with patch("subprocess.check_output",side_effect=git):
                I["verify_sources"](root,profile)
                target=root/files[-1]
                target.write_text("mutant")
                with self.assertRaisesRegex(AssertionError,"A2 source file drift: nuxt"):
                    I["verify_sources"](root,profile)
                target.write_text("original")
                extra=target.parent/"extra.txt"
                extra.write_text("unrecorded")
                files.append(extra.relative_to(root).as_posix())
                with self.assertRaisesRegex(AssertionError,"A2 source file drift: nuxt"):
                    I["verify_sources"](root,profile)

    def test_tool_version_guard(self):
        with tempfile.TemporaryDirectory() as d:
            profile=Path(d)
            (profile/"manifest.json").write_text(json.dumps({"php":"0.0.0"}))
            with self.assertRaisesRegex(AssertionError,"Tool version drift: php"):
                I["verify_tools"](None,profile)


if __name__=="__main__":
    unittest.main()
