"""Read-only GitHub contingency transport for Casa Viva Ops Bridge.

No arbitrary commands, credentials in results, or production mutations.
Call only under the existing bridge lock; opt in locally after review.
"""
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import time
import tempfile
import urllib.request

REPO = 'ernest196391/casa-viva-centro-control'
OWNER = 'ernest196391'
PREFIX = 'CV-CONTINGENCY-V1 '
STATES = {'online', 'stopped', 'errored', 'launching', 'stopping', 'active', 'inactive', 'failed', 'unknown'}
PROCESSES = {'vivabot', 'vivabot-recovery-receiver', 'nexofirma'}
PREFLIGHT_SCRIPT = Path('/root/supervisor/recovery-dispatch-preflight.mjs')
PREFLIGHT_ENV = Path('/root/supervisor/.dispatch-preflight.env')
PREFLIGHT_BLOB = '5dfafab9d7120f8c002999c30f1dd31e5eff5754'
PREFLIGHT_KEYS = {'SUPABASE_URL', 'SUPABASE_SERVICE_KEY', 'DISPATCH_GROUP', 'BUSINESS_SLUG', 'WOO_URL', 'CURRU_KEY'}
PREFLIGHT_COUNTS = {'core_offers': {'offers', 'unannounced'}, 'reconcile_offers': {'ready', 'recorded', 'uncertain', 'ownershipConflict'}, 'core_direct': {'pending'}, 'core_palla': {'pending'}}
PREFLIGHT_CHECKS = {'local_config', 'business', 'group', 'dispatch_schema', 'outbox_schema'} | set(PREFLIGHT_COUNTS)
RECEIVER_REPLIES = Path('/root/backups/nexo-recovery/receiver/recovery-replies.mjs')
RECEIVER_TEST_RUNNER = Path('/root/supervisor/receiver-classification-isolated.py')
RECEIVER_TEST_RUNNER_SHA256 = 'e1bbcb9b5ea10c502bde48206964fc262b363459d465477a89d4700a139b71f0'
RECEIVER_TEST_OUTCOMES = {'detected', 'none', 'unsupported'}
RECEIVER_TEST_ERRORS = {'private_input_unavailable', 'probe_mismatch', 'source_changed', 'isolated_probe_unavailable'}
AGENT_TOOLS = {'hermes', 'opencode', 'ollama', 'git', 'node', 'python3'}
AGENT_SERVICES = {'cv-dev-worker.service', 'cv-control-sync.service', 'cv-ops-bridge.service'}


def config(env):
    if env.get('CV_GITHUB_CONTINGENCY_ENABLED') != '1':
        return None
    issue = env.get('CV_GITHUB_CONTINGENCY_ISSUE', '')
    token = env.get('CV_GITHUB_CONTINGENCY_TOKEN', '')
    if not re.fullmatch(r'[1-9][0-9]{0,8}', issue) or not token:
        return None
    return int(issue), token


def timestamp(value):
    if not isinstance(value, str) or not value.endswith('Z'):
        raise ValueError('invalid timestamp')
    return dt.datetime.fromisoformat(value[:-1] + '+00:00').timestamp()


def command(comment, now):
    """Strict owner-authored, unedited, fresh command, no parameters."""
    try:
        if comment.get('user', {}).get('login') != OWNER or comment['user'].get('type') != 'User' or comment.get('author_association') != 'OWNER':
            return None
        if comment['created_at'] != comment['updated_at'] or not isinstance(comment['id'], int) or comment['id'] <= 0:
            return None
        body = comment['body']
        if not isinstance(body, str) or not body.startswith(PREFIX) or len(body) > 400:
            return None
        data = json.loads(body[len(PREFIX):])
        action = data.get('action')
        fields = {'action', 'nonce', 'expires_at', 'sha'} if action == 'release_apply' else {'action', 'nonce', 'expires_at'}
        if action == 'receiver_classification':
            fields = fields | {'sha256'}
            if not isinstance(data.get('sha256'), str) or not re.fullmatch(r'[0-9a-f]{64}', data['sha256']):
                return None
        if action == 'order_lookup':
            fields = fields | {'product'}
            if not valid_product(data.get('product')):
                return None
        if set(data) != fields or action not in ('health', 'dispatch_preflight', 'agent_inventory', 'db_snapshot', 'receiver_contract', 'receiver_classification', 'urgent_triage', 'order_lookup', 'wa_catalog_case', 'release_apply', 'local_sql_reconcile', 'wa_incident_digest', 'guardian_runtime_evidence', 'hermes_probe_card', 'hermes_offline_tests', 'hermes_dialog_tests', 'hermes_fin_contract', 'hermes_caja_probe', 'hermes_crm_writer_audit', 'hermes_crm_sync_status') or not isinstance(data['nonce'], str) or not re.fullmatch(r'[A-Za-z0-9_-]{16,64}', data['nonce']):
            return None
        if action == 'release_apply' and (not isinstance(data['sha'], str) or not re.fullmatch(r'[0-9a-f]{40}', data['sha'])):
            return None
        created, expires = timestamp(comment['created_at']), timestamp(data['expires_at'])
        if not created <= now < expires <= created + 1800:
            return None
        if action in ('hermes_probe_card', 'hermes_offline_tests', 'hermes_dialog_tests', 'hermes_fin_contract', 'hermes_caja_probe', 'hermes_crm_writer_audit', 'hermes_crm_sync_status') and expires > created + 600:
            return None
        return data
    except (KeyError, TypeError, ValueError, AttributeError):
        return None


def private_dir(path):
    path.mkdir(mode=0o700, parents=True, exist_ok=True)
    if path.is_symlink() or path.stat().st_uid != os.geteuid() or path.stat().st_mode & 0o077:
        raise ValueError('insecure contingency directory')
    return path


def atomic_state(path, value):
    temp = path.with_suffix('.new')
    fd = os.open(temp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, 'w') as f:
        json.dump(value, f)
        f.flush()
        os.fsync(f.fileno())
    os.replace(temp, path)
    fd = os.open(path.parent, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def reserve(directory, nonce, comment_id):
    path = directory / ('nonce-' + hashlib.sha256(nonce.encode()).hexdigest())
    try:
        fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    except FileExistsError:
        return False
    with os.fdopen(fd, 'w') as f:
        json.dump({'comment_id': comment_id}, f)
        f.flush()
        os.fsync(f.fileno())
    fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)
    return True


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def github_api(token, method, path, body=None):
    # Call paths are generated internally; the token is never printed or forwarded.
    req = urllib.request.Request('https://api.github.com' + path,
        data=None if body is None else json.dumps(body).encode(), method=method,
        headers={'Authorization': 'Bearer ' + token, 'Accept': 'application/vnd.github+json',
                 'Content-Type': 'application/json', 'User-Agent': 'CasaViva-contingency-v1'})
    with urllib.request.build_opener(NoRedirect()).open(req, timeout=12) as response:
        return json.loads(response.read(1_000_001))


def health_summary(pm2_result, service_status):
    """No raw output, env, identifiers of customers, or exceptions leave the VPS."""
    processes = {}
    try:
        if pm2_result.get('returncode') == 0:
            for row in json.loads(pm2_result.get('output', '')):
                name, status = row.get('name'), row.get('status')
                if name in PROCESSES:
                    processes[name] = {'status': status if status in STATES else 'unknown'}
    except (ValueError, TypeError, AttributeError):
        processes = {}
    active = service_status if service_status in STATES else 'unknown'
    return {'pm2': {name: processes.get(name, {'status': 'unknown'}) for name in sorted(PROCESSES)}, 'bridge': active}


