# SocialOrder frontend

This is the separately buildable browser application. It talks to the existing Laravel API and does not own business data or provider secrets. The access token is held in JavaScript memory only and is discarded on reload/sign out.

## Local development

From the repository root, keep the Laravel backend running on port 8000 and start this frontend:

```sh
cd frontend
npm run dev
```

Open `http://127.0.0.1:5173`. Vite proxies `/api` requests to `http://127.0.0.1:8000`. Override the target with `SOCIALORDER_BACKEND_URL` if the backend uses another local URL.

## Production build

```sh
cd frontend
npm run build
```

Vite writes the static frontend to `public/portal`. Set `VITE_API_URL` at build time to the Laravel API origin plus `/api/v1` when hosting the frontend separately. Configure Laravel's `FRONTEND_URL` to the exact frontend origin; do not use `*` for production. The built assets use relative paths and can also be served under the backend's `/portal/` static directory. The Laravel API remains the authority for authentication, tenant scoping and permissions.

The current frontend includes sign-in/register, dashboard, API-backed orders, customers, and products, plus a business-scoped Connections screen that lists provider setup requirements and verified status from the Laravel API. Phase 2 operational controls remain in the Laravel merchant UI at this stage. The Connections screen does not accept credentials or claim live services; courier, Meta, AI-provider, and subscription-payment actions remain unavailable until provider accounts and verification are configured.
