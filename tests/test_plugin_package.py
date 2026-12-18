#!/usr/bin/env python3
"""Exercise package audit with disposable synthetic ZIPs."""
import hashlib
import importlib.util
from pathlib import Path
import stat
import tempfile
import unittest
import zipfile

SPEC = importlib.util.spec_from_file_location(
    "package_audit", Path(__file__).resolve().parents[1] / "tools/deploy/audit-plugin-package.py"
)
M = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(M)
SLUG = "upsellio-seo-tools"
MAIN = SLUG + "/" + SLUG + ".php"
HEADER = b"<?php\n/**\n * Plugin Name: Fixture\n * Version: 1.1.0\n */\n"


class PackageTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.path = Path(self.temp.name) / "fixture.zip"

    def make(self, rows):
        with zipfile.ZipFile(self.path, "w", zipfile.ZIP_DEFLATED) as z:
            for name, data in rows:
                z.writestr(name, data)

    def inspect(self, expected=None, version="1.1.0"):
        return M.inspect(self.path, SLUG, version,
                         expected or hashlib.sha256(self.path.read_bytes()).hexdigest())

    def test_valid(self):
        self.make([(MAIN, HEADER), (SLUG + "/assets/test.js", b"fixture")])
        r = self.inspect()
        self.assertEqual(r["file_count"], 2)
        self.assertEqual(r["files"][MAIN]["sha256"], hashlib.sha256(HEADER).hexdigest())
        self.assertEqual(list(self.path.parent.iterdir()), [self.path])

    def test_bad_hash_version(self):
        self.make([(MAIN, HEADER)])
        with self.assertRaisesRegex(ValueError, "SHA-256 mismatch"):
            self.inspect("0" * 64)
        with self.assertRaisesRegex(ValueError, "version mismatch"):
            self.inspect(version="1.2.0")

    def test_unsafe_path_and_extension(self):
        for name in [SLUG + "/../escape.php", "/absolute.php", SLUG + "/a\\b.php",
                     SLUG + "/.env", "different/plugin.php", SLUG + "/data.zip"]:
            self.make([(MAIN, HEADER), (name, b"fixture")])
            with self.subTest(name=name), self.assertRaises(ValueError):
                self.inspect()

    def test_case_collision(self):
        self.make([(MAIN, HEADER), (SLUG + "/Foo.js", b"a"), (SLUG + "/foo.js", b"b")])
        with self.assertRaisesRegex(ValueError, "colliding"):
            self.inspect()

    def test_file_parent_collision(self):
        self.make([(MAIN, HEADER), (SLUG + "/x.js", b"a"), (SLUG + "/x.js/y.js", b"b")])
        with self.assertRaisesRegex(ValueError, "path collision"):
            self.inspect()

    def test_mobile_release(self):
        import os
        if os.environ.get('GITHUB_ACTIONS') != 'true':
            self.skipTest('Full release check runs on GitHub Actions with Chrome and PHP')
        from mobile_release_check import verify_mobile_release
        verify_mobile_release()

    def test_symlink(self):
        link = zipfile.ZipInfo(SLUG + "/link.php")
        link.create_system = 3
        link.external_attr = (stat.S_IFLNK | 0o777) << 16
        self.make([(MAIN, HEADER), (link, b"target.php")])
        with self.assertRaisesRegex(ValueError, "Non-regular"):
            self.inspect()

    def test_missing_header_and_member_limit(self):
        self.make([(SLUG + "/other.php", HEADER)])
        with self.assertRaisesRegex(ValueError, "Missing main"):
            self.inspect()
        self.make([(MAIN, HEADER), (SLUG + "/large.js", b"a" * (M.MAX_MEMBER + 1))])
        with self.assertRaisesRegex(ValueError, "size limit"):
            self.inspect()


if __name__ == "__main__":
    unittest.main()
