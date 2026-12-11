// Integrasi halaman PHP -> HTTP Express tiruan; tidak menyentuh database.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const crypto = require('node:crypto');
const http = require('node:http');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { spawn } = require('node:child_process');

const php = process.env.MGO_TEST_PHP || 'C:/xampp/php/php.exe';
const center = path.resolve(__dirname, '..');
let child, api, router;
const managementCalls = [];
let sessionActive = false, unavailable = false, corrupt = false, stockLinkFailure = false;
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
    // Jalankan kode modal asli: master yang sudah dipakai tetap terlihat beserta alasannya.
    const stockPage = await fs.readFile(path.join(center, 'pages/global_stocks.php'), 'utf8');
    const modalCode = stockPage.slice(stockPage.indexOf("    const masterModal ="), stockPage.indexOf("    const itemForm ="));
    class Option {
        constructor(text, value) { this.text = text; this.value = String(value); this.disabled = false; }
    }
    const element = () => ({
        options: [], listeners: {}, value: '',
        add(option) { this.options.push(option); },
        replaceChildren(...options) { this.options = options; this.value = options[0]?.value || ''; },
        addEventListener(name, handler) { this.listeners[name] = handler; }
    });
    const nodes = Object.fromEntries(['stockMasterLinkModal', 'stockMasterLinkCategory', 'stockMasterLinkTarget',
        'stockMasterLinkSubmit', 'stockMasterLinkMessage', 'stockMasterLinkSource'].map(id => [id, element()]));
    nodes.stockMasterLinkForm = { elements: { local_id: {}, expected_master_id: {} } };
    const masters = [
        { id: 1, name: 'AP260gr', category_id: 10, category_name: 'Laser', unit_type: 'PCS' },
        { id: 2, name: 'HVS', category_id: 10, category_name: 'Laser', unit_type: 'PCS' },
        { id: 3, name: 'PVC ID CARD', category_id: 10, category_name: 'Laser', unit_type: 'PCS' },
        { id: 4, name: 'KERTAS', category_id: 10, category_name: 'Laser', unit_type: 'RIM' },
        { id: 5, name: 'FX250', category_id: 20, category_name: 'Outdoor', unit_type: 'ROLL' }
    ];
    nodes.stockMasterLinkData = { textContent: JSON.stringify({ options: masters,
        links: { 18: { stock_id: 18, reference_id: 1 } } }) };
    new vm.Script(modalCode).runInNewContext({ document: { getElementById: id => nodes[id] }, Option });
    const openLink = source => nodes.stockMasterLinkModal.listeners['show.bs.modal']({
        relatedTarget: { dataset: { linkStock: JSON.stringify(source) } }
    });
    openLink({ id: 17, name: 'AP260gr', category_name: 'Laser', unit_type: 'PCS', master_id: 0 });
    const target = nodes.stockMasterLinkTarget, category = nodes.stockMasterLinkCategory;
    assert.equal(category.value, '10');
    assert.equal(target.options.length, 5, 'All four Laser masters must be visible');
    assert(target.options.find(option => option.value === '1').text.includes('sudah dipakai'));
    assert(target.options.find(option => option.value === '1').disabled);
    assert(target.options.find(option => option.value === '4').text.includes('satuan berbeda'));
    assert(target.options.find(option => option.value === '4').disabled);
    target.value = '2'; target.listeners.change();
    assert.equal(nodes.stockMasterLinkSubmit.disabled, false);
    target.value = '1'; target.listeners.change();
    assert.equal(nodes.stockMasterLinkSubmit.disabled, true);
    category.value = '20'; category.listeners.change();
    assert(target.options.some(option => option.value === '5'), 'Categories with different units remain visible');
    openLink({ id: 18, name: 'AP260gr', category_name: 'Laser', unit_type: 'pcs ', master_id: 1 });
    assert.equal(target.value, '1');
    assert.equal(target.options.find(option => option.value === '1').disabled, false, 'Current item must not occupy itself');
    api = http.createServer(async (req, res) => {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        const multipart = (req.headers['content-type'] || '').startsWith('multipart/form-data');
        const body = raw ? (multipart ? { multipart: raw } : JSON.parse(raw)) : {};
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
        const store = { store_id: 8, name: 'Toko', administrator: 'ALL', address: 'Alamat', branch: 'Pusat',
            nomor: '0800', email: 'test@example.test', owner_id: 1, owner_name: 'Manager', total_karyawan: 1 };
        if (req.method === 'GET' && endpoint === '/api/center/global-stock-masters') {
            const query = new URL(req.url, 'http://localhost').searchParams;
            const tab = query.get('tab') || 'master';
            const master = { id: 42, category_id: 10, category_name: 'Laser', name: 'AP260gr',
                variant: 'A3+', unit_type: 'PCS', price: 1000, linked_count: 1 };
            const unlinked = { ...master, id: 43, name: 'HVS', linked_count: 0 };
            const local = { id: 17, global_stock_category_id: 15, category_name: 'Laser', name: 'AP260gr',
                variant: 'A3+', unit_type: 'PCS', global_stock_master_id: 42 };
            return reply({ ready: true, tab, store: 8, category: 0, search: '',
                categories: [{ id: 10, name: 'Laser' }], stores: [store], items: [master, unlinked],
                options: [master, unlinked], selected: null, local: null,
                localItems: tab === 'links' ? [local] : [],
                groups: { 10: { name: 'Laser', products: [
                    { name: master.name, rows: [master] }, { name: unlinked.name, rows: [unlinked] }
                ] } },
                localGroups: tab === 'links' ? { 15: { name: 'Laser', products: [
                    { name: local.name, rows: [local] }
                ] } } : {} });
        }
        const user = { user_id: 1, name: 'Pegawai', username: 'test', role: 'MANAGER', initial: 'T',
            picture: '', production_sections: [], store_id: 8, store_name: 'Toko', order_count: 1 };
        const order = { order_id: 101, store_id: 8, total: 10000, nomorator: '000101', customer_name: 'Customer API',
            date: '2026-12-07 10:00:00', deadline: '2026-12-08 10:00:00', operator_initial: 'T',
            is_lunas: false, total_paid: 0, item_count: 1, op_initial: 'T' };
        const interval = { stores: [store], current_store_id: 8, current_page: 1, total_pages: 1,
            total_items: 1, search: '', limit: 25, start_date: '2026-12-07', end_date: '2026-12-07' };
        const payment = { payment_id: 1, order_id: 101, store_id: 8, customer_name: 'Customer API', nomorator: '000101',
            nominal: 1000, payment_method: 'CASH', status: 'DP', date: order.date };
        if (req.method === 'POST' && !/\/auth\//.test(endpoint) && !/\/helpdesk\//.test(endpoint)
            && !endpoint.endsWith('/administrator-access')) {
            managementCalls.push({ endpoint, body, multipart });
            if (stockLinkFailure && endpoint.endsWith('/global-stock-masters'))
                return reply(null, false, 400, 'Hubungan barang sudah berubah. Muat ulang halaman.');
            return reply({ url: 'mgodesktop://login?ticket=test-ticket', cache_updated: true, total: 10000 });
        }
        if (endpoint === '/api/center/users') return reply({ groupedUsers: { Toko: [user] }, deletedUsers: [],
            stores: [store], productionSectionsAvailable: true });
        if (endpoint === '/api/center/stores') return reply({ stores: [store], all_users: [user] });
        if (endpoint === '/api/center/stores/options') return reply([store]);
        if (endpoint === '/api/center/orders') return reply({ ...interval, orders: [order] });
        if (endpoint === '/api/center/payments') return reply({ ...interval, payments: [payment] });
        if (endpoint === '/api/center/finance') return reply({ stores: [store], current_store_id: null,
            startDate: '2026-12-07', endDate: '2026-12-07',
            totals: { offline: 0, online: 0, omset: 0, cash: 0, saldo: 0, transfer: 0, expenditure: 0 },
            finances: [], expenditure_categories: [],
            expenditures: [{ expenditure_id: 1, store_id: 8, store_name: 'Toko', information: 'Beban API',
                nominal: 1000, date: order.date, expenditure_category_id: 0, expenditure_category_name: '' }],
            incomes: [{ income_id: 2, store_id: 14, store_name: 'Lain', information: 'Pemasukan API', nominal: 2000, date: order.date }] });
        if (endpoint.endsWith('/orders/101/overview')) return reply({ order, payments: [payment], totalPaid: 1000,
            categories: [{ category_id: 1, name: 'OUTDOOR' }], maklunStores: [store] });
        if (endpoint.endsWith('/orders/101')) return reply({ order, items: [], total: 10000 });
        if (endpoint.endsWith('/orders/101/note')) return reply({ note: 'Catatan API' });
        if (endpoint.endsWith('/products')) return reply([{ product_id: 1, name: 'FX250' }]);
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
        const isMultipart = input instanceof FormData;
        const response = await fetch(base + url, { redirect: 'manual', method: input ? 'POST' : 'GET',
            headers: { Cookie: cookie, ...(input && !isMultipart ? { 'Content-Type': 'application/x-www-form-urlencoded' } : {}),
                ...(ajax ? { 'X-Requested-With': 'XMLHttpRequest' } : {}) },
            body: isMultipart ? input : input ? new URLSearchParams(input) : undefined });
        if (response.headers.get('set-cookie')) cookie = response.headers.get('set-cookie').split(';')[0];
        const text = await response.text();
        assert(!text.includes(token), 'Bearer token must never appear in HTML/JSON');
        assert(!/(?:Warning|Fatal error|Deprecated)(?:<\/b>)?:/.test(text), text);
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
    for (const tab of ['master', 'links']) {
        const page = await request('/global-stock-masters?tab=' + tab + '&store_id=8');
        assert.equal(page.status, 200, 'Master Stok Opname must render populated ' + tab + ' tab');
        assert(page.text.includes('AP260gr'), 'Master rows rendered from API data');
        if (tab === 'links') {
            assert(page.text.includes('AP260gr (A3+) / PCS'), 'Linked stock labels rendered');
            assert(page.text.includes('HVS (A3+) / PCS'), 'Unlinked masters available in provision form');
        }
        assert(page.text.includes('name="center_csrf"'), 'Stock master forms retain CSRF protection');
        for (const match of page.text.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)) {
            if (match[1].trim()) new vm.Script(match[1], { filename: 'global-stock-masters.js' });
        }
    }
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
    for (const page of ['users', 'stores', 'orders', 'transactions', 'finance']) {
        const result = await request('/' + page);
        assert.equal(result.status, 200, page);
        assert(result.text.includes('function centerFetch('), page);
        for (const match of result.text.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)) {
            if (match[1].trim()) new vm.Script(match[1], { filename: page + '.js' });
        }
    }
    const userPage = await request('/users');
    const managementCsrf = userPage.text.match(/name="center_csrf" value="([^"]+)"/)[1];
    const encrypt = (value) => {
        const iv = crypto.randomBytes(16), key = Buffer.alloc(32);
        Buffer.from('test-only-encryption-key-32-bytes!').copy(key, 0, 0, 32);
        const cipher = crypto.createCipheriv('aes-256-cbc', key, iv);
        return Buffer.concat([iv, cipher.update(String(value)), cipher.final()]).toString('base64');
    };
    const detailUrl = '/order?' + new URLSearchParams({ id: encrypt(101), store_id: encrypt(8) });
    const detail = await request(detailUrl);
    assert.equal(detail.status, 200);
    assert(detail.text.includes('Customer Api'));
    for (const match of detail.text.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)) {
        if (match[1].trim()) new vm.Script(match[1], { filename: 'order.js' });
    }
    const paidResponse = await request(detailUrl + '&ajax_payment=1');
    assert(paidResponse.text.startsWith('{'), paidResponse.text);
    const paid = JSON.parse(paidResponse.text);
    assert.equal(paid.totalPaid, 1000); assert.equal(paid.sisaTagihan, 9000);
    assert.equal((await request('/action?action=delete_user', { user_id: '1', center_csrf: managementCsrf })).text, 'OK');
    const callsBefore = managementCalls.length;
    assert.equal((await request('/action?action=delete_user', { user_id: '1' }, true)).status, 403);
    assert.equal(managementCalls.length, callsBefore);
    const actions = [
        ['add_user', { name: 'Baru', username: 'baru', store_id: '8' }, '/api/center/users'],
        ['edit_store', { store_id: '8', name: 'Toko' }, '/api/center/stores/8/update'],
        ['migrate_user', { store_id: '8', source_user_id: '1', target_user_id: '2' }, '/api/center/users/migrate'],
        ['set_session', { store_id: '8' }, '/api/center/stores/8/desktop-login'],
        ['set_user_session', { store_id: '8', user_id: '1' }, '/api/center/stores/8/users/1/desktop-login'],
        ['delete_order', { order_id: '101' }, '/api/center/stores/8/orders/101/delete'],
        ['clear_order_items', { order_id: '101' }, '/api/center/stores/8/orders/101/clear'],
        ['create_item', { order_id: '101' }, '/api/center/stores/8/orders/101/items'],
        ['update_item', { order_item_id: '13' }, '/api/center/stores/8/order-items/13/update'],
        ['delete_item', { order_item_id: '13' }, '/api/center/stores/8/order-items/13/delete'],
        ['price', { product_id: '1' }, '/api/center/stores/8/order-price'],
        ['maklun', { order_id: '101', order_item_id: '13', store_id: '14' }, '/api/center/stores/8/orders/101/maklun'],
        ['save_note', { order_id: '101', note: 'Baru' }, '/api/center/stores/8/orders/101/note'],
        ['add_payment', { order_id: '101', nominal: '1000' }, '/api/center/stores/8/payments'],
        ['edit_payment', { payment_id: '1', order_id: '101' }, '/api/center/stores/8/payments/1/update'],
        ['delete_payment', { payment_id: '1', order_id: '101' }, '/api/center/stores/8/payments/1/delete'],
        ['edit_expenditure', { expenditure_id: '1' }, '/api/center/stores/8/expenditures/1/update'],
        ['add_product', {store_id:'8'}, '/api/center/stores/8/products'],
        ['edit_finishing', {store_id:'8',finishing_id:'4'}, '/api/center/stores/8/finishings/4/update'],
        ['save_product_variant', {store_id:'8'}, '/api/center/stores/8/product-variants'],
        ['save_global_product', {}, '/api/center/global-products'],
        ['save_global_finishing', {}, '/api/center/global-finishings'],
        ['save_stock_master', {}, '/api/center/global-stock-masters'],
        ['edit_global_stock_category', {store_id:'8', id:'4'}, '/api/center/stores/8/global-stocks/categories/4/update'],
        ['save_branch_check', {store_id:'8'}, '/api/center/stores/8/branch-checks'],
        ['add_checklist_item', {group_id:'4'}, '/api/center/checklist-master/item'],
        ['delete_checklist_group', {id:'4'}, '/api/center/checklist-master/group/4/delete'],
        ['save_promotion', {store_id:'8'}, '/api/center/stores/8/promotions'],
        ['save_price_tiers', {store_id:'8'}, '/api/center/stores/8/price-tiers'],
        ['save_product_bundle', {store_id:'8'}, '/api/center/stores/8/product-bundles'],
        ['save_laser_conversion', {store_id:'8'}, '/api/center/stores/8/laser-conversions'],
        ['delete_income', { income_id: '2' }, '/api/center/stores/8/income/2/delete'],
    ];
    for (const [action, input, endpoint] of actions) {
        const result = await request('/action?action=' + action + '&source_store_id=8', { ...input, center_csrf: managementCsrf });
        assert([200,302,303].includes(result.status), action + ': ' + result.text);
        assert.equal(managementCalls.at(-1).endpoint, endpoint, action);
        if (action === 'maklun') assert.equal(managementCalls.at(-1).body.store_id, '14');
    }
    const stockLink = { center_csrf: managementCsrf, command: 'link', store_id: '8',
        local_id: '17', master_id: '42', expected_master_id: '0', return_to: 'stock_opname',
        return_store_id: '8', return_month: '2026-12', return_category_id: '15',
        return_search: 'FX 250', return_tab: 'stok' };
    for (const returnTo of ['stock_opname', 'global-stocks']) {
        for (const failed of [false, true]) {
            stockLinkFailure = failed;
            const result = await request('/action?action=save_stock_master', { ...stockLink, return_to: returnTo });
            assert.equal(result.status, 303);
            const destination = new URL(result.location, base);
            assert.equal(destination.pathname, '/global-stocks', 'Stock link must return to its source page');
            assert.deepEqual(Object.fromEntries(destination.searchParams), {
                store_id: '8', category_id: '15', search: 'FX 250', tab: 'stok', month: '2026-12'
            });
            assert.equal(managementCalls.at(-1).endpoint, '/api/center/global-stock-masters');
            assert.equal(managementCalls.at(-1).body.local_id, '17');
            assert.equal(managementCalls.at(-1).body.master_id, '42');
        }
    }
    stockLinkFailure = false;
    const masterLink = await request('/action?action=save_stock_master', {
        center_csrf: managementCsrf, command: 'link', store_id: '8', local_id: '17',
        master_id: '42', expected_master_id: '0', return_tab: 'links', return_category_id: '7'
    });
    assert.equal(masterLink.status, 303);
    const masterDestination = new URL(masterLink.location, base);
    assert.equal(masterDestination.pathname, '/global-stock-masters');
    assert.equal(masterDestination.searchParams.get('tab'), 'links');
    assert.equal(masterDestination.searchParams.get('category_id'), '7');
    const masterAjax = await request('/action?action=save_stock_master', {
        center_csrf: managementCsrf, command: 'link', store_id: '8', local_id: '17',
        master_id: '42', expected_master_id: '0', return_tab: 'links', return_category_id: '7'
    }, true);
    assert.equal(masterAjax.status, 200);
    assert.equal(JSON.parse(masterAjax.text).success, true);
    const upload = new FormData();
    upload.set('center_csrf', managementCsrf); upload.set('store_id', '8'); upload.set('name', 'Foto');
    upload.set('picture', new Blob([Buffer.from([137,80,78,71,13,10,26,10])], {type: 'image/png'}), 'foto.png');
    assert.equal((await request('/action?action=add_user', upload)).status, 302);
    assert(managementCalls.at(-1).multipart);
    assert(managementCalls.at(-1).body.multipart.includes('filename="foto.png"'));
    assert(JSON.parse((await request('/action?action=get_order_items&source_store_id=8&order_id=101')).text).success);
    assert(JSON.parse((await request('/action?action=get_product&source_store_id=8&category_id=1')).text).data.length);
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
    console.log('Center API: login/session, 11 pages, management routes/uploads, permissions, CSRF, logout, errors and expiry passed.');
})().catch((error) => { console.error(error); process.exitCode = 1; }).finally(async () => {
    if (child) child.kill();
    if (api) await new Promise((resolve) => api.close(resolve));
    if (router) await fs.unlink(router).catch(() => {});
});
