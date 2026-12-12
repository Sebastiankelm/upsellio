#!/usr/bin/env python3
"""Exercise the audit using disposable encrypted snapshots; never live data."""
import hashlib
import importlib.util
import io
from pathlib import Path
import subprocess
import tarfile
import tempfile
import unittest

SPEC = importlib.util.spec_from_file_location(
    "backup_audit", Path(__file__).resolve().parents[1] / "tools/audit-encrypted-production.py"
)
AUDIT = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(AUDIT)


def digest(data):
    return hashlib.sha256(data).hexdigest()


class EncryptedAuditTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name) / "repo"
        self.root.mkdir()
        self.directory = Path(self.temp.name) / "snapshot"
        self.directory.mkdir()
        self.git("init", "-b", "main")
        self.git("config", "user.name", "Fixture")
        self.git("config", "user.email", "fixture@example.invalid")
        for path, data in {
            AUDIT.THEME + "header.php": b"<?php // exact\n",
            AUDIT.THEME + "home.php": b"<?php // same\n",
            AUDIT.THEME + "functions.php": b"<?php // newer\n",
            AUDIT.THEME + "new.php": b"<?php // git only\n",
        }.items():
            f = self.root / path
            f.parent.mkdir(parents=True, exist_ok=True)
            f.write_bytes(data)
        self.git("add", ".")
        self.git("commit", "-m", "fixture")
        self.baseline = {"header.php": digest(b"<?php // exact\n"),
                         "home.php": digest(b"<?php // same\r\n"),
                         "functions.php": digest(b"unrelated"),
                         "missing.php": digest(b"missing")}
        self.make_snapshot()

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.root), *args],
                                       stderr=subprocess.PIPE)

    def make_snapshot(self, malicious=False):
        entries = {
            "./" + AUDIT.THEME + "header.php": b"<?php // exact\n",
            "./" + AUDIT.THEME + "home.php": b"<?php // same\r\n",
            "./" + AUDIT.THEME + "functions.php": b"<?php // live\n",
            "./" + AUDIT.PLUGINS + "upsellio-v3-production/main.php": b"<?php // plugin\n",
            "./wp-config.php": b"FIXTURE_NOT_A_REAL_SECRET",
        }
        if malicious:
            entries["../escape.php"] = b"escape"
        buf = io.BytesIO()
        with tarfile.open(fileobj=buf, mode="w:gz") as archive:
            for name, data in entries.items():
                member = tarfile.TarInfo(name)
                member.size = len(data)
                archive.addfile(member, io.BytesIO(data))
            link = tarfile.TarInfo("./" + AUDIT.THEME + "unsafe.php")
            link.type = tarfile.SYMTYPE
            link.linkname = "/etc/passwd"
            archive.addfile(link)
        plain = buf.getvalue()
        encrypted = subprocess.check_output(
            ["openssl", "enc", "-aes-256-cbc", "-salt", "-pbkdf2", "-md", "sha256",
             "-iter", "300000", "-pass", "pass:fixture-only"], input=plain
        )
        midpoint = len(encrypted) // 2
        parts = [encrypted[:midpoint], encrypted[midpoint:]]
        lines = ["schema=1", "site=https://upsellio.pl", "created_utc=fixture",
                 "archive_entries=" + str(len(entries) + 1),
                 "plaintext_archive_bytes=" + str(len(plain)),
                 "plaintext_archive_sha256=" + digest(plain),
                 "encrypted_archive_bytes=" + str(len(encrypted)),
                 "encrypted_archive_sha256=" + digest(encrypted),
                 "encryption=AES-256-CBC PBKDF2-SHA256 300000 iterations", "chunks:"]
        for n, data in enumerate(parts):
            name = "part-%04d" % n
            (self.directory / name).write_bytes(data)
            lines.append(digest(data) + "  " + name)
        (self.directory / "manifest.txt").write_text("\n".join(lines) + "\n", encoding="utf-8")

    def test_exact_inventory_and_nonextracting_comparison(self):
        report = AUDIT.audit(self.directory, self.root, self.baseline, "fixture-only")
        self.assertEqual(report["snapshot_entries"], 6)
        self.assertEqual(report["snapshot_custom_regular_files"], 4)
        self.assertEqual(report["git_summary"],
                         {"exact": 1, "line_endings": 1, "different": 1,
                          "snapshot_only": 1, "git_only": 1})
        self.assertEqual(report["baseline_exact"], 2)
        self.assertEqual(report["baseline_total"], 4)
        self.assertEqual(report["custom_links_not_followed"], [AUDIT.THEME + "unsafe.php"])
        self.assertNotIn("wp-config.php", repr(report))
        self.assertNotIn("FIXTURE_NOT_A_REAL_SECRET", repr(report))
        self.assertFalse((self.root / "wp-config.php").exists())
        self.assertEqual(self.git("status", "--porcelain"), b"")

    def test_reject_modified_chunk(self):
        p = self.directory / "part-0000"
        p.write_bytes(b"X" + p.read_bytes()[1:])
        with self.assertRaisesRegex(ValueError, "chunk hash mismatch"):
            AUDIT.audit(self.directory, self.root, self.baseline, "fixture-only")

    def test_reject_untrusted_paths(self):
        self.make_snapshot(malicious=True)
        with self.assertRaisesRegex(ValueError, "Unsafe tar member name"):
            AUDIT.audit(self.directory, self.root, self.baseline, "fixture-only")

    def test_wrong_passphrase_fails(self):
        with self.assertRaises((ValueError, tarfile.TarError)):
            AUDIT.audit(self.directory, self.root, self.baseline, "wrong")


if __name__ == "__main__":
    unittest.main()
