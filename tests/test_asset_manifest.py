#!/usr/bin/env python3
"""Exercise the schema-2 builder against actual isolated Git trees."""
import hashlib
import importlib.util
from pathlib import Path
import subprocess
import tempfile
import unittest

SPEC = importlib.util.spec_from_file_location(
    "asset_manifest", Path(__file__).resolve().parents[1] / "tools/deploy/build-asset-manifest.py"
)
M = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(M)


def h(data):
    return hashlib.sha256(data).hexdigest()


class AssetManifestTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.repo = Path(self.temp.name)
        self.git("init", "-b", "main")
        self.git("config", "user.name", "Fixture")
        self.git("config", "user.email", "fixture@example.invalid")
        self.a, self.b, self.c = "assets/css/new.css", "assets/css/old.css", "assets/js/change.js"
        self.put(self.b, b"old")
        self.put(self.c, b"before")
        self.git("add", ".")
        self.git("commit", "-m", "baseline")
        self.put(self.a, b"new")
        self.put(self.c, b"after")
        (self.repo / M.PREFIX / self.b).unlink()
        self.git("add", "-A")
        self.git("commit", "-m", "candidate")
        self.commit = self.git("rev-parse", "HEAD").decode().strip()
        self.git("update-ref", "refs/remotes/origin/main", self.commit)
        self.live = {"configured": True, "file_mod_allowed": True,
                     "recovery_required": False, "status": "http_ok",
                     "message": "No pending deployment.", "manifest_schemas": [1, 2],
                     "automatic_asset_operations": False,
                     "files_sha256": {self.b: h(b"old"), self.c: h(b"before")}}
        self.plan = [{"path": self.a, "op": "add", "before": None},
                     {"path": self.b, "op": "delete", "before": h(b"old")},
                     {"path": self.c, "op": "replace", "before": h(b"before")}]

    def git(self, *args):
        return subprocess.check_output(["git", "-C", str(self.repo), *args],
                                       stderr=subprocess.PIPE)

    def put(self, rel, raw):
        p = self.repo / M.PREFIX / rel
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_bytes(raw)

    def build(self, plan=None, commit=None):
        return M.build(self.repo, commit or self.commit, "fixture-assets-0001",
                       self.plan if plan is None else plan, self.live)

    def test_exact_hashes_and_no_git_changes(self):
        before = self.git("show-ref")
        out = self.build()
        self.assertEqual(out["schema"], 2)
        self.assertEqual(out["files"][0]["after"], h(b"new"))
        self.assertIsNone(out["files"][1]["after"])
        self.assertEqual(out["files"][2]["after"], h(b"after"))
        self.assertEqual(self.git("show-ref"), before)
        self.assertEqual(self.git("status", "--porcelain"), b"")

    def test_stale_live_hash_and_pending_recovery(self):
        self.live["files_sha256"][self.c] = h(b"other")
        with self.assertRaisesRegex(ValueError, "differs from live"):
            self.build()
        self.live["recovery_required"] = True
        with self.assertRaisesRegex(ValueError, "not ready"):
            self.build()

    def test_path_scope_and_duplicates(self):
        for bad in ["functions.php", "assets/css/../x.css", "assets/css/crm-shell.css",
                    "assets/js/x.php", "assets/css/.hidden.css"]:
            with self.subTest(path=bad), self.assertRaisesRegex(ValueError, "Forbidden"):
                self.build([{"path": bad, "op": "add", "before": None}])
        with self.assertRaisesRegex(ValueError, "duplicate"):
            self.build(self.plan + [self.plan[0]])

    def test_delete_still_in_commit_and_add_collision(self):
        with self.assertRaisesRegex(ValueError, "still exists"):
            self.build([{"path": self.c, "op": "delete", "before": h(b"before")}])
        self.live["files_sha256"][self.a] = h(b"present")
        with self.assertRaisesRegex(ValueError, "conflicts"):
            self.build()

    def test_unmerged_and_symlink_candidate(self):
        path = self.repo / M.PREFIX / "assets/css/link.css"
        path.symlink_to("new.css")
        self.git("add", ".")
        self.git("commit", "-m", "unmerged symlink")
        sha = self.git("rev-parse", "HEAD").decode().strip()
        with self.assertRaisesRegex(ValueError, "not on"):
            self.build(commit=sha)
        self.git("update-ref", "refs/remotes/origin/main", sha)
        with self.assertRaisesRegex(ValueError, "Not a regular Git asset"):
            self.build([{"path": "assets/css/link.css", "op": "add", "before": None}], sha)

    def test_missing_and_no_change(self):
        with self.assertRaisesRegex(ValueError, "missing"):
            self.build([{"path": "assets/css/missing.css", "op": "add", "before": None}])
        self.live["files_sha256"][self.c] = h(b"after")
        with self.assertRaisesRegex(ValueError, "Unchanged"):
            self.build([{"path": self.c, "op": "replace", "before": h(b"after")}])


if __name__ == "__main__":
    unittest.main()
