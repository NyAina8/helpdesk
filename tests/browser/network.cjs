// Real Chrome + isolated PHP/SQLite app. No npm dependency, no developer database or browser profile.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const ROOT = path.resolve(__dirname, '../..');
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'helpdesk-network-'));
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
let server, chrome, ws;
let checks = 0;
function check(condition, label) { assert.ok(condition, label); console.log('OK ' + (++checks) + ' ' + label); }
function php(code, ...args) {
    const result = spawnSync('php', ['-r', code, ...args], { cwd: ROOT, encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
    return result.stdout;
}
const dbPath = path.join(work, 'test.sqlite');
const count = table => Number(php('$db=new PDO("sqlite:".$argv[1]); echo $db->query("SELECT COUNT(*) FROM ".$argv[2])->fetchColumn();', dbPath, table));
async function port() {
    const socket = net.createServer();
    await new Promise((resolve, reject) => { socket.once('error', reject); socket.listen(0, '127.0.0.1', resolve); });
    const result = socket.address().port;
    await new Promise(resolve => socket.close(resolve));
    return result;
}
async function until(fn, label) {
    const end = Date.now() + 15000;
    while (Date.now() < end) { if (await fn()) return; await pause(100); }
    throw new Error('Timeout: ' + label);
}
(async () => {
    const appPort = await port();
    const base = 'http://127.0.0.1:' + appPort;
    for (const dir of ['sessions', 'twig', 'chrome']) fs.mkdirSync(path.join(work, dir));
    const env = { ...process.env, DB_DRIVER: 'sqlite', DB_SQLITE_PATH: dbPath, APP_DEBUG: 'false', APP_URL: base,
        FLIGHT_BASE_URL: '/', SESSION_SAVE_PATH: path.join(work, 'sessions'), SESSION_PREFIX: 'network_', TWIG_CACHE_PATH: path.join(work, 'twig') };
    const migration = spawnSync('php', ['runway', 'migrate'], { cwd: ROOT, env, encoding: 'utf8' });
    assert.equal(migration.status, 0, migration.stdout + migration.stderr);
    const password = randomBytes(18).toString('hex');
    php('$db=new PDO("sqlite:".$argv[1]); $s=$db->prepare("INSERT INTO utilisateur(nom,prenom,email,mot_de_passe,email_verifie,id_role) VALUES (?,?,?,?,1,(SELECT id_role FROM role WHERE libelle=\'ADMIN\'))"); $s->execute(["Network","Test","network@example.test",password_hash($argv[2],PASSWORD_DEFAULT)]); $db->exec("INSERT INTO client(nom,telephone) VALUES (\'Client test\',\'123456\')");', dbPath, password);
    const log = fs.openSync(path.join(work, 'php.log'), 'w');
    server = spawn('php', ['-S', '127.0.0.1:' + appPort, '-t', 'public', 'public/router.php'], { cwd: ROOT, env, stdio: ['ignore', log, log] });
    await until(async () => { try { return (await fetch(base + '/login')).ok; } catch { return false; } }, 'PHP start');
    chrome = spawn(process.env.CHROME_BIN || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        ['--headless=new', '--remote-debugging-port=0', '--user-data-dir=' + path.join(work, 'chrome'), '--no-first-run', '--no-default-browser-check', 'about:blank'], { stdio: 'ignore' });
    await until(() => fs.existsSync(path.join(work, 'chrome/DevToolsActivePort')), 'Chrome start');
    const debugPort = fs.readFileSync(path.join(work, 'chrome/DevToolsActivePort'), 'utf8').split('\n')[0];
    const targets = await (await fetch('http://127.0.0.1:' + debugPort + '/json/list')).json();
    ws = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { ws.addEventListener('open', resolve); ws.addEventListener('error', reject); });
    let id = 0;
    const pending = new Map();
    function cdp(method, params = {}) {
        return new Promise((resolve, reject) => { pending.set(++id, { resolve, reject }); ws.send(JSON.stringify({ id, method, params })); });
    }
    let dropPath = '';
    ws.addEventListener('message', event => {
        const message = JSON.parse(event.data);
        if (message.id) {
            const task = pending.get(message.id); pending.delete(message.id);
            if (message.error) task.reject(new Error(JSON.stringify(message.error))); else task.resolve(message.result);
        } else if (message.method === 'Fetch.requestPaused') {
            const request = message.params;
            const drop = request.request.method === 'POST' && new URL(request.request.url).pathname === dropPath;
            if (drop) dropPath = '';
            cdp(drop ? 'Fetch.failRequest' : 'Fetch.continueRequest', {
                requestId: request.requestId, ...(drop ? { errorReason: 'ConnectionClosed' } : {}),
            }).catch(error => { console.error(error); process.exitCode = 1; });
        }
    });
    const evaluate = async expression => {
        const result = await cdp('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    };
    const navigate = async route => {
        await cdp('Page.navigate', { url: base + route });
        try {
            await until(() => evaluate('document.readyState === "complete" && location.pathname === ' + JSON.stringify(route.split('?')[0])), route);
        } catch (error) {
            throw new Error(error.message + ': ' + JSON.stringify(await evaluate('({url:location.href,ready:document.readyState,text:document.body.innerText.slice(0,500)})')));
        }
    };
    const submit = values => evaluate('(() => { const form=document.querySelector("form[data-network-form]"); const values=' + JSON.stringify(values) + '; for(const [key,value] of Object.entries(values)) form.elements.namedItem(key).value=value; form.requestSubmit(); })()');
    const retry = () => evaluate('document.querySelector("[data-network-retry]").click()');
    const capture = async name => {
        if (process.env.UI_CAPTURE !== '1') return;
        const shot = await cdp('Page.captureScreenshot', { format: 'png' });
        fs.writeFileSync(path.join(ROOT, 'docs/maquettes/' + name + '-390.png'), Buffer.from(shot.data, 'base64'));
    };
    const offline = value => cdp('Network.emulateNetworkConditions', { offline: value, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
    await cdp('Page.enable'); await cdp('Network.enable');
    if (process.env.UI_MOBILE === '1') await cdp('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
    await cdp('Network.setBlockedURLs', { urls: ['*favicon.ico'] });
    await navigate('/login');
    await evaluate('document.querySelector("[name=email]").value="network@example.test"; document.querySelector("[name=mot_de_passe]").value=' + JSON.stringify(password) + '; document.querySelector("form").requestSubmit()');
    await until(() => evaluate('location.pathname === "/" && document.readyState === "complete"'), 'login');
    check(await evaluate('document.body.innerText.includes("Tableau de bord")'), 'Authenticated isolated application');
    await cdp('Fetch.enable', { patterns: [{ urlPattern: base + '/*', resourceType: 'Fetch', requestStage: 'Response' }] });
    for (const fixture of [
        { route: '/tickets/nouveau', table: 'ticket', receipt: 'ticket_soumission', values: { titre: 'Réseau test', description: 'Description conservée après la coupure.', id_categorie: '1', id_priorite: '2' } },
        { route: '/categories-commerciales/nouveau', table: 'categorie_commerciale', receipt: 'soumission_commerciale', values: { nom: 'Catégorie réseau', description: 'Description conservée.' } },
        { route: '/commandes/nouveau', table: 'commande', receipt: 'commande_soumission', values: { id_client: '1' } },
    ]) {
        await navigate(fixture.route);
        const before = count(fixture.table), receipts = count(fixture.receipt);
        if (fixture.table === 'ticket') {
            await offline(true);
            await submit(fixture.values);
            await until(() => evaluate('document.body.innerText.includes("hors ligne")'), 'offline notice');
            check(count(fixture.table) === before, 'Offline submission sends no operation');
            await capture('etat-hors-ligne');
            check(await evaluate('document.querySelector("[name=titre]").value === "Réseau test"'), 'Offline entries remain in the form');
            await offline(false);
            await until(() => evaluate('document.body.innerText.includes("Connexion disponible")'), 'online notice');
            check(count(fixture.table) === before, 'Reconnection never resubmits automatically');
            dropPath = fixture.route;
            await retry();
        } else { dropPath = fixture.route; await submit(fixture.values); }
        await until(() => evaluate('document.body.innerText.includes("Aucune réponse reçue")'), 'lost response: ' + fixture.route);
        check(count(fixture.table) === before + 1, fixture.table + ': server committed before response was cut');
        if (fixture.table === 'ticket') {
            await evaluate('document.querySelector("[data-form-feedback]").scrollIntoView({block:"end"})');
            await capture('etat-reponse-perdue');
        }
        check(await evaluate('location.pathname === ' + JSON.stringify(fixture.route) + ' && !!document.querySelector("[data-network-retry]")'), fixture.table + ': retained page with explicit retry');
        check(await evaluate('(() => { const values=' + JSON.stringify(fixture.values) + '; return Object.entries(values).every(([k,v])=>document.querySelector("form[data-network-form]").elements.namedItem(k).value===v); })()'), fixture.table + ': exact entries preserved after lost response');
        await retry();
        await until(() => evaluate('location.pathname !== ' + JSON.stringify(fixture.route) + ' && document.readyState === "complete"'), 'successful retry');
        check(count(fixture.table) === before + 1 && count(fixture.receipt) === receipts + 1, fixture.table + ': retry creates no duplicate and uses one receipt');
        if (fixture.table === 'ticket') {
            check(count('historique_ticket') === 1, 'Ticket retry does not duplicate history');
            await capture('etat-succes');
            await evaluate('history.back()');
            await until(() => evaluate('location.pathname === "/tickets/nouveau" && document.readyState === "complete" && !!document.querySelector("[name=titre]")'), 'back to form');
            check(await evaluate('!document.querySelector("[name=titre]").disabled'), 'Back navigation does not restore a locked form');
        }
    }
    await navigate('/tickets/nouveau');
    await submit({ titre: '   ', description: 'Description valide côté navigateur.', id_categorie: '1', id_priorite: '2' });
    await until(() => evaluate('document.body.innerText.includes("Le titre doit contenir")'), 'server validation');
    check(await evaluate('!document.querySelector("[name=titre]").disabled && document.querySelector("[name=titre]").value === "   "'), 'HTTP 422 keeps editable entries and displays server error');
    await navigate('/tickets/nouveau');
    await submit({ csrf_token: 'invalid', titre: 'Requête refusée', description: 'Description valide et conservée.', id_categorie: '1', id_priorite: '2' });
    await until(() => evaluate('document.body.innerText.includes("Requête non autorisée")'), 'CSRF rejection');
    check(count('ticket') === 1 && await evaluate('document.querySelector("[name=titre]").value === "Requête refusée"'), 'AJAX requests retain CSRF protection and entries on HTTP 403');
    await navigate('/categories-commerciales/nouveau');
    php('$db=new PDO("sqlite:".$argv[1]); $db->exec("UPDATE utilisateur SET id_role=(SELECT id_role FROM role WHERE libelle=\'EMPLOYE\')");', dbPath);
    await submit({ nom: 'Sans permission', description: 'Tentative refusée.' });
    await until(() => evaluate('document.body.innerText.includes("Accès interdit")'), 'permission rejection');
    check(count('categorie_commerciale') === 1, 'Server rechecks permissions after form loading and before AJAX creation');
    php('$db=new PDO("sqlite:".$argv[1]); $db->exec("UPDATE utilisateur SET id_role=(SELECT id_role FROM role WHERE libelle=\'ADMIN\')");', dbPath);
    await navigate('/profil');
    await offline(true);
    await evaluate('const form=document.querySelector("[name=action][value=password]").form; form.elements.ancien.value="sensitive-old"; form.elements.nouveau.value="sensitive-new"; form.elements.confirmation.value="sensitive-new"; form.requestSubmit()');
    await until(() => evaluate('!!document.querySelector("[data-network-retry]")'), 'offline password form');
    check(await evaluate('document.querySelector("[name=ancien]").value === "sensitive-old" && localStorage.length === 0 && sessionStorage.length === 0'), 'Offline password stays only in the current DOM; no persistent web storage');
    console.log('PASS ' + checks + ' real Chrome checks (offline + dropped response after commit)');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(async () => {
    if (ws) ws.close();
    if (chrome) chrome.kill();
    if (server) server.kill();
    await pause(500);
    fs.rmSync(work, { recursive: true, force: true });
});
