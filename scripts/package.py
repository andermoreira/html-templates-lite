"""Package the working tree's tracked plugin files for WordPress."""
from pathlib import Path
from subprocess import check_output
from zipfile import ZIP_DEFLATED, ZipFile

root = Path(__file__).resolve().parents[1]
slug = "html-templates-lite"
files = check_output(
    ["git", "ls-files", "-z", "--", f"{slug}.php", "uninstall.php", "readme.txt",
     "assets/*.js", "assets/*.css", "includes/*.php", "languages/*.mo"],
    cwd=root,
).decode().rstrip("\0").split("\0")

target = root / "dist" / f"{slug}.zip"
target.parent.mkdir(exist_ok=True)
with ZipFile(target, "w", compression=ZIP_DEFLATED) as archive:
    for name in files:
        source = root / name
        if source.is_symlink() or not source.is_file():
            raise ValueError(f"Expected a regular file: {name}")
        archive.write(source, f"{slug}/{name}")
print(target.name)
