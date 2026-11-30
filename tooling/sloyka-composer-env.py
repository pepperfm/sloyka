"""Isolated Composer configuration for local Sloyka verification."""
import json
import os
from pathlib import Path
import subprocess


def isolated_composer(root, home, *, offline=True):
    # Read the existing cache location once; don't inherit auth, plugin configuration,
    # vendor/bin overrides, or other Composer environment flags into test consumers.
    env = {k: v for k, v in os.environ.items() if not k.startswith("COMPOSER")}
    cache = subprocess.check_output(["composer", "config", "cache-dir", "--absolute"],
                                    cwd=root, env=env, text=True, timeout=20).strip()
    if not Path(cache).is_absolute():
        raise RuntimeError("Composer cache path is not absolute")
    home.mkdir(mode=0o700, exist_ok=False)
    (home / "config.json").write_text(json.dumps({"config": {
        "cache-dir": cache, "cache-read-only": True, "allow-plugins": False,
    }}) + "\n")
    env.update({"COMPOSER_HOME": str(home), "COMPOSER_CACHE_DIR": cache,
                "COMPOSER_CACHE_READ_ONLY": "1", "COMPOSER_NO_INTERACTION": "1"})
    if offline:
        env["COMPOSER_DISABLE_NETWORK"] = "1"
    result = subprocess.check_output(["composer", "config", "--global", "cache-read-only"],
                                     cwd=home, env=env, text=True, timeout=20).strip()
    if result.lower() not in ("true", "1"):
        raise RuntimeError("Composer cache read-only configuration not effective")
    return env
