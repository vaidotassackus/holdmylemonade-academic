<!doctype html>
<html lang="lt">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <title>HML Playground</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900">
<div class="max-w-6xl mx-auto p-4 space-y-6">
    <header class="flex items-center justify-between">
        <h1 class="text-2xl font-bold">Hold My Lemonade: Playground</h1>
        <a href="/" class="text-sm text-slate-600 hover:underline">↩ Grįžti</a>
    </header>

    <!-- TOKEN -->
    <section class="bg-white rounded-2xl shadow p-4 space-y-3">
        <h2 class="text-lg font-semibold">1) Prisijungimas su Bearer token</h2>
        <div class="flex gap-2 items-center">
            <input id="baseUrl" class="flex-1 border rounded px-3 py-2" placeholder="Base URL, pvz. http://127.0.0.1:8000" />
            <input id="token" class="flex-1 border rounded px-3 py-2" placeholder="Bearer token (pvz. $DAD arba $KID)" />
            <button id="saveToken" class="px-3 py-2 rounded bg-slate-900 text-white">Išsaugoti</button>
        </div>
        <p class="text-sm text-slate-600">Token ir URL saugomi localStorage (tik šiame naršyklės profile).</p>
    </section>

    <!-- USER -->
    <section class="bg-white rounded-2xl shadow p-4 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">2) Vartotojas</h2>
            <button id="btnMe" class="px-3 py-2 rounded bg-slate-100">/api/user</button>
        </div>
        <pre id="meOut" class="text-sm bg-slate-50 p-3 rounded overflow-auto"></pre>
    </section>

    <!-- WALLET -->
    <section class="bg-white rounded-2xl shadow p-4 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">3) Piniginė</h2>
            <button id="btnWallet" class="px-3 py-2 rounded bg-slate-100">GET /api/v1/wallet</button>
        </div>
        <div class="grid md:grid-cols-2 gap-4">
            <pre id="walletOut" class="text-sm bg-slate-50 p-3 rounded overflow-auto"></pre>
            <div>
                <h3 class="font-medium mb-2">Greita info</h3>
                <div id="walletQuick" class="text-sm space-y-1"></div>
            </div>
        </div>
    </section>

    <!-- REWARDS -->
    <section class="bg-white rounded-2xl shadow p-4 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">4) Atlygiai (Rewards)</h2>
            <div class="space-x-2">
                <button id="btnRewards" class="px-3 py-2 rounded bg-slate-100">GET /api/v1/rewards</button>
            </div>
        </div>
        <div id="rewardsList" class="grid md:grid-cols-2 gap-3"></div>
    </section>

    <!-- REDEMPTIONS -->
    <section class="bg-white rounded-2xl shadow p-4 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">5) Išpirkimai (Redemptions)</h2>
            <div class="space-x-2">
                <!-- Jei dar nepadarytas index, šitas mygtukas gali grąžinti 404, tai ok -->
                <button id="btnRedemptions" class="px-3 py-2 rounded bg-slate-100">GET /api/v1/redemptions</button>
                <input id="redemptionId" class="border rounded px-2 py-1 w-28" placeholder="ID" />
                <button id="btnRedemptionShow" class="px-3 py-2 rounded bg-slate-100">GET /api/v1/redemptions/{id}</button>
            </div>
        </div>
        <div id="redemptionsList" class="grid md:grid-cols-2 gap-3"></div>
        <pre id="redemptionOut" class="text-sm bg-slate-50 p-3 rounded overflow-auto"></pre>
    </section>

    <footer class="text-center text-xs text-slate-500 pb-8">Playground UI, skirta greitam bandymui</footer>
</div>

