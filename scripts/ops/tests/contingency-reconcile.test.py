import ast
import hashlib
import importlib.util
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch

SOURCE = Path(__file__).resolve().parents[1] / 'github_contingency.py'
spec = importlib.util.spec_from_file_location('reconciled_contingency', SOURCE)
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)
NOW = m.timestamp('2026-11-28T20:00:00Z')
ENV = {'CV_GITHUB_CONTINGENCY_ENABLED': '1', 'CV_GITHUB_CONTINGENCY_ISSUE': '22', 'CV_GITHUB_CONTINGENCY_TOKEN': 'synthetic'}
HERMES = ('hermes_probe_card', 'hermes_offline_tests', 'hermes_dialog_tests', 'hermes_fin_contract', 'hermes_caja_probe', 'hermes_crm_writer_audit', 'hermes_crm_sync_status')


def row(action, number=1, expires=300):
    stamp = lambda t: m.dt.datetime.fromtimestamp(t, m.dt.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
    data = {'action': action, 'nonce': 'reconcile_nonce_%04d' % number, 'expires_at': stamp(NOW + expires)}
    if action == 'release_apply': data['sha'] = 'a' * 40
    return {'id': number, 'user': {'login': m.OWNER, 'type': 'User'}, 'author_association': 'OWNER', 'created_at': stamp(NOW - 10), 'updated_at': stamp(NOW - 10), 'body': m.PREFIX + json.dumps(data)}


class Tests(unittest.TestCase):
    def make(self, directory, rows, env=None):
        posts = []
        clock = [NOW]
        def api(token, method, path, body=None):
            if method == 'POST': posts.append(json.loads(body['body'].split(' ', 1)[1])); return {}
            if '/comments?' in path: return rows
            if path.endswith('/issues/22'): return {'title': 'CV contingency — diagnostic mailbox', 'state': 'open'}
            return {'private': True, 'full_name': m.REPO}
        return m.Contingency({**ENV, **(env or {})}, lambda: ({'returncode': 0, 'output': '[]'}, 'active'), directory, api, lambda: clock[0]), posts, clock

    def test_source_functions_preserved_from_both_pinned_artifacts(self):
        source = SOURCE.read_text()
        functions = {n.name: ast.get_source_segment(source, n) for n in ast.parse(source).body if isinstance(n, ast.FunctionDef)}
        manifest = json.loads((Path(__file__).parent / 'contingency-preserved-functions.json').read_text())
        self.assertEqual(manifest['hermes']['git_blob'], 'b6a58d8a53c8d2ffdb939b31bf1e8aad98528968')
        for artifact in manifest.values():
            for name, expected in artifact['functions'].items():
                with self.subTest(name=name):
                    self.assertIn(name, functions)
                    self.assertEqual(hashlib.sha256(functions[name].encode()).hexdigest(), expected)
        constants = {t.id: ast.get_source_segment(source, n) for n in ast.parse(source).body if isinstance(n, ast.Assign) for t in n.targets if isinstance(t, ast.Name)}
        for name, expected in manifest['hermes']['constants'].items():
            with self.subTest(constant=name):
                self.assertEqual(hashlib.sha256(constants[name].encode()).hexdigest(), expected)

    def test_both_action_families_keep_strict_contracts(self):
        for action in (*HERMES, 'local_sql_reconcile', 'guardian_runtime_evidence', 'wa_incident_digest'):
            with self.subTest(action=action): self.assertEqual(m.command(row(action), NOW)['action'], action)
        for action in HERMES:
            self.assertIsNone(m.command(row(action, expires=601), NOW))
        bad = row('hermes_probe_card'); bad['user']['login'] = 'someone-else'
        self.assertIsNone(m.command(bad, NOW))
        bad = row('hermes_probe_card'); bad['body'] = bad['body'][:-1] + ', "cmd":"id"}'
        self.assertIsNone(m.command(bad, NOW))

    def test_health_only_does_not_consume_release_then_rejection_is_idempotent(self):
        with tempfile.TemporaryDirectory() as d:
            c, posts, clock = self.make(Path(d), [row('release_apply'), row('health', 2)])
            release = Mock()
            with patch.dict(sys.modules, {'github_release_gate': Mock(apply_release=release)}):
                self.assertEqual(c.poll(health_only=True), 'reported')
                self.assertEqual(posts[0]['action'], 'health')
                self.assertFalse(posts[0]['result']['release_enabled'])
                self.assertEqual(len(list(Path(d).glob('nonce-*'))), 1)
                clock[0] += 61
                self.assertEqual(c.poll(), 'reported')
                self.assertEqual(posts[1]['result'], {'ok': False, 'reason': 'release_disabled', 'release_enabled': False})
                c.release_enabled = True
                clock[0] += 61
                self.assertEqual(c.poll(), 'idle')
                release.assert_not_called()
                self.assertEqual(len(posts), 2)

    def test_hermes_diagnostics_stay_opt_in_without_reserving_nonces(self):
        with tempfile.TemporaryDirectory() as d:
            c, posts, _ = self.make(Path(d), [row(a, n) for n, a in enumerate(HERMES, 1)])
            with patch.object(m.subprocess, 'run') as run:
                self.assertEqual(c.poll(health_only=True), 'idle')
                run.assert_not_called()
            self.assertEqual(posts, [])
            self.assertEqual(list(Path(d).glob('nonce-*')), [])
            self.assertFalse(c.local_sql_enabled)
            self.assertFalse(c.release_enabled)

    def test_new_main_read_diagnostics_survive_and_sql_stays_disabled(self):
        with tempfile.TemporaryDirectory() as d:
            c, posts, clock = self.make(Path(d), [row('local_sql_reconcile'), row('guardian_runtime_evidence', 2), row('wa_incident_digest', 3)])
            with patch.object(m, 'local_sql_reconcile') as sql, patch.object(m, 'guardian_runtime_evidence', return_value={'ok': True}) as guardian, patch.object(m, 'wa_incident_digest', return_value={'ok': True, 'live_coverage': False}) as digest:
                self.assertEqual(c.poll(health_only=True), 'idle')
                self.assertEqual(list(Path(d).glob('nonce-*')), [])
                clock[0] += 61
                self.assertEqual(c.poll(), 'reported')
                clock[0] += 61
                self.assertEqual(c.poll(), 'reported')
                guardian.assert_called_once(); digest.assert_called_once(); sql.assert_not_called()
            self.assertEqual([p['action'] for p in posts], ['guardian_runtime_evidence', 'wa_incident_digest'])


if __name__ == '__main__': unittest.main()
