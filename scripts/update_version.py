#!/usr/bin/env python3
"""DocuKnow release helper: sync version, update changelog, commit, tag and push.

Usage (run from the plugin folder):
    python3 scripts/update_version.py "Commit message" 1.0.2
    python3 scripts/update_version.py "Commit message"        # bumps the patch number
    python3 scripts/update_version.py 1.0.2                    # default commit message

The same file is used by both repositories. It detects which plugin it is in:
    docuknow.php      -> DocuKnow (core)  -> github.com/cygnusorbit/docuknow
    docuknow-pro.php  -> DocuKnow Pro     -> github.com/cygnusorbit/docuknow-pro
"""
import re
import subprocess
import sys
from pathlib import Path

UPDATED = []  # files whose version was synced

GITHUB_OWNER = "cygnusorbit"

# main plugin file -> settings
PLUGINS = {
    "docuknow.php": {
        "label": "DocuKnow",
        "const": "DOCUKNOW_VERSION",
        "repo": "docuknow",
    },
    "docuknow-pro.php": {
        "label": "DocuKnow Pro",
        "const": "DOCUKNOW_PRO_VERSION",
        "repo": "docuknow-pro",
    },
}

# Never push these to GitHub (appended to .gitignore if missing).
IGNORE_LINES = [
    ".DS_Store",
    "__pycache__/",
    ".patch-backups/",
    "node_modules/",
    "*.zip",
    "dist/",
    "_to_delete/",
    "dev-reference/",
    "Claude outputs/",
]

# ----------------------------------------------------------------------
# 1. LOCATE THE PLUGIN
# ----------------------------------------------------------------------
script_root = Path(__file__).resolve().parent.parent
candidates = [script_root, Path.home() / "Desktop" / "docuknow", Path.home() / "Desktop" / "docuknow-pro"]
repo_dir = None
plugin_key = None
for _dir in candidates:
    for _key in PLUGINS:
        if (_dir / _key).exists():
            repo_dir, plugin_key = _dir, _key
            break
    if repo_dir:
        break

if repo_dir is None:
    print("[ERROR] Neither docuknow.php nor docuknow-pro.php was found. Run this from the plugin folder.")
    sys.exit(1)

cfg = PLUGINS[plugin_key]
LABEL = cfg["label"]
plugin_file = repo_dir / plugin_key
readme_file = repo_dir / "readme.txt"
remote_url = f"https://github.com/{GITHUB_OWNER}/{cfg['repo']}.git"

# ----------------------------------------------------------------------
# 2. PARSE ARGUMENTS (commit message & version)
# ----------------------------------------------------------------------
commit_msg = f"{LABEL} update"
target_version = None  # None = bump patch of the current plugin version

version_pattern = re.compile(r"^v?(\d+\.\d+(?:\.\d+)?)$")
args = [a.strip().strip("“”\"'") for a in sys.argv[1:] if a.strip()]

# Version = last argument that looks like a version; everything else = commit message
version_idx = next(
    (i for i in range(len(args) - 1, -1, -1) if version_pattern.match(args[i])),
    None,
)
if version_idx is not None:
    target_version = version_pattern.match(args[version_idx]).group(1)
    args.pop(version_idx)
if args:
    commit_msg = " ".join(args)

if target_version is None:
    _m = re.search(
        r"\*\s*Version:\s*(\d+\.\d+\.)(\d+)",
        plugin_file.read_text(encoding="utf-8"),
        re.IGNORECASE,
    )
    target_version = f"{_m.group(1)}{int(_m.group(2)) + 1}" if _m else "1.0.0"

target_version = target_version.lstrip("v")
tag_name = f"working-stable-v{target_version}"
branch_backup = f"backup/{tag_name}"

print(f"=== [{LABEL.upper()}] SYNCHRONIZING TO VERSION {target_version} ===")
print(f"=== [{LABEL.upper()}] COMMIT MESSAGE: '{commit_msg}' ===")

# ----------------------------------------------------------------------
# 3. UPDATE THE MAIN PLUGIN FILE (header + version constant)
# ----------------------------------------------------------------------
php_content = plugin_file.read_text(encoding="utf-8")
php_content = re.sub(
    r"(\*\s*Version:\s*)[^\r\n]+",
    rf"\g<1>{target_version}",
    php_content,
    flags=re.IGNORECASE,
)
php_content = re.sub(
    r"(define\(\s*['\"]" + re.escape(cfg["const"]) + r"['\"]\s*,\s*['\"])[^'\"]+(['\"]\s*\);)",
    rf"\g<1>{target_version}\2",
    php_content,
)
plugin_file.write_text(php_content, encoding="utf-8")
UPDATED.append(plugin_key)
print(f"[UPDATED] {plugin_key} -> {target_version}")

