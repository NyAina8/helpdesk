"""Independent HTTP and SQLite checks of the commercial modules."""
import html
import os
import re
import secrets
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
from pathlib import Path

from helpdesk_smoke import Client, ROOT


def field(client, name):
    match = re.search(r'name="' + re.escape(name) + r'"\s+value="([^"]*)"', client.body)
    assert match, f"Missing field {name} on HTTP {client.status}"
    return html.unescape(match[1])


def form(client, route):
    assert client.request(route).status == 200, (route, client.status, client.body[-600:])
    keys = ("csrf_token", "jeton", "version")
    return {key: field(client, key) for key in keys}


def confirm(client, route):
    fields = form(client, route)
    return client.request(route, {**fields, "confirmer": "1"})


def check(condition, label):
    assert condition, label
    print("OK", label, flush=True)


def check_concurrent_creation(db, path):
    code = r"""
require 'vendor/autoload.php';
$db = App\Utils\DatabaseFactory::create(new App\Utils\Config([
    'database' => ['driver' => 'sqlite', 'file_path' => $argv[1]],
]));
$commerce = new App\Model\Commerce($db, new App\Model\Role($db), new App\Utils\TransactionSqlite($db));
try {
    echo $commerce->enregistrer(App\Model\EntiteCommerciale::Client, 3, null,
        ['type' => 'entreprise', 'nom' => 'Atelier concurrence', 'telephone' => '+261 00 000 00 70'], $argv[2], 0);
} catch (DomainException $failure) {
    echo 'Erreur ' . $failure->getCode();
}
"""
    def command():
        return ["php", "-r", code, str(path), secrets.token_hex(32)]

    first = command()
    workers = [subprocess.Popen(first, cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for _ in range(2)]
    try:
        results = [worker.communicate(timeout=10) for worker in workers]
        check(all(worker.returncode == 0 for worker in workers)
              and results[0][0].isdigit() and results[0][0] == results[1][0],
              "Two concurrent writers reuse one receipt")
        count = db.execute("SELECT COUNT(*) FROM client WHERE nom='Atelier concurrence'").fetchone()[0]
        check(count == 1 and db.execute(
            "SELECT COUNT(*) FROM journal_commercial WHERE entite='client' AND id_entite=?",
            (results[0][0],),
        ).fetchone() == (1,), "One concurrent creation and one journal event")
        after_lock = command()
        db.execute("BEGIN IMMEDIATE")
        try:
            blocked = subprocess.run(after_lock, cwd=ROOT, capture_output=True, text=True, check=True, timeout=8)
            check(blocked.stdout == "Erreur 503", "Concurrent SQLite lock returns a bounded 503")
        finally:
            db.rollback()
        recovered = subprocess.run(after_lock, cwd=ROOT, capture_output=True, text=True, check=True, timeout=8)
        check(recovered.stdout.isdigit(), "New submission can proceed after the lock is released")
    finally:
        for worker in workers:
            if worker.poll() is None:
                worker.terminate()
                worker.wait(timeout=5)


def run():
    with tempfile.TemporaryDirectory(prefix="helpdesk-commerce-http-") as directory:
        work = Path(directory)
        env = dict(os.environ, DB_DRIVER="sqlite", DB_SQLITE_PATH=str(work / "test.sqlite"),
                   APP_ENV="production", APP_DEBUG="false", SESSION_SAVE_PATH=str(work / "sessions"))
        migrations = subprocess.run(["php", "runway", "migrate"], cwd=ROOT, env=env, check=True, capture_output=True, text=True)
        assert "failed" not in migrations.stdout.lower(), migrations.stdout
        db = sqlite3.connect(work / "test.sqlite")
        db.execute("PRAGMA foreign_keys = ON")
        for filename in ("seed_test.sql", "seed_commerce_demo.sql"):
            db.executescript((ROOT / "database" / filename).read_text())
        password = secrets.token_urlsafe(24)
        hashed = subprocess.check_output(
            ["php", "-r", "echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);"],
            input=password, text=True, cwd=ROOT,
        )
        demo_accounts = ("jean@example.com", "gestionnaire@example.test", "admin@example.com")
        db.executemany("UPDATE utilisateur SET mot_de_passe = ? WHERE email = ?",
                       [(hashed, address) for address in demo_accounts])
        db.commit()
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        base = f"http://127.0.0.1:{port}"
        with (work / "server.log").open("w") as log:
            server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", "public", "public/router.php"],
                                      cwd=ROOT, env=env, stdout=log, stderr=log)
            try:
                guest = Client(base)
                for _ in range(80):
                    try:
                        if guest.request("/login").status == 200:
                            break
                    except urllib.error.URLError:
                        time.sleep(0.05)
                else:
                    raise AssertionError("The isolated application did not start")
                for route in ("/clients", "/produits", "/categories-commerciales", "/clients/1", "/clients/nouveau"):
                    check(guest.request(route).status == 303 and guest.headers.get("Location") == "/login", "Visitor restricted: " + route)
                guest.request("/login")
                check(guest.request("/clients/nouveau", {"csrf_token": field(guest, "csrf_token")}).status == 303,
                      "Visitor POST with valid CSRF still requires login")
                employee, manager, admin = [Client(base).login(address, password) for address in demo_accounts]
                for client in (employee, manager, admin):
                    for route in ("/", "/clients", "/produits", "/categories-commerciales"):
                        check(client.request(route).status == 200, "Authenticated navigation: " + route)
                check(employee.request("/produits/nouveau").status == 403, "Employee cannot create products")
                check(employee.request("/categories-commerciales/1/modifier").status == 403, "Employee cannot edit categories")
                employee.request("/clients")
                employee_csrf = field(employee, "csrf_token")
                check(employee.request("/produits/nouveau", {"csrf_token": employee_csrf}).status == 403,
                      "A direct employee POST still cannot create catalogue records")
                check(employee.request("/clients?archives=1").status == 403, "Employee cannot list archives")
                check(manager.request("/utilisateurs").status == 403 and manager.request("/corbeille").status == 403,
                      "Manager cannot administer accounts or ticket trash")
                check(manager.request("/tickets/1").status == 200 and manager.request("/tickets/1/modifier").status == 403
                      and 'vos tickets uniquement' not in manager.request("/").body,
                      "Manager reads all tickets and sees the global dashboard, without generic editing rights")
                manager.request("/tickets/1")
                check(manager.request("/tickets/1/statut", {"id_statut": "2", "csrf_token": field(manager, "csrf_token")}).status == 303,
                      "Manager may treat tickets through status only")
                check("Mes tickets" in employee.request("/tickets").body, "Employee ticket list stays scoped")

                create = "/clients/nouveau?q=Client&page=2"
                fields = form(employee, create)
                data = {**fields, "type": "entreprise", "nom": "Atelier HTTP & <audit>", "telephone": "+261 00 000 00 67"}
                check(employee.request(create, {**data, "telephone": "invalide"}).status == 422
                      and "Atelier HTTP &amp; &lt;audit&gt;" in employee.body, "Validation preserves escaped input")
                check(employee.request(create, {**data, "csrf_token": "invalide"}).status == 403, "CSRF protects writes")
                check(employee.request(create, data).status == 303, "Employee may create clients")
                location = employee.headers.get("Location", "")
                fiche = location.split("?")[0]
                client_id = int(fiche.rsplit("/", 1)[1])
                check("page=2" in location and "q=Client" in location, "Create retains context")
                check(employee.request(create, data).status == 303 and employee.headers.get("Location") == location
                      and db.execute("SELECT COUNT(*) FROM client WHERE nom = ?", (data["nom"],)).fetchone() == (1,),
                      "Repeated create token returns the same client")
                edit = fiche + "/modifier"
                fields = form(employee, edit)
                check(employee.request(edit, {**data, **fields, "nom": "Atelier HTTP corrigé"}).status == 303, "Employee can update an active client")
                check(employee.request(fiche).status == 200 and "Atelier HTTP corrigé" in employee.body, "Updated client detail")
                check(employee.request(fiche + "/archiver").status == 403, "Employee cannot archive a client")
                archive = fiche + "/archiver"
                check(manager.request(archive).status == 200 and db.execute("SELECT date_suppression FROM client WHERE id_client=?", (client_id,)).fetchone() == (None,),
                      "Confirmation GET, including cancellation, does not mutate")
                check(confirm(manager, archive).status == 303 and employee.request(fiche).status == 404
                      and "Atelier HTTP corrigé" in admin.request("/clients?archives=1").body, "Archive excludes regular list and detail")
                check(confirm(admin, fiche + "/restaurer").status == 303 and employee.request(fiche).status == 200, "Restore makes clients visible again")

                category_route = "/categories-commerciales/nouveau"
                fields = form(manager, category_route)
                check(manager.request(category_route, {**fields, "nom": "Atelier HTTP"}).status == 303, "Manager creates a commercial category")
                category = manager.headers.get("Location", "").split("?")[0]
                category_id = int(category.rsplit("/", 1)[1])
                check("Voir les produits associés" in manager.request(category).body, "Category detail links to associated products")
                product_route = "/produits/nouveau?categorie=" + str(category_id)
                fields = form(manager, product_route)
                product = {**fields, "reference": "HTTP-123", "nom": "Audit HTTP produit", "description": "Forfait 100% validé",
                           "id_categorie_commerciale": str(category_id), "type": "service", "prix_ariary": "15000", "stock": "22", "actif": "1"}
                check(manager.request(product_route, {**product, "prix_ariary": "15000.5"}).status == 422, "Fractional ariary rejected")
                check(manager.request(product_route, product).status == 303, "Manager creates a service")
                product_detail = manager.headers.get("Location", "").split("?")[0]
                check(db.execute("SELECT prix_ariary, typeof(prix_ariary), stock FROM produit WHERE reference='HTTP-123'").fetchone() == (15000, "integer", None),
                      "SQLite stores whole ariary and NULL service stock")
                check(confirm(manager, category + "/archiver").status == 409, "Category with active services cannot be archived")
                check(employee.request("/produits?q=100%25&disponibilite=disponible&type=service").status == 200
                      and "HTTP-123" in employee.body, "Combined literal search, availability and type filters")
                check("Page suivante" in manager.request("/produits?tri=reference&ordre=desc").body, "SQL pagination")
                check(manager.request("/produits?page=2&tri=reference&ordre=desc").status == 200 and "Page précédente" in manager.body, "Second page")
                check(confirm(manager, product_detail + "/archiver").status == 303 and employee.request(product_detail).status == 404,
                      "Archive hides a product")
                check(admin.request("/admin/journal?action=archivage").status == 200
                      and "<td>Archivage</td>" in admin.body and "<td>produit #" in admin.body,
                      "Existing product archive is visible in the sensitive journal")
                check(confirm(manager, category + "/archiver").status == 303, "Inactive catalogue category can be archived")
                category_id = int(category.rsplit("/", 1)[1])
                db.execute(
                    "INSERT INTO produit(reference, nom, id_categorie_commerciale, type, prix_ariary, actif)"
                    " VALUES ('HTTP-INACTIF', 'Service inactif', ?, 'service', 15000, 0)", (category_id,),
                )
                db.commit()
                category_link = f"/produits?categorie={category_id}"
                category_option = rf'<option value="{category_id}"\s+selected>'
                check(category_link in manager.request(category).body
                      and re.search(category_option, manager.request(category_link).body)
                      and "HTTP-INACTIF" in manager.body and "S-WINDOWS" not in manager.body,
                      "Archived category remains selected and filters the catalogue")
                check(re.search(category_option, admin.request(category_link).body)
                      and f'<option value="{category_id}"' not in employee.request(category_link).body,
                      "Only profiles allowed to consult archives see the archived category option")
                inactive_id = db.execute("SELECT id_produit FROM produit WHERE reference = 'HTTP-INACTIF'").fetchone()[0]
                check(f'<option value="{category_id}"' not in manager.request(f"/produits/nouveau?categorie={category_id}").body
                      and f'<option value="{category_id}"' not in manager.request(f"/produits/{inactive_id}/modifier").body,
                      "Product creation and modification offer active categories only")
                check(confirm(admin, product_detail + "/restaurer").status == 422, "Restore requires an active category")
                check(confirm(admin, category + "/restaurer").status == 303 and confirm(admin, product_detail + "/restaurer").status == 303,
                      "Restore category and service")

                role_route = "/utilisateurs/1/role"
                check(manager.request(role_route).status == 403, "Manager cannot promote another account")
                manager.request("/clients")
                check(manager.request(role_route, {"csrf_token": field(manager, "csrf_token"), "ancien": "EMPLOYE",
                                                    "role": "ADMIN", "confirmer": "1"}).status == 403,
                      "A direct manager POST with valid CSRF cannot promote accounts")
                admin.request(role_route)
                admin_fields = {"csrf_token": field(admin, "csrf_token"), "ancien": "EMPLOYE", "role": "GESTIONNAIRE", "confirmer": "1"}
                check(admin.request(role_route, admin_fields).status == 303
                      and employee.request("/produits/nouveau").status == 200,
                      "Role change applies to the employee's existing session")
                admin.request(role_route)
                check(admin.request(role_route, {**admin_fields, "csrf_token": field(admin, "csrf_token"), "ancien": "GESTIONNAIRE",
                                                "role": "EMPLOYE"}).status == 303
                      and employee.request("/produits/nouveau").status == 403, "Demotion expires permissions immediately")
                admin.request("/utilisateurs/2/role")
                check(admin.request("/utilisateurs/2/role", {"csrf_token": field(admin, "csrf_token"), "ancien": "ADMIN",
                                                            "role": "EMPLOYE", "confirmer": "1"}).status == 409, "Last administrator cannot be demoted")

                manager.request("/produits")
                nonce = re.search(r"'nonce-([^']+)'", manager.headers.get("Content-Security-Policy", ""))
                check(nonce and f'<script nonce="{nonce[1]}"' in manager.body, "Native feedback script carries the CSP nonce")
                check(manager.request("/clients/999999").status == 404, "Unknown ID returns 404")
                check(manager.request("/clients/nouveau", method="PUT").status == 405 and "POST" in manager.headers.get("Allow", ""), "405 contains Allow")
                check_concurrent_creation(db, work / "test.sqlite")
                check(db.execute("PRAGMA foreign_key_check").fetchall() == [], "No orphan rows")
                check(db.execute("SELECT COUNT(*) FROM journal_commercial WHERE action='role'").fetchone() == (2,), "Role actions are logged")
                check("PHP Fatal" not in (work / "server.log").read_text(), "No PHP fatal errors")
            finally:
                server.terminate()
                server.wait(timeout=10)
                db.close()


if __name__ == "__main__":
    run()
