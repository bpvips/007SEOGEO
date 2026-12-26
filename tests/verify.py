"""Check release metadata, bootstrap paths, PHP/JS syntax and report behavior."""
from pathlib import Path
import re
import subprocess

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "local-search-seo"


def read_headers(path):
    return dict(re.findall(r"^[ \t]*\*?[ \t]*([\w ]+?):[ \t]*(.*?)[ \t]*$", path.read_text("utf-8"), re.M))


def verify():
    entry = PLUGIN / "local-search-seo.php"
    header = read_headers(entry)
    release = read_headers(PLUGIN / "readme.txt")
    for name, value in {"Requires at least": "6.8", "Requires PHP": "7.4", "License": "GPL v3"}.items():
        if header.get(name) != value or release.get(name) != value:
            raise ValueError(f"Release header mismatch for {name}")
    if header.get("Update URI") != "https://github.com/bpvips/007SEOGEO":
        raise ValueError("The update header must match the official GitHub repository")
    if header.get("Text Domain") != PLUGIN.name or header.get("Version") != release.get("Stable tag"):
        raise ValueError("Plugin text domain or release version differs from the public package")
    if not re.fullmatch(r"\d+\.\d+\.\d+(?:\.\d+)?", header["Version"]):
        raise ValueError("Unexpected plugin version format")
    if f"const PLUGIN_VERSION = '{header['Version']}';" not in entry.read_text("utf-8"):
        raise ValueError("Asset cache version differs from plugin version")
    if "defined( 'WP_UNINSTALL_PLUGIN' )" not in (PLUGIN / "uninstall.php").read_text("utf-8"):
        raise ValueError("Missing WordPress uninstall entry guard")
    if not (PLUGIN / "LICENSE.txt").is_file():
        raise ValueError("GPL license missing")
    if "Tran Ngoc Tuan Anh" not in (PLUGIN / "includes" / "frontend.php").read_text("utf-8"):
        raise ValueError("Upstream attribution missing")
    for dependency in re.findall(r"require_once __DIR__ \. '(/[^']+)'", entry.read_text("utf-8")):
        if not (PLUGIN / dependency.lstrip("/")).is_file():
            raise ValueError(f"Missing bootstrap dependency {dependency}")
    for path in sorted(PLUGIN.rglob("*.php")):
        subprocess.run(["php", "-l", str(path)], check=True, stdout=subprocess.DEVNULL)
    for path in sorted(PLUGIN.rglob("*.js")):
        subprocess.run(["node", "--check", str(path)], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "inspection-probes.php"), str(PLUGIN)], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "sitemap-probes.php"), str(PLUGIN)], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "update-probes.php")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "audit-sequence.js")], check=True)
    print(f"Verified local-search-seo {header['Version']}")


if __name__ == "__main__":
    verify()
