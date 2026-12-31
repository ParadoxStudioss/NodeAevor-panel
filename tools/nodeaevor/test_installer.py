"""Exercise the real Bash entry point. No network, package manager or service changes."""
import os
from pathlib import Path
import subprocess
import tempfile
import unittest


INSTALLER = Path(__file__).resolve().parents[2] / 'installer.txt'


class InstallerTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.panel = self.root / 'panel'
        self.panel.mkdir()
        self.env = dict(os.environ, HOME=tmp.name, TERM='dumb', NO_COLOR='1',
                        GIT_CONFIG_NOSYSTEM='1', GIT_ALLOW_PROTOCOL='file',
                        NODEAEVOR_PANEL_PATH=str(self.panel),
                        NODEAEVOR_WINGS_BIN=str(self.root / 'wings'),
                        NODEAEVOR_WINGS_CONFIG=str(self.root / 'config.yml'))
        # An accidental apply must fail before any changes to the host.
        for name in ('apt-get', 'systemctl', 'curl'):
            exe = self.root / name
            exe.write_text('#!/bin/sh\ntouch "$HOME/unexpected"\nexit 88\n')
            exe.chmod(0o700)
        self.env['PATH'] = tmp.name + ':/usr/bin:/bin'

    def invoke(self, *args, terminal=None, ok=True):
        command = ['bash', str(INSTALLER), *args]
        if terminal is not None:
            import shlex
            command = ['script', '-qec', shlex.join(command), '/dev/null']
        result = subprocess.run(command, env=self.env, cwd=self.root, text=True, timeout=12,
                                input=terminal or '', stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
        self.assertEqual(result.returncode == 0, ok, result.stdout)
        self.assertFalse((self.root / 'unexpected').exists())
        return result.stdout.replace('\r', '')

    def test_menu_cli_parity(self):
        actions = ('replace-panel replace-wings fresh-panel fresh-wings fresh-both replace-both '
                   'repair-panel repair-wings repair-both update-panel update-wings update-both')
        for number, action in enumerate(actions.split(), 1):
            with self.subTest(action=action):
                menu = self.invoke('--plan', terminal=f'{number}\n')
                cli = self.invoke('--plan', action)
                self.assertIn('ref=main', cli)
                self.assertTrue(menu.endswith(cli), menu)

    def test_input_and_quit(self):
        self.assertIn('Choose an option', self.invoke('--plan', terminal='13\nq\n'))
        self.assertNotIn('Review  fresh', self.invoke(terminal='q\n'))
        for ref in ('-u', '../source', '$(touch unexpected)', 'main:other', 'main\nBAD'):
            self.invoke('--plan', 'replace-panel', ref, ok=False)
        self.invoke('--plan', 'update-panel', 'main', 'extra', ok=False)
        self.invoke('--yes', 'update-panel', 'main', ok=False)

    def test_untrusted_bootstrap_bytes_are_never_staged(self):
        functions = INSTALLER.read_text().split('\nplan=false', 1)[0]
        script = functions + r"""
sources=$1
arch=$2
curl() { printf 'unexpected payload' > "${!#}"; }
stage_payload "$3"
"""
        for component, arch in [('panel', 'x64'), ('wings', 'x64'), ('wings', 'arm64')]:
            with self.subTest(component=component, arch=arch):
                result = subprocess.run(['bash', '-c', script, 'fixture', str(self.root), arch, component],
                                        env=self.env, capture_output=True, text=True)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn('Checksum mismatch', result.stderr)
                self.assertFalse((self.root / (component + '.verified')).exists())

    def test_repair_record(self):
        marker = self.panel / 'version.txt'
        marker.write_text('a' * 40 + '\n')
        self.assertIn('ref=' + 'a' * 40, self.invoke('--plan', 'repair-panel'))
        self.assertIn('ref=' + 'a' * 40, self.invoke('--plan', terminal='7\n'))
        marker.write_text('not a revision')
        self.invoke('--plan', 'repair-panel', ok=False)

    @unittest.skipUnless(os.geteuid() == 0 and Path('/run/systemd/system').is_dir(),
                         'needs disposable Debian/Ubuntu systemd environment')
    def test_real_git_check_and_cancel(self):
        repo = self.root / 'NodeAevor-panel.git'
        def git(*args):
            return subprocess.check_output(['git', *args], cwd=self.root, env=self.env, text=True).strip()
        git('init', '-q', '-b', 'main', str(repo))
        git('-C', str(repo), '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.test',
            'commit', '-qm', 'fixture', '--allow-empty')
        sha = git('-C', str(repo), 'rev-parse', 'HEAD')
        git('config', '--global', 'url.' + self.root.as_uri() + '/.insteadOf',
            'https://github.com/ParadoxStudioss/')
        (self.panel / 'storage').mkdir()
        (self.panel / 'artisan').touch()
        (self.panel / '.env').write_text('APP_KEY=unchanged')
        self.assertIn(sha, self.invoke('--check', 'update-panel', sha))
        self.assertIn('Cannot fetch', self.invoke('--check', 'update-panel', 'absent', ok=False))
        self.assertIn('Cancelled before', self.invoke(terminal='10\nno\n'))
        self.assertEqual((self.panel / '.env').read_text(), 'APP_KEY=unchanged')


if __name__ == '__main__':
    unittest.main(verbosity=2)