<script>
    const $ = (id) => document.getElementById(id);
    const store = {
        get baseUrl(){ return localStorage.getItem('hml_base') || location.origin; },
        set baseUrl(v){ localStorage.setItem('hml_base', v); },
        get token(){ return localStorage.getItem('hml_token') || ''; },
        set token(v){ localStorage.setItem('hml_token', v); },
    };

    function headers() {
        const h = { 'Accept': 'application/json' };
        if (store.token) h['Authorization'] = 'Bearer ' + store.token;
        return h;
    }
    async function api(path, opts={}) {
        const url = store.baseUrl.replace(/\/$/, '') + path;
        const res = await fetch(url, { ...opts, headers: { ...headers(), ...(opts.headers||{}) }});
        let body = null;
        const text = await res.text();
        try { body = text ? JSON.parse(text) : null; } catch { body = text; }
        if (!res.ok) throw { status: res.status, body };
        return body;
    }
    function renderError(el, err) {
        el.textContent = JSON.stringify(err, null, 2);
        el.classList.remove('hidden');
    }

    // init inputs
    $('baseUrl').value = store.baseUrl;
    $('token').value = store.token;
    $('saveToken').onclick = () => {
        store.baseUrl = $('baseUrl').value.trim() || location.origin;
        store.token = $('token').value.trim();
        alert('Išsaugota.');
    };

    // /api/user
    $('btnMe').onclick = async () => {
        const out = $('meOut');
        out.textContent = '…';
        try {
            const data = await api('/api/user');
            out.textContent = JSON.stringify(data, null, 2);
        } catch (e) {
            renderError(out, e);
        }
    };

    // wallet
    $('btnWallet').onclick = async () => {
        const out = $('walletOut'), quick = $('walletQuick');
        out.textContent = '…'; quick.innerHTML = '';
        try {
            const data = await api('/api/v1/wallet');
            out.textContent = JSON.stringify(data, null, 2);
            quick.innerHTML = `
          <div><span class="font-semibold">Balansas:</span> ${data.balance}</div>
          <div><span class="font-semibold">Transakcijų:</span> ${data.transactions?.length ?? 0}</div>
          ${data.transactions?.length ? `<div><span class="font-semibold">Pask. TX tipas:</span> ${data.transactions.at(-1).type}</div>` : ''}
        `;
        } catch (e) {
            renderError(out, e);
        }
    };

    // rewards list (+ redeem)
    $('btnRewards').onclick = async () => {
        const cont = $('rewardsList');
        cont.innerHTML = '…';
        try {
            const list = await api('/api/v1/rewards');
            const items = Array.isArray(list?.data) ? list.data : (Array.isArray(list) ? list : []);
            cont.innerHTML = items.map(r => `
          <div class="border rounded-xl p-3">
            <div class="font-semibold">${r.title}</div>
            <div class="text-sm text-slate-600">Kaina: ${r.cost}</div>
            <button data-reward="${r.id}" class="redeem mt-2 px-3 py-1 rounded bg-emerald-600 text-white">Redeem</button>
          </div>
        `).join('') || '<div class="text-sm text-slate-500">Nėra įrašų.</div>';
            cont.querySelectorAll('.redeem').forEach(btn => {
                btn.onclick = async () => {
                    const id = btn.getAttribute('data-reward');
                    btn.disabled = true; btn.textContent = 'Siunčiama…';
                    try {
                        const res = await api(`/api/v1/rewards/${id}/redeem`, {
                            method: 'POST',
                            headers: { 'Content-Type':'application/json' },
                            body: JSON.stringify({ note: 'Noriu atlygio!' })
                        });
                        alert('Redeem OK: ' + JSON.stringify(res));
                    } catch (e) {
                        alert('Klaida: ' + JSON.stringify(e));
                    } finally {
                        btn.disabled = false; btn.textContent = 'Redeem';
                    }
                };
            });
        } catch (e) {
            cont.innerHTML = `<pre class="text-sm bg-slate-50 p-3 rounded overflow-auto">${JSON.stringify(e, null, 2)}</pre>`;
        }
    };

    // redemptions index (jei yra)
    $('btnRedemptions').onclick = async () => {
        const cont = $('redemptionsList');
        cont.innerHTML = '…';
        try {
            const resp = await api('/api/v1/redemptions');
            const items = Array.isArray(resp?.data) ? resp.data : (Array.isArray(resp) ? resp : []);
            cont.innerHTML = items.map(renderRedemptionCard).join('') || '<div class="text-sm text-slate-500">Nėra įrašų.</div>';
            bindRedemptionActions();
        } catch (e) {
            cont.innerHTML = `<pre class="text-sm bg-slate-50 p-3 rounded overflow-auto">${JSON.stringify(e, null, 2)}</pre>`;
        }
    };

    // redemptions show {id}
    $('btnRedemptionShow').onclick = async () => {
        const out = $('redemptionOut');
        out.textContent = '…';
        const id = $('redemptionId').value.trim();
        if (!id) { out.textContent = 'Įveskite ID'; return; }
        try {
            const data = await api(`/api/v1/redemptions/${id}`);
            out.textContent = JSON.stringify(data, null, 2);
        } catch (e) {
            renderError(out, e);
        }
    };

    function renderRedemptionCard(r) {
        return `
        <div class="border rounded-xl p-3 space-y-1">
          <div class="flex items-center justify-between">
            <div class="font-semibold">#${r.id}: ${r.status}</div>
            <div class="text-xs text-slate-500">${r.created_at ?? ''}</div>
          </div>
          <div class="text-sm">Reward: ${r.reward?.title ?? r.reward_id}</div>
          <div class="text-sm">Kid: ${r.child?.name ?? r.child_id}</div>
          <div class="flex gap-2 pt-2">
            <button data-id="${r.id}" class="r-approve px-3 py-1 rounded bg-emerald-600 text-white">Approve</button>
            <button data-id="${r.id}" class="r-decline px-3 py-1 rounded bg-rose-600 text-white">Decline</button>
            <button data-id="${r.id}" class="r-show px-3 py-1 rounded bg-slate-100">Show</button>
          </div>
        </div>
      `;
    }
    function bindRedemptionActions() {
        document.querySelectorAll('.r-approve').forEach(b => b.onclick = () => actRedemption(b,'approve'));
        document.querySelectorAll('.r-decline').forEach(b => b.onclick = () => actRedemption(b,'decline'));
        document.querySelectorAll('.r-show').forEach(b => b.onclick = async () => {
            const id = b.getAttribute('data-id');
            const out = $('redemptionOut');
            out.textContent = '…';
            try { out.textContent = JSON.stringify(await api(`/api/v1/redemptions/${id}`), null, 2); }
            catch (e) { renderError(out,e); }
        });
    }
    async function actRedemption(btn, action) {
        const id = btn.getAttribute('data-id');
        btn.disabled = true; const original = btn.textContent; btn.textContent = 'Siunčiama…';
        try {
            const res = await api(`/api/v1/redemptions/${id}/${action}`, { method: 'POST' });
            alert(`${action.toUpperCase()} OK: ` + JSON.stringify(res));
        } catch (e) {
            alert('Klaida: ' + JSON.stringify(e));
        } finally {
            btn.disabled = false; btn.textContent = original;
        }
    }
</script>
</body>
</html>
