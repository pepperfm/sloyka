"""Isolated Composer configuration for local Sloyka verification."""
import json
import os
from pathlib import Path
import subprocess


def isolated_composer(root, home, *, offline=True):
    # Read the existing cache location once; don't inherit auth, plugin configuration,
    # vendor/bin overrides, or other Composer environment flags into test consumers.
    app_keys = {
        "TASKS_VITE_ORIGIN", "TASKS_SESSION_DIR",
        "SLOYKA_VITE_ORIGIN", "SLOYKA_SESSION_DIR", "SLOYKA_APP_DEBUG",
        "SLOYKA_PHP_BINARY", "SLOYKA_PHP_PORT", "SLOYKA_VITE_PORT",
    }
    # The runners start disposable consumers; application settings must be
    # supplied by the specific scenario, never inherited from the shell.
    env = {k: v for k, v in os.environ.items()
           if not k.startswith(("COMPOSER", "TASKS_DB_", "SLOYKA_DB_")) and k not in app_keys}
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
