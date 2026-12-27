"""Build the GitHub release or the WordPress.org submission from the same source."""
from hashlib import sha256
from pathlib import Path
import argparse
import re
import zipfile


ENTRY = "local-search-seo/local-search-seo.php"
README = "local-search-seo/readme.txt"
UPDATER = "local-search-seo/includes/updates.php"
UPDATE_URI = "https://github.com/bpvips/007SEOGEO"
CHANNELS = ("github", "wordpress-org")
UPDATE_BOOTSTRAP = """if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once __DIR__ . '/includes/updates.php';
	Updates\\register( plugin_basename( __FILE__ ) );
}
"""


def header(text, key):
    matches = re.findall(rf"^[ \t]*\*?[ \t]*{re.escape(key)}:[ \t]*(.*?)[ \t]*\r?$", text, re.M)
    if len(matches) != 1 or not matches[0]:
        raise ValueError(f"Missing or duplicate header: {key}")
    return matches[0]


def directory_files(files):
    """Only the directory distribution delegates upgrades entirely to WordPress.org."""
    main = files[ENTRY].decode("utf-8")
    line_break = "\r\n" if "\r\n" in main else "\n"
    block = UPDATE_BOOTSTRAP.replace("\n", line_break)
    uri = f" * Update URI: {UPDATE_URI}{line_break}"
    if main.count(block) != 1 or main.count(uri) != 1:
        raise ValueError("GitHub bootstrap changed. Review the WordPress.org build.")
    main = main.replace(block, "").replace(uri, "")

    main = main.replace(" * Plugin Name: " + header(main, "Plugin Name"), " * Plugin Name: 007SEOGEO")
    description = ("Compare saved SEO settings with public HTML, audit links and structured data, "
                   "and review answers and their sources.")
    main = main.replace(" * Description: " + header(main, "Description"), " * Description: " + description)
    version = header(main, "Version")
    template = Path(__file__).with_name("wordpress-org-readme.txt").read_text(encoding="utf-8")
    readme = template.replace("Stable tag: {version}", f"Stable tag: {version}")
    if header(readme, "Stable tag") != version or f"= {version} =" not in readme:
        raise ValueError("Review the WordPress.org release notes")

    result = files.copy()
    del result[UPDATER]
    result[ENTRY] = main.encode("utf-8")
    result[README] = readme.encode("utf-8")
    return result


def build(output: Path, channel: str = "github") -> str:
    if channel not in CHANNELS:
        raise ValueError(f"Unknown channel: {channel}")
    plugin = Path(__file__).resolve().parents[1] / "local-search-seo"
    roots = {"local-search-seo.php", "uninstall.php", "readme.txt", "LICENSE.txt"}
    files = (path for path in plugin.rglob("*") if path.is_file())
    expected = {}
    for path in files:
        relative = path.relative_to(plugin)
        if path.is_symlink() or (
            str(relative) not in roots
            and not (
                len(relative.parts) > 1
                and (
                    (relative.parts[0] == "includes" and path.suffix == ".php")
                    or (relative.parts[0] == "assets" and path.suffix in {".js", ".css"})
                    or relative.as_posix() in {"assets/workspace-art.webp", "assets/brand.png", "assets/brand-mark.svg"}
                    or relative.as_posix() == "languages/local-search-seo.pot"
                )
            )
        ):
            raise ValueError(f"Unexpected package file: {relative}")
        expected[f"{plugin.name}/{relative.as_posix()}"] = path.read_bytes()
    if not {f"{plugin.name}/{name}" for name in roots}.issubset(expected):
        raise ValueError("Missing release entry, readme, license, or uninstall script")
    art = expected.get(f"{plugin.name}/assets/workspace-art.webp", b"")
    if art[:4] != b"RIFF" or art[8:12] != b"WEBP":
        raise ValueError("Missing or invalid workspace artwork")
    mark = expected.get("local-search-seo/assets/brand-mark.svg", b"")
    if not mark.startswith(b"<svg ") or re.search(rb"<(?:script|image|foreignObject|style)|(?:href|onload)\s*=", mark, re.I):
        raise ValueError("Expected a self-contained brand mark")
    if not expected.get("local-search-seo/assets/brand.png", b"").startswith(b"\x89PNG\r\n\x1a\n"):
        raise ValueError("Missing logo artwork")
    main = expected[ENTRY].decode("utf-8")
    readme = expected[README].decode("utf-8")
    version = header(main, "Version")
    if not re.fullmatch(r"[0-9]+(?:\.[0-9]+){2,3}", version) or header(readme, "Stable tag") != version:
        raise ValueError("Plugin version and stable tag differ")
    if f"const PLUGIN_VERSION = '{version}';" not in main:
        raise ValueError("Plugin runtime version differs from the release")
    if header(main, "Author") != "凌凌漆" or header(main, "Author URI") != "https://bpvips.com/":
        raise ValueError("Plugin author or author URL differs from the release")
    if header(main, "Update URI") != UPDATE_URI or UPDATER not in expected:
        raise ValueError("Missing GitHub release updater")
    if channel == "wordpress-org":
        expected = directory_files(expected)

    with zipfile.ZipFile(output, "x") as archive:
        for name, content in sorted(expected.items()):
            entry = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, content, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(output) as archive:
        if archive.testzip() is not None or {name: archive.read(name) for name in archive.namelist()} != expected:
            raise ValueError("Package does not match the source snapshot")
    return sha256(output.read_bytes()).hexdigest()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--channel", choices=CHANNELS, default="github",
                        help="GitHub (default) or WordPress.org with core-managed updates")
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    print(build(args.output, args.channel), args.output)
