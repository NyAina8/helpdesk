"""Order workflows, scoped HTTP access and real SQLite writer concurrency."""
import argparse
import html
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
from urllib.parse import parse_qs, urljoin, urlsplit

from helpdesk_smoke import Client, ROOT
from commerce_smoke import form, field


def confirm(client, route):
    assert client.request(route).status == 200, (route, client.status, client.body[-600:])
    values = {key: field(client, key) for key in ('csrf_token', 'version')}
    return client.request(route, {**values, 'confirmer': '1'})


def link_to(client, label, current):
    href = re.search(r'<a href="([^"]+)">' + re.escape(label) + r'</a>', client.body)[1]
    return urljoin(current, html.unescape(href))


def order_state(db):
    return [db.execute(f'SELECT * FROM {table} ORDER BY rowid').fetchall() for table in (
        'commande', 'commande_soumission', 'ligne_commande', 'produit', 'mouvement_stock', 'journal_commercial',
    )]


def check_api_writes(db, admin, employee, check):
    api = '/api/v1/commandes'
    admin.request('/profil')
    headers = {'Content-Type': 'application/json', 'X-CSRF-Token': field(admin, 'csrf_token'),
               'Idempotency-Key': secrets.token_hex(16)}
    product, price, stock = db.execute("SELECT id_produit,prix_ariary,stock FROM produit WHERE reference='P-RAM-8'").fetchone()
    payload = {'id_client': 1, 'lignes': [{'id_produit': product, 'quantite': 1}]}

    def send(client, method, path, data=None, request_headers=headers):
        return client.request(path, None if data is None else json.dumps(data).encode(), method, request_headers)

    def validation_api(method, url, data, message):
        return send(admin, method, url, data).status == 400 and json.loads(admin.body) == {'erreur': message}

    client_message = 'Choisissez un client actif.'
    quantity_message = 'La quantité doit être un entier entre 1 et 1 000 000.'
    negative_lines = [{'id_produit': product, 'quantite': -1}]
    before = order_state(db)
    web_create = '/commandes/nouveau'
    web_fields = form(admin, web_create)
    check(admin.request(web_create, web_fields).status == 422 and client_message in admin.body
          and validation_api('POST', api, {'lignes': []}, client_message)
          and validation_api('POST', api, {**payload, 'lignes': negative_lines}, quantity_message)
          and order_state(db) == before, 'Web create and API share validation for missing client and invalid order quantities')
    check(send(admin, 'POST', api, payload, {'Content-Type': 'application/json'}).status == 403
          and order_state(db) == before, 'Order API create requires CSRF')
    check(admin.request(api, b'{', 'POST', headers).status == 400
          and send(admin, 'POST', api, {**payload, 'montant': 0}).status == 400
          and order_state(db) == before, 'Malformed or client-calculated order data is rejected without writes')
    invalid = {**payload, 'lignes': [*payload['lignes'], {'id_produit': 999999, 'quantite': 1}]}
    check(send(admin, 'POST', api, invalid).status == 400 and order_state(db) == before,
          'Invalid second line rolls back creation, lines, receipt and journal')
    check(send(admin, 'POST', api, payload).status == 201, 'Order API creates a draft with HTTP 201')
    location = admin.headers['Location']
    created = json.loads(admin.body)
    assert location == f"{api}/{created['id']}"
    version = int(admin.headers['X-Commande-Version'])
    check(created['montant'] == price and created['statut'] == 'brouillon',
          'Order API calculates the amount from the catalog price')
    before = order_state(db)
    check(send(admin, 'POST', api, payload).status == 201 and admin.headers['Location'] == location
          and order_state(db) == before, 'Order API replays the creation receipt without duplicating lines')
    path = f"/commandes/{created['id']}"
    check(admin.request(path).status == 200 and 'P-RAM-8' in admin.body and f'<dd>{price}</dd>' in admin.body,
          'Web order detail shows the API creation and amount')

    db.execute('UPDATE produit SET prix_ariary=prix_ariary+9 WHERE id_produit=?', (product,))
    db.commit()
    update = {'id_client': 2, 'version': version, 'lignes': [{'id_produit': product, 'quantite': 2}]}
    before = order_state(db)
    web_edit = path + '/modifier'
    web_fields = form(admin, web_edit)
    check(admin.request(web_edit, web_fields).status == 422 and client_message in admin.body
          and validation_api('PUT', location, {'version': version}, client_message),
          'Web edit and API PUT reject a missing client with the same business message')
    check(admin.request(path + '/lignes', {'csrf_token': headers['X-CSRF-Token'], 'version': str(version),
                                          'id_produit': str(product), 'quantite': '-1'}).status == 422
          and quantity_message in admin.body
          and validation_api('PUT', location, {**update, 'lignes': negative_lines}, quantity_message)
          and order_state(db) == before, 'Web lines and API PUT reject a negative quantity with the same business message')
    invalid = {**update, 'lignes': [*update['lignes'], {'id_produit': 999999, 'quantite': 1}]}
    check(send(admin, 'PUT', location, invalid).status == 400 and order_state(db) == before,
          'Invalid second line rolls back order update and journal')
    check(send(admin, 'PUT', location, update, {'Content-Type': 'application/json'}).status == 403
          and send(admin, 'PUT', api + '/999999', update).status == 404, 'Order API update preserves CSRF and missing resource status')
    check(send(admin, 'PUT', location, update).status == 200 and json.loads(admin.body)['montant'] == 2 * price,
          'Order API updates draft and retains the historical line price')
    before = order_state(db)
    check(send(admin, 'PUT', location, update).status == 409 and order_state(db) == before,
          'Stale update cannot repeat writes')
    check(admin.request(path).status == 200 and 'Client fictif 02' in admin.body and f'<dd>{2 * price}</dd>' in admin.body
          and db.execute('SELECT stock FROM produit WHERE id_produit=?', (product,)).fetchone() == (stock,),
          'Web order shows API update and draft leaves stock unchanged')
    employee.request('/profil')
    check(send(employee, 'DELETE', location, request_headers={'X-CSRF-Token': field(employee, 'csrf_token')}).status == 403
          and send(admin, 'DELETE', location, request_headers={}).status == 403, 'Order API deletion requires permissions and CSRF')
    check(send(admin, 'DELETE', api + '/999999').status == 404
          and send(admin, 'DELETE', location).status == 409, 'Order API deletion rejects unknown orders and drafts')
    check(confirm(admin, path + '/annuler').status == 303, 'Web cancellation makes the order eligible for archival')
    check(send(admin, 'DELETE', location).status == 204 and admin.body == '',
          'Order API archives with HTTP 204 and an empty body')
    before = order_state(db)
    check(send(admin, 'DELETE', location).status == 204 and order_state(db) == before,
          'Repeating API deletion leaves the archive and journal intact')
    order_id = created['id']
    check(admin.request('/commandes').status == 200 and f'href="/commandes/{order_id}?' not in admin.body
          and admin.request('/commandes?archives=1').status == 200 and f'href="/commandes/{order_id}?' in admin.body
          and db.execute('SELECT count(*) FROM ligne_commande WHERE id_commande=?', (order_id,)).fetchone() == (1,),
          'Web archives show the API deletion with the original line retained')


