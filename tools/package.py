"""Build and verify the Moodle plugin archive without local state or credentials."""
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile

root = Path(__file__).resolve().parents[1]
output = root / "dist" / "moodle_lrs_plugin-3.0.0-alpha.zip"
directories = ("admin", "ajax", "amd", "classes", "db", "lang", "docs")
allowed = {".php", ".xml", ".js", ".md"}
files = [root / name for name in ("README.md", "CHANGELOG.md", "version.php")]
files += [
    path
    for directory in directories
    for path in (root / directory).rglob("*")
    if path.is_file() and not path.is_symlink() and path.suffix in allowed and not path.name.startswith(".")
]
output.parent.mkdir(exist_ok=True)
with ZipFile(output, "w", ZIP_DEFLATED) as archive:
    for path in sorted(files):
        relative = path.relative_to(root).as_posix()
        archive.write(path, f"moodle_lrs_plugin/{relative}")
with ZipFile(output) as archive:
    expected = {"db/install.xml", "db/upgrade.php", "amd/build/video.min.js", "version.php"}
    contents = {name.removeprefix("moodle_lrs_plugin/") for name in archive.namelist()}
    if archive.testzip() or not expected <= contents or len(contents) != len(files):
        raise SystemExit("Plugin archive verification failed.")
print(output)
