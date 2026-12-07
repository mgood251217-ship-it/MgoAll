// Integrasi halaman PHP -> HTTP Express tiruan; tidak menyentuh database.
const assert = require('node:assert/strict');
const http = require('node:http');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { spawn } = require('node:child_process');

const php = process.env.MGO_TEST_PHP || 'C:/xampp/php/php.exe';
const center = path.resolve(__dirname, '..');
let child, api, router;
let sessionActive = false, unavailable = false, corrupt = false;
let helpWrites = 0, permissionWrites = 0, sessionReads = 0;
const administrator = { administrator_id: 1, username: 'test-center', name: 'Test', access: 'ALL' };
const token = 'test-center-token-server-side';

async function port() {
    const server = http.createServer();
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    const number = server.address().port;
    await new Promise((resolve) => server.close(resolve));
    return number;
}

(async () => {
    api = http.createServer(async (req, res) => {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        const body = raw ? JSON.parse(raw) : {};
        const endpoint = new URL(req.url, 'http://localhost').pathname;
        const reply = (data, success = true, status = 200, message = 'Berhasil') => {
            res.writeHead(status, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ success, message, data }));
        };
        if (unavailable) return reply(null, false, 500, 'private database diagnostic');
        if (corrupt) return res.end('<html>proxy error</html>');
        if (endpoint.endsWith('/auth/login')) {
            if (body.password !== 'test-password') return reply(null, false, 401, 'Login tidak berhasil.');
            sessionActive = true;
            return reply({ administrator, token });
        }
        if (!sessionActive || req.headers.authorization !== 'Bearer ' + token)
            return reply(null, false, 401, 'Silakan login Center kembali.');
        if (endpoint.endsWith('/auth/session')) { sessionReads++; return reply({ administrator }); }
        if (endpoint.endsWith('/auth/logout')) { sessionActive = false; return reply([]); }
        if (endpoint.endsWith('/dashboard')) return reply({ totalCabang: 29, totalUsers: 100, totalOrders: 1234,
            totalTransaksiFormatted: 'Rp 10.000', locations: [] });
        if (endpoint.endsWith('/permissions')) return reply({ all: administrator.access === 'ALL',
            definitions: { Produk: { add_product: 'Tambah produk' } }, permissions: {} });
        if (endpoint.endsWith('/administrator-access')) {
            if (req.method === 'POST') { permissionWrites++; return reply([]); }
            return reply({ ready: true, administrators: [{ ...administrator, administrator_id: 2, access: 'TEST' }],
                selectedId: 2, selected: { administrator_id: 2, name: 'Admin', access: 'TEST' }, permissions: {} });
        }
        if (endpoint.endsWith('/login-activity')) return reply({ stores: [], store: 0, source: '', start: '2026-12-07',
            end: '2026-12-07', page: 1, limit: 50, total: 0, totalPages: 1, rows: [] });
        if (endpoint.endsWith('/helpdesk')) return reply([{ id: 1, status: 'SENT', subject: 'Tiket API',
            category: 'Order', detail: 'Test', answer: '', datetime: '2026-12-07 10:00:00', picture: '',
            user_name: 'Test', username: 'test', initial: 'T', store_name: 'Toko' }]);
        if (/\/helpdesk\/1\/(answer|status)$/.test(endpoint)) { helpWrites++; return reply([]); }
        reply(null, false, 404);
    });
    await new Promise((resolve) => api.listen(0, '127.0.0.1', resolve));
    const phpPort = await port(), base = 'http://127.0.0.1:' + phpPort;
    router = path.join(os.tmpdir(), 'mgo-center-router-' + Date.now() + '.php');
    await fs.writeFile(router, "<?php $_SERVER['SCRIPT_NAME']='/index.php'; require '" +
        center.replaceAll('\\', '/') + "/index.php';");
    let logs = '';
    child = spawn(php, ['-S', '127.0.0.1:' + phpPort, router], { cwd: center, windowsHide: true,
        env: { ...process.env, CENTER_API_URL: 'http://127.0.0.1:' + api.address().port + '/api/center',
            ENCRYPTION_KEY: 'test-only-encryption-key-32-bytes!', DB_NAME: 'must-not-query-database' } });
    child.stdout.on('data', (chunk) => logs += chunk);
    child.stderr.on('data', (chunk) => logs += chunk);
    let cookie = '';
    async function request(url, input, ajax = false) {
        const response = await fetch(base + url, { redirect: 'manual', method: input ? 'POST' : 'GET',
            headers: { Cookie: cookie, ...(input ? { 'Content-Type': 'application/x-www-form-urlencoded' } : {}),
                ...(ajax ? { 'X-Requested-With': 'XMLHttpRequest' } : {}) },
            body: input ? new URLSearchParams(input) : undefined });
        if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
        const text = await response.text();
        assert(!text.includes(token), 'Bearer token must never appear in HTML/JSON');
        assert(!/Warning:|Fatal error:|Deprecated:/.test(text), text);
        return { status: response.status, location: response.headers.get('location'), text };
    }
    for (let n = 0; n < 40; n++) {
        try { await request('/login'); break; }
        catch (error) { if (n === 39) throw error; await new Promise((r) => setTimeout(r, 50)); }
    }
    const login = async (password = 'test-password') => {
        const form = await request('/login');
        const csrf = form.text.match(/name="csrf_token" value="([^"]+)"/)[1];
        return request('/action?action=login', { csrf_token: csrf, usernames: 'test-center', password });
    };
    assert.equal((await request('/dashboard')).location, '/login');
    assert.equal((await request('/action?action=login', { usernames: 'test' })).location, '/login');
    assert.equal((await login('wrong')).location, '/login');
    assert.equal((await login()).location, '/dashboard');
    const before = sessionReads;
    assert((await request('/dashboard')).text.includes('Rp 10.000'));
    assert.equal(sessionReads - before, 1, 'Session lookup reused inside one render');
    assert((await request('/login-activity')).text.includes('Aktivitas Login'));
    assert((await request('/administrator-access?administrator_id=2')).text.includes('Simpan Akses'));
    const accessPage = await request('/administrator-access?administrator_id=2');
    const accessCsrf = accessPage.text.match(/name="csrf" value="([^"]+)"/)[1];
    await request('/action?action=save_administrator_access', { administrator_id: '2', csrf: accessCsrf });
    assert.equal(permissionWrites, 1);
    const help = await request('/helpdesk');
    assert(help.text.includes('Tiket API'));
    const csrf = help.text.match(/name="csrf" value="([^"]+)"/)[1];
    await request('/action?action=update_help_answer', { id: '1', answer: 'Jawaban', csrf });
    await request('/action?action=update_help_status', { id: '1', status: 'FINISHED', csrf });
    await request('/action?action=update_help_status', { id: '1', status: 'OPEN', csrf: 'invalid' });
    assert.equal(helpWrites, 2, 'Invalid CSRF must not reach API');
    administrator.access = 'TEST';
    assert.equal((await request('/administrator-access')).status, 403);
    administrator.access = 'ALL';
    unavailable = true;
    const failure = await request('/dashboard', null, true);
    assert.equal(failure.status, 500);
    assert(!failure.text.includes('private database diagnostic'));
    unavailable = false; corrupt = true;
    assert.equal((await request('/dashboard', null, true)).status, 503);
    corrupt = false;
    assert.equal((await request('/action?action=logout')).location, '/login');
    assert.equal(sessionActive, false);
    assert.equal((await request('/dashboard', null, true)).status, 401);
    await login(); sessionActive = false;
    assert.equal((await request('/dashboard')).location, '/login');
    assert.equal((await request('/login')).status, 200, 'Expired session must not loop');
    assert(!/Fatal error|PHP Warning/.test(logs), logs);
    console.log('Center API: login/session, 5 pages, permissions, CSRF, logout, errors and expiry passed.');
})().catch((error) => { console.error(error); process.exitCode = 1; }).finally(async () => {
    if (child) child.kill();
    if (api) await new Promise((resolve) => api.close(resolve));
    if (router) await fs.unlink(router).catch(() => {});
});
