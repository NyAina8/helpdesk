"""Sauvegarde SQLite, simulation Runway, comparaison, puis application explicite.

Ne charge aucun seed et ne fusionne aucune base. La sauvegarde reste intacte.
"""
import argparse
from datetime import datetime, timezone
import json
import os
from pathlib import Path
import sqlite3
import subprocess
import tempfile
import uuid

ROOT = Path(__file__).resolve().parents[1]


def quote(name):
    return '"' + name.replace('"', '""') + '"'


def read_only(path):
    return sqlite3.connect(path.resolve().as_uri() + '?mode=ro', uri=True)


def verify(db):
    assert db.execute('PRAGMA integrity_check').fetchall() == [('ok',)], 'Intégrité SQLite invalide'
    assert not db.execute('PRAGMA foreign_key_check').fetchall(), 'Clés étrangères invalides'


def snapshot(db):
    tables = {}
    for name, in db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"):
        cursor = db.execute('SELECT * FROM ' + quote(name) + ' ORDER BY rowid')
        tables[name] = ([column[0] for column in cursor.description], cursor.fetchall())
    return tables


def compare(before, db):
    for table, (columns, rows) in before.items():
        result = db.execute('SELECT ' + ','.join(map(quote, columns)) + ' FROM ' + quote(table) + ' ORDER BY rowid').fetchall()
        # Seuls les référentiels et le registre de migrations reçoivent des lignes.
        if table in ('role', '_migrations'):
            assert all(row in result for row in rows), 'Données perdues : ' + table
        else:
            assert result == rows, 'Données modifiées : ' + table
    verify(db)


def migrate(path):
    env = dict(os.environ, DB_DRIVER='sqlite', DB_SQLITE_PATH=str(path))
    result = subprocess.run(['php', 'runway', 'migrate'], cwd=ROOT, env=env, capture_output=True, text=True, check=True)
    if 'failed' in result.stdout.lower() or 'failed' in result.stderr.lower():
        raise RuntimeError(result.stdout + result.stderr)
    return result.stdout


def run(apply=False):
    # Le chemin est dérivé du même chargement que Runway, sans afficher de secret.
    code = r'''
require 'vendor/autoload.php';
App\Utils\Env::load('.env');
$c=new App\Utils\Config(App\Utils\Config::mergeEnv(require 'app/config/config.php',$_ENV));
if ($c->get('database.driver')!=='sqlite') {throw new RuntimeException('SQLite requis');}
echo App\Utils\DatabaseFactory::sqlitePath((string)$c->get('database.file_path'));
'''
    path = Path(subprocess.check_output(['php', '-r', code], cwd=ROOT, text=True)).resolve()
    if not path.is_file():
        raise RuntimeError('Base existante introuvable : ' + str(path))
    backup = path.with_name(path.stem + '-backup-partie2-' + datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ') + '-' + uuid.uuid4().hex[:10] + '.sqlite')
    # O_EXCL empêche de remplacer un fichier préexistant.
    with backup.open('xb'):
        pass
    with read_only(path) as source, sqlite3.connect(backup) as target:
        verify(source)
        source.backup(target)
        verify(target)
        before = snapshot(target)
    print('Sauvegarde conservée :', backup, flush=True)
    with tempfile.TemporaryDirectory(prefix='helpdesk-migration-') as directory:
        copy = Path(directory) / 'copie.sqlite'
        with read_only(backup) as source, sqlite3.connect(copy) as target:
            source.backup(target)
        first = migrate(copy)
        with read_only(copy) as tested:
            compare(before, tested)
        second = migrate(copy)
        assert 'No pending migrations' in second, 'Migrations non idempotentes'
        if apply:
            # Une activité locale entre la sauvegarde et l’application exige une nouvelle analyse.
            with read_only(path) as current:
                assert snapshot(current) == before, 'La base a changé pendant la vérification. Relancez hors activité.'
            print(migrate(path), flush=True)
            with read_only(path) as current:
                compare(before, current)
            assert 'No pending migrations' in migrate(path), 'Second passage réel non idempotent'
        report = {'base': str(path), 'sauvegarde': str(backup), 'application': apply,
                  'tables_preservees': {name: len(rows) for name, (_, rows) in before.items()},
                  'integrite': 'ok', 'cles_etrangeres': 'ok', 'idempotence': 'ok', 'simulation': first.strip()}
        print(json.dumps(report, ensure_ascii=False, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--appliquer', action='store_true', help='Appliquer après sauvegarde et simulation réussies')
    run(parser.parse_args().appliquer)
