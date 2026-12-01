"""Reproduce the two M5 auth profiles without touching the root vendor or global Composer home."""
from pathlib import Path
import json
import os
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[3]
SOURCE = Path(__file__).parent


def run(args, cwd, env):
    result = subprocess.run(args, cwd=cwd, env=env, text=True, stdout=subprocess.PIPE,
                            stderr=subprocess.STDOUT, timeout=120)
    print(cwd.name, " ".join(args), "exit", result.returncode, flush=True)
    if result.stdout and (result.returncode or args[0] == "php" or "audit" in args):
        print(result.stdout.strip(), flush=True)
    result.check_returncode()


def main():
    env = {k: v for k, v in os.environ.items() if not k.startswith("COMPOSER")}
    cache = subprocess.check_output(["composer", "config", "cache-dir", "--absolute"],
                                    cwd=ROOT, env=env, text=True).strip()
    with tempfile.TemporaryDirectory(prefix="sloyka-m5-auth-") as directory:
        work = Path(directory)
        env.update(COMPOSER_HOME=str(work / "home"), COMPOSER_CACHE_DIR=cache)
        for profile in ("minimal", "security-http"):
            target = work / profile
            target.mkdir()
            for name in ("composer.json", "composer.lock"):
                shutil.copy2(SOURCE / profile / name, target / name)
            shutil.copy2(SOURCE / "probe.php", target / "probe.php")
            run(["composer", "validate", "--strict", "--no-interaction"], target, env)
            run(["composer", "install", "--no-dev", "--no-interaction", "--no-plugins", "--no-scripts",
                 "--no-progress", "--prefer-dist"], target, env)
            run(["composer", "check-platform-reqs", "--no-dev"], target, env)
            run(["composer", "audit", "--locked", "--no-dev", "--no-interaction"], target, env)
            lock = json.loads((target / "composer.lock").read_text())
            installed = json.loads((target / "vendor/composer/installed.json").read_text())
            expected = {p["name"]: p["version"] for p in lock["packages"]}
            actual = {p["name"]: p["version"] for p in installed["packages"]}
            if expected != actual or installed["dev"]:
                raise RuntimeError("Independent runtime graph mismatch")
            print(profile, len(actual), "runtime packages", flush=True)
            run(["php", "probe.php", profile], target, env)
    print("M5 auth profiles PASS", flush=True)


if __name__ == "__main__":
    main()
