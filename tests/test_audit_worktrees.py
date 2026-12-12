#!/usr/bin/env python3
"""Exercise the audit using real, disposable Git repositories and worktrees."""
import importlib.util
import subprocess
import tempfile
import unittest
from pathlib import Path

SPEC = importlib.util.spec_from_file_location(
    "audit_worktrees", Path(__file__).resolve().parents[1] / "tools/audit-worktrees.py"
)
AUDIT = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(AUDIT)


class WorktreeInventoryTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name) / "repo"
        self.root.mkdir()
        self.git("init", "-b", "main")
        self.git("config", "user.name", "Fixture")
        self.git("config", "user.email", "fixture@example.invalid")
        self.git("commit", "--allow-empty", "-m", "initial")

    def git(self, *args, root=None):
        return subprocess.check_output(
            ["git", "-C", str(root or self.root), *args],
            stderr=subprocess.PIPE,
        )

    def test_inventory_preserves_unique_and_dirty_work(self):
        self.git("branch", "old")
        self.git("branch", "upsellio-deploy")
        self.git("branch", "production-code-backups-encrypted")
        self.git("commit", "--allow-empty", "-m", "main update")
        self.git("update-ref", "refs/remotes/origin/main", "HEAD")
        self.git("symbolic-ref", "refs/remotes/origin/HEAD", "refs/remotes/origin/main")
        self.git("update-ref", "refs/remotes/origin/old", "refs/heads/old")
        linked = Path(self.temp.name) / "linked tree"
        self.git("worktree", "add", "-b", "feature", str(linked))
        self.git("commit", "--allow-empty", "-m", "unmerged work", root=linked)
        (linked / "untracked.txt").write_text("keep me", encoding="utf-8")
        self.git("update-ref", "refs/remotes/origin/feature", "HEAD")
        clean = Path(self.temp.name) / "clean tree"
        self.git("worktree", "add", "-b", "checked", str(clean))
        self.git("worktree", "lock", str(clean))
        detached = Path(self.temp.name) / "detached"
        self.git("worktree", "add", "--detach", str(detached), "HEAD")
        before = self.git("show-ref")
        report = AUDIT.inventory(self.root, "refs/remotes/origin/main")
        by_ref = {r["ref"]: r for r in report["branches"]}
        self.assertEqual(by_ref["refs/heads/main"]["state"], "protected")
        self.assertEqual(by_ref["refs/heads/upsellio-deploy"]["state"], "protected")
        self.assertEqual(by_ref["refs/heads/production-code-backups-encrypted"]["state"], "protected")
        self.assertEqual(by_ref["refs/heads/old"]["state"], "ancestry-candidate-manual-review")
        self.assertEqual(by_ref["refs/heads/old"]["behind"], 1)
        self.assertEqual(by_ref["refs/heads/feature"]["ahead"], 1)
        self.assertEqual(by_ref["refs/remotes/origin/feature"]["state"], "unique-history-review")
        self.assertEqual(by_ref["refs/remotes/origin/feature"]["local_ahead_of_ref"], 1)
        self.assertEqual(by_ref["refs/heads/checked"]["state"], "checked-out-review")
        self.assertNotIn("refs/remotes/origin/HEAD", by_ref)
        by_path = {Path(r["path"]): r for r in report["worktrees"]}
        self.assertTrue(by_path[linked]["dirty"])
        self.assertTrue(by_path[clean]["locked"])
        self.assertFalse(by_path[clean]["dirty"])
        self.assertTrue(by_path[detached]["detached"])
        self.assertEqual(before, self.git("show-ref"))
        self.assertEqual((linked / "untracked.txt").read_text(), "keep me")

    def test_missing_base_fails_closed(self):
        with self.assertRaises(subprocess.CalledProcessError):
            AUDIT.inventory(self.root, "refs/remotes/origin/main")


if __name__ == "__main__":
    unittest.main()
