#!/usr/bin/env python3
"""Build the DocuKnow Pro store zip: ~/Desktop/docuknow-plugin/docuknow-pro-<version>.zip

Run after update_version.py:
    python3 scripts/build_zip.py

The zip holds one top folder, docuknow-pro/, with the plugin files only.
Left out: scripts, tests, dist, _to_delete, addons (separate zips), git and OS files.
"""
import os
import re
import sys
import zipfile
from pathlib import Path

root = Path(__file__).resolve().parent.parent
main = root / "docuknow-pro.php"
if not main.exists():
    print("[ERROR] docuknow-pro.php not found. Run this from the DocuKnow Pro folder.")
    sys.exit(1)

m = re.search(r"\*\s*Version:\s*(\S+)", main.read_text(encoding="utf-8"), re.IGNORECASE)
if not m:
    print("[ERROR] No Version header found.")
    sys.exit(1)
version = m.group(1)

SKIP_DIRS = {"scripts", "tests", "dist", "_to_delete", "addons", ".git", ".patch-backups", "node_modules", "__pycache__"}
SKIP_FILES = {".DS_Store", ".gitignore", "readme.md"}

# All rebuilds go to ~/Desktop/docuknow-plugin (override: DOCUKNOW_BUILD_DIR)
out_dir = Path(os.environ.get("DOCUKNOW_BUILD_DIR") or Path.home() / "Desktop" / "docuknow-plugin")
out_dir.mkdir(parents=True, exist_ok=True)
out = out_dir / f"docuknow-pro-{version}.zip"
if out.exists():
    out.unlink()

count = 0
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
    for path in sorted(root.rglob("*")):
        rel = path.relative_to(root)
        if not path.is_file():
            continue
        if any(part in SKIP_DIRS for part in rel.parts) or path.name in SKIP_FILES or path.suffix == ".zip":
            continue
        z.write(path, f"docuknow-pro/{rel.as_posix()}")
        count += 1

print(f"[OK] {out}  ({count} files, version {version})")