# ----------------------------------------------------------------------
# 4. UPDATE readme.txt (Stable tag + changelog entry) when the repo has one
# ----------------------------------------------------------------------
if readme_file.exists():
    r_content = readme_file.read_text(encoding="utf-8")
    r_content = re.sub(
        r"(Stable tag:\s*)[^\r\n]+",
        rf"\g<1>{target_version}",
        r_content,
        flags=re.IGNORECASE,
    )
    if f"= {target_version} =" in r_content:
        print(f"[INFO] readme.txt already has a {target_version} changelog entry; kept as is.")
    else:
        r_content, _n = re.subn(
            r"(==\s*Changelog\s*==[ \t]*\r?\n)",
            lambda m: f"{m.group(1)}\n= {target_version} =\n* {commit_msg}\n",
            r_content,
            count=1,
        )
        if _n == 0:
            print("[WARNING] readme.txt has no '== Changelog ==' section; entry not added.")
    readme_file.write_text(r_content, encoding="utf-8")
    UPDATED.append("readme.txt")
    print(f"[UPDATED] readme.txt -> {target_version}")
else:
    print("[INFO] No readme.txt in this folder; skipping (normal for DocuKnow Pro).")

# ----------------------------------------------------------------------
# 5. GIT AUTOMATION PIPELINE
# ----------------------------------------------------------------------
def run_git(cmd_args, allow_fail=False):
    res = subprocess.run(["git"] + cmd_args, cwd=repo_dir, capture_output=True, text=True)
    if res.returncode != 0 and not allow_fail:
        print(f"[GIT ERROR] Command 'git {' '.join(cmd_args)}' failed:\n{res.stderr.strip() or res.stdout.strip()}")
        sys.exit(1)
    return res


print(f"\n=== [{LABEL.upper()}] RUNNING REPOSITORY PIPELINE ===")

# .gitignore: create it, or append any missing line (keeps your own entries)
gi = repo_dir / ".gitignore"
existing = gi.read_text(encoding="utf-8").splitlines() if gi.exists() else []
missing = [l for l in IGNORE_LINES if l not in existing and l.rstrip("/") not in existing]
if missing:
    body = "\n".join(existing + missing) + "\n"
    gi.write_text(body, encoding="utf-8")
    print(f"[OK] .gitignore updated (+{len(missing)}: {', '.join(missing)})")

run_git(["init"])
print("[OK] git init")

remotes = run_git(["remote"], allow_fail=True).stdout
if "origin" not in remotes.split():
    run_git(["remote", "add", "origin", remote_url])
    print(f"[OK] Added origin -> {remote_url}")

run_git(["branch", "-M", "main"])

run_git(["add", "-A"])
print("[OK] git add -A")

staged_lines = [
    l
    for l in run_git(["diff", "--cached", "--name-status"], allow_fail=True).stdout.splitlines()
    if l.strip()
]
kind_count = {"M": 0, "A": 0, "D": 0, "R": 0}
for _l in staged_lines:
    _k = _l[0]
    if _k in kind_count:
        kind_count[_k] += 1
total_changed = len(staged_lines)
print(
    f"[FILES] {total_changed} changed "
    f"(modified {kind_count['M']}, added {kind_count['A']}, "
    f"deleted {kind_count['D']}, renamed {kind_count['R']})"
)
for _l in staged_lines[:40]:
    print("   " + _l.replace("\t", "  "))
if total_changed > 40:
    print(f"   ... and {total_changed - 40} more")

commit_res = run_git(["commit", "-m", commit_msg], allow_fail=True)
if commit_res.returncode == 0:
    print(f"[OK] git commit -m '{commit_msg}'")
elif "nothing to commit" in commit_res.stdout or "nothing to commit" in commit_res.stderr:
    print(f"[INFO] Working tree clean; commit '{commit_msg}' skipped.")
else:
    print(f"[GIT ERROR] commit failed:\n{commit_res.stderr.strip() or commit_res.stdout.strip()}")
    sys.exit(1)

run_git(["tag", "-a", "-f", tag_name, "-m", "Backup"])
print(f"[OK] git tag -a {tag_name} -m 'Backup'")

run_git(["branch", "-f", branch_backup])
print(f"[OK] git branch {branch_backup}")

print("[PUSHING] git push -u origin main --force-with-lease ...")
run_git(["push", "-u", "origin", "main", "--force-with-lease"])
print("[SUCCESS] Pushed cleanly to origin/main.")

print(
    f"[SUMMARY] version-synced files: {len(UPDATED)} ({', '.join(UPDATED) or 'none'}) | "
    f"files changed in commit: {total_changed}"
)
print(f"\n[COMPLETE] {LABEL} {target_version} updated, committed as '{commit_msg}', and pushed.")
