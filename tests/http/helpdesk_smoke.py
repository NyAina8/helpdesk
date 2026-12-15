import argparse
import hashlib
import html
from html.parser import HTMLParser
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[2]


class FormLabels(HTMLParser):
    def __init__(self, markup):
        super().__init__()
        self.labels = []
        self.inputs = {}
        self.feed(markup)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'label':
            self.labels.append(attrs.get('for'))
        elif tag == 'input' and attrs.get('type') != 'hidden':
            self.inputs[attrs['name']] = attrs.get('id')

    def matches(self, fields):
        identifiers = list(self.inputs.values())
        return set(self.inputs) == set(fields) and all(identifiers) and len(set(identifiers)) == len(identifiers) \
            and all(self.labels.count(identifier) == 1 for identifier in identifiers)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Client:
    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
        self.status = 0
        self.headers = {}
        self.body = ''

    def request(self, path, data=None, method=None, headers=None):
        payload = data if data is None or isinstance(data, bytes) else urllib.parse.urlencode(data).encode()
        request = urllib.request.Request(self.base + path, data=payload, method=method, headers=headers or {})
        try:
            response = self.opener.open(request, timeout=10)
        except urllib.error.HTTPError as error:
            response = error
        self.status = response.code
        self.headers = response.headers
        self.body = response.read().decode()
        return self

    def field(self, name):
        match = re.search(r'name="' + re.escape(name) + r'"\s+value="([^"]*)"', self.body)
        assert match, 'Missing form field: ' + name
        return match[1]

    def login(self, email, password):
        self.request('/login')
        token = self.field('csrf_token')
        self.request('/login', {'csrf_token': token, 'email': email, 'mot_de_passe': password})
        assert self.status == 303, ('login', self.status, self.body)
        return self


