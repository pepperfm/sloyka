"""Current M4 exact lock graphs; historical M3 remains immutable."""
from pathlib import Path
import json
import runpy

M1 = runpy.run_path(str(Path(__file__).with_name("verify-m1.py")))
ROOT = M1["ROOT"]
check = M1["check"]
GRAPH = Path("tests/Fixtures/Distribution/sloyka-0.2-graphs.json")
M4 = GRAPH.with_name("m4-graphs.json")
BASE = Path("tests/Fixtures/Distribution/m3-graphs.json")
DB = "tests/Fixtures/Distribution/database-only/composer.lock"
TASKS = "examples/tasks-current/composer.lock"
DATABASE = {"pepperfm/sloyka-database", "doctrine/dbal", "doctrine/deprecations", "psr/cache", "psr/log"}

REMOVED_FORMATTER_PACKAGES = {
    "clue/ndjson-react",
    "composer/pcre",
    "composer/semver",
    "composer/xdebug-handler",
    "ergebnis/agent-detector",
    "evenement/evenement",
    "fidry/cpu-core-counter",
    "friendsofphp/php-cs-fixer",
    "react/cache",
    "react/child-process",
    "react/dns",
    "react/event-loop",
    "react/promise",
    "react/socket",
    "react/stream",
    "symfony/filesystem",
    "symfony/options-resolver",
    "symfony/polyfill-php80",
    "symfony/polyfill-php81",
}

def verify(root):
    current = json.loads((root / GRAPH).read_text())
    historical_m4 = json.loads((root / M4).read_text())
    baseline = json.loads((root / BASE).read_text())
    def current_path(path):
        return path.replace("examples/tasks/", "examples/tasks-current/")
    def current_versions(graph):
        return {name.replace("pepperfm/framework-", "pepperfm/sloyka-", 1) if name.startswith("pepperfm/framework-") else name: "0.2.12" if name.startswith("pepperfm/framework-") else version
                for name, version in graph.items()}
    projected = {current_path(path): {label: current_versions(graph) for label, graph in groups.items()}
                 for path, groups in historical_m4["locks"].items()}
    # Core DX adds VarDumper to the two consumers without an existing HTTP graph.
    core_dx = {"symfony/polyfill-mbstring": "v1.43.3", "symfony/var-dumper": "v8.2.0"}
    for path in ("tests/Fixtures/Distribution/core-only/composer.lock", DB):
        projected[path]["runtime"].update(core_dx)
    check(current["locks"] == projected, "Current graph differs from M4 projection and approved Core DX additions")
    baseline["locks"] = {current_path(path): {label: current_versions(graph) for label, graph in groups.items()}
                         for path, groups in baseline["locks"].items()}
    check(current["historical_commit"] == "5ae2ea43fa067db0c54055d19de2d52f7df28aed", "Wrong historical provenance")
    check(current["stage"] == "sloyka-0.2-namespace", "Wrong namespace checkpoint")
    check(set(current["locks"]) == set(baseline["locks"]) | {DB}, "Incomplete M4 graphs")
    for path, groups in current["locks"].items():
        lock = json.loads((root / path).read_text())
        for label, key in (("runtime", "packages"), ("dev", "packages-dev")):
            actual = {p["name"]: p["version"] for p in lock[key]}
            removed = REMOVED_FORMATTER_PACKAGES if (path, label) == ("composer.lock", "dev") else set()
            expected_graph = {name: version for name, version in groups[label].items() if name not in removed}
            if (path, label) == ("composer.lock", "dev"):
                expected_graph.update({"laravel/prompts": "v0.3.28", "pepperfm/sloyka-auth": "0.2.14"})
            check(len(actual) == len(lock[key]) and actual == expected_graph, f"M4 {label} graph drift: {path}")
            if path in baseline["locks"]:
                historical = baseline["locks"][path][label]
                check(all(actual.get(k) == v for k,v in historical.items() if k not in removed), f"M3 version drift: {path}")
        check(not set(groups["runtime"]) & set(groups["dev"]), "Duplicate runtime/dev names")
        check("doctrine/migrations" not in groups["runtime"], "Migration runtime leak")
        if path not in (DB, TASKS):
            check(not {"pepperfm/sloyka-database", "doctrine/dbal"} & set(groups["runtime"]), "Unexpected DB runtime leak")
    expected = {"composer.lock": (0,104), TASKS: (33,26), DB: (12,0),
                "examples/minimal-http/composer.lock": (21,0),
                "tests/Fixtures/Distribution/core-only/composer.lock": (7,0),
                "tests/Fixtures/Distribution/frontend-only/composer.lock": (22,0)}
    for path,(runtime,dev) in expected.items():
        groups = current["locks"][path]
        check((len(groups["runtime"]),len(groups["dev"])) == (runtime,dev), "Unexpected graph counts: " + path)
    root_graph = {name: version for name, version in current["locks"]["composer.lock"]["dev"].items()
                  if name not in REMOVED_FORMATTER_PACKAGES}
    root_graph.update({"laravel/prompts": "v0.3.28", "pepperfm/sloyka-auth": "0.2.14"})
    for path, groups in current["locks"].items():
        if path != "composer.lock":
            M1["verify_consumer_versions"](root_graph, groups["runtime"], groups["dev"])
    core = baseline["locks"]["tests/Fixtures/Distribution/core-only/composer.lock"]["runtime"]
    check(set(current["locks"][DB]["runtime"]) == set(core) | set(core_dx) | DATABASE, "DB-only dependency boundary")
    check(set(current["locks"][TASKS]["runtime"]) == M1["TASKS_GRAPH"], "Tasks runtime graph drift")
    check("doctrine/migrations" in current["locks"][TASKS]["dev"], "Missing migration dev dependency")
    print("M4 graphs: 7/21/22/12/33 runtime; root dev 87 (auth opt-in dev only), Tasks dev 26 PASS", flush=True)


if __name__ == "__main__":
    verify(ROOT)
