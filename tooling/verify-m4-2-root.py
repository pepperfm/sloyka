"""Independent current PHP 8.6 dev harness and installer executable syntax."""
import os
from pathlib import Path
import runpy
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
M1 = runpy.run_path(str(ROOT/"tooling/verify-m1.py"))
run = M1["run"]


def main():
    with tempfile.TemporaryDirectory(prefix="m42-root-") as directory:
        work = Path(directory).resolve()
        source = work/"source"
        source.mkdir()
        M1["copy_source"](source)
        env = {k:v for k,v in os.environ.items() if not k.startswith("COMPOSER")}
        env["COMPOSER_HOME"] = str(work/"composer-home")
        env["COMPOSER_CACHE_DIR"] = run(ROOT,["composer","config","cache-dir","--absolute"],env).strip()
        M1["install"](source/M1["HTTP"],env,source,M1["HTTP_GRAPH"])
        M1["install"](source,env,source)
        run(source,["composer","test"],env,verbose=True)
        run(source,["composer","analyse"],env,verbose=True)
        style = dict(env,PATH=env["PHP_CS_FIXER_PHP_DIR"]+os.pathsep+env["PATH"])
        run(source,["composer","style:check"],style,verbose=True)
        for path in sorted((source/"installer").rglob("*")):
            if path.is_file() and (path.suffix==".php" or path.name in ("bake","migrate","types-generate","sloyka")):
                run(source,["php","-l",str(path.relative_to(source))],env)
        run(source,["composer","validate","--strict","--no-interaction"],env)
        for path in ("installer","packages/console","installer/templates/http","installer/templates/vue"):
            run(source/path,["composer","validate","--strict","--no-check-publish","--no-interaction"],env)
    print("Independent PHP 8.6 root harness, installer executable lint and manifests PASS",flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