def mailpit_auth(base, mailpit_url, db, check):
    recipient = 'smoke-' + secrets.token_hex(8) + '@example.test'
    new_address = 'change-' + secrets.token_hex(8) + '@example.test'
    unknown = 'unknown-' + secrets.token_hex(8) + '@example.test'
    password = secrets.token_urlsafe(18)
    client = Client(base)
    captured = set()
    def messages(address=recipient):
        with urllib.request.urlopen(mailpit_url.rstrip('/') + '/api/v1/messages', timeout=5) as response:
            return [message for message in json.load(response)['messages'] if any(item['Address'] == address for item in message.get('To', []))]
    def link(path, address=recipient, token_hash=None):
        for attempt in range(50):
            for message in messages(address):
                captured.add(message['ID'])
                with urllib.request.urlopen(mailpit_url.rstrip('/') + '/api/v1/message/' + message['ID'], timeout=5) as response:
                    text = json.load(response)['Text']
                found = re.search(r'https?://[^\s]+' + path + r'\?token=[a-f0-9]+', text)
                if found:
                    url = urllib.parse.urlsplit(found[0])
                    token = urllib.parse.parse_qs(url.query)['token'][0]
                    if token_hash is None or hashlib.sha256(token.encode()).hexdigest() == token_hash:
                        return url
            time.sleep(0.1)
        raise AssertionError('Expected Mailpit message: ' + path)

    def request_reset(address):
        client.request('/forgot-password')
        client.request('/forgot-password', {'csrf_token': client.field('csrf_token'), 'email': address})
        return client.status, re.search(r'<p role="status">.*?</p>', client.body)[0]

    try:
        client.request('/register')
        check(client.request('/register', {'csrf_token': client.field('csrf_token'), 'nom': 'Email', 'prenom': 'Test', 'email': recipient, 'mot_de_passe': password, 'confirmation': password}).status == 200, 'Registration submits through HTTP')
        verification = link('/verify-email')
        check(verification.netloc == urllib.parse.urlsplit(base).netloc, 'Mailpit verification link uses configured origin')
        client.request('/login')
        client.request('/login', {'csrf_token': client.field('csrf_token'), 'email': recipient, 'mot_de_passe': password})
        check(client.status == 200 and 'Veuillez vérifier' in client.body, 'Unverified account cannot sign in')
        client.request(verification.path + '?' + verification.query)
        verify_data = {'csrf_token': client.field('csrf_token'), 'token': urllib.parse.parse_qs(verification.query)['token'][0]}
        check(client.request('/verify-email', verify_data).status == 200 and 'Adresse e-mail vérifiée.' in client.body, 'Mailpit link verifies account by POST')
        check('Lien invalide ou expiré.' in client.request('/verify-email', verify_data).body, 'Email verification token is single-use')
        client.login(recipient, password)
        client.request('/profil')
        client.request('/logout', {'csrf_token': client.field('csrf_token')})
        initial_messages = len(messages())
        start = int(time.time())
        known_response = request_reset(recipient)
        first_reset = link('/reset-password')
        first_token = urllib.parse.parse_qs(first_reset.query)['token'][0]
        account = db.execute('SELECT id_utilisateur, mot_de_passe FROM utilisateur WHERE email = ?', (recipient,)).fetchone()
        stored = db.execute('SELECT token, date_expiration FROM reinitialisation_mot_de_passe WHERE id_utilisateur = ?', (account[0],)).fetchone()
        check(re.fullmatch(r'[a-f0-9]{64}', first_token) and stored[0] == hashlib.sha256(first_token.encode()).hexdigest()
              and start + 1800 <= stored[1] <= int(time.time()) + 1800, 'Reset stores a SHA-256 digest and expires in 1800 seconds')
        for attempt in range(4):
            check(request_reset(unknown) == known_response and known_response[0] == 200,
                  f'Unknown address gets identical response, request {attempt+1}')
        check(not messages(unknown) and db.execute('SELECT count(*) FROM demande_reinitialisation WHERE empreinte_email = ?',
              (hashlib.sha256(unknown.encode()).hexdigest(),)).fetchone() == (3,), 'Unknown address has the same quota and receives no mail')

        db.execute('UPDATE reinitialisation_mot_de_passe SET date_expiration = ? WHERE id_utilisateur = ?',
                   (int(time.time()), account[0]))
        db.commit()
        client.request(first_reset.path + '?' + first_reset.query)
        check('Lien invalide ou expiré.' in client.body, 'Expired token does not open the reset form')
        expired_password = secrets.token_urlsafe(18)
        expired_data = {'csrf_token': client.field('csrf_token'), 'token': first_token,
                        'mot_de_passe': expired_password, 'confirmation': expired_password}
        check('Lien invalide ou expiré.' in client.request('/reset-password', expired_data).body
              and db.execute('SELECT mot_de_passe FROM utilisateur WHERE id_utilisateur = ?', (account[0],)).fetchone() == (account[1],),
              'Expired token cannot change the stored password')

        check(request_reset(' ' + recipient.upper() + ' ') == known_response
              and request_reset(recipient) == known_response, 'First three requests share the same case-insensitive quota')
        current_hash = db.execute('SELECT token FROM reinitialisation_mot_de_passe WHERE id_utilisateur = ?', (account[0],)).fetchone()[0]
        check(request_reset(recipient) == known_response and len(messages()) == initial_messages + 3
              and db.execute('SELECT token FROM reinitialisation_mot_de_passe WHERE id_utilisateur = ?', (account[0],)).fetchone() == (current_hash,),
              'Fourth request sends no mail, retains the last token and keeps the same response')
        reset = link('/reset-password', token_hash=current_hash)
        client.request(reset.path + '?' + reset.query)
        new_password = secrets.token_urlsafe(18)
        reset_data = {'csrf_token': client.field('csrf_token'), 'token': urllib.parse.parse_qs(reset.query)['token'][0], 'mot_de_passe': new_password, 'confirmation': 'different'}
        check('Mot de passe invalide' in client.request('/reset-password', reset_data).body, 'Reset rejects mismatching confirmation')
        reset_data['confirmation'] = new_password
        check(client.request('/reset-password', reset_data).status == 303, 'Mailpit reset completes by POST')
        check(db.execute('SELECT count(*) FROM reinitialisation_mot_de_passe WHERE id_utilisateur = ?', (account[0],)).fetchone() == (0,),
              'A successful reset consumes the stored token')
        client.request('/login')
        replay = {**reset_data, 'csrf_token': client.field('csrf_token')}
        check('Lien invalide ou expiré.' in client.request('/reset-password', replay).body, 'Reset token is single-use')
        client.login(recipient, new_password)
        check(client.request('/profil').status == 200, 'New password authenticates verified account')

        change = {'action': 'email', 'csrf_token': client.field('csrf_token'), 'nouvel_email': new_address,
                  'mot_de_passe_actuel': new_password, 'id_role': '1', 'id_utilisateur': '1'}
        check(client.request('/profil', {**change, 'csrf_token': 'bad'}).status == 403, 'Email change requires CSRF')
        check(client.request('/profil', {**change, 'mot_de_passe_actuel': 'wrong'}).status == 422, 'Email change requires current password')
        check(client.request('/profil', {**change, 'nouvel_email': 'invalide'}).status == 422, 'Email change validates format')
        check(client.request('/profil', {**change, 'nouvel_email': 'USER1@EXAMPLE.TEST'}).status == 409, 'Email change rejects a duplicate regardless of case')
        check(not messages(new_address), 'Invalid email changes send no confirmation')
        check(client.request('/profil', change).status == 303, 'Profile requests new email confirmation')
        confirm = link('/profil/confirmer-email', new_address)
        confirmation_url = confirm.path + '?' + confirm.query
        check(confirm.netloc == urllib.parse.urlsplit(base).netloc, 'New address receives confirmation URL from configured origin')
        check(Client(base).request(confirmation_url).status == 303, 'Confirmation link requires an authenticated account')
        check(client.request(confirmation_url).status == 200 and new_address in client.body, 'GET renders the confirmation form')
        confirmation = {'csrf_token': client.field('csrf_token'), 'token': client.field('token')}
        check(recipient in client.request('/profil').body and Client(base).login(recipient, new_password).status == 303,
              'Opening the link preserves the old address and login')
        check(client.request(confirm.path, {**confirmation, 'csrf_token': 'bad'}).status == 403, 'Confirmation POST requires CSRF')
        check(client.request(confirm.path, confirmation).status == 303, 'Authenticated confirmation activates the new address')
        check(new_address in client.request('/profil').body and 'Rôle (non modifiable) : EMPLOYE' in client.body
              and client.request('/utilisateurs').status == 403, 'Confirmation updates only the account email and keeps the employee role')
        check(client.request(confirmation_url).status == 422, 'Confirmed email link cannot be reused')
        former = Client(base)
        former.request('/login')
        check(former.request('/login', {'csrf_token': former.field('csrf_token'), 'email': recipient,
                                       'mot_de_passe': new_password}).status == 200
              and 'Identifiants incorrects.' in former.body, 'Old address can no longer sign in')
        check(Client(base).login(new_address, new_password).request('/profil').status == 200, 'New address signs in without a separate verification')
    finally:
        captured.update(message['ID'] for address in (recipient, new_address, unknown) for message in messages(address))
        if captured:
            request = urllib.request.Request(mailpit_url.rstrip('/') + '/api/v1/messages', data=json.dumps({'IDs': sorted(captured)}).encode(), headers={'Content-Type': 'application/json'}, method='DELETE')
            with urllib.request.urlopen(request, timeout=5) as response:
                response.read()
            check(not messages() and not messages(new_address) and not messages(unknown), 'Only test Mailpit messages removed')