def private_bytes(path, limit):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, 'rb') as f:
        info = os.fstat(f.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_uid != os.geteuid() or info.st_mode & 0o077:
            raise ValueError('insecure preflight file')
        value = f.read(limit + 1)
        if len(value) > limit:
            raise ValueError('oversized preflight file')
        return value


def guardian_addressed_backups(target):
    """Bound directory scan; verify filename SHA256 against private file bytes."""
    verified = []
    try:
        with os.scandir(target.parent) as entries:
            for index, entry in enumerate(entries):
                if index >= 4096:
                    return None
                match = re.fullmatch(re.escape(target.name) + r'\.backup\.([0-9a-f]{64})', entry.name)
                if not match:
                    continue
                if len(verified) >= 32:
                    return None
                raw = private_bytes(target.parent / entry.name, 524288)
                digest = hashlib.sha256(raw).hexdigest()
                if digest != match[1]:
                    return None
                verified.append({'sha256': digest, 'git_blob': hashlib.sha1(
                    b'blob ' + str(len(raw)).encode('ascii') + b'\x00' + raw).hexdigest()})
    except (OSError, ValueError):
        return None
    return sorted(verified, key=lambda item: item['sha256'])


def guardian_runtime_evidence():
    """Independent fixed-file subset of Guardian runtime evidence; no worker import."""
    target = Path('/root/supervisor/cv-ops-bridge.py')
    backup = Path('/root/supervisor/cv-ops-bridge.py.prev')
    def blob(path):
        raw = private_bytes(path, 524288)
        return hashlib.sha1(b'blob ' + str(len(raw)).encode('ascii') + b'\x00' + raw).hexdigest()
    try:
        worker = blob(target)
    except (OSError, ValueError):
        return {'ok': False, 'reason': 'worker_unavailable'}
    try:
        previous = blob(backup)
    except (OSError, ValueError):
        previous = None
    addressed = guardian_addressed_backups(target)
    return {'ok': addressed is not None and (previous is not None or bool(addressed)),
            'worker_git_blob': worker, 'backup_git_blob': previous,
            'backup_present': previous is not None, 'addressed_backups': addressed}


def preflight_summary(raw):
    data = json.loads(raw)
    checks = data['checks']
    if not isinstance(checks, dict) or type(data['ok']) is not bool:
        raise ValueError('invalid preflight response')
    safe = {}
    for name in sorted(PREFLIGHT_CHECKS):
        row = checks.get(name, {})
        if not isinstance(row, dict) or type(row.get('ok')) is not bool:
            safe[name] = {'ok': False}
            continue
        safe[name] = {'ok': row['ok']}
        for key in PREFLIGHT_COUNTS.get(name, set()):
            value = row.get(key)
            if type(value) is int and 0 <= value <= 1000000:
                safe[name][key] = value
            elif row['ok']:
                safe[name]['ok'] = False
    return {'ok': data['ok'] and all(row['ok'] for row in safe.values()), 'checks': safe}


def dispatch_preflight():
    """Exact merged VivaBot source, fixed command, no inherited secrets or output."""
    try:
        script = private_bytes(PREFLIGHT_SCRIPT, 65536)
        blob = hashlib.sha1(b'blob ' + str(len(script)).encode() + b'\0' + script).hexdigest()
        if blob != PREFLIGHT_BLOB:
            return {'ok': False, 'reason': 'script_mismatch'}
        env = {'PATH': '/usr/bin:/bin', 'RECOVERY_RECONCILE': '1'}
        for line in private_bytes(PREFLIGHT_ENV, 65536).decode().splitlines():
            key, sep, value = line.partition('=')
            if sep and key in PREFLIGHT_KEYS:
                if key in env:
                    raise ValueError('duplicate config')
                env[key] = value.strip().strip('"').strip("'")
        if not PREFLIGHT_KEYS <= env.keys():
            return {'ok': False, 'reason': 'missing_config'}
        result = subprocess.run(['/usr/bin/node', '--input-type=module'],
            input=script + b'\nconsole.log(JSON.stringify(await preflight(process.env)));\n',
            env=env, cwd='/root/supervisor', capture_output=True, timeout=100, check=False)
        if result.returncode or len(result.stdout) > 16384:
            return {'ok': False, 'reason': 'execution_failed'}
        return preflight_summary(result.stdout)
    except (OSError, ValueError, KeyError, TypeError, subprocess.SubprocessError):
        return {'ok': False, 'reason': 'preflight_unavailable'}


def receiver_contract():
    """Read the deployed reply module without importing or executing it."""
    try:
        raw = private_bytes(RECEIVER_REPLIES, 262144)
        source = raw.decode('utf-8')
    except (OSError, ValueError):
        return {'ok': False, 'reason': 'receiver_source_unavailable'}
    return {
        'ok': True,
        'sha256': hashlib.sha256(raw).hexdigest(),
        'mentions_classify': bool(re.search(r'\bclassify\s*\(', source)),
        'mentions_respond': bool(re.search(r'\brespond\s*\(', source)),
        'mentions_send_message': bool(re.search(r'\bsendMessage\s*\(', source)),
    }


def receiver_classification(expected):
    """Run the exact installed diagnostic and report only fixed result fields."""
    try:
        runner = private_bytes(RECEIVER_TEST_RUNNER, 65536)
        if hashlib.sha256(runner).hexdigest() != RECEIVER_TEST_RUNNER_SHA256:
            return {'ok': False, 'reason': 'runner_mismatch'}
        code = '__file__ = ' + repr(str(RECEIVER_TEST_RUNNER)) + '\n' + runner.decode('utf-8')
        result = subprocess.run(
            ['/usr/bin/python3', '-I', '-c', code, expected],
            env={'PATH': '/usr/bin:/bin'}, capture_output=True, timeout=15, check=False)
        if result.returncode or len(result.stdout) > 2048:
            raise ValueError('invalid runner response')
        data = json.loads(result.stdout)
        if data.get('ok') is False and data.get('reason') in RECEIVER_TEST_ERRORS:
            return {'ok': False, 'reason': data['reason']}
        cases = data['classification']
        if (data.get('ok') is not True or data.get('sha256') != expected or
                not isinstance(cases, dict) or set(cases) != {'saludo', 'ventiladores'} or
                any(not isinstance(value, str) or value not in RECEIVER_TEST_OUTCOMES
                    for value in cases.values())):
            raise ValueError('invalid classification')
        return {'ok': True, 'sha256': expected, 'classification': cases,
                'catalog': 'not_tested', 'reply': 'not_tested'}
    except (OSError, ValueError, TypeError, KeyError, AttributeError, subprocess.SubprocessError):
        return {'ok': False, 'reason': 'runner_unavailable'}


def agent_inventory():
    import shutil
    path = '/usr/local/bin:/usr/bin:/bin:/root/.local/bin'
    tools = {name: bool(shutil.which(name, path=path)) for name in sorted(AGENT_TOOLS)}
    services = {}
    for name in sorted(AGENT_SERVICES):
        try:
            p = subprocess.run(['/usr/bin/systemctl', 'is-active', name], capture_output=True, text=True, timeout=5, check=False)
            value = p.stdout.strip()
            services[name] = value if value in STATES else 'unknown'
        except (OSError, subprocess.SubprocessError):
            services[name] = 'unknown'
    return {'tools': tools, 'services': services}


# Fixed local snapshot probe; no caller-supplied SQL, table, or container.
DB_SNAPSHOT_SQL = """BEGIN READ ONLY;
SET LOCAL statement_timeout = '5s';
SET LOCAL TIME ZONE 'UTC';
SELECT json_build_object(
 'crm_messages', (SELECT count(*) FROM public.crm_messages),
 'wa_messages', (SELECT count(*) FROM public.crm_wa_messages),
 'dispatch', (SELECT count(*) FROM public.crm_dispatch),
 'outbox', (SELECT count(*) FROM public.crm_outbox),
 'devices', (SELECT count(*) FROM nexo_business.devices),
 'sync_events', (SELECT count(*) FROM nexo_business.sync_events),
 'last_crm_day', (SELECT max(created_at)::date FROM public.crm_messages),
 'last_dispatch_day', (SELECT max(updated_at)::date FROM public.crm_dispatch)
);
COMMIT;"""
DB_COUNT_FIELDS = {'crm_messages', 'wa_messages', 'dispatch', 'outbox', 'devices', 'sync_events'}
DB_DAY_FIELDS = {'last_crm_day', 'last_dispatch_day'}


def db_snapshot():
    try:
        p = subprocess.run(['/usr/bin/docker', 'exec', '-u', 'postgres',
            'vivabot-recovery-db', 'psql', '-X', '-q', '-A', '-t',
            '-v', 'ON_ERROR_STOP=1', '-d', 'postgres', '-c', DB_SNAPSHOT_SQL],
            env={'PATH': '/usr/bin:/bin', 'HOME': '/root'}, capture_output=True,
            timeout=20, check=False)
        if p.returncode != 0 or len(p.stdout) > 2048:
            raise ValueError('probe failed')
        data = json.loads(p.stdout)
        if not isinstance(data, dict) or set(data) != DB_COUNT_FIELDS | DB_DAY_FIELDS:
            raise ValueError('invalid shape')
        for name in DB_COUNT_FIELDS:
            if type(data[name]) is not int or not 0 <= data[name] <= 10**12:
                raise ValueError('invalid count')
        for name in DB_DAY_FIELDS:
            if data[name] is not None:
                if not isinstance(data[name], str) or not re.fullmatch(r'\d{4}-\d{2}-\d{2}', data[name]):
                    raise ValueError('invalid date')
                dt.date.fromisoformat(data[name])
        return {'ok': True, 'snapshot': data}
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {'ok': False, 'reason': 'snapshot_unavailable'}


# Counts of potential signals, not verified individual incidents. No text leaves VPS.
TRIAGE_SQL = """BEGIN READ ONLY;
SET LOCAL statement_timeout = '10s';
SET LOCAL TIME ZONE 'UTC';
WITH esc AS (
 SELECT lower(concat_ws(' ',kind,reason,client_message)) AS txt
 FROM public.crm_escalations WHERE status='abierta'
), messages AS (
 SELECT lower(coalesce(body,'')) AS txt FROM public.crm_messages
 WHERE direction='in' AND created_at >= now()-interval '48 hours'
), errors AS (
 SELECT lower(coalesce(to_jsonb(e)->>'status',to_jsonb(e)->>'estado','unknown')) AS state
 FROM public.crm_errores e
), wa AS (
 SELECT to_jsonb(w) AS j FROM public.crm_wa_messages w
), wa_days AS (
 SELECT left(coalesce(j->>'created_at',j->>'timestamp',j->>'sent_at',''),10) AS day,
 lower(concat_ws(' ',j->>'body',j->>'text',j->>'content',j->>'message')) AS txt FROM wa
), wa_recent AS (
 SELECT txt FROM wa_days WHERE day ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
 AND day >= (current_date-2)::text AND day <= current_date::text
)
SELECT json_build_object(
 'escalations_open',(SELECT count(*) FROM esc),
 'escalations_money',(SELECT count(*) FROM esc WHERE txt ~ 'cobro|dinero|pago|transfer|zelle|vuelto|efectivo|reembolso|devoluci'),
 'escalations_orders',(SELECT count(*) FROM esc WHERE txt ~ 'pedido|vale|mensaj|entrega|caja|recog'),
 'escalations_bot',(SELECT count(*) FROM esc WHERE txt ~ 'bot|error|no responde|no contesta'),
 'crm_in_48h',(SELECT count(*) FROM messages),
 'crm_money_signals',(SELECT count(*) FROM messages WHERE txt ~ 'cobro|dinero|pago|transfer|zelle|vuelto|efectivo|reembolso|devoluci'),
 'crm_order_signals',(SELECT count(*) FROM messages WHERE txt ~ 'pedido|vale|mensaj|entrega|caja|recog'),
 'errors_total',(SELECT count(*) FROM errors),
 'errors_open',(SELECT count(*) FROM errors WHERE state IN ('abierta','abierto','open','pendiente','pending')),
 'errors_unknown_state',(SELECT count(*) FROM errors WHERE state='unknown'),
 'wa_recent_dated',(SELECT count(*) FROM wa_recent),
 'wa_money_signals',(SELECT count(*) FROM wa_recent WHERE txt ~ 'cobro|dinero|pago|transfer|zelle|vuelto|efectivo|reembolso|devoluci'),
 'wa_order_signals',(SELECT count(*) FROM wa_recent WHERE txt ~ 'pedido|vale|mensaj|entrega|caja|recog'),
 'wa_bot_signals',(SELECT count(*) FROM wa_recent WHERE txt ~ 'bot|error|no responde|no contesta')
);
COMMIT;"""
TRIAGE_FIELDS = {'escalations_open','escalations_money','escalations_orders','escalations_bot',
    'crm_in_48h','crm_money_signals','crm_order_signals','errors_total','errors_open',
    'errors_unknown_state','wa_recent_dated','wa_money_signals','wa_order_signals','wa_bot_signals'}



WA_INBOX = Path('/root/backups/nexo-recovery/receiver/inbox')
WA_SIGNALS = {
    'payment': r'\b(?:pago|cobro|dinero|zelle|transferencia|reembolso)\b',
    'delivery': r'\b(?:pedido|vale|mensajero|entrega|recogida)\b',
    'bot': r'\b(?:error|bot|no responde|no contesta|fallo)\b',
}

def wa_incident_digest(directory=WA_INBOX):
    """Fixed-source historical sample; never return text, identifiers or filenames."""
    counts = dict.fromkeys(WA_SIGNALS, 0)
    seen = set()
    files = messages = skipped = duplicates = 0
    truncated = False
    try:
        if directory.is_symlink() or not directory.is_dir():
            raise ValueError('source')
        # Bound directory traversal, file count, bytes and message processing.
        candidates = []
        with os.scandir(directory) as entries:
            for index, entry in enumerate(entries):
                if index >= 2048:
                    truncated = True
                    break
                if entry.name.endswith('.json') and entry.is_file(follow_symlinks=False):
                    candidates.append(entry.name)
        if len(candidates) > 64:
            truncated = True
        for name in sorted(candidates, reverse=True)[:64]:
            try:
                raw = private_bytes(directory / name, 262144)
                obj = json.loads(raw)
                files += 1
                if not isinstance(obj, dict):
                    skipped += 1
                    continue
                payload = obj.get('data', obj)
                if not isinstance(payload, dict):
                    skipped += 1
                    continue
                rows = payload.get('messages', [])
                if not isinstance(rows, list):
                    skipped += 1
                    continue
                if len(rows) > 256:
                    truncated = True
                for row in rows[:256]:
                    if not isinstance(row, dict):
                        skipped += 1
                        continue
                    key = row.get('key')
                    msg = row.get('message')
                    if not isinstance(key, dict) or not isinstance(msg, dict):
                        skipped += 1
                        continue
                    identity = (key.get('remoteJid'), key.get('id'))
                    if not all(isinstance(v, str) and 0 < len(v) <= 256 for v in identity):
                        skipped += 1
                        continue
                    if identity in seen:
                        duplicates += 1
                        continue
                    seen.add(identity)
                    extended = msg.get('extendedTextMessage')
                    value = msg.get('conversation')
                    if not isinstance(value, str) and isinstance(extended, dict):
                        value = extended.get('text')
                    if not isinstance(value, str):
                        skipped += 1
                        continue
                    messages += 1
                    if len(value) > 4096:
                        truncated = True
                    for category, pattern in WA_SIGNALS.items():
                        counts[category] += bool(re.search(pattern, value[:4096], re.I))
            except (OSError, ValueError, TypeError, RecursionError):
                skipped += 1
        return {'ok': files > 0 and messages > 0, 'source': 'historical_receiver_inbox',
                'live_coverage': False, 'files': files, 'messages': messages,
                'duplicates': duplicates, 'skipped': skipped, 'truncated': truncated,
                'signals': counts}
    except (OSError, ValueError):
        return {'ok': False, 'reason': 'historical_source_unavailable'}


def urgent_triage():
    try:
        p = subprocess.run(['/usr/bin/docker','exec','-u','postgres','vivabot-recovery-db',
            'psql','-X','-q','-A','-t','-v','ON_ERROR_STOP=1','-v','VERBOSITY=sqlstate','-d','postgres','-c',TRIAGE_SQL],
            env={'PATH':'/usr/bin:/bin','HOME':'/root'},capture_output=True,timeout=25,check=False)
        if p.returncode:
            states = {
                b'42P01': 'missing_relation', b'42703': 'missing_column',
                b'42501': 'permission', b'57014': 'query_cancelled',
            }
            state = re.search(rb'^ERROR:\s+([0-9A-Z]{5})\s*$', p.stderr, re.M)
            return {'ok':False,'reason':'triage_unavailable',
                    'stage':states.get(state[1], 'database') if state else 'database'}
        if len(p.stdout)>2048:
            raise ValueError('triage unavailable')
        data=json.loads(p.stdout)
        if not isinstance(data,dict) or set(data)!=TRIAGE_FIELDS:
            raise ValueError('shape')
        if any(type(v) is not int or not 0<=v<=10**12 for v in data.values()):
            raise ValueError('count')
        for key,parent in [('escalations_money','escalations_open'),('escalations_orders','escalations_open'),
            ('escalations_bot','escalations_open'),('crm_money_signals','crm_in_48h'),('crm_order_signals','crm_in_48h'),
            ('errors_open','errors_total'),('errors_unknown_state','errors_total'),
            ('wa_money_signals','wa_recent_dated'),('wa_order_signals','wa_recent_dated'),('wa_bot_signals','wa_recent_dated')]:
            if data[key]>data[parent]:
                raise ValueError('count relation')
        return {'ok':True,'signals':data}
    except (OSError,ValueError,TypeError,subprocess.SubprocessError):
        return {'ok':False,'reason':'triage_unavailable'}



# Only product phrases (no digits, punctuation, SQL, contact IDs or raw chat export).
def valid_product(value):
    return isinstance(value, str) and re.fullmatch(r'[a-z]{3,24}(?: [a-z]{2,24}){0,2}', value) is not None and len(value) <= 48


ORDER_LOOKUP_SQL = """BEGIN READ ONLY;
SET LOCAL statement_timeout = '8s';
SET LOCAL TIME ZONE 'UTC';
WITH tenant AS (
 SELECT id FROM public.crm_businesses
 WHERE (SELECT count(*) FROM public.crm_businesses)=1
), recent AS (
 SELECT w.chat_jid,w.body,w.sent_at FROM public.crm_wa_messages w
 JOIN tenant t ON t.id=w.business_id
 WHERE w.is_group=false AND w.sent_at>=now()-interval '72 hours'
), matches AS (
 SELECT chat_jid,body FROM recent WHERE lower(body) LIKE '%{product}%'
), chats AS (
 SELECT DISTINCT chat_jid FROM matches LIMIT 21
), refs AS (
 SELECT DISTINCT (m)[1]::integer AS id FROM matches
 CROSS JOIN LATERAL regexp_matches(lower(body),'pedido[[:space:]]*#?[[:space:]]*([1-9][0-9]{2,8})([^0-9]|$)','g') m
 ORDER BY id LIMIT 21
)
SELECT json_build_object(
 'tenant_ok',(SELECT count(*)=1 FROM tenant),
 'matches',(SELECT count(*) FROM matches),
 'chats',(SELECT count(*) FROM chats),
 'order_ids',coalesce((SELECT json_agg(id ORDER BY id) FROM refs),'[]'::json),
 'audio_notes',(SELECT count(*) FROM recent r JOIN chats c USING(chat_jid)
 WHERE lower(r.body) LIKE '[nota de voz%' OR lower(r.body) LIKE '[audio%'),
 'last_day',(SELECT max(sent_at)::date FROM recent));
COMMIT;"""


def order_lookup(product):
    if not valid_product(product):
        return {'ok':False,'reason':'invalid_product'}
    try:
        p = subprocess.run(['/usr/bin/docker','exec','-u','postgres','vivabot-recovery-db',
            'psql','-X','-q','-A','-t','-v','ON_ERROR_STOP=1','-d','postgres','-c',
            ORDER_LOOKUP_SQL.replace('{product}',product)],
            env={'PATH':'/usr/bin:/bin','HOME':'/root'},capture_output=True,timeout=20,check=False)
        if p.returncode or len(p.stdout)>2048:
            raise ValueError('lookup failed')
        d=json.loads(p.stdout)
        if not isinstance(d,dict) or set(d)!={'tenant_ok','matches','chats','order_ids','audio_notes','last_day'} or d['tenant_ok'] is not True:
            raise ValueError('tenant or shape')
        if any(type(d[k]) is not int or not 0<=d[k]<=10**9 for k in ('matches','chats','audio_notes')):
            raise ValueError('counts')
        ids=d['order_ids']
        if not isinstance(ids,list) or len(ids)>21 or any(type(i) is not int or not 100<=i<=999999999 for i in ids) or ids!=sorted(set(ids)):
            raise ValueError('ids')
        if d['chats']>20 or len(ids)>20:
            return {'ok':False,'reason':'too_many_candidates'}
        if d['last_day'] is not None:
            if not isinstance(d['last_day'],str) or not re.fullmatch(r'\d{4}-\d{2}-\d{2}',d['last_day']):
                raise ValueError('date')
            dt.date.fromisoformat(d['last_day'])
        return {'ok':True,'evidence':d}
    except (OSError,ValueError,TypeError,subprocess.SubprocessError):
        return {'ok':False,'reason':'lookup_unavailable'}


# Fixed case approved for diagnosis. No chat IDs, names, or message bodies
# cross the bridge. The category is evidence, not attribution to a bot.
WA_CATALOG_CASE_SQL = """BEGIN READ ONLY;
SET LOCAL statement_timeout = '8s';
SET LOCAL TIME ZONE 'UTC';
WITH incoming AS (
 SELECT w.business_id,w.chat_jid,w.sent_at
 FROM public.crm_wa_messages w
 JOIN public.crm_businesses b ON b.id=w.business_id
 WHERE b.slug='casa-viva' AND w.is_group=false AND w.from_me=false
 AND w.sent_at >= now()-interval '72 hours'
 AND regexp_replace(lower(btrim(w.body)), '[[:space:]¿?!]+', ' ', 'g')
     ~ '^ ?hay mesitas auxiliares disponibles ?$'
 LIMIT 2
)
SELECT json_build_object(
 'matches', (SELECT count(*) FROM incoming),
 'reply', CASE WHEN (SELECT count(*) FROM incoming)=1 THEN COALESCE((
   SELECT CASE WHEN lower(w.body) LIKE 'no encontré una coincidencia en la búsqueda.%'
               THEN 'catalog_no_match' ELSE 'other_outbound' END
   FROM incoming i JOIN public.crm_wa_messages w
     ON w.business_id=i.business_id AND w.chat_jid=i.chat_jid
   WHERE w.from_me=true AND w.sent_at>=i.sent_at AND w.sent_at<i.sent_at+interval '2 minutes'
   ORDER BY w.sent_at, w.id LIMIT 1
 ), 'no_outbound') ELSE 'not_checked' END
);
COMMIT;"""


def wa_catalog_case():
    try:
        p = subprocess.run([
            '/usr/bin/docker', 'exec', '-u', 'postgres', 'vivabot-recovery-db',
            'psql', '-X', '-q', '-A', '-t', '-v', 'ON_ERROR_STOP=1', '-d', 'postgres',
            '-c', WA_CATALOG_CASE_SQL],
            env={'PATH': '/usr/bin:/bin', 'HOME': '/root'}, capture_output=True,
            timeout=20, check=False)
        if p.returncode or len(p.stdout) > 512:
            raise ValueError('query failed')
        result = json.loads(p.stdout)
        if not isinstance(result, dict) or set(result) != {'matches', 'reply'}:
            raise ValueError('shape')
        if type(result['matches']) is not int or not 0 <= result['matches'] <= 2:
            raise ValueError('count')
        allowed = ('catalog_no_match', 'other_outbound', 'no_outbound') if result['matches'] == 1 else ('not_checked',)
        if result['reply'] not in allowed:
            raise ValueError('category')
        return {'ok': True, **result}
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {'ok': False, 'reason': 'wa_catalog_case_unavailable'}


# Git blob SHA-1 of the full certified worker (not a substring or a path check).
# A future worker revision requires a separate reviewed change to this pin.
LOCAL_SQL_BRIDGE_BLOB = '84bc0eb4a57a3dc5c4f1ea5377c50eb952446a3a'
LOCAL_SQL_BRIDGE_PATH = Path('/root/supervisor/cv-local-sql-certified.py')


def provision_local_sql_artifact():
    """Offline installer only; never called by the mailbox or worker queue."""
    import tempfile
    target = LOCAL_SQL_BRIDGE_PATH
    def valid(raw):
        return hashlib.sha1(b'blob ' + str(len(raw)).encode() + bytes([0]) + raw).hexdigest() == LOCAL_SQL_BRIDGE_BLOB
    try:
        if os.geteuid() != 0:
            raise ValueError('root required')
        parent = target.parent.lstat()
        if not stat.S_ISDIR(parent.st_mode) or parent.st_uid != 0 or parent.st_mode & 0o022:
            raise ValueError('unsafe parent')
        # Same nonblocking flock pattern as the existing bridge worker.
        # Lock the directory inode itself: no replaceable lockfile is needed.
        import fcntl
        guard = os.open(target.parent, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
        try:
            st = os.fstat(guard)
            if (not stat.S_ISDIR(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022
                    or (st.st_dev, st.st_ino) != (parent.st_dev, parent.st_ino)):
                raise ValueError('unsafe lock directory')
            try:
                fcntl.flock(guard, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                return {'ok': False, 'reason': 'installer_busy'}
            try:
                return {'ok': valid(private_bytes(target, 262144)), 'changed': False}
            except FileNotFoundError:
                pass
            raw = private_bytes(target.with_name('cv-ops-bridge.py.prev'), 262144)
            if not valid(raw):
                return {'ok': False, 'reason': 'source_integrity_mismatch'}
            fd, name = tempfile.mkstemp(prefix='.cv-sql-', dir=target.parent)
            published = False
            inode = None
            try:
                with os.fdopen(fd, 'wb') as out:
                    os.fchmod(out.fileno(), 0o600)
                    out.write(raw)
                    out.flush()
                    os.fsync(out.fileno())
                    st = os.fstat(out.fileno())
                    inode = (st.st_dev, st.st_ino)
                # Hard link is exclusive: an existing file or symlink is never replaced.
                os.link(name, target, follow_symlinks=False)
                published = True
                if not valid(private_bytes(target, 262144)):
                    raise ValueError('publication mismatch')
                directory = os.open(target.parent, os.O_RDONLY | os.O_DIRECTORY)
                try:
                    os.fsync(directory)
                finally:
                    os.close(directory)
                # Cleanup belongs in the guarded region; a failure must roll back.
                os.unlink(name)
                directory = os.open(target.parent, os.O_RDONLY | os.O_DIRECTORY)
                try:
                    os.fsync(directory)
                finally:
                    os.close(directory)
                return {'ok': True, 'changed': True}
            except Exception:
                if published:
                    # Root-only parent is required. Recheck inode before removing;
                    # never remove a replacement by another process.
                    try:
                        current = os.lstat(target)
                        if inode != (current.st_dev, current.st_ino):
                            return {'ok': False, 'reason': 'rollback_conflict'}
                        if inode == (current.st_dev, current.st_ino):
                            os.unlink(target)
                            directory = os.open(target.parent, os.O_RDONLY | os.O_DIRECTORY)
                            try:
                                os.fsync(directory)
                            finally:
                                os.close(directory)
                    except OSError:
                        return {'ok': False, 'reason': 'rollback_unconfirmed'}
                raise
            finally:
                try:
                    os.unlink(name)
                except FileNotFoundError:
                    pass
        finally:
            os.close(guard)
    except Exception:
        return {'ok': False, 'reason': 'pinned_install_unavailable'}


def local_sql_reconcile():
    """Execute only the exact certified worker bytes, never reopen the path."""
    try:
        import types
        bridge_path = LOCAL_SQL_BRIDGE_PATH
        source = private_bytes(bridge_path, 262144)
        digest = hashlib.sha1(b'blob ' + str(len(source)).encode() + bytes([0]) + source).hexdigest()
        if digest != LOCAL_SQL_BRIDGE_BLOB:
            return {'ok': False, 'reason': 'bridge_integrity_mismatch'}
        # No importlib path load or second disk read: compilation uses the bytes
        # just verified. The module is isolated from the import machinery.
        worker = types.ModuleType('cv_certified_local_sql_bridge')
        worker.__file__ = str(bridge_path)
        exec(compile(source, str(bridge_path), 'exec'), worker.__dict__)
        result = worker.action_local_sql_reconcile({})
        if not isinstance(result, dict) or set(result) != {'returncode', 'output'}:
            raise ValueError('invalid_bridge_response')
        if type(result['returncode']) is not int or result['returncode'] not in (0, 1):
            raise ValueError('invalid_bridge_status')
        output = result['output']
        if not isinstance(output, str) or len(output) > 16384:
            raise ValueError('invalid_bridge_output')
        data = json.loads(output)
        if result['returncode'] == 0:
            if not isinstance(data, dict) or set(data) != {'transport', 'postgrest_auth_certified', 'result'} or data['transport'] != 'local_sql_readonly' or data['postgrest_auth_certified'] is not False:
                raise ValueError('invalid_readonly_proof')
            safe = preflight_summary(json.dumps(data['result']))
            return {'ok': safe['ok'], 'transport': 'local_sql_readonly', 'postgrest_auth_certified': False, 'checks': safe['checks']}
        return {'ok': False, 'reason': 'local_sql_reconcile_unavailable'}
    except Exception:
        return {'ok': False, 'reason': 'local_sql_reconcile_unavailable'}


def hermes_probe_card(data, now):
    """Fixed blocked card; never dispatch. Return only allowlisted metadata."""
    failure = {'ok': False, 'reason': 'hermes_probe_unavailable'}
    try:
        if data.get('action') != 'hermes_probe_card' or set(data) != {'action', 'nonce', 'expires_at'}:
            return failure
        nonce = data['nonce']
        if not isinstance(nonce, str) or not re.fullmatch(r'[A-Za-z0-9_-]{16,64}', nonce):
            return failure
        if not 0 < timestamp(data['expires_at']) - now <= 600:
            return failure
        argv = ['/usr/bin/sudo', '-n', '-u', 'hermes', '-H', '--',
                '/home/hermes/.local/bin/hermes', 'kanban', '--board', 'default',
                'create', 'CV bridge connectivity probe', '--body',
                'Inert connectivity test. Keep blocked. Do not dispatch.',
                '--assignee', 'default', '--workspace', 'scratch',
                '--initial-status', 'blocked', '--idempotency-key', 'cv-probe-' + nonce,
                '--max-runtime', '90s', '--max-retries', '1',
                '--completion-contract', 'local-only', '--json']
        result = subprocess.run(argv, cwd='/home/hermes', env={'PATH': '/usr/bin:/bin', 'HOME': '/root'},
                                stdin=subprocess.DEVNULL, capture_output=True, timeout=20, check=False)
        if result.returncode != 0 or len(result.stdout) > 16384:
            return failure
        card = json.loads(result.stdout)
        if not isinstance(card, dict) or not isinstance(card.get('id'), str) or not re.fullmatch(r't_[0-9a-f]{8}', card['id']):
            return failure
        if any(card.get(k) != v for k, v in {'title': 'CV bridge connectivity probe',
                'body': 'Inert connectivity test. Keep blocked. Do not dispatch.',
                'assignee': 'default', 'status': 'blocked', 'workspace_kind': 'scratch',
                'max_runtime_seconds': 90, 'max_retries': 1, 'completion_contract': 'local-only'}.items()):
            return failure
        if any(k not in card or card[k] is not None for k in ('started_at', 'session_id', 'result')):
            return failure
        return {'ok': True, 'card_id': card['id'], 'status': 'blocked'}
    except (OSError, ValueError, TypeError, AttributeError, KeyError, subprocess.TimeoutExpired):
        return failure


OFFLINE_COMMIT = '2478a5a7cd8b82c1b0a9dbe8ff2fb46189cd7649'
OFFLINE_FILES = ('test/helpers/cv-fin-receiver.mjs', 'test/helpers/cv-fin-summary.mjs',
                 'test/cv-fin-receiver.test.mjs', 'test/cv-fin-summary.test.mjs')


DIALOG_COMMIT = 'd0720b0d4fd5b2ce1006f5ed3d20786d4565f852'
DIALOG_FILES = ('test/helpers/cv-bot-dialog.mjs', 'test/cv-bot-dialog.test.mjs')


def hermes_offline_tests(data, now):
    """Fixed local revision, no fetch, no model, no raw output."""
    failure = {'ok': False, 'reason': 'offline_tests_failed'}
    try:
        if set(data) != {'action', 'nonce', 'expires_at'} or data['action'] not in ('hermes_offline_tests', 'hermes_dialog_tests'):
            return failure
        if not re.fullmatch(r'[A-Za-z0-9_-]{16,64}', data['nonce']) or not 0 < timestamp(data['expires_at']) - now <= 600:
            return failure
        commit, files, expected = (DIALOG_COMMIT, DIALOG_FILES, 14) if data['action'] == 'hermes_dialog_tests' else (OFFLINE_COMMIT, OFFLINE_FILES, 17)
        env = {'PATH': '/usr/bin:/bin', 'HOME': '/root', 'GIT_CONFIG_NOSYSTEM': '1', 'GIT_CONFIG_GLOBAL': '/dev/null', 'GIT_TERMINAL_PROMPT': '0'}
        with tempfile.TemporaryDirectory(prefix='cv-offline-', dir='/var/tmp') as tmp:
            stage = Path(tmp)
            for name in files:
                r = subprocess.run(['/usr/bin/git', '--no-replace-objects', '-C', '/root/vivabot', 'show', commit + ':' + name],
                                   env=env, stdin=subprocess.DEVNULL, capture_output=True, timeout=5)
                if r.returncode or not 0 < len(r.stdout) <= 65536:
                    return failure
                dest = stage / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                dest.write_bytes(r.stdout)
                dest.chmod(0o444)
            for directory in (stage, stage / 'test', stage / 'test/helpers'):
                directory.chmod(0o755)
            argv = ['/usr/bin/systemd-run', '--wait', '--pipe', '--collect', '--quiet',
                    '-p', 'DynamicUser=yes', '-p', 'PrivateNetwork=yes',
                    '-p', 'ProtectSystem=strict', '-p', 'ProtectHome=yes',
                    '-p', 'PrivateTmp=yes', '-p', 'NoNewPrivileges=yes',
                    '-p', 'RestrictAddressFamilies=AF_UNIX', '-p', 'MemoryMax=256M',
                    '-p', 'CPUQuota=50%', '-p', 'TasksMax=32', '-p', 'RuntimeMaxSec=30',
                    # Mask sensitive sockets individually: masking all /run breaks systemd namespaces.
                    '-p', 'InaccessiblePaths=/var/lib /var/log /srv /mnt /media -/run/systemd/private -/run/dbus -/run/docker.sock -/run/containerd -/run/user -/run/redis -/run/postgresql',
                    '-p', 'SystemCallFilter=~connect',
                    '-p', 'SystemCallErrorNumber=EPERM',
                    '-p', 'BindReadOnlyPaths=' + tmp + ':/opt/cv-offline-tests',
                    '/usr/bin/node', '--test', '--test-reporter=tap',
                    *('/opt/cv-offline-tests/' + name for name in files if name.endswith('.test.mjs'))]
            result = subprocess.run(argv, env={'PATH': '/usr/bin:/bin', 'HOME': '/root'},
                                    stdin=subprocess.DEVNULL, capture_output=True, timeout=45)
            if result.returncode or len(result.stdout) > 65536:
                return failure
            out = result.stdout.decode('utf-8', errors='strict')
            for line in (f'# tests {expected}', f'# pass {expected}', '# fail 0', '# skipped 0', '# cancelled 0', '# todo 0'):
                if out.splitlines().count(line) != 1:
                    return failure
            return {'ok': True, 'commit': commit, 'tests': expected, 'passed': expected, 'failed': 0}
    except (OSError, ValueError, TypeError, KeyError, subprocess.TimeoutExpired):
        return failure


FIN_SOURCE = Path('/root/backups/nexo-recovery/receiver/operational-queries.mjs')
FIN_RENDERER = Path('/root/vivabot/src/gestora-payout-status-rules.js')


def hermes_fin_contract():
    """Static indicators only; never import modules, query Core or return source."""
    result = {}
    for label, path, patterns in (
        ('operations', FIN_SOURCE, {'partners_route': '/partners', 'orders_route': '/gestora/orders',
          'payout_notice_route': '/payout-avisos', 'finance_handler': 'financeAnswer',
          'cash_close_marker': 'cashclose', 'currency_marker': '_cvd_commission_currency'}),
        ('renderer', FIN_RENDERER, {'summary_handler': 'commissionSummaryText',
          'usd_literal': ' USD', 'number_coercion_marker': 'Number('}),
    ):
        try:
            # Source code may be world-readable; require root-owned regular file, no symlink or group/other writes.
            fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
            with os.fdopen(fd, 'rb') as f:
                info = os.fstat(f.fileno())
                if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
                    raise ValueError('unsafe source')
                raw = f.read(262145)
                if len(raw) > 262144:
                    raise ValueError('oversized source')
            source = raw.decode('utf-8')
            result[label] = {'sha256': hashlib.sha256(raw).hexdigest(),
                             'markers': {k: v in source for k, v in patterns.items()}}
        except (OSError, ValueError):
            return {'ok': False, 'reason': 'finance_source_unavailable'}
    return {'ok': True, 'scope': 'static_only', **result}



# Fixed unauthenticated probes. No response bodies, redirects, proxies or credentials.
CAJA_PROBES = (
    ('render', 'https://ernesto-rondon-nexo.onrender.com/api/business/caja-recovery', 'POST'),
    ('core', 'https://casaviva.company/wp-json/casa-viva/v1/panel/caja/recovery-orders', 'GET'),
)


def hermes_caja_probe():
    import urllib.error
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())
    result = {}
    for label, url, method in CAJA_PROBES:
        request = urllib.request.Request(url, method=method,
            data=b'{"action":"list"}' if method == 'POST' else None,
            headers={'Content-Type': 'application/json', 'User-Agent': 'CasaViva-diagnostic'})
        try:
            with opener.open(request, timeout=8) as response:
                status = response.status
        except urllib.error.HTTPError as exc:
            status = exc.code
            exc.close()
        except (OSError, ValueError):
            result[label] = {'status': None, 'category': 'transport_error'}
            continue
        if type(status) is not int or not 100 <= status <= 599:
            result[label] = {'status': None, 'category': 'invalid_status'}
            continue
        category = ('unexpected_public_success' if 200 <= status < 300 else
                    'auth_required' if status in (401, 403) else
                    'payment_required' if status == 402 else
                    'rate_limited' if status == 429 else
                    'unavailable' if status >= 500 else
                    'redirect_blocked' if 300 <= status < 400 else 'other_http')
        result[label] = {'status': status, 'category': category}
    return {'ok': all(v['category'] == 'auth_required' for v in result.values()),
            'scope': 'unauthenticated_only', **result}


CRM_RECEIVER = Path('/root/backups/nexo-recovery/receiver')
CRM_ORIGINAL = Path('/root/vivabot/src')
CRM_MARKERS = {'wa_table': 'crm_wa_messages', 'supabase': 'supabase',
               'upsert': 'upsert', 'message_event': 'messages.upsert',
               'rest_api': '/rest/v1/', 'insert': 'insert'}


def hermes_crm_writer_audit():
    """Bounded static scan; independent per-root status, never source or arbitrary filenames."""
    result = {}
    for label, root in (('receiver', CRM_RECEIVER), ('original', CRM_ORIGINAL)):
        try:
            st = root.lstat()
            if not stat.S_ISDIR(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
                result[label] = {'ok': False, 'reason': 'unsafe_directory'}
                continue
            candidates = []
            with os.scandir(root) as entries:
                for i, entry in enumerate(entries):
                    if i >= 2048:
                        raise ValueError('directory_limit')
                    if re.fullmatch(r'[A-Za-z0-9_-]{1,80}\.(?:mjs|js|cjs)', entry.name):
                        candidates.append(entry.name)
            if len(candidates) > 256:
                raise ValueError('source_limit')
            hits = {k: 0 for k in CRM_MARKERS}
            skipped = 0
            writer_candidates = 0
            known_writers = {}
            for name in sorted(candidates):
                try:
                    fd = os.open(root / name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
                    with os.fdopen(fd, 'rb') as f:
                        st = os.fstat(f.fileno())
                        if not stat.S_ISREG(st.st_mode) or st.st_uid != 0 or st.st_mode & 0o022:
                            raise ValueError('unsafe source')
                        raw = f.read(262145)
                        if len(raw) > 262144:
                            raise ValueError('source limit')
                    source = raw.decode('utf-8').lower()
                    writer = 'crm_wa_messages' in source and any(x in source for x in ('upsert', 'insert', '/rest/v1/'))
                    writer_candidates += int(writer)
                    if name in ('receiver.mjs', 'index.js', 'crm.js', 'supabase.js', 'recovery-replies.mjs', 'operational-queries.mjs', 'reconcile-dispatch.mjs'):
                        known_writers[name] = {'writer_marker': writer, 'supabase_marker': 'supabase' in source}
                    for key, marker in CRM_MARKERS.items():
                        hits[key] += int(marker in source)
                except (OSError, ValueError):
                    skipped += 1
            result[label] = {'ok': True, 'files': len(candidates), 'skipped': skipped,
                'marker_counts': hits, 'writer_candidates': writer_candidates, 'known_sources': known_writers}
        except FileNotFoundError:
            result[label] = {'ok': False, 'reason': 'directory_missing'}
        except PermissionError:
            result[label] = {'ok': False, 'reason': 'directory_permission'}
        except ValueError as exc:
            result[label] = {'ok': False, 'reason': str(exc) if str(exc) in ('directory_limit', 'source_limit') else 'directory_invalid'}
        except OSError:
            result[label] = {'ok': False, 'reason': 'directory_unavailable'}
    return {'ok': all(v['ok'] for v in result.values()), 'scope': 'static_nonrecursive', **result}


CRM_SYNC_SQL = """BEGIN READ ONLY;
SET LOCAL statement_timeout='5s';
SET LOCAL TIME ZONE 'UTC';
SELECT json_build_object(
 'tenant_matches',(SELECT count(*) FROM public.crm_businesses WHERE slug='casa-viva'),
 'messages',count(*),
 'since_cut',count(*) FILTER (WHERE w.sent_at > '2026-11-19T22:43:06Z'::timestamptz),
 'latest',to_char(max(w.sent_at),'YYYY-MM-DD"T"HH24:MI:SS"Z"'))
 FROM public.crm_wa_messages w JOIN public.crm_businesses b ON b.id=w.business_id
 WHERE b.slug='casa-viva';
COMMIT;"""


def hermes_crm_sync_status():
    """Reuse local recovery database read-only; never return IDs or messages."""
    failure = {'ok': False, 'reason': 'local_sync_unavailable'}
    try:
        p = subprocess.run(['/usr/bin/docker','exec','-u','postgres','vivabot-recovery-db',
            'psql','-X','-q','-A','-t','-v','ON_ERROR_STOP=1','-d','postgres','-c',CRM_SYNC_SQL],
            env={'PATH':'/usr/bin:/bin','HOME':'/root'}, stdin=subprocess.DEVNULL,
            capture_output=True,timeout=15,check=False)
        if p.returncode or len(p.stdout)>1024:
            return failure
        d=json.loads(p.stdout)
        if not isinstance(d,dict) or set(d)!={'tenant_matches','messages','since_cut','latest'}:
            return failure
        if type(d['tenant_matches']) is not int or d['tenant_matches']!=1:
            return failure
        if any(type(d[k]) is not int or not 0<=d[k]<=10**12 for k in ('messages','since_cut')):
            return failure
        if d['since_cut']>d['messages'] or (d['messages']==0)!=(d['latest'] is None):
            return failure
        if d['latest'] is not None:
            if not isinstance(d['latest'],str) or not re.fullmatch(r'\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z',d['latest']):
                return failure
            latest = timestamp(d['latest'])
            if (d['since_cut'] > 0) != (latest > timestamp('2026-11-19T22:43:06Z')):
                return failure
        return {'ok':True,'scope':'local_recovery_db','messages':d['messages'],
                'since_cut':d['since_cut'],'latest':d['latest']}
    except (OSError,ValueError,TypeError,subprocess.SubprocessError):
        return failure


class Contingency:
    def __init__(self, env, health, directory=Path('/var/lib/cv-ops-bridge-contingency'), api=github_api, clock=time.time):
        self.cfg = config(env)
        self.diagnostics_enabled = {action for action, flag in (
            ('hermes_caja_probe', 'CV_GITHUB_HERMES_CAJA_PROBE_ENABLED'),
            ('hermes_crm_writer_audit', 'CV_GITHUB_HERMES_CRM_WRITER_ENABLED'),
            ('hermes_crm_sync_status', 'CV_GITHUB_HERMES_CRM_SYNC_ENABLED'),
        ) if env.get(flag) == '1'}
        self.hermes_dialog_enabled = env.get('CV_GITHUB_HERMES_DIALOG_ENABLED') == '1'
        self.hermes_fin_contract_enabled = env.get('CV_GITHUB_HERMES_FIN_CONTRACT_ENABLED') == '1'
        self.hermes_offline_enabled = env.get('CV_GITHUB_HERMES_OFFLINE_ENABLED') == '1'
        self.hermes_probe_enabled = env.get('CV_GITHUB_HERMES_PROBE_ENABLED') == '1'
        self.receiver_classification_enabled = env.get('CV_GITHUB_RECEIVER_CLASSIFICATION_ENABLED') == '1'
        self.receiver_contract_enabled = env.get('CV_GITHUB_RECEIVER_CONTRACT_ENABLED') == '1'
        self.preflight_enabled = env.get('CV_GITHUB_DISPATCH_PREFLIGHT_ENABLED') == '1'
        self.release_enabled = env.get('CV_GITHUB_RELEASE_ENABLED') == '1'
        self.local_sql_enabled = env.get('CV_GITHUB_LOCAL_SQL_RECONCILE_ENABLED') == '1'
        self.health, self.directory, self.api, self.clock = health, Path(directory), api, clock

    def state(self):
        path = private_dir(self.directory) / 'state.json'
        if not path.exists():
            return {}
        if path.is_symlink():
            raise ValueError('invalid state')
        return json.loads(path.read_text())

    def active(self):
        return bool(self.cfg and self.state().get('remote_retry_at', 0) > self.clock())

    def activate(self):
        if not self.cfg:
            return False
        state = self.state()
        state['remote_retry_at'] = self.clock() + 300
        atomic_state(self.directory / 'state.json', state)
        return True

    def poll(self, *, health_only=False):
        if not self.cfg:
            return 'disabled'
        now = self.clock()
        state = self.state()
        if state.get('next_poll_at', 0) > now:
            return 'cooldown'
        # Throttle prior to network access, including failed API calls.
        state['next_poll_at'] = now + 60
        atomic_state(self.directory / 'state.json', state)
        issue, token = self.cfg
        root = '/repos/' + REPO
        repo = self.api(token, 'GET', root)
        if repo.get('private') is not True or repo.get('full_name') != REPO:
            return 'blocked'
        target = self.api(token, 'GET', f'{root}/issues/{issue}')
        if target.get('state') != 'open' or target.get('title') != 'CV contingency — diagnostic mailbox' or 'pull_request' in target:
            return 'blocked'
        since = dt.datetime.fromtimestamp(now - 1800, dt.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')
        path = f'{root}/issues/{issue}/comments'
        comments = self.api(token, 'GET', f'{path}?per_page=100&since={since}')
        if not isinstance(comments, list) or len(comments) >= 100:
            return 'blocked'
        for comment in comments:
            data = command(comment, now)
            if not data:
                continue
            if data['action'] == 'hermes_probe_card' and not self.hermes_probe_enabled:
                continue
            if data['action'] == 'hermes_offline_tests' and not self.hermes_offline_enabled:
                continue
            if data['action'] == 'hermes_dialog_tests' and not self.hermes_dialog_enabled:
                continue
            if data['action'] == 'hermes_fin_contract' and not self.hermes_fin_contract_enabled:
                continue
            if data['action'] in ('hermes_caja_probe', 'hermes_crm_writer_audit', 'hermes_crm_sync_status') and data['action'] not in self.diagnostics_enabled:
                continue
            if health_only and data['action'] not in ('health', 'hermes_probe_card', 'hermes_offline_tests', 'hermes_dialog_tests', 'hermes_fin_contract', 'hermes_caja_probe', 'hermes_crm_writer_audit', 'hermes_crm_sync_status'):
                continue
            if not data or (data['action'] == 'receiver_classification' and not self.receiver_classification_enabled) or (data['action'] == 'receiver_contract' and not self.receiver_contract_enabled) or (data['action'] == 'dispatch_preflight' and not self.preflight_enabled) or (data['action'] == 'local_sql_reconcile' and not self.local_sql_enabled) or not reserve(self.directory, data['nonce'], comment['id']):
                continue
            # One fixed read-only diagnostic. No retry if post outcome is uncertain.
            if data['action'] == 'release_apply' and not self.release_enabled:
                safe = {'ok': False, 'reason': 'release_disabled', 'release_enabled': False}
            elif data['action'] == 'health':
                summary = self.health()
                safe = health_summary(summary[0], summary[1])
                safe['release_enabled'] = self.release_enabled
            elif data['action'] == 'hermes_probe_card':
                safe = hermes_probe_card(data, self.clock())
            elif data['action'] in ('hermes_offline_tests', 'hermes_dialog_tests'):
                safe = hermes_offline_tests(data, self.clock())
            elif data['action'] == 'hermes_fin_contract':
                safe = hermes_fin_contract()
            elif data['action'] == 'hermes_caja_probe':
                safe = hermes_caja_probe()
            elif data['action'] == 'hermes_crm_writer_audit':
                safe = hermes_crm_writer_audit()
            elif data['action'] == 'hermes_crm_sync_status':
                safe = hermes_crm_sync_status()
            elif data['action'] == 'receiver_classification':
                safe = receiver_classification(data['sha256'])
            elif data['action'] == 'receiver_contract':
                safe = receiver_contract()
            elif data['action'] == 'dispatch_preflight':
                safe = dispatch_preflight()
            elif data['action'] == 'guardian_runtime_evidence':
                safe = guardian_runtime_evidence()
            elif data['action'] == 'agent_inventory':
                safe = agent_inventory()
            elif data['action'] == 'db_snapshot':
                safe = db_snapshot()
            elif data['action'] == 'urgent_triage':
                safe = urgent_triage()
            elif data['action'] == 'wa_incident_digest':
                safe = wa_incident_digest()
            elif data['action'] == 'wa_catalog_case':
                safe = wa_catalog_case()
            elif data['action'] == 'order_lookup':
                safe = order_lookup(data['product'])
            elif data['action'] == 'local_sql_reconcile':
                safe = local_sql_reconcile()
            elif data['action'] == 'release_apply':
                try:
                    from github_release_gate import apply_release
                    safe = apply_release(data['sha'], self.api)
                except ImportError:
                    safe = {'ok': False, 'reason': 'release_unavailable'}
            else:
                continue
            report = {'action': data['action'], 'request_id': comment['id'], 'result': safe}
            self.api(token, 'POST', path, {'body': 'CV-CONTINGENCY-RESULT-V1 ' + json.dumps(report, ensure_ascii=False, separators=(',', ':'))})
            return 'reported'
        return 'idle'
