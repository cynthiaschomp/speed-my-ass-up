#!/usr/bin/env python3
"""Build a clean WordPress release zip + SHA-256 checksum from plugin-config.php."""
import hashlib
import os
import re
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
with open(os.path.join(ROOT, "plugin-config.php"), "r", encoding="utf-8") as f:
    cfg = f.read()

slug_m = re.search(r"""['"]slug['"]\s*=>\s*['"]([^'"]+)['"]""", cfg)
ver_m = re.search(r"""['"]version['"]\s*=>\s*['"]([^'"]+)['"]""", cfg)
if not slug_m or not ver_m:
    sys.exit("ERROR: Could not parse slug/version from plugin-config.php")

slug, version = slug_m.group(1), ver_m.group(1)
main_php = os.path.join(ROOT, f"{slug}.php")
if os.path.exists(main_php):
    with open(main_php, "r", encoding="utf-8") as f:
        hdr = f.read(2048)
    hdr_ver = re.search(r"^\s*\*\s*Version:\s*([^\s]+)", hdr, re.MULTILINE)
    if hdr_ver and hdr_ver.group(1) != version:
        sys.exit(f"ERROR: Header Version ({hdr_ver.group(1)}) != plugin-config.php ({version})")

dist_dir = os.path.join(ROOT, "dist")
os.makedirs(dist_dir, exist_ok=True)
zip_path = os.path.join(dist_dir, f"{slug}-v{version}.zip")

EXCLUDE = {".git", "dist", "scripts", "__pycache__", ".DS_Store", ".gitignore", "README.md"}
with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as zf:
    for cur, dirs, files in os.walk(ROOT):
        dirs[:] = [d for d in dirs if d not in EXCLUDE]
        for fn in files:
            if fn in EXCLUDE or fn.endswith(".pyc"):
                continue
            fp = os.path.join(cur, fn)
            arc = os.path.join(slug, os.path.relpath(fp, ROOT))
            zf.write(fp, arc)

with open(zip_path, "rb") as f:
    sha = hashlib.sha256(f.read()).hexdigest()

print(f"Built: {zip_path}")
print(f"SHA256: {sha}")
