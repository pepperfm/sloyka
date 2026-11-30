"""Reproduce the recorded A1 snapshots, not a new-project speed measurement."""
from pathlib import Path
from contextlib import ExitStack
import runpy
import tempfile
import time

S=runpy.run_path(str(Path(__file__).with_name("profile-a-support.py")))
ROOT,PROFILE=S["ROOT"],S["PROFILE"]
INTEGRITY=runpy.run_path(str(Path(__file__).with_name("profile-a-integrity.py")))

def main():
    INTEGRITY["verify_sources"]()
    for variant in ("laravel","nuxt"):
        with tempfile.TemporaryDirectory(prefix="profile-a1-replay-") as directory:
            work=Path(directory);app=work/variant;env=S["environment"](work)
            INTEGRITY["verify_tools"](env)
            start=time.monotonic()
            S["run"](ROOT,["python3","-B",str(ROOT/"tooling/restore-profile-baseline.py"),str(PROFILE/"baselines"/(variant+"-a1.json")),str(app)],env)
            restored=time.monotonic()
            if variant=="laravel":
                S["run"](app,["composer","install","--no-scripts","--no-plugins","--no-progress","--no-interaction"],env)
                S["run"](app,["php","artisan","package:discover"],env)
                S["run"](app,["php","artisan","wayfinder:generate","--skip-database"],env)
            S["run"](app,["bun","install","--frozen-lockfile"],env,timeout=180)
            installed=time.monotonic()
            with ExitStack() as stack:
                if variant=="laravel":
                    stack.enter_context(S["server"](app,["bun","run","dev","--host","127.0.0.1","--port","45181","--strictPort"],env,45181,"/@vite/client"))
                    stack.enter_context(S["serve"](variant,app,env))
                else:
                    stack.enter_context(S["server"](app,["bun","run","dev","--host","127.0.0.1","--port",str(S["PORT"])],env,S["PORT"],"/tasks"))
                ready=time.monotonic()
                S["browser"](app,env,"a1")
                tested=time.monotonic()
            print(variant,"A1 familiar replay seconds",{"restore":round(restored-start,3),"install":round(installed-restored,3),"dev_ready":round(ready-installed,3),"browser":round(tested-ready,3)},flush=True)

if __name__=="__main__":S["M1"]["run_cli"](main)
