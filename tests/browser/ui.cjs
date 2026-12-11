// Real Chrome + isolated PHP/SQLite app. No npm dependency, no developer database or browser profile.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, spawnSync } = require('node:child_process');
const { randomBytes } = require('node:crypto');
const ROOT = path.resolve(__dirname, '../..');
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'helpdesk-ui-'));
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
    php('$db=new PDO("sqlite:".$argv[1]); $db->exec(file_get_contents("database/seed_test.sql")); $db->exec(file_get_contents("database/seed_commerce_demo.sql")); $db->prepare("UPDATE utilisateur SET mot_de_passe=?")->execute([password_hash($argv[2],PASSWORD_DEFAULT)]); $db->exec("INSERT INTO ticket_corbeille(id_ticket,reference,id_auteur) VALUES (2,\'ui-trash\',2); UPDATE client SET date_suppression=CURRENT_TIMESTAMP WHERE id_client=14; INSERT INTO journal_commercial(id_auteur,entite,id_entite,action) VALUES (2,\'client\',14,\'archivage\'); INSERT INTO commande(reference,id_client,id_createur,statut,date_creation,date_terminaison) VALUES (\'CMD-2026-0142\',1,1,\'confirmee\',datetime(\'now\',\'-8 days\'),NULL),(\'CMD-2026-0143\',2,3,\'terminee\',datetime(\'now\',\'-2 days\'),CURRENT_TIMESTAMP),(\'CMD-2026-0144\',3,2,\'brouillon\',CURRENT_TIMESTAMP,NULL); INSERT INTO ligne_commande(id_commande,id_produit,quantite,prix_unitaire_ariary) VALUES (1,1,2,125000),(2,2,1,75000); UPDATE produit SET stock=3 WHERE type=\'produit\' AND id_produit=1;");', dbPath, password);
    const artifacts = path.join(ROOT, 'docs/maquettes');
    fs.mkdirSync(artifacts, { recursive: true });
    const findings = [];
    const shots = [];
    const contrastPairs = new Map();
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
    const offline = value => cdp('Network.emulateNetworkConditions', { offline: value, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
    await cdp('Page.enable'); await cdp('Network.enable'); await cdp('Runtime.enable'); await cdp('Log.enable');
    await cdp('Network.setBlockedURLs', { urls: ['*favicon.ico'] });
    const runtimeErrors = [];
    ws.addEventListener('message', event => {
        const message = JSON.parse(event.data);
        if (message.method === 'Runtime.exceptionThrown') runtimeErrors.push(message.params.exceptionDetails.text);
        if (message.method === 'Log.entryAdded' && /Content Security Policy|Refused to/.test(message.params.entry.text)) runtimeErrors.push(message.params.entry.text);
    });
    const dimensions = [[1440, 1000], [768, 1024], [390, 844], [320, 812]];
    const measure = () => evaluate(`(() => {
        const visible=e=>{const r=e.getBoundingClientRect();return r.width>0&&r.height>0&&getComputedStyle(e).visibility!=='hidden'&&!e.closest('[aria-hidden=true]')};
        const unlabeled=Array.from(document.querySelectorAll('input:not([type=hidden]),select,textarea')).filter(e=>visible(e)&&!e.labels?.length&&!e.getAttribute('aria-label')&&!e.getAttribute('aria-labelledby')).map(e=>e.name);
        const rgb=s=>{const m=s.match(/[\\d.]+/g);return m?m.map(Number):[0,0,0,0]};
        const luminance=c=>c.slice(0,3).map(x=>{x/=255;return x<=.04045?x/12.92:((x+.055)/1.055)**2.4}).reduce((sum,x,i)=>sum+x*[.2126,.7152,.0722][i],0);
        const pairs=[];
        for(const e of document.querySelectorAll('body *')) {
            if(!visible(e)||e.matches('script,style,option,progress')||e.closest('[disabled]')||!Array.from(e.childNodes).some(n=>n.nodeType===3&&n.textContent.trim()))continue;
            const st=getComputedStyle(e),fg=rgb(st.color);if(fg[3]===0)continue;
            let parent=e,bg=[255,255,255];while(parent){const c=rgb(getComputedStyle(parent).backgroundColor);if(c.length===3||c[3]===1){bg=c;break}parent=parent.parentElement;}
            const a=luminance(fg),b=luminance(bg),ratio=(Math.max(a,b)+.05)/(Math.min(a,b)+.05);
            const large=parseFloat(st.fontSize)>=24||(parseFloat(st.fontSize)>=18.666&&parseFloat(st.fontWeight)>=700);
            pairs.push({fg:st.color,bg:bg.slice(0,3).join(','),ratio,required:large?3:4.5,text:e.textContent.trim().slice(0,60)});
        }
        return {overflow:document.documentElement.scrollWidth>innerWidth+1,width:innerWidth,scrollWidth:document.documentElement.scrollWidth,unlabeled,pairs,main:!!document.querySelector('main'),css:getComputedStyle(document.body).color};
    })()`);
    const inspect = async (name, route, width, height, screenshot = true) => {
        await cdp('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 600 });
        await navigate(route);
        await until(() => evaluate('!!document.querySelector("link[rel=stylesheet]" )?.sheet'), 'stylesheet');
        const m = await measure();
        check(!m.overflow, name + ' ' + width + ': no document overflow');
        check(m.unlabeled.length === 0 && m.main, name + ' ' + width + ': labeled inputs and main landmark ' + m.unlabeled.join(','));
        const bad = m.pairs.filter(p => p.ratio < p.required);
        if (bad.length) findings.push({ name, width, contrast: bad });
        check(bad.length === 0, name + ' ' + width + ': measured text contrast');
        for (const pair of m.pairs) contrastPairs.set(pair.fg + '/' + pair.bg, { foreground: pair.fg, background: pair.bg, ratio: Number(pair.ratio.toFixed(3)) });
        if (screenshot) {
            const metrics = await cdp('Page.getLayoutMetrics');
            const image = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true,
                clip: { x: 0, y: 0, width, height: Math.ceil(metrics.cssContentSize.height), scale: 1 } });
            const file = name + '-' + width + '.png';
            fs.writeFileSync(path.join(artifacts, file), Buffer.from(image.data, 'base64'));
            shots.push({ name, width, height, file, route });
        }
    };
    for (const [width, height] of [dimensions[0], dimensions[2]]) {
        await inspect('connexion', '/login', width, height);
        await inspect('inscription', '/register', width, height);
    }
    await navigate('/login');
    await evaluate('document.querySelector("[name=email]").value="admin@example.com"; document.querySelector("[name=mot_de_passe]").value=' + JSON.stringify(password) + '; document.querySelector("form").requestSubmit()');
    await until(() => evaluate('location.pathname === "/" && document.readyState === "complete"'), 'login');
    const pages = [
        ['tableau-de-bord','/'],['clients','/clients'],['client-detail','/clients/1'],['produits','/produits'],['produit-detail','/produits/1'],
        ['commandes','/commandes'],['commande-detail','/commandes/1'],['commande-formulaire','/commandes/nouveau'],
        ['tickets','/tickets'],['ticket-detail','/tickets/1'],['ticket-formulaire','/tickets/nouveau'],['client-formulaire','/clients/nouveau'],
        ['produit-formulaire','/produits/nouveau'],['profil','/profil'],['corbeille','/corbeille'],['corbeille-commerciale','/corbeille/commerce'],
        ['confirmation','/tickets/2/restauration'],['journal-admin','/admin/journal'],['journal-commercial','/journal-commercial'],
        ['utilisateurs','/utilisateurs'],['notifications-vides','/notifications'],['erreur-404','/page-absente'],
    ];
    for (const [width, height] of dimensions) {
        for (const [name, route] of pages) {
            await inspect(name, route, width, height, width === 1440 || width === 390);
        }
    }
    // Real keyboard activation of the mobile menu and skip link, and table scrolling.
    await cdp('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
    await navigate('/clients');
    check(await evaluate('!document.querySelector(".navigation-menu").open'), 'Mobile menu initially collapsed');
    await evaluate('document.querySelector(".navigation-menu > summary").focus()');
    await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', text: '\r', windowsVirtualKeyCode: 13 });
    await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
    await pause(150);
    check(await evaluate('document.querySelector(".navigation-menu").open'), 'Mobile menu opens using keyboard');
    check(await evaluate('getComputedStyle(document.activeElement).outlineStyle !== "none"'), 'Keyboard focus visibly outlined');
    await evaluate('document.querySelector(".skip-link").focus()');
    await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', text: '\r', windowsVirtualKeyCode: 13 });
    await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
    check(await evaluate('document.activeElement.id === "main-content"'), 'Skip link moves focus to main content');
    await evaluate('document.querySelector(".table-region").focus()');
    await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 });
    await pause(200);
    await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'ArrowRight', code: 'ArrowRight', windowsVirtualKeyCode: 39 });
    check(await evaluate('document.querySelector(".table-region").scrollLeft > 0'), 'Data table scrolls using keyboard');
    // Filters preserve original server behavior and debounce enhancement.
    await navigate('/produits?disponibilite=stock_bas');
    check(await evaluate('document.querySelector("[name=disponibilite]").value === "stock_bas"'), 'Stock alert filter is selected after navigation');
    await navigate('/clients');
    await evaluate('const input=document.querySelector("[data-search-input]");input.value="introuvable-ui";input.dispatchEvent(new Event("input",{bubbles:true}))');
    await until(() => evaluate('location.search.includes("introuvable-ui") && document.readyState === "complete"'), 'debounced filter');
    check(await evaluate('document.body.innerText.includes("Aucune fiche à afficher")'), 'Debounced search produces server-rendered empty state');
    // English comes from the existing preference in the isolated database, not a mock translator.
    php('$db=new PDO("sqlite:".$argv[1]);$db->exec("INSERT INTO utilisateur_preferences(id_utilisateur,langue,notifications) VALUES (2,\'en\',1) ON CONFLICT(id_utilisateur) DO UPDATE SET langue=\'en\'");', dbPath);
    for (const [name, route] of [['dashboard-en','/'],['tickets-en','/tickets'],['profil-en','/profil'],['corbeille-en','/corbeille/commerce']]) {
        await inspect(name, route, 390, 844);
        check(await evaluate('document.documentElement.lang === "en"'), name + ': English preference applied');
    }
    // Role-specific navigation, using real server role lookup on subsequent requests.
    for (const role of ['GESTIONNAIRE','EMPLOYE']) {
        php('$db=new PDO("sqlite:".$argv[1]);$db->prepare("UPDATE utilisateur SET id_role=(SELECT id_role FROM role WHERE libelle=?) WHERE id_utilisateur=2")->execute([$argv[2]]);', dbPath, role);
        await inspect('role-' + role.toLowerCase(), '/', 390, 844);
        check(await evaluate('!document.querySelector(".app-nav a[href$=\\"admin/journal\\"]") && !document.querySelector(".app-nav a[href$=\\"corbeille\\"]")'), role + ': admin navigation absent');
        check(await evaluate('!!document.querySelector(".app-nav a[href$=\\"journal-commercial\\"]")') === (role === 'GESTIONNAIRE'), role + ': management navigation follows role');
        await inspect('role-php-' + role.toLowerCase(), '/tickets', 390, 844);
    }
    check(runtimeErrors.length === 0, 'No runtime exceptions or CSP violations: ' + runtimeErrors.join(';'));
    fs.writeFileSync(path.join(artifacts, 'mesures.json'), JSON.stringify({ dimensions, checks, contrastPairs: [...contrastPairs.values()], findings, shots }, null, 2) + '\n');
    console.log('PASS ' + checks + ' Chrome UI checks; ' + shots.length + ' screenshots; dimensions ' + dimensions.map(d => d.join('×')).join(', '));
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(async () => {
    if (ws) ws.close();
    if (chrome) chrome.kill();
    if (server) server.kill();
    await pause(500);
    fs.rmSync(work, { recursive: true, force: true });
});
