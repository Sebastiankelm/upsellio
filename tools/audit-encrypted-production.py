#!/usr/bin/env python3
"""Audit the Codex encrypted production snapshot without extracting plaintext.

Run in a trusted local clone. Enter the recovery passphrase interactively.
Only selected custom-code paths and hashes are reported; keep the report private.
"""
import argparse
import getpass
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import tarfile
import tempfile
import warnings

HEX = re.compile(r"[0-9a-f]{64}")
PART = re.compile(r"part-[0-9]{4}")
MAX_BYTES = 2 * 1024**3
THEME = "wp-content/themes/upsellio/"
PLUGINS = "wp-content/plugins/"


def require(ok, message):
    if not ok:
        raise ValueError(message)


def parse_manifest(path):
    fields, chunks = {}, []
    in_chunks = False
    for line in path.read_text(encoding="utf-8").splitlines():
        if line == "chunks:":
            require(not in_chunks, "Repeated chunks section")
            in_chunks = True
        elif in_chunks:
            match = re.fullmatch(r"([0-9a-f]{64})\s+(part-[0-9]{4})", line)
            require(match, "Malformed chunk entry")
            chunks.append((match[2], match[1]))
        elif line:
            key, sep, value = line.partition("=")
            require(sep and key not in fields, "Malformed or duplicate manifest field")
            fields[key] = value
    require(fields.get("schema") == "1", "Unsupported schema")
    require(fields.get("site") == "https://upsellio.pl", "Wrong snapshot site")
    require(fields.get("encryption") == "AES-256-CBC PBKDF2-SHA256 300000 iterations",
            "Unsupported encryption profile")
    for key in ("plaintext_archive_sha256", "encrypted_archive_sha256"):
        require(HEX.fullmatch(fields.get(key, "")), "Invalid archive digest")
    for key in ("plaintext_archive_bytes", "encrypted_archive_bytes", "archive_entries"):
        require(fields.get(key, "").isdigit() and 0 < int(fields[key]) <= MAX_BYTES,
                "Invalid archive size/count")
    require(0 < len(chunks) <= 64, "Invalid chunk count")
    require([name for name, _ in chunks] == ["part-%04d" % n for n in range(len(chunks))],
            "Unexpected chunk order or duplicates")
    return fields, chunks


def assemble(directory, target, fields, chunks):
    whole = hashlib.sha256()
    total = 0
    with target.open("xb") as out:
        for name, expected in chunks:
            part = directory / name
            require(PART.fullmatch(name) and part.is_file() and not part.is_symlink(),
                    "Missing or unsafe encrypted part")
            digest = hashlib.sha256()
            with part.open("rb") as src:
                for block in iter(lambda: src.read(1024 * 1024), b""):
                    total += len(block)
                    require(total <= int(fields["encrypted_archive_bytes"]), "Encrypted size exceeded")
                    digest.update(block)
                    whole.update(block)
                    out.write(block)
            require(digest.hexdigest() == expected, "Encrypted chunk hash mismatch: " + name)
    require(total == int(fields["encrypted_archive_bytes"]), "Encrypted size mismatch")
    require(whole.hexdigest() == fields["encrypted_archive_sha256"], "Encrypted archive hash mismatch")


class HashReader:
    def __init__(self, stream, limit):
        self.stream, self.limit = stream, limit
        self.digest = hashlib.sha256()
        self.bytes = 0

    def read(self, size=-1):
        block = self.stream.read(size)
        self.bytes += len(block)
        require(self.bytes <= self.limit, "Plaintext archive size exceeded")
        self.digest.update(block)
        return block


def normalized_name(name):
    p = PurePosixPath(name)
    require(not p.is_absolute() and ".." not in p.parts and "\\" not in name
            and not any(ord(c) < 32 or ord(c) == 127 for c in name),
            "Unsafe tar member name")
    return str(p)


def custom_path(path):
    if path.startswith(THEME):
        return True
    if path.startswith(PLUGINS):
        slug = path[len(PLUGINS):].partition("/")[0]
        return slug.startswith("upsellio-") and "/" in path[len(PLUGINS):]
    return False


def inventory(stream, fields):
    source = HashReader(stream, int(fields["plaintext_archive_bytes"]))
    files, seen, links = {}, set(), []
    count = 0
    with tarfile.open(fileobj=source, mode="r|gz") as archive:
        for member in archive:
            count += 1
            require(count <= int(fields["archive_entries"]), "Archive entry count exceeded")
            name = normalized_name(member.name)
            require(name not in seen, "Duplicate tar member")
            seen.add(name)
            if not custom_path(name):
                continue
            if member.issym() or member.islnk():
                links.append(name)
                continue
            if not member.isfile():
                continue
            require(0 <= member.size <= MAX_BYTES, "Invalid member size")
            digest = hashlib.sha256()
            blob = hashlib.sha1(("blob %d\0" % member.size).encode("ascii"))
            with archive.extractfile(member) as content:
                for block in iter(lambda: content.read(1024 * 1024), b""):
                    digest.update(block)
                    blob.update(block)
            files[name] = {"bytes": member.size, "sha256": digest.hexdigest(),
                           "git_blob_sha1": blob.hexdigest()}
    while source.read(1024 * 1024):
        pass
    require(count == int(fields["archive_entries"]), "Archive entry count mismatch")
    require(source.bytes == int(fields["plaintext_archive_bytes"]), "Plaintext size mismatch")
    require(source.digest.hexdigest() == fields["plaintext_archive_sha256"],
            "Plaintext archive hash mismatch")
    return files, sorted(links), count


