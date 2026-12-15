"""Curl integration tests: disposable SQLite database and private session files."""
import json
import os
from pathlib import Path
import re
import shlex
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time

ROOT = Path(__file__).resolve().parents[2]
version = sys.argv[1]
record = '--record' in sys.argv
assert version in ('v1', 'v2')
reference = ROOT / 'tests/rest/reference'
output = ROOT / 'tests/rest' / ('actual-' + version)
output.mkdir(exist_ok=True)
for old in output.iterdir():
    old.unlink()
transcript = []
deprecation_transcript = []
deprecation = '--deprecation' in sys.argv
expected_deprecation = {
    'deprecation': 'true',
    'sunset': 'Wed, 30 Jun 2027 23:59:59 GMT',
    'link': '</api/v2/commandes>; rel="successor-version"',
}
with tempfile.TemporaryDirectory(prefix='helpdesk-rest-') as directory:
    work = Path(directory)
    database = work / 'test.sqlite'
    seeded = subprocess.check_output(['php', 'tools/demo_commandes.php', '--nouvelle-base', str(database)], cwd=ROOT, text=True)
    password = re.search(r'commun : (\w+)', seeded)[1]
    db = sqlite3.connect(database)
    db.execute("UPDATE commande SET date_creation='2026-12-01 12:00:00'")
    db.execute("CREATE TRIGGER test_date AFTER INSERT ON commande BEGIN UPDATE commande SET date_creation='2026-12-01 12:00:00' WHERE id_commande=NEW.id_commande; END")
    db.commit()

    def state():
        return [db.execute('SELECT * FROM ' + table + ' ORDER BY rowid').fetchall()
                for table in ('commande', 'commande_soumission', 'ligne_commande',
                              'produit', 'mouvement_stock', 'journal_commercial')]
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    base = f'http://127.0.0.1:{port}'
    env = dict(os.environ, DB_DRIVER='sqlite', DB_SQLITE_PATH=str(database), APP_DEBUG='false',
               APP_ENV='production', APP_URL=base, FLIGHT_BASE_URL='/', SESSION_SAVE_PATH=str(work / 'sessions'),
               SESSION_PREFIX='rest_test_', TWIG_CACHE_PATH=str(work / 'twig'))
    config = work / 'curl.conf'
    cookie = work / 'cookies'
    config.write_text(f'cookie = "{cookie}"\ncookie-jar = "{cookie}"\n')
    config.chmod(0o600)

    def curl(method, path, data=None, label=None, expected=200, private=False, headers=()):
        args = ['curl', '--globoff', '--silent', '--show-error', '--config', str(config), '-X', method]
        if data is not None:
            args += ['--data-raw', data]
        for header in headers:
            args += ['-H', header]
        args += ['--dump-header', str(work / 'headers'), '--write-out', '\n%{http_code}', base + path]
        result = subprocess.check_output(args)
        body, status = result.rsplit(b'\n', 1)
        assert int(status) == expected, (label, status, body)
        raw_headers = (work / 'headers').read_text()
        received_headers = dict(line.split(': ', 1) for line in raw_headers.splitlines() if ': ' in line)
        lower_headers = {key.lower(): value for key, value in received_headers.items()}
        if path.startswith('/api/v1/commandes'):
            assert {key: lower_headers.get(key) for key in expected_deprecation} == expected_deprecation
        else:
            assert not (expected_deprecation.keys() & lower_headers.keys()), path
        if path.startswith('/api/'):
            if expected != 204:
                assert re.search(r'Content-Type: application/json', raw_headers, re.I)
            if expected == 201:
                identifier = json.loads(body)['id']
                assert f'Location: /api/{version}/commandes/{identifier}' in raw_headers
                assert 'X-Commande-Version:' in raw_headers
        if label:
            safe = ['curl', '--globoff', '--silent', '--show-error', '--config', '$CURL_CONFIG', '-X', method]
            if data is not None:
                safe += ['--data-raw', data]
            for header in headers:
                safe += ['-H', header]
            safe += ['--dump-header', '$HEADERS', '--write-out', '\n%{http_code}', '$BASE' + path]
            if deprecation:
                visible_headers = [line for line in raw_headers.splitlines()
                                   if line.startswith('HTTP/') or line.split(':', 1)[0].lower()
                                   in ('deprecation', 'sunset', 'link', 'content-type')]
                deprecation_transcript.append(shlex.join(safe) + '\n' + '\n'.join(visible_headers)
                                             + ('\n' + body.decode() if path == '/api/v9/commandes' else '') + '\n')
            public_body = '[Corps privé omis]' if private else body.decode()
            transcript.append(shlex.join(safe) + '\n' + public_body + '\n' + status.decode() + '\n')
            if not private:
                (output / (label + '.body')).write_bytes(body)
            (output / (label + '.status')).write_bytes(status)
            if version == 'v1' and not label.startswith('deprecation-'):
                for suffix in ('.body', '.status'):
                    target = reference / (label + suffix)
                    actual = output / (label + suffix)
                    if record:
                        target.write_bytes(actual.read_bytes())
                    else:
                        subprocess.run(['diff', '-u', str(target), str(actual)], check=True)
            print('OK', label)
        return json.loads(body) if body and not private else body

    with (work / 'server.log').open('w') as log:
        server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', 'public', 'public/router.php'], cwd=ROOT, env=env, stdout=log, stderr=log)
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.1):
                        break
                except OSError:
                    time.sleep(.05)
            login = curl('GET', '/login', private=True).decode()
            token = re.search(r'name="csrf_token"\s+value="([^"]+)"', login)[1]
            from urllib.parse import urlencode
            curl('POST', '/login', urlencode({'csrf_token': token, 'email': 'admin@example.com', 'mot_de_passe': password}), expected=303, private=True)
            profile = curl('GET', '/profil', private=True).decode()
            token = re.search(r'name="csrf_token"\s+value="([^"]+)"', profile)[1]
            with config.open('a') as stream:
                stream.write(f'header = "X-CSRF-Token: {token}"\nheader = "Content-Type: application/json"\n')
            api = '/api/' + version + '/commandes'
            listing = curl('GET', api, label='01-liste')
            curl('GET', api + '/1', label='02-detail')
            curl('GET', api + '/999999', label='03-404', expected=404)
            payload = '{"id_client":1,"lignes":[]}'
            created = curl('POST', api, payload, '04-creation', 201, headers=['Idempotency-Key: test-creation'])
            curl('POST', api, '{"id_client":999999}', '05-validation', 400, headers=['Idempotency-Key: test-validation'])
            curl('DELETE', api + '/4', label='06-suppression', expected=204)
            if deprecation:
                curl('GET', '/api/v2/commandes', label='deprecation-v2')
                curl('GET', '/commandes', label='deprecation-web', private=True)
                missing = curl('GET', '/api/v9/commandes', label='deprecation-v9', expected=404)
                assert missing == {'erreur': 'Route introuvable.'}
                config.write_text('')
                curl('GET', '/api/v1/commandes', label='deprecation-v1-401', expected=401)
                curl('GET', '/api/v2/commandes', label='deprecation-v2-401', expected=401)
                curl('GET', '/login', label='deprecation-web-login', private=True)
            if version == 'v2':
                # Check writes, errors and the six required representation changes.
                assert created['montant'] == {'valeur': 0, 'devise': 'MGA'}
                error = json.loads((output / '05-validation.body').read_bytes())['erreur']
                assert error == {'code': 'VALIDATION_ERREUR', 'message': 'Choisissez un client actif.',
                                 'champs': {'id_client': 'Choisissez un client actif.'}}
                assert set(listing) == {'data', 'meta'}
                assert listing['meta'] == {'page': 1, 'limite': 10, 'total': 4}
                assert all('date_cmd' not in row and row['date_commande'] == '2026-12-01' and
                           set(row['montant']) == {'valeur', 'devise'} and row['montant']['devise'] == 'MGA'
                           for row in listing['data'])
                first = curl('GET', api + '?page=1&limite=2', label='07-page-1')
                second = curl('GET', api + '?page=2&limite=2', label='08-page-2')
                assert first['meta'] == {'page': 1, 'limite': 2, 'total': 4}
                assert second['meta'] == {'page': 2, 'limite': 2, 'total': 4}
                assert len(first['data']) == len(second['data']) == 2
                assert not ({r['id'] for r in first['data']} & {r['id'] for r in second['data']})
                filtered = curl('GET', api + '?statut=confirmee&limite=1', label='09-filtre')
                assert filtered['meta']['total'] == 1 and filtered['data'][0]['statut'] == 'confirmee'
                beyond = curl('GET', api + '?page=99&limite=2', label='10-page-vide')
                assert beyond == {'data': [], 'meta': {'page': 99, 'limite': 2, 'total': 4}}
                for query in ('page=0', 'limite=0', 'limite=101', 'limite[]=2', 'statut=invalide', 'statut[]=brouillon'):
                    error = curl('GET', api + '?' + query, label='11-' + query.replace('[]', '-array'), expected=400)
                    assert error['erreur']['champs']
                before = state()
                replay = curl('POST', api, payload, '12-idempotence', 201, headers=['Idempotency-Key: test-creation'])
                assert replay == created and state() == before
                identifier = created['id']
                product = db.execute("SELECT id_produit FROM produit WHERE reference='P-CLAVIER'").fetchone()[0]
                stock = db.execute('SELECT stock FROM produit WHERE id_produit=?', (product,)).fetchone()[0]
                updated = curl('PUT', api + '/' + str(identifier), json.dumps({'id_client': 1, 'version': 1,
                               'lignes': [{'id_produit': product, 'quantite': 2}]}), '13-modification')
                price = db.execute('SELECT prix_ariary FROM produit WHERE id_produit=?', (product,)).fetchone()[0]
                assert updated['montant'] == {'valeur': price * 2, 'devise': 'MGA'}
                assert db.execute('SELECT stock FROM produit WHERE id_produit=?', (product,)).fetchone()[0] == stock
                before = state()
                curl('PUT', api + '/' + str(identifier), '{"id_client":1,"version":1}', '14-conflit', 409)
                assert state() == before
                before = state()
                curl('DELETE', api + '/4', label='15-suppression-repetee', expected=204)
                assert state() == before
                curl('DELETE', api + '/' + str(identifier), label='16-brouillon', expected=409)
                invalid = json.dumps({'id_client': 1, 'lignes': [{'id_produit': product, 'quantite': 1},
                                     {'id_produit': 999999, 'quantite': 1}]})
                before = state()
                curl('POST', api, invalid, '17-transaction', 400, headers=['Idempotency-Key: rollback'])
                assert state() == before
                # Same middleware: a private config without CSRF, then an anonymous config.
                config.write_text(f'cookie = "{cookie}"\ncookie-jar = "{cookie}"\nheader = "Content-Type: application/json"\n')
                curl('DELETE', api + '/4', label='18-csrf', expected=403)
                config.write_text('')
                curl('GET', api, label='19-auth', expected=401)
                employee_cookie = work / 'employee-cookies'
                config.write_text(f'cookie = "{employee_cookie}"\ncookie-jar = "{employee_cookie}"\n')
                login = curl('GET', '/login', private=True).decode()
                token = re.search(r'name="csrf_token"\s+value="([^"]+)"', login)[1]
                curl('POST', '/login', urlencode({'csrf_token': token, 'email': 'jean@example.com',
                     'mot_de_passe': password}), expected=303, private=True)
                employee = curl('GET', api, label='20-perimetre-employe')
                assert employee['meta']['total'] == 3 and identifier not in [r['id'] for r in employee['data']]
                curl('GET', api + '/' + str(identifier), label='21-permission-detail', expected=403)
                profile = curl('GET', '/profil', private=True).decode()
                token = re.search(r'name="csrf_token"\s+value="([^"]+)"', profile)[1]
                with config.open('a') as stream:
                    stream.write(f'header = "X-CSRF-Token: {token}"\n')
                before = state()
                curl('DELETE', api + '/3', label='22-permission-suppression', expected=403)
                assert state() == before
        finally:
            server.terminate()
            server.wait()
(output / 'curl.txt').write_text('\n'.join(transcript))
if deprecation:
    (output / 'deprecation-curl.txt').write_text('\n'.join(deprecation_transcript))
print('PASS', version)
