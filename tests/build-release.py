"""Build an installable WordPress ZIP from the verified plugin source."""
from hashlib import sha256
from pathlib import Path
import argparse
import re
import zipfile


def build(output: Path) -> str:
    plugin = Path(__file__).resolve().parents[1] / "local-search-seo"
    roots = {"local-search-seo.php", "uninstall.php", "readme.txt", "LICENSE.txt"}
    files = sorted(path for path in plugin.rglob("*") if path.is_file())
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
                    or relative.as_posix() == "assets/workspace-art.webp"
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
    main = expected[f"{plugin.name}/local-search-seo.php"].decode("utf-8")
    readme = expected[f"{plugin.name}/readme.txt"].decode("utf-8")
    version = re.search(r"Version: ([0-9]+\.[0-9]+\.[0-9]+(?:\.[0-9]+)?)", main)
    if not version or not re.search(rf"^Stable tag: {re.escape(version[1])}\s*$", readme, re.M):
        raise ValueError("Plugin version and stable tag differ")

    with zipfile.ZipFile(output, "x") as archive:
        for name, content in expected.items():
            entry = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, content, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(output) as archive:
        if archive.testzip() is not None or {name: archive.read(name) for name in archive.namelist()} != expected:
            raise ValueError("Package does not match the source snapshot")
    return sha256(output.read_bytes()).hexdigest()


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    print(build(args.output), args.output)
