"""Check release metadata, bootstrap paths, PHP/JS syntax and report behavior."""
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "local-search-seo"


def read_headers(path):
    return dict(re.findall(r"^[ \t]*\*?[ \t]*([\w ]+?):[ \t]*(.*?)[ \t]*$", path.read_text("utf-8"), re.M))


def verify_channels():
    """Compare the actual artifacts, including the default invocation used for releases."""
    prefix = PLUGIN.name + "/"
    entry = prefix + "local-search-seo.php"
    readme = prefix + "readme.txt"
    updater = prefix + "includes/updates.php"
    build = [sys.executable, str(ROOT / "tests" / "build-release.py")]
    with tempfile.TemporaryDirectory() as temp:
        github = Path(temp) / "github.zip"
        directory = Path(temp) / "wordpress-org.zip"
        subprocess.run([*build, str(github)], check=True)
        subprocess.run([*build, "--channel", "wordpress-org", str(directory)], check=True)
        with zipfile.ZipFile(github) as gh, zipfile.ZipFile(directory) as wp:
            if updater not in gh.namelist() or wp.namelist() != [p for p in gh.namelist() if p != updater]:
                raise ValueError("Unexpected file differences between distribution channels")
            for path in gh.namelist():
                if gh.read(path) != (ROOT / path).read_bytes():
                    raise ValueError(f"GitHub release changed source file: {path}")
                if path not in (entry, readme, updater) and gh.read(path) != wp.read(path):
                    raise ValueError(f"Unexpected channel change: {path}")
            for path in wp.namelist():
                if path.endswith((".php", ".txt")):
                    content = wp.read(path)
                    for marker in (b"Update URI:", b"includes/updates.php", b"Updates\\register(",
                                   b"api.github.com", b"update_plugins_github.com", b"upgrader_pre_download"):
                        if marker in content:
                            raise ValueError(f"GitHub updater marker {marker!r} in directory file: {path}")
            if not all(m in wp.read(entry) for m in (b"Author URI: https://bpvips.com/", b"Version: ", b"Plugin Name: 007SEOGEO")):
                raise ValueError("WordPress.org metadata is incomplete")
            if not all(m in wp.read(readme) for m in (b"Back up your database and files.", b"Contributors: bangboke")):
                raise ValueError("WordPress.org readme lost the backup instructions")
            subprocess.run(["php", "-l"], input=wp.read(entry), check=True, stdout=subprocess.DEVNULL)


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
    for probe in ("paging-probes.php", "image-probes.php", "share-batch-probes.php", "image-index-probes.php", "schema112-probes.php", "memory121-probes.php", "archive121-probes.php", "cache121-probes.php", "scope117-probes.php", "headings118-probes.php", "schema118-probes.php", "empty118-probes.php", "ai-ui119-probes.php", "batch-verification120-probes.php", "monitor120-probes.php", "images120-probes.php", "overview1201-probes.php", "links1201-probes.php", "comparison1201-probes.php", "reference1201-probes.php", "audit-performance1210.php", "coverage-performance1210.php", "output1220-probes.php", "migration1220-probes.php", "switch1220-probes.php"):
        subprocess.run(["php", str(ROOT / "tests" / probe)], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "update-probes.php")], check=True)
    for probe in ("admin-submit-probes.php", "ai-facts-probes.php", "ai-related-probes.php", "ai-history-probes.php"):
        subprocess.run(["php", str(ROOT / "tests" / probe)], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "ai-probes.php")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "ai-model-probes.php")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "ai-analysis-probes.php")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "ai-batch120-probes.php")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "ai-tokens1211-probes.php")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "ai-explanations-probes.php")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "inspection-input200.js")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "audit-sequence.js")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "bot-probes.js")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "memory121-probes.js")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "inspection-probes.php"), str(PLUGIN), "--archive-workflow"], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "inspection-probes.php"), str(PLUGIN), "--render-evidence"], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "inspection-probes.php"), str(PLUGIN), "--comparison"], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "archive-queue.js")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "batch-verification120.js")], check=True)
    subprocess.run(["node", str(ROOT / "tests" / "batch-selection1201.js")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "inspection-probes.php"), str(PLUGIN), "--geo200"], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "seo200-defaults.php")], check=True)
    subprocess.run(["php", str(ROOT / "tests" / "inspection-probes.php"), str(PLUGIN), "--operations200"], check=True)
    verify_channels()
    print(f"Verified local-search-seo {header['Version']}")


if __name__ == "__main__":
    verify()