def check_dashboard_totals(db, employee, manager, admin, check):
    # Dates fixes pour distinguer les commandes créées de celles terminées sur la période.
    fixtures = [
        ('DEBUT', 1, 'terminee', '2027-04-09 23:59:59', '2027-04-10 00:00:00', None, [(2, 125), (3, 50)]),
        ('TARD', 1, 'terminee', '2027-04-10 00:00:00', '2027-04-13 00:00:00', None, [(1, 600)]),
        ('FIN', 3, 'terminee', '2027-04-12 23:59:59', '2027-04-12 23:59:59', None, [(4, 175)]),
        ('ARCHIVE', 1, 'terminee', '2027-04-11 09:00:00', '2027-04-11 10:00:00', '2027-04-12 09:00:00', [(1, 800)]),
        ('BROUILLON', 1, 'brouillon', '2027-04-12 09:00:00', None, None, [(1, 900)]),
        ('CONFIRMEE', 3, 'confirmee', '2027-04-11 09:00:00', None, None, [(1, 1000)]),
        ('ANNULEE', 2, 'annulee', '2027-04-11 09:00:00', None, None, [(1, 1100)]),
        ('AVANT', 2, 'terminee', '2027-04-09 09:00:00', '2027-04-09 23:59:59', None, [(1, 1200)]),
    ]
    product = db.execute('SELECT id_produit FROM produit ORDER BY id_produit LIMIT 1').fetchone()[0]
    with db:
        for reference, owner, status, created, completed, archived, lines in fixtures:
            order = db.execute(
                'INSERT INTO commande(reference,id_client,id_createur,statut,date_creation,date_terminaison,date_suppression)'
                ' VALUES (?,1,?,?,?,?,?)', ('DASH-' + reference, owner, status, created, completed, archived),
            ).lastrowid
            db.executemany(
                'INSERT INTO ligne_commande(id_commande,id_produit,quantite,prix_unitaire_ariary) VALUES (?,?,?,?)',
                [(order, product, quantity, price) for quantity, price in lines],
            )

    period = {'debut': ['2027-04-10'], 'fin': ['2027-04-12']}
    query = 'debut=2027-04-10&fin=2027-04-12'
    for client, role, status_counts, amount in (
        (employee, 'EMPLOYE', {'brouillon': 1, 'confirmee': 0, 'terminee': 1, 'annulee': 0}, 400),
        (manager, 'GESTIONNAIRE', {'brouillon': 1, 'confirmee': 1, 'terminee': 2, 'annulee': 1}, 1100),
        (admin, 'ADMIN', {'brouillon': 1, 'confirmee': 1, 'terminee': 2, 'annulee': 1}, 1100),
    ):
        check(client.request('/?' + query).status == 200, f'{role} dashboard accepts comparison period')
        dashboard = client.body
        href, total = re.search(r'<dt>Commandes</dt><dd><a href="([^"]+)">(\d+)</a>', dashboard).groups()
        status_links = re.search(r'<figcaption>Commandes par statut</figcaption>(.*?)</figure>', dashboard, re.S)[1]
        counts = {'': (href, int(total))}
        for href, status, count in re.findall(r'<a href="([^"]+)">(\w+) : (\d+)</a>', status_links):
            counts[status] = (href, int(count))
        check({status: count for status, (_, count) in counts.items()} ==
              {'': sum(status_counts.values()), **status_counts}, f'{role} dashboard totals match the fixtures')
        for status, (href, count) in counts.items():
            url = html.unescape(href)
            filters = period | ({'statut': [status]} if status else {})
            check(parse_qs(urlsplit(url).query) == filters and client.request(url).status == 200
                  and re.search(rf'<p>{count} commande\(s\)</p>', client.body)
                  and 'DASH-ARCHIVE<' not in client.body,
                  f'{role} linked list matches dashboard count for {status or "all statuses"}')
        check(f'<dt>Montant des commandes terminées (ariary)</dt><dd>{amount}</dd>' in dashboard,
              f'{role} sums historical line amounts only for visible orders completed during the period')
        archives = client.request('/commandes?archives=1&statut=terminee&' + query)
        if role == 'EMPLOYE':
            check(archives.status == 403, 'Employee cannot list archived orders')
        else:
            check(archives.status == 200 and '<p>1 commande(s)</p>' in archives.body
                  and 'DASH-ARCHIVE<' in archives.body, f'{role} finds the excluded order in archives only')