def git(root, *args):
    return subprocess.check_output(["git", "-C", str(root), *args], stderr=subprocess.PIPE)


def compare(root, files, baseline):
    revision = git(root, "rev-parse", "HEAD").decode().strip()
    tracked = {p for p in git(root, "ls-tree", "-r", "--name-only", "-z", revision)
               .decode("utf-8").split("\0") if custom_path(p)}
    rows = []
    for path in sorted(tracked | files.keys()):
        snap = files.get(path)
        row = {"path": path, "snapshot": snap}
        if path not in tracked:
            row["git_state"] = "snapshot_only"
        elif not snap:
            row["git_state"] = "git_only"
        else:
            data = git(root, "show", revision + ":" + path)
            lf = data.replace(b"\r\n", b"\n")
            expected = snap["sha256"]
            if hashlib.sha256(data).hexdigest() == expected:
                state = "exact"
            elif any(hashlib.sha256(v).hexdigest() == expected
                     for v in (lf, lf.replace(b"\n", b"\r\n"))):
                state = "line_endings"
            else:
                state = "different"
            row["git_state"] = state
        if path.startswith(THEME):
            live = baseline.get(path[len(THEME):])
            if live is not None:
                row["baseline_state"] = "exact" if snap and snap["sha256"] == live else "different"
        rows.append(row)
    summary = {}
    for row in rows:
        key = row["git_state"]
        summary[key] = summary.get(key, 0) + 1
    # Compare all allowlisted baseline paths, including missing on both sides.
    baseline_exact = sum(files.get(THEME + p, {}).get("sha256") == sha
                         for p, sha in baseline.items())
    return {"git_revision": revision, "git_summary": summary,
            "baseline_total": len(baseline), "baseline_exact": baseline_exact,
            "files": rows}


def audit(directory, root, baseline, passphrase):
    fields, chunks = parse_manifest(directory / "manifest.txt")
    require(passphrase and "\n" not in passphrase and "\r" not in passphrase,
            "Invalid passphrase input")
    with tempfile.TemporaryDirectory(prefix="upsellio-encrypted-audit-") as tmp:
        target = Path(tmp) / "snapshot.enc"
        assemble(directory, target, fields, chunks)
        # Passphrase via stdin, never argv, environment, logs or Git.
        with subprocess.Popen(["openssl", "enc", "-d", "-aes-256-cbc", "-pbkdf2",
                               "-md", "sha256", "-iter", "300000", "-pass", "stdin",
                               "-in", str(target)], stdin=subprocess.PIPE,
                              stdout=subprocess.PIPE, stderr=subprocess.DEVNULL) as proc:
            try:
                proc.stdin.write((passphrase + "\n").encode("utf-8"))
                proc.stdin.close()
                files, links, count = inventory(proc.stdout, fields)
                require(proc.wait() == 0, "Decryption failed")
            except BaseException:
                proc.kill()
                proc.wait()
                raise
    report = compare(root, files, baseline)
    report.update({"snapshot_entries": count, "snapshot_custom_regular_files": len(files),
                   "custom_links_not_followed": links,
                   "snapshot_created_utc": fields.get("created_utc"),
                   "verified_encrypted_sha256": fields["encrypted_archive_sha256"],
                   "verified_plaintext_sha256": fields["plaintext_archive_sha256"]})
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("snapshot_dir", type=Path)
    parser.add_argument("--repo-root", type=Path, default=Path("."))
    parser.add_argument("--baseline", type=Path)
    args = parser.parse_args()
    baseline_path = args.baseline or args.repo_root / "docs/production-baseline.json"
    baseline_doc = json.loads(baseline_path.read_text(encoding="utf-8"))
    baseline = baseline_doc["files_sha256"]
    require(all(isinstance(p, str) and HEX.fullmatch(v) for p, v in baseline.items()),
            "Invalid baseline")
    with warnings.catch_warnings():
        warnings.simplefilter("error", getpass.GetPassWarning)
        passphrase = getpass.getpass("Private snapshot recovery passphrase: ")
    report = audit(args.snapshot_dir, args.repo_root, baseline, passphrase)
    report["baseline_checked_utc"] = baseline_doc.get("checked_utc")
    print(json.dumps(report, indent=2, ensure_ascii=True))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, EOFError, getpass.GetPassWarning, tarfile.TarError, subprocess.SubprocessError) as exc:
        # Never print decrypted data or a subprocess exception containing command input.
        message = str(exc) if isinstance(exc, ValueError) else type(exc).__name__
        raise SystemExit("Audit failed: " + message) from None