def historical_rows(db):
    rows = {}
    for table in ('utilisateur', 'ticket', 'historique_ticket'):
        cursor = db.execute('SELECT * FROM ' + table + ' ORDER BY 1')
        columns = [column[0] for column in cursor.description]
        records = [dict(zip(columns, row)) for row in cursor]
        if table == 'ticket':
            for record in records:
                record.setdefault('id_client', None)
                record.setdefault('id_commande', None)
        rows[table] = records
    return rows


def journal_admin(base, db, admin, employee, password, check):
    route = '/admin/journal'
    check(Client(base).request(route).status == 303, 'Visitor must sign in before accessing sensitive journal')
    check(employee.request(route).status == 403, 'Employee cannot access sensitive journal')
    manager_email = 'journal-manager@example.test'
    db.execute("""INSERT INTO utilisateur(nom,prenom,email,mot_de_passe,email_verifie,id_role)
        SELECT 'Test','Journal',?,u.mot_de_passe,1,r.id_role FROM utilisateur u
        CROSS JOIN role r WHERE u.id_utilisateur=3 AND r.libelle='GESTIONNAIRE'""", (manager_email,))
    db.commit()
    manager = Client(base).login(manager_email, password)
    check(manager.request(route).status == 403, 'Manager cannot access sensitive journal')

    attempted_password = secrets.token_urlsafe(22)
    unknown = 'absent-' + secrets.token_hex(6) + '@example.test'
    guest = Client(base)
    guest.request('/login')
    csrf = guest.field('csrf_token')
    for _ in range(21):
        guest.request('/login', {'csrf_token': csrf, 'email': 'user3@example.test', 'mot_de_passe': attempted_password})
    guest.request('/login', {'csrf_token': csrf, 'email': unknown, 'mot_de_passe': attempted_password})
    check(db.execute("""SELECT detail,count(*) FROM journal_commercial
        WHERE action='connexion_echouee' AND id_entite=3 GROUP BY detail ORDER BY detail""").fetchall()
          == [('identifiants', 5), ('limite', 16)], 'Failed and blocked attempts log only fixed reasons and account ID')
    check(db.execute("""SELECT detail FROM journal_commercial
        WHERE action='connexion_echouee' AND id_entite IS NULL""").fetchall() == [('identifiants',)],
          'Unknown login logs a generic failure without an email')
    db.execute("DELETE FROM tentative_connexion WHERE email='user3@example.test'")
    db.commit()
    Client(base).login('user3@example.test', password)
    check(db.execute("SELECT count(*) FROM journal_commercial WHERE action='connexion_echouee' AND id_entite=3").fetchone() == (21,),
          'Successful login does not clear the sensitive journal')

    # Freeze dates in this test database so the date filter is deterministic across midnight.
    db.execute("""UPDATE journal_commercial SET date_action='2026-12-11 10:00:00'
        WHERE action='connexion_echouee' AND id_entite=3""")
    db.execute("""INSERT INTO journal_commercial (entite,id_entite,action,detail,date_action)
        VALUES ('utilisateur',3,'connexion_echouee','identifiants','2026-12-12 00:00:00')""")
    db.commit()
    filters = {'action': 'connexion_echouee', 'utilisateur': '3', 'date': '2026-12-11'}
    page_url = route + '?' + urllib.parse.urlencode(filters)
    check(admin.request(page_url).status == 200 and admin.headers.get('Cache-Control') == 'no-store'
          and admin.body.count('<td>Connexion échouée</td>') == 20, 'Admin filter combines action, user and UTC date on page 1')
    next_url = html.unescape(re.search(r'<a href="([^"]+)">Page suivante</a>', admin.body)[1])
    check(urllib.parse.parse_qs(urllib.parse.urlsplit(next_url).query) == {key: [value] for key, value in filters.items()} | {'page': ['2']}
          and admin.request(route + next_url).status == 200 and admin.body.count('<td>Connexion échouée</td>') == 1,
          'Page 2 retains the three filters and excludes the next day')
    check(admin.request(route + '?action=role&utilisateur=1').status == 200 and '<td>Changement de rôle</td>' in admin.body,
          'Existing role changes are visible in the unified journal')
    check(admin.request(route + '?action=suppression&utilisateur=1').status == 200 and '<td>Mise à la corbeille</td>' in admin.body
          and admin.request(route + '?action=purge&utilisateur=1').status == 200 and '<td>Suppression définitive</td>' in admin.body,
          'Existing ticket trash and purge remain visible after permanent deletion')
    for query in ('action=unknown', 'utilisateur[]=1', 'date=2026-02-30', 'page=0'):
        check(admin.request(route + '?' + query).status == 400, 'Invalid journal filter is rejected')
    db.execute('UPDATE utilisateur SET email_verifie = 0 WHERE id_utilisateur=3')
    db.commit()
    guest.request('/login', {'csrf_token': csrf, 'email': 'user3@example.test', 'mot_de_passe': password})
    check('Veuillez vérifier' in guest.body and db.execute("""SELECT count(*) FROM journal_commercial
          WHERE action='connexion_echouee' AND id_entite=3 AND detail='non_verifie'""").fetchone() == (1,),
          'Unverified account refusal is logged with a fixed reason')
    db.execute('UPDATE utilisateur SET email_verifie = 1 WHERE id_utilisateur=3')
    db.commit()
    cookie_handler = next(handler for handler in guest.opener.handlers if isinstance(handler, urllib.request.HTTPCookieProcessor))
    secrets_to_exclude = (attempted_password, unknown, csrf, *(cookie.value for cookie in cookie_handler.cookiejar))
    check(admin.request(route + '?action=connexion_echouee').status == 200
          and all(value not in admin.body for value in secrets_to_exclude)
          and all(value not in str(db.execute("""SELECT id_auteur,id_entite,entite,action,detail
            FROM journal_commercial WHERE action='connexion_echouee'""").fetchall()) for value in secrets_to_exclude),
          'Sensitive journal omits submitted credentials, email, CSRF token and session ID')
    check(manager.request('/journal-commercial').status == 200 and 'connexion_echouee' not in manager.body,
          'Manager commercial journal excludes authentication events')