def run(serve=False):
    checks = []

    def check(condition, label):
        assert condition, label
        checks.append(label)
        print('OK', label, flush=True)

    with tempfile.TemporaryDirectory(prefix='helpdesk-commandes-') as directory:
        work = Path(directory)
        path = work / 'orders.sqlite'
        seeded = subprocess.check_output(['php', 'tools/demo_commandes.php', '--nouvelle-base', str(path)], cwd=ROOT, text=True)
        password = re.search(r'commun : (\w+)', seeded)[1]
        db = sqlite3.connect(path)
        check(db.execute('SELECT COUNT(DISTINCT statut) FROM commande').fetchone()[0] == 4, 'Demo covers four statuses')
        check(not db.execute('PRAGMA foreign_key_check').fetchall(), 'Demo foreign keys')
        snapshot = db.execute('SELECT * FROM commande').fetchall()
        refused = subprocess.check_output(['php', 'tools/demo_commandes.php', '--nouvelle-base', str(path)], cwd=ROOT, text=True)
        check('Refus' in refused and snapshot == db.execute('SELECT * FROM commande').fetchall(), 'Demo refuses an existing database unchanged')
        hashed = subprocess.check_output(['php', '-r', 'echo password_hash($argv[1],PASSWORD_DEFAULT);', password], cwd=ROOT, text=True)
        db.execute("INSERT INTO utilisateur(nom,prenom,email,mot_de_passe,email_verifie,id_role) SELECT 'Autre','Employé','other@example.test',?,1,id_role FROM role WHERE libelle='EMPLOYE'", (hashed,))
        db.commit()
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        base = f'http://127.0.0.1:{port}'
        env = dict(os.environ, DB_DRIVER='sqlite', DB_SQLITE_PATH=str(path), APP_DEBUG='false', APP_ENV='production',
                   APP_URL=base, SESSION_SAVE_PATH=str(work / 'sessions'), SESSION_PREFIX='orders_test_',
                   TWIG_CACHE_PATH=str(work / 'twig-cache'))
        with (work / 'server.log').open('w') as log:
            server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', 'public', 'public/router.php'], cwd=ROOT, env=env, stdout=log, stderr=log)
            try:
                guest = Client(base)
                for _ in range(80):
                    try:
                        if guest.request('/login').status == 200:
                            break
                    except urllib.error.URLError:
                        time.sleep(.05)
                check(guest.request('/commandes').status == 303, 'Visitor cannot list orders')
                employee = Client(base).login('jean@example.com', password)
                other = Client(base).login('other@example.test', password)
                manager = Client(base).login('gestionnaire@example.test', password)
                admin = Client(base).login('admin@example.com', password)
                for c in (employee, other, manager, admin):
                    check(c.request('/commandes').status == 200, 'Authenticated order list')
                api = '/api/v1/commandes'
                check(guest.request(api).status == 401 and json.loads(guest.body) == {'erreur': 'Authentification requise.'}
                      and guest.headers['Content-Type'].startswith('application/json') and 'Location' not in guest.headers,
                      'Order API unauthenticated response is JSON 401')
                check(guest.request('/commandes').status == 303 and guest.headers.get('Location') == '/login',
                      'Web pages still redirect visitors to login')
                for unknown_api in ('/api/v1/inconnu', '/api/v99/commandes', '/api?test=1'):
                    check(guest.request(unknown_api).status == 404 and json.loads(guest.body) == {'erreur': 'Route introuvable.'}
                          and guest.headers['Content-Type'].startswith('application/json'), 'Unknown API path or version is JSON 404')
                check(guest.request('/apiculture').status == 404 and guest.headers['Content-Type'].startswith('text/html'),
                      'Non-API routes retain HTML errors')
                check(employee.request(api).status == 200 and employee.headers['Content-Type'].startswith('application/json'),
                      'Order API list returns JSON with HTTP 200')
                api_orders = json.loads(employee.body)
                check(isinstance(api_orders, list) and len(api_orders) == 4
                      and all(set(order) == {'id', 'client', 'montant', 'statut', 'date_cmd'}
                              and type(order['id']) is int and type(order['montant']) is int
                              and re.fullmatch(r'\d{4}-\d{2}-\d{2}', order['date_cmd']) for order in api_orders),
                      'Order API returns a bare array with the v1 fields and types')
                api_detail = f"{api}/{api_orders[0]['id']}"
                check(employee.request(api_detail).status == 200 and json.loads(employee.body) == api_orders[0],
                      'Order API detail matches the list representation')
                check(other.request(api).status == 200 and json.loads(other.body) == []
                      and other.request(api_detail).status == 403 and json.loads(other.body) == {'erreur': 'Accès interdit.'},
                      'Order API enforces employee ownership with JSON 403')
                check(employee.request(api + '/99999').status == 404 and json.loads(employee.body) == {'erreur': 'Commande introuvable.'},
                      'Missing order is JSON 404')
                check(employee.request(api, method='PATCH').status == 405
                      and 'GET' in employee.headers['Allow'] and json.loads(employee.body) == {'erreur': 'Méthode non autorisée.'},
                      'Unsupported API method is JSON 405 and lists allowed methods')
                check(employee.request('/journal-commercial').status == 403, 'Employee cannot read global audit')
                check(manager.request('/journal-commercial').status == 200, 'Manager reads global audit')
                check(manager.request('/corbeille').status == 403 and manager.request('/utilisateurs').status == 403, 'Manager keeps restricted admin permissions')
                employee.request('/commandes')
                new_url = link_to(employee, 'Créer une commande', '/commandes')
                check(parse_qs(urlsplit(new_url).query) == {'page': ['1']} and employee.request(new_url).status == 200,
                      'Unfiltered list emits a working creation link with page 1 and no customer filter')
                fields = form(employee, new_url)
                check(employee.request('/commandes/nouveau', {**fields, 'id_client': 999}).status == 422, 'Invalid customer refused')
                check(employee.request('/commandes/nouveau', {**fields, 'id_client': 1, 'csrf_token': 'bad'}).status == 403, 'Order CSRF enforced')
                data = {**fields, 'id_client': 1, 'id_createur': 2, 'statut': 'terminee'}
                before = order_state(db)
                check(employee.request('/commandes/nouveau?tri=INVALID', data).status == 400 and order_state(db) == before,
                      'Invalid create filter leaves orders, receipts, lines, stock and audit unchanged')
                check(employee.request('/commandes/nouveau?archives=1', data).status == 403 and order_state(db) == before,
                      'Forbidden archive context leaves orders and audit unchanged')
                check(employee.request('/commandes/nouveau', data).status == 303, 'Create draft without filters with PRG')
                location = employee.headers['Location']
                identifier = int(re.search(r'/commandes/(\d+)', location)[1])
                route = '/commandes/' + str(identifier)
                check(parse_qs(urlsplit(location).query) == {'page': ['1']} and employee.request(location).status == 200,
                      'Unfiltered creation redirects to a working detail with page 1 and no customer filter')
                check(db.execute('SELECT id_createur,statut FROM commande WHERE id_commande=?', (identifier,)).fetchone() == (1, 'brouillon'), 'Forged creator and initial status ignored')
                check(employee.request('/commandes/nouveau?client=1&page=1', data).status == 303, 'Duplicate creation is idempotent')
                filtered_location = employee.headers['Location']
                check(parse_qs(urlsplit(filtered_location).query).get('client') == ['1']
                      and employee.request(filtered_location).status == 200,
                      'Filtered submission redirects to a working detail and retains the client')
                employee.request(location)
                return_url = link_to(employee, 'Retour à la liste', location)
                check(employee.request(return_url).status == 200, 'Follow the rendered return link')
                reference = db.execute('SELECT reference FROM commande WHERE id_commande=?', (identifier,)).fetchone()[0]
                detail_url = link_to(employee, reference, return_url)
                check(parse_qs(urlsplit(detail_url).query) == {'page': ['1']} and employee.request(detail_url).status == 200,
                      'Follow the order link rendered by the unfiltered list')
                edit_url = link_to(employee, 'Modifier la commande', detail_url)
                edit_fields = form(employee, edit_url)
                before = order_state(db)
                check(employee.request(route + '/modifier?page[]=1', {**edit_fields, 'id_client': 2}).status == 400
                      and order_state(db) == before, 'Invalid edit context leaves orders and audit unchanged')
                check(db.execute('SELECT COUNT(*) FROM commande_soumission WHERE jeton=?', (fields['jeton'],)).fetchone()[0] == 1, 'One creation receipt')
                check(other.request(route).status == 403, 'Other employee cannot read order')
                check(confirm(employee, route + '/confirmer').status == 422, 'Empty order cannot be confirmed')
                p = db.execute("SELECT id_produit FROM produit WHERE reference='P-CLAVIER'").fetchone()[0]
                s = db.execute("SELECT id_produit FROM produit WHERE reference='S-DIAG'").fetchone()[0]
                stock = db.execute('SELECT stock FROM produit WHERE id_produit=?', (p,)).fetchone()[0]

                def line(client, product, quantity, version=None):
                    client.request(route)
                    fields = {'csrf_token': field(client, 'csrf_token'), 'version': field(client, 'version') if version is None else version,
                              'id_produit': product, 'quantite': quantity}
                    return client.request(route + '/lignes', fields)

                employee.request(detail_url)
                line_url = html.unescape(re.search(r'<form method="post" action="([^"]+)"', employee.body)[1])
                line_fields = {'csrf_token': field(employee, 'csrf_token'), 'version': field(employee, 'version'),
                               'id_produit': p, 'quantite': 2}
                before = order_state(db)
                check(employee.request(route + '/lignes?q[]=bad', line_fields).status == 400 and order_state(db) == before,
                      'Invalid line filter leaves lines, stock, versions and audit unchanged')
                check(line(employee, p, '1.5').status == 422, 'Fractional quantity refused')
                check(employee.request(line_url, line_fields).status == 303 and employee.request(employee.headers['Location']).status == 200,
                      'Submit the rendered line action and follow its redirect')
                check(line(employee, s, 1).status == 303, 'Add service line')
                check(line(employee, s, 1, version=1).status == 409, 'Stale line form refused')
                check(db.execute('SELECT stock FROM produit WHERE id_produit=?', (p,)).fetchone()[0] == stock, 'Draft does not reserve stock')
                price = db.execute('SELECT prix_unitaire_ariary FROM ligne_commande WHERE id_commande=? AND id_produit=?', (identifier, p)).fetchone()[0]
                db.execute('UPDATE produit SET prix_ariary=999 WHERE id_produit=?', (p,))
                db.commit()
                check(db.execute('SELECT prix_unitaire_ariary FROM ligne_commande WHERE id_commande=? AND id_produit=?', (identifier, p)).fetchone()[0] == price, 'Historical price survives catalogue edit')
                employee.request(route)
                confirm_url = link_to(employee, 'confirmer', route)
                check(employee.request(confirm_url).status == 200, 'Follow the rendered transition link')
                transition_fields = {key: field(employee, key) for key in ('csrf_token', 'version', 'confirmer')}
                before = order_state(db)
                check(employee.request(route + '/confirmer?ordre=invalid', transition_fields).status == 400 and order_state(db) == before,
                      'Invalid transition filter leaves status, stock movements and audit unchanged')
                check(employee.request(confirm_url, transition_fields).status == 303
                      and employee.request(employee.headers['Location']).status == 200,
                      'Employee confirms own draft and follows its redirect')
                check(db.execute('SELECT stock FROM produit WHERE id_produit=?', (p,)).fetchone()[0] == stock - 2, 'Physical stock debited exactly')
                check(db.execute('SELECT COUNT(*) FROM mouvement_stock WHERE id_commande=?', (identifier,)).fetchone()[0] == 1, 'Service causes no stock movement')
                check(confirm(manager, route + '/confirmer').status == 409, 'Double confirmation refused')
                check(employee.request(route + '/annuler').status == 403, 'Employee cannot cancel confirmed order')
                before = order_state(db)
                employee.request(route)
                check(employee.request(route + '/annuler', {'csrf_token': field(employee, 'csrf_token'),
                      'version': str(db.execute('SELECT version FROM commande WHERE id_commande=?', (identifier,)).fetchone()[0]),
                      'confirmer': '1'}).status == 403 and order_state(db) == before,
                      'Direct employee POST cannot cancel a confirmed order or add history')
                db.execute("UPDATE produit SET type='service',stock=NULL WHERE id_produit=?", (p,))
                db.commit()
                check(confirm(manager, route + '/annuler').status == 303, 'Manager cancels after catalogue type change')
                check(db.execute('SELECT stock_restitue FROM produit WHERE id_produit=?', (p,)).fetchone()[0] == 2, 'Historical debit returned into deferred stock')
                check(confirm(manager, route + '/annuler').status == 409, 'Double restitution refused')
                check(confirm(manager, route + '/archiver').status == 303, 'Completed or cancelled orders archived')
                check(employee.request(route).status == 403, 'Archive hidden from employee')
                check(employee.request(f'{api}/{identifier}').status == 403
                      and manager.request(api).status == 200
                      and all(order['id'] != identifier for order in json.loads(manager.body)),
                      'Order API respects archive access and excludes archives from its list')
                check(manager.request('/commandes?archives=1').status == 200 and manager.request(route).status == 200, 'Manager can inspect archive')
                check(confirm(manager, route + '/restaurer').status == 303, 'Restore retains order history')
                check(employee.request(route).status == 200 and re.search(
                    r'UTC — annulation\s+— Confirmée → Annulée\s+— Catalogue Gestionnaire</li>.*?'
                    r'UTC — confirmation\s+— Brouillon → Confirmée\s+— Rakoto Jean</li>', employee.body, re.S),
                    'Order detail shows both status transitions in descending order with the responsible users')
                check(db.execute('SELECT COUNT(*) FROM mouvement_stock WHERE id_commande=?', (identifier,)).fetchone()[0] == 2, 'Archive and restoration do not affect stock')
                for suffix in ('?statut=bogus', '?q[]=bad', '?page=-1', '?debut=2026-02-30', '?tri=reference%3BDROP%20TABLE%20commande'):
                    check(manager.request('/commandes' + suffix).status == 400, 'GET validation ' + suffix)
                check(manager.request('/commandes/999999').status == 404, 'Unknown order 404')
                check(manager.request('/commandes?statut=annulee&client=1&tri=montant&ordre=asc').status == 200, 'Combined filters and amount sort')
                check('Activité commerciale' in employee.request('/').body and 'Vos commandes uniquement' in employee.body, 'Employee commercial dashboard scope')
                check(re.search(r'<dt>Commandes du jour</dt><dd>\d+</dd>', employee.body), 'Commercial dashboard displays today’s order count')
                check('Clients actifs actuellement' in manager.request('/').body, 'Manager sees global KPIs')
                check('<svg' in manager.body, 'Commercial SVG chart')
                check('nonce=' in manager.body and 'strict-dynamic' in manager.headers.get('Content-Security-Policy', ''), 'CSP preserved')
                check(manager.request('/?debut=2000-02-28&fin=2000-03-01').status == 200
                      and '<polyline points="60,130 280,130 500,130"' in manager.body
                      and '<time datetime="2000-02-29">2000-02-29</time></th><td>0</td>' in manager.body,
                      'Selected period shows an SVG line with zero orders and includes February 29')
                check_dashboard_totals(db, employee, manager, admin, check)
                # Associate a new ticket to an employee-visible order; the client is derived.
                t = employee.request('/tickets/nouveau')
                values = {key: field(t, key) for key in ('csrf_token', 'submission_token', 'version')}
                values.update(titre='Commande HTTP liée', description='Description HTTP commerciale.', id_categorie=1, id_priorite=2, id_client='', id_commande=identifier)
                check(employee.request('/tickets/nouveau', values).status == 303, 'Create linked ticket without JavaScript')
                ticket_url = employee.headers['Location']
                check(db.execute('SELECT id_client,id_commande FROM ticket WHERE titre=?', ('Commande HTTP liée',)).fetchone() == (1, identifier), 'Ticket client deduced on server')
                check(route in employee.request(ticket_url).body, 'Ticket detail links authorized order')
                other.request('/tickets/nouveau')
                forbidden = {key: field(other, key) for key in ('csrf_token', 'submission_token', 'version')}
                check(other.request('/tickets/nouveau', {**values, **forbidden}).status == 422, 'Ticket cannot link another employee order')
                # Change an existing ticket owner in the disposable DB to verify indirect disclosure.
                tid = db.execute("SELECT id_ticket FROM ticket WHERE titre='Commande HTTP liée'").fetchone()[0]
                oid = db.execute("SELECT id_utilisateur FROM utilisateur WHERE email='other@example.test'").fetchone()[0]
                db.execute('UPDATE ticket SET id_utilisateur=? WHERE id_ticket=?', (oid, tid))
                db.commit()
                check(route not in other.request('/tickets/' + str(tid)).body, 'Ticket does not disclose an inaccessible order')
                # English is persistent and user content is not translated.
                manager.request('/profil')
                check(manager.request('/profil', {'csrf_token': field(manager, 'csrf_token'), 'action': 'profile', 'nom': 'Catalogue', 'prenom': 'Gestionnaire', 'langue': 'en', 'notifications': '1'}).status == 303, 'Switch manager UI language')
                check('Orders' in manager.request('/commandes').body and '<html lang="en">' in manager.body, 'Order UI translated')
                db.execute('UPDATE ticket SET id_utilisateur=1 WHERE id_ticket=?', (tid,))
                db.commit()
                employee.request('/profil')
                check(employee.request('/profil', {'csrf_token': field(employee, 'csrf_token'), 'action': 'profile',
                                                    'nom': 'Test', 'prenom': 'Employé', 'langue': 'en', 'notifications': '1'}).status == 303,
                      'Ticket owner selects English')
                ticket_edit = employee.request(f'/tickets/{tid}/modifier')
                edit_fields = {key: field(ticket_edit, key) for key in ('csrf_token', 'submission_token', 'version')}
                check(employee.request(f'/tickets/{tid}/modifier', {**values, **edit_fields, 'id_commande': ''}).status == 303
                      and 'Updated information: customer, order.' in employee.request(f'/tickets/{tid}').body,
                      'Ticket history displays the changed customer and order in English')
                db.executemany('INSERT INTO commande(reference,id_client,id_createur) VALUES (?,1,1)',
                               [(f'PAGINATION-{i}',) for i in range(11)])
                db.commit()
                check(admin.request(api).status == 200 and len(json.loads(admin.body)) > 10,
                      'Order API lists more than the web page size')
                catalogue = '/commandes?q=PAGINATION'
                admin.request(catalogue)
                next_url = link_to(admin, 'Suivant', catalogue)
                check(parse_qs(urlsplit(next_url).query) == {'q': ['PAGINATION'], 'page': ['2']}
                      and admin.request(next_url).status == 200, 'Follow the rendered next page without a customer filter')
                prev_url = link_to(admin, 'Précédent', next_url)
                check(parse_qs(urlsplit(prev_url).query) == {'q': ['PAGINATION'], 'page': ['1']}
                      and admin.request(prev_url).status == 200, 'Follow the rendered previous page')
                concurrent(path, db, check)
                check_api_writes(db, admin, employee, check)
                db.execute('ALTER TABLE commande RENAME TO commande_indisponible')
                try:
                    check(admin.request(api).status == 500 and json.loads(admin.body) == {'erreur': 'Erreur interne.'},
                          'Unexpected API database error returns generic JSON 500')
                finally:
                    db.execute('ALTER TABLE commande_indisponible RENAME TO commande')
                check(not db.execute('PRAGMA foreign_key_check').fetchall(), 'Final foreign keys')
                check(db.execute('PRAGMA integrity_check').fetchone() == ('ok',), 'Final SQLite integrity')
                check('Fatal error' not in (work / 'server.log').read_text(), 'No PHP fatal errors')
                print(json.dumps({'checks': len(checks), 'passed': checks}, ensure_ascii=False, indent=2))
                if serve:
                    session = {'base': base, 'password': password, 'work': str(work)}
                    session_path = Path(tempfile.gettempdir()) / 'helpdesk-orders-session.json'
                    session_path.write_text(json.dumps(session))
                    print('Browser session ready:', session_path, flush=True)
                    try:
                        while True:
                            time.sleep(1)
                    finally:
                        session_path.unlink(missing_ok=True)
            finally:
                server.terminate()
                server.wait(timeout=5)
                db.close()


