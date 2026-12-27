import './style.css';

const API = import.meta.env.VITE_API_URL || '/api/v1';
const app = document.querySelector('#app');
let token = null;
let currentUser = null;
let activeView = 'overview';
let dataCache = {};

const money = (value) => new Intl.NumberFormat('en-PK', { style: 'currency', currency: 'PKR', maximumFractionDigits: 2 }).format(Number(value || 0));
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);

async function request(path, options = {}) {
    const response = await fetch(`${API}${path}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
            ...(options.headers || {}),
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const message = payload.message || Object.values(payload.errors || {}).flat()[0] || `Request failed (${response.status})`;
        throw new Error(message);
    }
    return payload;
}

function renderAuth(mode = 'login', message = '') {
    app.innerHTML = `
      <main class="auth-shell">
        <section class="auth-brand"><div class="brand-mark">S</div><p class="eyebrow">SOCIALORDER</p><h1>Keep every order moving.</h1><p class="brand-copy">A clear workspace for customer conversations, products, and daily order operations.</p><div class="brand-foot">Made for growing commerce teams</div></section>
        <section class="auth-panel"><div class="mobile-brand"><div class="brand-mark">S</div><span>SocialOrder</span></div><div class="auth-card">
          <div class="eyebrow muted">${mode === 'login' ? 'WELCOME BACK' : 'GET STARTED'}</div><h2>${mode === 'login' ? 'Sign in to your workspace' : 'Create your workspace'}</h2><p class="subtle">${mode === 'login' ? 'Enter your account details to continue.' : 'Set up your merchant account to get started.'}</p>
          <form id="auth-form" class="form-stack">
            ${mode === 'register' ? '<label>Your name<input name="name" autocomplete="name" required /></label><label>Business name<input name="business_name" autocomplete="organization" required /></label>' : ''}
            <label>Email address<input name="email" type="email" autocomplete="email" required /></label>
            <label>Password<input name="password" type="password" autocomplete="${mode === 'login' ? 'current-password' : 'new-password'}" minlength="8" required /></label>
            <div class="alert" id="auth-error" ${message ? '' : 'hidden'}>${esc(message)}</div>
            <button class="button primary full" type="submit">${mode === 'login' ? 'Sign in' : 'Create account'} <span aria-hidden="true">→</span></button>
          </form>
          <p class="auth-switch">${mode === 'login' ? `New to SocialOrder? <button class="link-button" data-mode="register">Create an account</button>` : `Already have an account? <button class="link-button" data-mode="login">Sign in</button>`}</p>
          <p class="fine-print">Your API access token stays in this tab’s memory and is cleared when you sign out or reload.</p>
        </div></section>
      </main>`;
    app.querySelector('[data-mode]')?.addEventListener('click', (event) => renderAuth(event.currentTarget.dataset.mode));
    app.querySelector('#auth-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const error = app.querySelector('#auth-error');
        const button = event.currentTarget.querySelector('button[type=submit]');
        button.disabled = true;
        error.hidden = true;
        try {
            const path = mode === 'login' ? '/auth/login' : '/auth/register';
            const body = mode === 'login'
                ? { email: form.get('email'), password: form.get('password') }
                : { name: form.get('name'), email: form.get('email'), password: form.get('password'), password_confirmation: form.get('password'), business_name: form.get('business_name') };
            const result = await request(path, { method: 'POST', body: JSON.stringify(body) });
            token = result.data?.token || null;
            if (!token) throw new Error('Account created. Verify your email, then sign in. Local email links are written to the Laravel log.');
            currentUser = result.data.user;
            await loadApp();
        } catch (cause) {
            error.textContent = cause.message;
            error.hidden = false;
            button.disabled = false;
        }
    });
}

async function loadApp() {
    try {
        const [user, dashboard] = await Promise.all([request('/auth/user'), request('/dashboard')]);
        currentUser = user.data;
        dataCache.dashboard = dashboard.data;
        activeView = 'overview';
        await renderWorkspace();
    } catch (error) {
        token = null;
        currentUser = null;
        renderAuth('login', error.message);
    }
}

function shell(content, title, subtitle) {
    const initials = (currentUser?.name || 'SO').split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    app.innerHTML = `<div class="workspace"><aside class="sidebar"><a href="#" class="logo" data-view="overview"><span class="brand-mark small">S</span><span>SocialOrder</span></a><div class="side-label">WORKSPACE</div><nav>${[['overview', 'Overview', '◫'], ['orders', 'Orders', '▤'], ['customers', 'Customers', '♙'], ['products', 'Products', '◇'], ['integrations', 'Connections', '⇄']].map(([id, label, icon]) => `<button class="nav-item ${activeView === id ? 'active' : ''}" data-view="${id}"><span class="nav-icon">${icon}</span>${label}</button>`).join('')}</nav><div class="sidebar-bottom"><div class="side-status"><span class="status-dot"></span>API connected</div><button class="nav-item signout" id="signout"><span class="nav-icon">↗</span>Sign out</button></div></aside><main class="main-area"><header class="topbar"><div class="mobile-brand"><span class="brand-mark small">S</span>SocialOrder</div><div class="top-user"><span class="avatar">${esc(initials)}</span><span><strong>${esc(currentUser?.name || 'Merchant')}</strong><small>${esc(currentUser?.email || '')}</small></span></div></header><section class="page-wrap"><div class="page-heading"><div><div class="eyebrow muted">MERCHANT WORKSPACE</div><h1>${title}</h1><p>${subtitle}</p></div><span class="today">${new Intl.DateTimeFormat('en', { weekday: 'short', month: 'short', day: 'numeric' }).format(new Date())}</span></div>${content}</section></main></div>`;
    app.querySelectorAll('[data-view]').forEach((button) => button.addEventListener('click', () => { activeView = button.dataset.view; renderWorkspace(); }));
    app.querySelector('#signout').addEventListener('click', async () => {
        try { await request('/auth/logout', { method: 'POST' }); } catch { /* local token is still cleared */ }
        token = null; currentUser = null; dataCache = {}; renderAuth('login');
    });
}

function metricCard(label, value, note, tone = '') {
    return `<article class="metric-card ${tone}"><div class="metric-label">${label}</div><div class="metric-value">${value}</div><div class="metric-note">${note}</div></article>`;
}

function overview() {
    const m = dataCache.dashboard || {};
    const orders = dataCache.orders?.data || [];
    return `<div class="metric-grid">${metricCard('Orders in range', esc(m.orders_count ?? 0), 'All current order statuses')}${metricCard('Sales', money(m.sales_total), 'Confirmed through delivered', 'accent')}${metricCard('Collected', money(m.paid_total), 'Successful payments less refunds')}${metricCard('Outstanding', money(m.outstanding_total), 'Eligible orders')}</div><section class="content-card"><div class="card-heading"><div><h2>Recent orders</h2><p>Your latest activity in one place.</p></div><button class="button subtle" data-view="orders">View orders <span>→</span></button></div>${orderTable(orders.slice(0, 6))}</section><section class="notice-card"><div class="notice-mark">i</div><div><strong>Provider integrations are not connected</strong><p>Courier booking, social messaging, AI extraction, and subscription billing need provider accounts and server-side credentials before live actions can be enabled.</p></div></section>`;
}

function orderTable(orders) {
    if (!orders.length) return '<div class="empty-state"><span class="empty-icon">▤</span><strong>No orders to show yet</strong><p>Create an order to see it here.</p></div>';
    return `<div class="table-wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Status</th><th>Total</th></tr></thead><tbody>${orders.map((order) => `<tr><td><strong>${esc(order.order_number)}</strong></td><td>${esc(order.customer?.name || 'Customer')}</td><td>${esc(order.order_date || '')}</td><td><span class="pill">${esc(String(order.order_status || '').replaceAll('_', ' '))}</span></td><td class="amount">${money(order.total)}</td></tr>`).join('')}</tbody></table></div>`;
}

function integrationsView(integrations) {
    const cards = integrations.map((integration) => `<article class="content-card integration-card"><div class="card-heading"><div><h2>${esc(integration.name)}</h2><p>${esc(integration.category)}</p></div><span class="pill">${esc(integration.status.replaceAll('_', ' '))}</span></div><p class="integration-requirement">${esc(integration.requires)}</p><div class="integration-footer"><span>${integration.verified_at ? `Last verified ${esc(integration.verified_at)}` : 'No verified provider connection'}${integration.platform_available ? '' : ' · Not offered by the platform'}</span><strong>Live actions disabled</strong></div></article>`).join('');
    return `<div class="integration-grid">${cards}</div><section class="notice-card"><div class="notice-mark">i</div><div><strong>Provider accounts and credentials are not available</strong><p>This page reads status from your business-scoped Laravel API. It does not accept, store, or expose API secrets, and it never reports a provider as connected without verification.</p></div></section>`;
}

async function renderWorkspace() {
    try {
        if (activeView === 'overview') {
            const response = await request('/orders'); dataCache.orders = response;
            shell(overview(), 'Overview', 'A snapshot of your orders and business activity.');
            return;
        }
        if (activeView === 'orders') {
            const response = await request('/orders'); dataCache.orders = response;
            shell(`<section class="content-card"><div class="card-heading"><div><h2>Orders</h2><p>Recent orders for your business.</p></div><a class="button subtle" href="${import.meta.env.VITE_LARAVEL_URL || 'http://127.0.0.1:8000'}/orders" target="_blank" rel="noreferrer">Open order tools ↗</a></div>${orderTable(response.data || [])}</section>`, 'Orders', 'Review orders through the authenticated business API.');
            return;
        }
        if (activeView === 'integrations') {
            const response = await request('/integrations');
            shell(integrationsView(response.data || []), 'Connections', 'See which external services still need provider setup.');
            return;
        }
        const endpoint = activeView === 'customers' ? '/customers' : '/products';
        const response = await request(endpoint);
        const records = response.data || [];
        const rows = records.map((item) => activeView === 'customers'
            ? `<tr><td><strong>${esc(item.name)}</strong></td><td>${esc(item.phone)}</td><td>${esc(item.city)}</td><td>${esc(item.orders_count || 0)}</td></tr>`
            : `<tr><td><strong>${esc(item.name)}</strong></td><td>${esc(item.sku)}</td><td>${money(item.base_price)}</td><td>${esc(item.status)}</td></tr>`).join('');
        const table = records.length ? `<div class="table-wrap"><table><thead><tr>${activeView === 'customers' ? '<th>Customer</th><th>Phone</th><th>City</th><th>Orders</th>' : '<th>Product</th><th>SKU</th><th>Price</th><th>Status</th>'}</tr></thead><tbody>${rows}</tbody></table></div>` : '<div class="empty-state"><span class="empty-icon">◇</span><strong>No records yet</strong><p>Records will appear here when you add them.</p></div>';
        shell(`<section class="content-card"><div class="card-heading"><div><h2>${activeView === 'customers' ? 'Customers' : 'Products'}</h2><p>${records.length} records in this response.</p></div><a class="button subtle" href="${import.meta.env.VITE_LARAVEL_URL || 'http://127.0.0.1:8000'}/${activeView}" target="_blank" rel="noreferrer">Open ${activeView} tools ↗</a></div>${table}</section>`, activeView === 'customers' ? 'Customers' : 'Products', 'Business-scoped data loaded from the Laravel API.');
    } catch (error) {
        shell(`<section class="error-card"><strong>Could not load this view</strong><p>${esc(error.message)}</p></section>`, 'Connection issue', 'The API request failed.');
    }
}

renderAuth('login');
