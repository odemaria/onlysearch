"""Builds dist/onlysearch-<version>.zip with only the files WordPress needs.

Usage: python tools/build_zip.py
"""
import pathlib
import re
import zipfile

ROOT = pathlib.Path(__file__).resolve().parent.parent
INCLUDE = [
    "onlysearch.php",
    "uninstall.php",
    "readme.txt",
    "LICENSE",
    "includes/*.php",
    "assets/*.js",
    "assets/*.css",
    "languages/*.po",
    "languages/*.mo",
]

version = re.search(r"^\s*\*\s*Version:\s*(\S+)", (ROOT / "onlysearch.php").read_text(encoding="utf-8"), re.M).group(1)
dist = ROOT / "dist"
dist.mkdir(exist_ok=True)
target = dist / f"onlysearch-{version}.zip"

files = sorted({p for pattern in INCLUDE for p in ROOT.glob(pattern) if p.is_file()})
with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as zf:
    for path in files:
        zf.write(path, "onlysearch/" + path.relative_to(ROOT).as_posix())

print(f"{target.relative_to(ROOT)}: {len(files)} archivos, {target.stat().st_size / 1024:.1f} KB")