def concurrent(path, db, check):
    # Direct PHP writers use the same service as HTTP, through separate connections.
    code = r'''
require 'vendor/autoload.php';
$db=App\Utils\DatabaseFactory::create(new App\Utils\Config(['database'=>['driver'=>'sqlite','file_path'=>$argv[1]]]));
$c=new App\Utils\Commandes($db,new App\Model\Role($db),new App\Utils\TransactionSqlite($db));
try {$c->transition(3,(int)$argv[2],(int)$argv[3],$argv[4]); echo 'ok';}
catch (DomainException $e) {echo $e->getCode();}
'''
    p = db.execute("SELECT id_produit FROM produit WHERE reference='P-SSD-512'").fetchone()[0]
    db.execute('UPDATE produit SET stock=1 WHERE id_produit=?', (p,))
    ids = []
    for n in range(2):
        cursor = db.execute("INSERT INTO commande(reference,id_client,id_createur) VALUES (?,1,1)", ('CONCURRENT-' + secrets.token_hex(8),))
        ids.append(cursor.lastrowid)
        db.execute('INSERT INTO ligne_commande(id_commande,id_produit,quantite,prix_unitaire_ariary) VALUES (?,?,1,1)', (cursor.lastrowid, p))
    db.commit()

    def race(commands):
        workers = [subprocess.Popen(['php', '-r', code, str(path), str(i), str(v), action], cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for i, v, action in commands]
        try:
            results = [w.communicate(timeout=10)[0] for w in workers]
            assert all(w.returncode == 0 for w in workers), results
            return sorted(results)
        finally:
            for w in workers:
                if w.poll() is None:
                    w.terminate()
                    w.wait(timeout=5)

    check(race([(i, 1, 'confirmer') for i in ids]) == ['409', 'ok'], 'Concurrent orders compete for one unit atomically')
    confirmed = db.execute("SELECT id_commande,version FROM commande WHERE id_commande IN (?,?) AND statut='confirmee'", ids).fetchone()
    check(db.execute('SELECT stock FROM produit WHERE id_produit=?', (p,)).fetchone()[0] == 0, 'Concurrent stock never negative')
    i, v = confirmed
    check(race([(i, v, 'annuler'), (i, v, 'annuler')]) == ['409', 'ok'], 'Concurrent cancellations return stock once')
    check(db.execute('SELECT stock FROM produit WHERE id_produit=?', (p,)).fetchone()[0] == 1, 'One restitution after race')
    remaining = next(x for x in ids if x != i)
    db.execute('BEGIN IMMEDIATE')
    try:
        result = subprocess.run(['php', '-r', code, str(path), str(remaining), '1', 'confirmer'], cwd=ROOT, capture_output=True, text=True, timeout=8, check=True)
        check(result.stdout == '503', 'SQLite lock retries are bounded')
    finally:
        db.rollback()
    check(race([(remaining, 1, 'confirmer'), (remaining, 1, 'confirmer')]) == ['409', 'ok'], 'Concurrent duplicate confirmations debit once')
    check(db.execute("SELECT COUNT(*) FROM mouvement_stock WHERE id_commande=? AND sens='debit'", (remaining,)).fetchone()[0] == 1, 'One debit for concurrent duplicate confirmation')



if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--serve', action='store_true')
    run(parser.parse_args().serve)
