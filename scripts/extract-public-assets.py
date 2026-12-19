"""Extract only public media types from the supplied hosting archive.

The archive can contain configuration and private data. Never extract the whole
archive into the web root. This script accepts regular files under uploads only.
"""
from __future__ import annotations

import json
import pathlib
import re
import sys
import tarfile

ARCHIVE_PREFIX = "domains/edaps.store/public_html/wp-content/uploads/"
ALLOWED = {".jpg", ".jpeg", ".png", ".gif", ".webp", ".avif", ".svg", ".mp4", ".webm", ".woff", ".woff2"}


def main() -> None:
    if len(sys.argv) != 2:
        raise SystemExit("Usage: python scripts/extract-public-assets.py <hosting.tar.gz>")
    archive = pathlib.Path(sys.argv[1])
    destination = pathlib.Path(__file__).resolve().parents[1] / "public" / "media" / "wordpress"
    destination.mkdir(parents=True, exist_ok=True)
    manifest = []
    with tarfile.open(archive, "r:gz") as tar:
        for member in tar:
            name = member.name.removeprefix("./")
            if not member.isfile() or not name.startswith(ARCHIVE_PREFIX):
                continue
            relative = name[len(ARCHIVE_PREFIX):]
            if not relative or pathlib.PurePosixPath(relative).suffix.lower() not in ALLOWED:
                continue
            if any(part in (".", "..", "") for part in pathlib.PurePosixPath(relative).parts):
                continue
            if re.search(r"(^|/)(updraft|backups?|private|wc-logs)(/|$)", relative, re.I):
                continue
            target = destination.joinpath(*pathlib.PurePosixPath(relative).parts)
            if not target.resolve().is_relative_to(destination.resolve()):
                continue
            target.parent.mkdir(parents=True, exist_ok=True)
            source = tar.extractfile(member)
            if source is None:
                continue
            with target.open("wb") as output:
                while block := source.read(1024 * 1024):
                    output.write(block)
            manifest.append({"path": relative, "bytes": member.size})
            if len(manifest) % 250 == 0:
                print(f"extracted {len(manifest)} files", flush=True)
    manifest_path = destination.parent / "manifest.json"
    manifest_path.write_text(json.dumps(manifest, indent=2), encoding="utf-8")
    print(f"extracted {len(manifest)} public media files ({sum(x['bytes'] for x in manifest)} bytes)")


if __name__ == "__main__":
    main()
