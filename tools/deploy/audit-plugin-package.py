#!/usr/bin/env python3
"""Read-only preflight of a privately reviewed, directory-packaged Upsellio ZIP.

No extraction, execution, network access, installation, or publishing.
Expected SHA-256 must come from an independently trusted release review.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import stat
import zipfile

SLUGS = {"upsellio-devops-bridge", "upsellio-seo-tools", "upsellio-v3-production", "upsellio-mobile-contact"}
EXTENSIONS = {".php", ".css", ".js", ".json", ".txt", ".md", ".webp", ".png", ".jpg",
              ".jpeg", ".svg", ".woff", ".woff2", ".html"}
PART = re.compile(r"[A-Za-z0-9][A-Za-z0-9_.-]*\Z")
HASH = re.compile(r"[0-9a-f]{64}\Z")
VERSION = re.compile(r"[0-9]+(?:\.[0-9]+){1,3}\Z")
MAX_ARCHIVE = 64 * 1024**2
MAX_MEMBER = 8 * 1024**2
MAX_TOTAL = 96 * 1024**2


def require(ok, message):
    if not ok:
        raise ValueError(message)


def digest(stream, limit):
    h = hashlib.sha256()
    n = 0
    for block in iter(lambda: stream.read(1024 * 1024), b""):
        n += len(block)
        require(n <= limit, "Byte limit exceeded")
        h.update(block)
    return h.hexdigest(), n


def inspect(path, slug, version, expected):
    require(slug in SLUGS and VERSION.fullmatch(version), "Unsupported package identity")
    require(HASH.fullmatch(expected), "Independently reviewed SHA-256 required")
    require(path.is_file() and not path.is_symlink(), "Use a regular local ZIP")
    with path.open("rb") as source:
        actual, size = digest(source, MAX_ARCHIVE)
        require(actual == expected, "Archive SHA-256 mismatch")
        source.seek(0)
        with zipfile.ZipFile(source) as archive:
            items = archive.infolist()
            require(1 <= len(items) <= 1000, "Invalid member count")
            seen, dirs, files, header = set(), set(), {}, None
            total = 0
            for item in items:
                name = item.orig_filename
                require(name == item.filename and "\\" not in name and len(name) <= 240,
                        "Unsafe ZIP member name")
                parts = name.rstrip("/").split("/")
                require(parts[0] == slug and len(parts) <= 12
                        and all(PART.fullmatch(p) and p not in (".", "..") for p in parts),
                        "Unsafe path or wrong package directory")
                folded = "/".join(parts).lower()
                require(folded not in seen, "Duplicate or case-colliding ZIP member")
                seen.add(folded)
                mode = (item.external_attr >> 16) & 0xFFFF
                kind = stat.S_IFMT(mode)
                require(not (item.flag_bits & 1) and item.compress_type in
                        (zipfile.ZIP_STORED, zipfile.ZIP_DEFLATED),
                        "Encrypted or unsupported ZIP member")
                if item.is_dir():
                    require(kind in (0, stat.S_IFDIR) and item.file_size == 0,
                            "Unsafe directory member")
                    dirs.add(folded)
                    continue
                require(len(parts) >= 2 and kind in (0, stat.S_IFREG),
                        "Non-regular ZIP member")
                require(Path(parts[-1]).suffix.lower() in EXTENSIONS,
                        "Unsupported file extension")
                require(0 <= item.file_size <= MAX_MEMBER, "Member exceeds size limit")
                total += item.file_size
                require(total <= MAX_TOTAL, "Expanded ZIP exceeds size limit")
                with archive.open(item) as raw:
                    h, n = digest(raw, MAX_MEMBER)
                require(n == item.file_size, "Member length mismatch")
                files[name] = {"sha256": h, "bytes": n}
                if name == slug + "/" + slug + ".php":
                    with archive.open(item) as raw:
                        header = raw.read(8192).decode("utf-8-sig", errors="replace")
            file_keys = {p.lower() for p in files}
            for p in seen:
                require(not any("/".join(p.split("/")[:i]) in file_keys
                                for i in range(1, len(p.split("/")))),
                        "File/directory path collision")
            require(header is not None, "Missing main plugin PHP file")
            require(re.search(r"(?mi)^[ \t/*#@]*Plugin Name:\s*[^\r\n]+", header),
                    "Missing WordPress plugin name")
            match = re.search(r"(?mi)^[ \t/*#@]*Version:[ \t]*([^\r\n]+)", header)
            require(match and match[1].strip() == version, "Plugin version mismatch")
        source.seek(0)
        require(digest(source, MAX_ARCHIVE) == (actual, size), "Archive changed during inspection")
    return {"slug": slug, "version": version, "archive_sha256": actual,
            "archive_bytes": size, "expanded_bytes": total,
            "file_count": len(files), "files": files,
            "notice": "Structural and hash checks only; not a security or runtime approval."}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("zip", type=Path)
    parser.add_argument("--slug", required=True, choices=sorted(SLUGS))
    parser.add_argument("--version", required=True)
    parser.add_argument("--sha256", required=True)
    args = parser.parse_args()
    print(json.dumps(inspect(args.zip, args.slug, args.version, args.sha256),
                     indent=2, ensure_ascii=True))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, zipfile.BadZipFile, RuntimeError) as exc:
        raise SystemExit("Package rejected: " + (str(exc) if isinstance(exc, ValueError)
                                                else type(exc).__name__)) from None
