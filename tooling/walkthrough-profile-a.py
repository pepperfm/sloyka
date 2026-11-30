"""Interactive review of one prepared disposable Profile A app; no user DB."""
from pathlib import Path
import argparse
import runpy
import tempfile

R = runpy.run_path(str(Path(__file__).with_name("replay-profile-a3.py")))
V, S, X, PROFILE = R["V"], R["S"], R["X"], R["PROFILE"]

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--variant", choices=V["VARIANTS"], required=True)
    parser.add_argument("--stage", choices=("a2","a3","a4"), default="a2")
    parser.add_argument("--smoke", action="store_true", help="Verify prepared UI endpoint and cleanup without interactive input")
    args = parser.parse_args()
    variant = args.variant
    V["INTEGRITY"]["verify_sources"]()
    with tempfile.TemporaryDirectory(prefix="profile-walkthrough-") as directory:
        work = Path(directory)
        env = S["environment"](work)
        V["INTEGRITY"]["verify_tools"](env)
        app = R["copied_app"](work, variant)
        X["verify_base"](variant, app)
        V["prepare"](variant, app, env)
        with V["disposable"]() as cluster:
            V["migrate"](variant, app, cluster, env)
            V["seed"](cluster, variant)
            owner = V["endpoint"](cluster, variant, "owner", env)
            runtime = V["endpoint"](cluster, variant, "runtime", env)
            if args.stage in ("a3","a4"):
                X["A3"][variant](app)
                R["migration"](variant, app, owner)
                if args.stage == "a4":
                    X["a4_server"](variant, app)
                    X["a4_repair"](variant, app)
                R["positive"](variant, app, env)
            V["probe"](variant, app, runtime)
            with S["serve"](variant, app, runtime):
                print("Disposable sources:", app, flush=True)
                print("Open:", S["BASE"] + "/tasks", flush=True)
                print("Compare source and UI. Enter or Ctrl+C closes the owned server and DB.", flush=True)
                if args.smoke:
                    client = V["C"]["Client"](S["BASE"], variant)
                    client.initialize()
                    S["check"](client.get()[0] == 200 and len(client.get()[1]) == 20, "Walkthrough list drift")
                    if args.stage == "a4":
                        S["check"](S["M2"]["http"](S["PORT"], "/work/1")[0] == 200, "Walkthrough new page unavailable")
                        S["check"](S["M2"]["http"](S["PORT"], "/tasks/1")[0] == 404, "Walkthrough old page accepted")
                    else:
                        S["check"](S["M2"]["http"](S["PORT"], "/tasks/1")[0] == 200, "Walkthrough detail unavailable")
                else:
                    input()
            S["M2"]["port_free"](S["PORT"])
            cluster_root = cluster.root
        S["check"](not cluster_root.exists() and cluster.proc.poll() is not None, "Walkthrough DB cleanup failed")
    S["check"](not work.exists(), "Walkthrough source cleanup failed")
    if args.smoke:
        print(f"PASS walkthrough {variant} {args.stage}: HTTP and owned resource cleanup", flush=True)
    V["INTEGRITY"]["verify_sources"]()

if __name__ == "__main__":
    V["M1"]["run_cli"](main)
