"""Require exact recorded experiment results, not merely child exit zero."""
from pathlib import Path
import json
import re

PROFILE = Path(__file__).resolve().parents[1] / "research/profile-a"
VARIANTS = ("framework", "laravel", "nuxt")
STAGES = ("prepare", "a3", "a4", "a5")
FUNCTIONAL = (
    "PASS A3 HTTP legacy/required/invalid/create/complete/restart",
    "PASS A3 schema/migration/rollback",
    "PASS A4 rename/redirect/old 404/restart",
    "PASS A5 validation/missing/diagnosis/repair",
)
STATIC = {
    "framework": (
        ("A3 page", "src/Pages/Tasks/Show.vue", {"2339"}, "Property 'trim' does not exist"),
        ("A3 form", "src/Pages/Tasks/Index.vue", {"2345", "2741"}, "Property 'priority' is missing"),
        ("A4 stale route", "src/Pages/Tasks/Index.vue", {"2345"}, "tasks.show"),
        ("A4 missing parameter", "src/Pages/Tasks/Index.vue", {"2345"}, "Source has 1 element(s) but target requires 2"),
    ),
    "laravel": (
        ("A3 page", None, set(), "priority=42"),
        ("A3 form", "resources/js/Pages/Tasks/Index.vue", {"2345", "2741"}, "Property 'priority' is missing"),
        ("A4 stale route", "resources/js/Pages/Tasks/Index.vue", {"2614"}, "has no exported member 'show'"),
        ("A4 missing parameter", None, set(), "undefined.toString in Wayfinder"),
    ),
    "nuxt": (
        ("A3 page", "app/pages/tasks/[id].vue", {"2339"}, "Property 'trim' does not exist"),
        ("A3 form", "app/pages/tasks/index.vue", {"2345", "2741"}, "Property 'priority' is missing"),
        ("A4 stale route", "app/pages/tasks/index.vue", {"2345", "2322"}, "tasks-id"),
        ("A4 missing parameter", "app/pages/tasks/index.vue", {"2322"}, "Property 'id' is missing"),
    ),
}
CLI = {
    "framework": ("php bin/migrate migrations:status --no-interaction", "TASKS_DB_SOCKET"),
    "laravel": ("php artisan migrate:status --no-interaction", "DB_HOST"),
    "nuxt": ("node bin/migrate.mjs up", "PROFILE_DB_HOST"),
}

def check(value, reason):
    if not value:
        raise AssertionError(reason)

def require_diag(code, output, filename, codes, expected):
    diagnostics = re.findall(r"^(.+?)\(\d+,\d+\): error TS(\d+): (.*(?:\n[ \t]+.*)*)$", output, re.M)
    check(code > 0 and diagnostics, "Missing intended static diagnostic")
    check(all(path == filename or path.endswith("/" + filename) for path, _, _ in diagnostics), "Unrelated static diagnostic file")
    check(all(number in codes and expected in message for _, number, message in diagnostics), "Wrong static diagnostic symbol/code")
    return diagnostics

