import hashlib
import tempfile
import unittest
from pathlib import Path
from verify_protected import check

class BaselineTests(unittest.TestCase):
    def test_detects_mutation_and_missing_and_symlink(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            p = root / 'license'
            p.write_bytes(b'original')
            m = {'protected_paths': ['license'], 'files': {'license': {'sha256': hashlib.sha256(b'original').hexdigest()}}}
            self.assertEqual([], check(root,m))
            p.write_bytes(b'tampered')
            self.assertTrue(check(root,m))
            p.unlink()
            self.assertTrue(check(root,m))
            q = root / 'elsewhere'; q.write_bytes(b'original')
            p.symlink_to(q)
            self.assertTrue(check(root,m))

    def test_dependency_receipt_never_overrides_other_paths(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            files = ['license', 'composer.json', 'composer.lock', 'package.json', 'yarn.lock']
            def digest(value): return hashlib.sha256(value).hexdigest()
            for name in files: (root / name).write_bytes(b'original')
            manifest = {'protected_paths': ['license', 'composer.lock', 'yarn.lock'], 'files': {name: {'sha256': digest(b'original')} for name in files}}
            (root / 'composer.lock').write_bytes(b'patched')
            revisions = {'schema': 1, 'files': {name: {'upstream_sha256': digest(b'original'), 'candidate_sha256': digest((root / name).read_bytes())} for name in files if name != 'license'}}
            self.assertEqual([], check(root, manifest, revisions=revisions))
            (root / 'composer.lock').write_bytes(b'tampered')
            self.assertTrue(check(root, manifest, revisions=revisions))
            (root / 'composer.lock').write_bytes(b'patched')
            (root / 'license').write_bytes(b'tampered')
            self.assertTrue(check(root, manifest, revisions=revisions))
            revisions['files']['license'] = {'upstream_sha256': digest(b'original'), 'candidate_sha256': digest(b'tampered')}
            self.assertTrue(check(root, manifest, revisions=revisions))

if __name__ == '__main__':
    unittest.main()
