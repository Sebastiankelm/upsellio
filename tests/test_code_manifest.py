#!/usr/bin/env python3
"""Schema-3 generator contract, using real temporary Git objects."""
import hashlib
import importlib.util
from pathlib import Path
import subprocess
import tempfile
import unittest

SPEC = importlib.util.spec_from_file_location(
    "code_manifest", Path(__file__).resolve().parents[1] / "tools/deploy/build-code-manifest.py"
)
M = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(M)


def h(data):
    return hashlib.sha256(data).hexdigest()


class CodeManifestTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.repo = Path(self.temp.name)
        self.git("init", "-b", "main")
        self.git("config", "user.name", "Fixture")
        self.git("config", "user.email", "fixture@example.invalid")
        self.php = "functions.php"
        self.plugin = "plugins/upsellio-seo-tools/upsellio-seo-tools.php"
        self.put(M.THEME + self.php, b"<?php return 2;\n")
        self.put("wp-content/" + self.plugin, b"<?php return 3;\n")
        self.git("add", ".")
        self.git("commit", "-m", "candidate")
        self.commit = self.git("rev-parse", "HEAD").decode().strip()
        self.git("update-ref", "refs/remotes/origin/main", self.commit)
        self.old = h(b"<?php return 1;\n")
        self.live = {"configured": True, "file_mod_allowed": True,
                     "recovery_required": False, "status": "http_ok",
                     "message": "No pending deployment.", "manifest_schemas": [1, 2, 3],
                     "manual_code_operations": ["replace"],
                     "automatic_code_operations": False,
                     "code_requires_private_repository": True, "php_lint_available": True,
                     "code_inventory": {"files_sha256": {self.php: self.old, self.plugin: self.old}}}

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.repo), *args],
                                       stderr=subprocess.PIPE)

    def put(self, rel, raw):
        p = self.repo / rel
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_bytes(raw)

    def entry(self, path=None):
        return {"path": path or self.php, "op": "replace", "before": self.old}

    def build(self, plan=None, commit=None):
        return M.build(self.repo, commit or self.commit, "fixture-code-0001",
                       [self.entry()] if plan is None else plan, self.live)

    def test_theme_and_plugin_hashes(self):
        before = self.git("show-ref")
        self.assertEqual(self.build()["files"][0]["after"], h(b"<?php return 2;\n"))
        self.assertEqual(self.build([self.entry(self.plugin)])["files"][0]["after"],
                         h(b"<?php return 3;\n"))
        self.assertEqual(self.git("show-ref"), before)
        self.assertEqual(self.git("status", "--porcelain"), b"")

    def test_mixed_and_duplicate(self):
        with self.assertRaisesRegex(ValueError, "One component"):
            self.build([self.entry(), self.entry(self.plugin)])
        with self.assertRaisesRegex(ValueError, "unique replacements"):
            self.build([self.entry(), self.entry()])

    def test_disallowed_paths(self):
        for path in ["wp-config.php", "../functions.php", "plugins/jetpack/jetpack.php",
                     "plugins/upsellio-devops-bridge/upsellio-devops-bridge.php",
                     "plugins/upsellio-seo-tools/../evil.php"]:
            with self.subTest(path=path), self.assertRaisesRegex(ValueError, "Forbidden"):
                self.build([self.entry(path)])

    def test_mismatch_and_unavailable_lint(self):
        self.live["code_inventory"]["files_sha256"][self.php] = "f" * 64
        with self.assertRaisesRegex(ValueError, "differs"):
            self.build()
        self.live["code_inventory"]["files_sha256"][self.php] = self.old
        self.live["php_lint_available"] = False
        with self.assertRaisesRegex(ValueError, "lint unavailable"):
            self.build()

    def test_recovery_and_nonreplacement(self):
        self.live["recovery_required"] = True
        with self.assertRaisesRegex(ValueError, "not ready"):
            self.build()
        self.live["recovery_required"] = False
        row = self.entry()
        row["op"] = "delete"
        with self.assertRaisesRegex(ValueError, "unique replacements"):
            self.build([row])

    def test_unmerged_and_symlink(self):
        p = self.repo / M.THEME / "functions.php"
        p.unlink()
        p.symlink_to("/tmp/nonexistent-fixture")
        self.git("add", "-A")
        self.git("commit", "-m", "unmerged symlink")
        sha = self.git("rev-parse", "HEAD").decode().strip()
        with self.assertRaisesRegex(ValueError, "not on"):
            self.build(commit=sha)
        self.git("update-ref", "refs/remotes/origin/main", sha)
        with self.assertRaisesRegex(ValueError, "Not a regular Git file"):
            self.build(commit=sha)


if __name__ == "__main__":
    unittest.main()