def run(serve=False, mailpit_url=None):
    checks = []
    def check(condition, label):
        assert condition, label
        checks.append(label)
    with tempfile.TemporaryDirectory(prefix='helpdesk-http-') as directory:
        work = Path(directory)
        env = os.environ.copy()
        env.update(DB_DRIVER='sqlite', DB_SQLITE_PATH=str(work / 'helpdesk.sqlite'), APP_DEBUG='false', SESSION_SAVE_PATH=str(work / 'sessions'), SESSION_PREFIX='mission_', TWIG_CACHE_PATH=str(work / 'twig-cache'))
        db = sqlite3.connect(work / 'helpdesk.sqlite')
        db.executescript((ROOT / 'migrations/20261205000000_create_helpdesk.sql').read_text())
        password = secrets.token_urlsafe(18)
        hashed = subprocess.check_output(['php', '-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', password], cwd=ROOT, text=True)
        for identifier, role in [(1, 1), (2, 2), (3, 2)]:
            db.execute('INSERT INTO utilisateur (id_utilisateur, nom, prenom, email, mot_de_passe, email_verifie, id_role) VALUES (?, ?, ?, ?, ?, 1, ?)', (identifier, 'Smoke', 'Test', f'user{identifier}@example.test', hashed, role))
        db.execute("INSERT INTO ticket (titre, description, id_utilisateur, id_categorie, id_statut, id_priorite) VALUES ('Ancien ticket', 'Description historique.', 2, 1, 1, 2)")
        db.execute("INSERT INTO historique_ticket (action, description, id_ticket) VALUES ('Création', 'Ancien événement', 1)")
        db.commit()
        before = historical_rows(db)
        migrations = subprocess.run(['php', 'runway', 'migrate'], cwd=ROOT, env=env, capture_output=True, text=True, check=True)
        check('failed' not in migrations.stdout.lower(), 'Legacy schema migrated through Runway')
        check(historical_rows(db) == before, 'Legacy users, tickets and history unchanged')
        second = subprocess.run(['php', 'runway', 'migrate'], cwd=ROOT, env=env, capture_output=True, text=True, check=True)
        check('No pending migrations' in second.stdout, 'Second migration run is idempotent')
        fresh_env = dict(env, DB_SQLITE_PATH=str(work / 'fresh.sqlite'))
        subprocess.run(['php', 'runway', 'migrate'], cwd=ROOT, env=fresh_env, capture_output=True, text=True, check=True)
        with sqlite3.connect(work / 'fresh.sqlite') as fresh:
            check(fresh.execute('SELECT COUNT(*) FROM utilisateur').fetchone()[0] == 0 and fresh.execute('SELECT COUNT(*) FROM categorie').fetchone()[0] == 5, 'Fresh install has reference data and no accounts')
            check(not fresh.execute('PRAGMA foreign_key_check').fetchall(), 'Fresh install foreign keys valid')
        old_path = ROOT / 'database/before-ticket-trash-20261205.sqlite'
        if old_path.exists():
            with sqlite3.connect('file:' + str(old_path) + '?mode=ro', uri=True) as source, sqlite3.connect(work / 'legacy-copy.sqlite') as target:
                source.backup(target)
                old_rows = historical_rows(target)
            subprocess.run(['php', 'runway', 'migrate'], cwd=ROOT, env=dict(env, DB_SQLITE_PATH=str(work / 'legacy-copy.sqlite')), capture_output=True, text=True, check=True)
            with sqlite3.connect(work / 'legacy-copy.sqlite') as target:
                check(historical_rows(target) == old_rows, 'Available developer backup migrated on isolated copy without data changes')
        listener = socket.socket()
        listener.bind(('127.0.0.1', 0))
        port = listener.getsockname()[1]
        listener.close()
        base = f'http://127.0.0.1:{port}'
        env['APP_URL'] = base
        with (work / 'server.log').open('w') as log:
            server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', 'public', 'public/router.php'], cwd=ROOT, env=env, stdout=log, stderr=log)
            try:
                guest = Client(base)
                for attempt in range(50):
                    try:
                        guest.request('/login')
                        break
                    except urllib.error.URLError:
                        time.sleep(0.1)
                check(guest.status == 200, 'Server started on isolated database')
                for path in ['/', '/tickets', '/profil', '/notifications', '/corbeille', '/utilisateurs']:
                    check(guest.request(path).status == 303, 'Guest protected: ' + path)
                for path in ['/login', '/register', '/forgot-password', '/verify-email', '/inexistant']:
                    guest.request(path)
                    nonce = re.search(r"'nonce-([^']+)'", guest.headers['Content-Security-Policy']).group(1)
                    check(f'<script nonce="{nonce}"' in guest.body, 'CSP nonce on public page: ' + path)
                reset_token = secrets.token_hex(32)
                db.execute('INSERT INTO reinitialisation_mot_de_passe (id_utilisateur, token, date_expiration) VALUES (?, ?, ?)',
                           (1, hashlib.sha256(reset_token.encode()).hexdigest(), int(time.time()) + 300))
                db.commit()
                for path, fields in (
                    ('/login', ('email', 'mot_de_passe')),
                    ('/register', ('nom', 'prenom', 'email', 'mot_de_passe', 'confirmation')),
                    ('/forgot-password', ('email',)),
                    ('/verify-email', ('email',)),
                    ('/reset-password?token=' + reset_token, ('mot_de_passe', 'confirmation')),
                ):
                    check(guest.request(path).status == 200 and FormLabels(guest.body).matches(fields),
                          'Public form connects labels and inputs: ' + path.split('?')[0])
                check(guest.request('/login', {}, method='PUT').status == 405 and 'GET' in guest.headers['Allow'], '405 with Allow header')
                check(guest.request('/login', {}).status == 403, 'Missing CSRF rejected')
                check('Sign in' in guest.request('/login?lang=en').body and '<html lang="en">' in guest.body, 'Guest English UI')
                guest.request('/login?lang=fr')
                employee = Client(base).login('user2@example.test', password)
                admin = Client(base).login('user1@example.test', password)
                other = Client(base).login('user3@example.test', password)
                for path in ['/corbeille', '/journal-suppressions', '/utilisateurs']:
                    check(employee.request(path).status == 403, 'Employee denied: ' + path)
                check(other.request('/tickets/1').status == 403, 'Other employee cannot view ticket')
                employee.request('/tickets/nouveau?recherche=ancien&page=2')
                data = {key: employee.field(key) for key in ['csrf_token', 'submission_token', 'version']}
                data.update(titre='ab', description='Description du problème.', id_categorie='1', id_priorite='2')
                check(employee.request('/tickets/nouveau?recherche=ancien&page=2', data).status == 422 and 'value="ab"' in employee.body, 'Invalid ticket preserves input')
                data.update(titre='Tableau de bord <script>alert(1)</script>', id_utilisateur='1', id_statut='3', date_creation='1990-01-01')
                check(employee.request('/tickets/nouveau?recherche=ancien&page=2', data).status == 303, 'Create ticket uses PRG')
                location = employee.headers['Location']
                identifier = int(re.search(r'/tickets/(\d+)', location).group(1))
                check('recherche=ancien' in location and 'page=2' in location, 'List context retained after save')
                row = db.execute('SELECT id_utilisateur, id_statut, date_creation FROM ticket WHERE id_ticket=?', (identifier,)).fetchone()
                check(row[0:2] == (2, 1) and not row[2].startswith('1990'), 'Forged owner, status and date ignored')
                check(employee.request('/tickets/nouveau', data).status == 303 and db.execute('SELECT COUNT(*) FROM ticket').fetchone()[0] == 2, 'Duplicate POST creates no extra ticket')
                employee.request(location)
                check('&lt;script&gt;' in employee.body and '<script>alert(1)</script>' not in employee.body, 'Ticket output escaped')
                check(other.request(f'/tickets/{identifier}/modifier').status == 403, 'Other employee cannot edit ticket')
                employee.request(f'/tickets/{identifier}/modifier')
                edited = {key: employee.field(key) for key in ['csrf_token', 'submission_token', 'version']}
                edited.update(titre='Ticket modifié', description='Une description corrigée.', id_categorie='2', id_priorite='3')
                check(employee.request(f'/tickets/{identifier}/modifier', edited).status == 303, 'Employee edits own open ticket')
                history_count = db.execute('SELECT COUNT(*) FROM historique_ticket WHERE id_ticket=?', (identifier,)).fetchone()[0]
                check(employee.request(f'/tickets/{identifier}/modifier', edited).status == 303 and db.execute('SELECT COUNT(*) FROM historique_ticket WHERE id_ticket=?', (identifier,)).fetchone()[0] == history_count, 'No-op edit adds no history')
                admin.request(f'/tickets/{identifier}')
                check(admin.request(f'/tickets/{identifier}/statut', {'csrf_token': admin.field('csrf_token'), 'id_statut': '2'}).status == 303, 'Admin changes status')
                check(employee.request(f'/tickets/{identifier}/modifier').status == 403, 'Employee cannot edit non-open ticket')
                check('Notifications' in employee.request('/notifications').body and 'Marquer comme lue' in employee.body, 'Owner receives internal status notification')
                notification = db.execute('SELECT id_notification FROM notification WHERE id_utilisateur=2').fetchone()[0]
                other.request('/notifications')
                check(other.request(f'/notifications/{notification}/lire', {'csrf_token': other.field('csrf_token')}).status == 404, 'Other account cannot mark notification read')
                employee.request('/notifications')
                check(employee.request(f'/notifications/{notification}/lire', {'csrf_token': employee.field('csrf_token')}).status == 303, 'Owner marks notification read')
                employee.request('/profil')
                csrf = employee.field('csrf_token')
                check(employee.request('/profil', {'csrf_token': csrf, 'action': 'profile', 'nom': 'NomConservé', 'prenom': 'Saisi', 'langue': 'xx'}).status == 422 and 'value="NomConservé"' in employee.body and 'error-langue' in employee.body, 'Profile validation keeps safe input and field errors')
                check(employee.request('/profil', {'csrf_token': csrf, 'action': 'profile', 'nom': 'Smoke', 'prenom': 'Test', 'langue': 'en', 'email': 'forged@example.test', 'id_role': '1'}).status == 303, 'Profile saves English preference')
                check(db.execute('SELECT email, id_role FROM utilisateur WHERE id_utilisateur=2').fetchone() == ('user2@example.test', 2), 'Profile cannot change email or role')
                for path in ['/', '/tickets', '/tickets/1', '/tickets/nouveau', '/profil', '/notifications', '/inexistant']:
                    employee.request(path)
                    check('<html lang="en">' in employee.body, 'English UI: ' + path)
                    nonce = re.search(r"'nonce-([^']+)'", employee.headers['Content-Security-Policy']).group(1)
                    check(f'<script nonce="{nonce}"' in employee.body, 'Private CSP nonce: ' + path)
                check('<html lang="fr">' in other.request('/profil').body, 'Language isolated by account')
                employee.request('/profil')
                employee.request('/logout', {'csrf_token': employee.field('csrf_token')})
                employee.login('user2@example.test', password)
                check('<html lang="en">' in employee.request('/').body, 'Language persists across login')
                admin.request(f'/tickets/{identifier}')
                admin.request(f'/tickets/{identifier}/statut', {'csrf_token': admin.field('csrf_token'), 'id_statut': '3'})
                check(db.execute('SELECT COUNT(*) FROM notification').fetchone()[0] == 1, 'Disabled optional notifications not generated')
                admin.request(f'/tickets/{identifier}/suppression')
                confirmation = {key: admin.field(key) for key in ['csrf_token', 'confirmation']}
                check(admin.request(f'/tickets/{identifier}/suppression', confirmation).status == 303, 'Admin moves ticket to trash')
                check(admin.request(f'/tickets/{identifier}/modifier').status == 404, 'Trash cannot be edited by admin')
                check(employee.request(f'/tickets/{identifier}').status == 404, 'Trash hidden from owner')
                admin.request(f'/tickets/{identifier}/restauration')
                confirmation = {key: admin.field(key) for key in ['csrf_token', 'confirmation']}
                check(admin.request(f'/tickets/{identifier}/restauration', confirmation).status == 303, 'Admin restores ticket with history')
                check(db.execute('SELECT COUNT(*) FROM historique_ticket WHERE id_ticket=?', (identifier,)).fetchone()[0] == history_count + 2, 'Restoration preserves history')
                admin.request(f'/tickets/{identifier}/suppression')
                confirmation = {key: admin.field(key) for key in ['csrf_token', 'confirmation']}
                admin.request(f'/tickets/{identifier}/suppression', confirmation)
                admin.request(f'/tickets/{identifier}/purge')
                confirmation = {key: admin.field(key) for key in ['csrf_token', 'confirmation']}
                confirmation['ticket_number'] = str(identifier)
                check(admin.request(f'/tickets/{identifier}/purge', confirmation).status == 303, 'Purge retains deletion journal')
                check(db.execute('SELECT COUNT(*) FROM journal_suppression WHERE id_ticket=?', (identifier,)).fetchone()[0] == 4, 'Deletion journal survives purge')
                check(not db.execute('PRAGMA foreign_key_check').fetchall(), 'Foreign keys valid after complete workflow')
                for path in ['/', '/tickets', '/profil', '/notifications', '/corbeille', '/journal-suppressions', '/utilisateurs']:
                    check(admin.request(path).status == 200, 'Admin navigation: ' + path)
                for account in range(100, 125):
                    db.execute('INSERT INTO utilisateur (id_utilisateur, nom, prenom, email, mot_de_passe, email_verifie, id_role) VALUES (?, ?, ?, ?, ?, 1, 2)',
                               (account, f'ZZUser{account}', 'Pagination', f'pagination{account}@example.test', hashed))
                db.commit()
                admin.request('/utilisateurs')
                check(len(re.findall(r'/utilisateurs/\d+/role\?page=1', admin.body)) == 20, 'User list is limited to 20 rows')
                check('/utilisateurs?page=2' in admin.body, 'User list offers a next page')
                admin.request('/utilisateurs?page=2')
                accounts = re.findall(r'/utilisateurs/(\d+)/role\?page=2', admin.body)
                check(len(accounts) == 8 and '/utilisateurs?page=1' in admin.body, 'User second page has eight remaining accounts and a previous link')
                role_route = '/utilisateurs/' + accounts[0] + '/role?page=2'
                check(admin.request(role_route).status == 200 and '/utilisateurs?page=2' in admin.body and role_route in admin.body, 'Role form and cancel retain user pagination')
                role_data = {'csrf_token': admin.field('csrf_token'), 'ancien': 'EMPLOYE', 'role': 'GESTIONNAIRE', 'confirmer': '1'}
                check(admin.request(role_route, role_data).status == 303 and admin.headers['Location'].endswith('/utilisateurs?page=2'), 'Role save returns to the selected user page')
                check(admin.request('/utilisateurs?page=99999999999999999999').status == 200 and 'Page 2 / 2' in admin.body, 'Excessive user page is clamped')
                create_code = "require $argv[1] . '/vendor/autoload.php'; $db = App\\Utils\\DatabaseFactory::create(new App\\Utils\\Config(['database' => ['driver' => 'sqlite', 'file_path' => $argv[2]]])); echo (new App\\Utils\\TicketEditor($db))->save(2, null, 'Concurrent ticket', 'Concurrent description.', 1, 2, $argv[3], '');"
                token = secrets.token_hex(32)
                command = ['php', '-r', create_code, str(ROOT), str(work / 'helpdesk.sqlite'), token]
                count_before = db.execute('SELECT COUNT(*) FROM ticket').fetchone()[0]
                writers = [subprocess.Popen(command, cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for _ in range(2)]
                results = [writer.communicate(timeout=10) for writer in writers]
                check(all(writer.returncode == 0 for writer in writers) and results[0][0] == results[1][0], 'Simultaneous duplicate writers return the same ticket')
                check(db.execute('SELECT COUNT(*) FROM ticket').fetchone()[0] == count_before + 1, 'Concurrent creation records exactly one ticket')
                locked_command = command[:-1] + [secrets.token_hex(32)]
                db.execute('BEGIN IMMEDIATE')
                try:
                    blocked = subprocess.run(locked_command, cwd=ROOT, capture_output=True, text=True, timeout=10)
                    check(blocked.returncode != 0 and 'momentanément occupée' in blocked.stderr, 'SQLite lock exhaustion reports a busy error without partial writes')
                finally:
                    db.rollback()
                recovered = subprocess.run(locked_command, cwd=ROOT, capture_output=True, text=True, timeout=10)
                check(recovered.returncode == 0 and db.execute('SELECT COUNT(*) FROM ticket').fetchone()[0] == count_before + 2, 'A new submission succeeds after releasing the SQLite lock')
                journal_admin(base, db, admin, employee, password, check)
                if mailpit_url:
                    mailpit_auth(base, mailpit_url, db, check)
                check((work / 'twig-cache').is_dir(), 'HTTP server uses an isolated Twig cache')
                check('PHP Fatal' not in (work / 'server.log').read_text(), 'No fatal PHP errors in server log')
                print(json.dumps({'checks': len(checks), 'passed': checks}, ensure_ascii=False, indent=2), flush=True)
                if serve:
                    metadata = {'base_url': base, 'email': 'user1@example.test', 'employee_email': 'user2@example.test', 'password': password, 'work': str(work)}
                    (Path(tempfile.gettempdir()) / 'helpdesk-http-session.json').write_text(json.dumps(metadata))
                    print('Isolated browser server ready: ' + base, flush=True)
                    while True:
                        time.sleep(1)
            finally:
                server.terminate()
                server.wait(timeout=10)
                db.close()
                metadata_path = Path(tempfile.gettempdir()) / 'helpdesk-http-session.json'
                if serve and metadata_path.exists():
                    metadata_path.unlink()
    return len(checks)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--serve', action='store_true')
    parser.add_argument('--mailpit-url')
    arguments = parser.parse_args()
    run(arguments.serve, arguments.mailpit_url)
