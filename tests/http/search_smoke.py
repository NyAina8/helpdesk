import os
from html.parser import HTMLParser
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
from urllib.parse import urlencode, urljoin, urlsplit

from helpdesk_smoke import Client, ROOT


class SearchPage(HTMLParser):
    def __init__(self, markup):
        super().__init__()
        self.forms = []
        self.scripts = []
        self.current = None
        self.select = None
        self.feed(markup)

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == 'script':
            self.scripts.append(attrs)
        if tag == 'form' and 'data-search-form' in attrs:
            self.current = {'attrs': attrs, 'values': {}, 'inputs': []}
        if self.current is None:
            return
        if tag == 'input':
            self.current['inputs'].append(attrs)
            if 'name' in attrs and 'disabled' not in attrs:
                if attrs.get('type') not in ('checkbox', 'radio') or 'checked' in attrs:
                    self.current['values'][attrs['name']] = attrs.get('value', '')
        elif tag == 'select':
            self.select = (attrs, [])
        elif tag == 'option' and self.select is not None:
            self.select[1].append(attrs)

    def handle_endtag(self, tag):
        if tag == 'select' and self.select is not None:
            attrs, options = self.select
            selected = next((option for option in options if 'selected' in option), options[0])
            self.current['values'][attrs['name']] = selected['value']
            self.select = None
        elif tag == 'form' and self.current is not None:
            self.forms.append(self.current)
            self.current = None


def run():
    with tempfile.TemporaryDirectory(prefix='helpdesk-search-') as directory:
        work = Path(directory)
        seeded = subprocess.check_output(
            ['php', 'tools/demo_commandes.php', '--nouvelle-base', str(work / 'search.sqlite')], cwd=ROOT, text=True)
        password = re.search(r'commun : (\w+)', seeded)[1]
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        base = f'http://127.0.0.1:{port}'
        env = dict(os.environ, DB_DRIVER='sqlite', DB_SQLITE_PATH=str(work / 'search.sqlite'),
                   APP_DEBUG='false', APP_ENV='production', APP_URL=base,
                   SESSION_SAVE_PATH=str(work / 'sessions'), SESSION_PREFIX='search_test_',
                   TWIG_CACHE_PATH=str(work / 'twig-cache'))
        with (work / 'server.log').open('w') as log:
            server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', 'public', 'public/router.php'],
                                      cwd=ROOT, env=env, stdout=log, stderr=log)
            try:
                client = Client(base)
                for _ in range(80):
                    try:
                        if client.request('/login').status == 200:
                            break
                    except urllib.error.URLError:
                        time.sleep(.05)
                client.login('admin@example.com', password)
                cases = [('/tickets', 'recherche', {'categorie': '1', 'statut': '1', 'priorite': '2',
                          'attention': '1', 'debut': '2026-12-01', 'fin': '2026-12-31', 'tri': 'titre', 'ordre': 'asc'})]
                for archives in ('0', '1'):
                    cases.extend([
                        ('/clients', 'q', {'type': 'entreprise', 'tri': 'date_creation', 'ordre': 'desc', 'archives': archives}),
                        ('/categories-commerciales', 'q', {'tri': 'nom', 'ordre': 'desc', 'archives': archives}),
                        ('/produits', 'q', {'type': 'produit', 'categorie': '4', 'disponibilite': 'disponible',
                                          'tri': 'prix_ariary', 'ordre': 'desc', 'archives': archives}),
                        ('/commandes', 'q', {'client': '1', 'statut': 'brouillon', 'debut': '2026-12-01',
                                           'fin': '2026-12-31', 'tri': 'montant', 'ordre': 'asc', 'archives': archives}),
                    ])
                for route, name, filters in cases:
                    initial = route + '?' + urlencode({**filters, name: 'texte initial', 'page': '7'})
                    assert client.request(initial).status == 200, (initial, client.status)
                    parsed = SearchPage(client.body)
                    assert len(parsed.forms) == 1, route
                    form = parsed.forms[0]
                    assert form['attrs']['method'].lower() == 'get', route
                    assert form['values']['page'] == '1', route
                    search = next(item for item in form['inputs'] if 'data-search-input' in item)
                    assert search['name'] == name and search['type'] == 'search', route
                    for key, value in filters.items():
                        if key == 'archives' and value == '0' and route != '/commandes':
                            assert form['values'].get(key, '0') == value, (route, key)
                        else:
                            assert form['values'][key] == value, (route, key, form['values'])
                    script = next(item for item in parsed.scripts if item.get('src') == '/js/search.js')
                    assert script['nonce'] and 'defer' in script, route
                    assert "'nonce-" + script['nonce'] + "'" in client.headers['Content-Security-Policy'], route
                    action = urlsplit(urljoin(base + initial, form['attrs'].get('action', ''))).path
                    for text in ('Maintenance & réseau + SSD', ''):
                        values = {**form['values'], name: text}
                        submitted = action + '?' + urlencode(values)
                        assert client.request(submitted).status == 200, (submitted, client.status)
                        returned = SearchPage(client.body).forms[0]['values']
                        assert returned == values, (submitted, returned, values)
                    print('OK', route, 'archives=' + filters.get('archives', '0'),
                          'GET sans JavaScript, filtres, tri, page 1, saisie, effacement et CSP', flush=True)
                assert client.request('/js/search.js').status == 200
                assert client.body == (ROOT / 'public/js/search.js').read_text()
                print(f'{len(cases)} scénarios de listes et chargement du script réussis.', flush=True)
            finally:
                server.terminate()
                server.wait(timeout=10)


if __name__ == '__main__':
    run()