def verify_output(output):
    baseline = json.loads((PROFILE / "baselines/a2-manifest.json").read_text())
    expected = json.loads((PROFILE / "baselines/a3-a5-manifest.json").read_text())
    lines = output.splitlines()
    markers = ["A2 digest " + v + " " + baseline[v]["sourceDigest"] for v in VARIANTS]
    check(all(lines.count(marker) == 1 for marker in markers), "Missing or duplicate experiment baseline")
    starts = [lines.index(marker) for marker in markers]
    check(starts == sorted(starts), "Experiment variant order drift")
    for variant, start, end in zip(VARIANTS, starts, starts[1:] + [len(lines)]):
        segment = lines[start:end]
        evidence_indices = [i for i,line in enumerate(segment) if line.startswith("EVIDENCE ")]
        check(len(evidence_indices) == len(STAGES), "Missing or duplicate stage evidence: " + variant)
        bounds = dict(zip(STAGES, zip([-1, *evidence_indices[:-1]], evidence_indices)))
        def in_stage(index, stage):
            lo, hi = bounds[stage]
            return lo < index < hi
        seen_diagnostics = set()
        for marker in FUNCTIONAL:
            check(segment.count(marker) == 1, "Missing or duplicate experiment scenario: " + variant + " " + marker)
            check(in_stage(segment.index(marker), marker.split()[1].lower()), "Functional scenario outside its stage: " + marker)
        for label, file, codes, symbol in STATIC[variant]:
            hits = [i for i,line in enumerate(segment) if line.startswith(label + " static ")]
            check(len(hits) == 1, "Missing or duplicate static outcome: " + label)
            i = hits[0]
            check(in_stage(i, label.split()[0].lower()), "Static result outside its stage: " + label)
            line = segment[i]
            if file is None:
                exact = label + (" static FAIL (exit 0); runtime mismatch detected: priority=42" if label == "A3 page" else " static FAIL (exit 0); runtime diagnostic PASS")
                check(line == exact, "Unexpected runtime alternative: " + label)
                if label != "A3 page":
                    check(segment.count("Expected runtime diagnostic: " + symbol) == 1 and segment.count("PASS a4-missing browser") == 1, "Missing runtime diagnostic")
            else:
                match = re.fullmatch(re.escape(label) + r" static PASS ([1-9]\d*) (.*)", line)
                check(match is not None, "Invalid static result: " + label)
                j = i + 1
                while j < len(segment) and (not segment[j].strip() or segment[j].startswith((" ", "\t", "$ ", "ℹ ")) or re.match(r"^.+?\(\d+,\d+\): error TS\d+:", segment[j])):
                    j += 1
                require_diag(int(match[1]), "\n".join([match[2], *segment[i+1:j]]), file, codes, symbol)
                seen_diagnostics.update(range(i, j))
        for i, line in enumerate(segment):
            if re.search(r"\berror TS\d+:", line):
                check(i in seen_diagnostics, "Unrelated static diagnostic outside expected block")
        command, key = CLI[variant]
        cli = f"A5 CLI {command} before=0 failed=1 after=0 endpoint=ENOENT restore={key}"
        check(segment.count(cli) == 1, "Missing or invalid CLI diagnosis: " + variant)
        check(in_stage(segment.index(cli), "a5"), "CLI diagnosis outside its stage")
        for mode in ("a3", "a4", "a4-restart"):
            check(segment.count("PASS " + mode + " browser") == 1, "Missing browser scenario: " + variant + " " + mode)
            check(in_stage(segment.index("PASS " + mode + " browser"), mode.split("-")[0]), "Browser scenario outside its stage")
        if variant == "laravel":
            for marker in ("Expected runtime diagnostic: undefined.toString in Wayfinder", "PASS a4-missing browser"):
                check(in_stage(segment.index(marker), "a4"), "Runtime alternative outside its stage")
        check(sum(line.startswith("A5 " + variant + " PASS; replay elapsed ") for line in segment) == 1, "Experiment not complete: " + variant)
        records = [json.loads(line.removeprefix("EVIDENCE ")) for line in segment if line.startswith("EVIDENCE ")]
        check([record["stage"] for record in records] == list(STAGES), "Missing or unordered stage evidence: " + variant)
        digest = baseline[variant]["sourceDigest"]
        for record in records:
            check(record["variant"] == variant and record["startDigest"] == digest, "Broken source digest chain: " + variant)
            digest = record["finishDigest"]
            check(record["replaySeconds"] > 0, "Invalid elapsed time")
            actual = {k:v for k,v in record.items() if k != "replaySeconds"}
            check(actual == expected[variant][record["stage"]], "Frozen stage evidence drift: " + variant + " " + record["stage"])
    print("Profile A3–A5 mandatory scenarios, diagnostics and frozen source evidence PASS", flush=True)
