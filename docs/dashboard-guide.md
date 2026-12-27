# SocialOrder dashboard walkthrough

## Frontend

SocialOrder already has a responsive web frontend built with Laravel Blade and Livewire. Open the dashboard at `http://127.0.0.1:8000/dashboard` while the local development server is running. The left navigation links to Overview, Orders, Customers, Products, Reports, and Business settings. This is the website interface; a separate frontend application is not needed to use Phase 1.

## Demo sign-in

For the current local preview, sign in with:

- Email: `preview@socialorder.test`
- Password: `preview-password`

The preview uses an isolated SQLite database under `/tmp`, so its sample records are temporary. It is separate from the MySQL database configured in `.env`.

## Common workflow

1. **Review the dashboard.** Open `/dashboard` to see order count, sales, collected payments, outstanding balance, order statuses, recent orders, and top-selling products. Use the From and To dates to filter the summary. Choose **Create order** to start an order.
2. **Add products and stock.** Open `/products`, choose **Add product**, and enter product details. Add at least one variant with its size, color, price, and stock quantity. Save the product so it can be selected on an order.
3. **Add customers.** Open `/customers` and choose **Add customer** to save a customer profile. You can also enter a new customer in the order form. Customer phone numbers are checked to help avoid duplicate records.
4. **Create an order.** Open `/orders` and choose **Create order**. Select an existing customer or enter new customer details, add one or more product variants and quantities, then set the source, date, payment method, discount, delivery charge, and delivery address. Choose **Save pending order**. The order is created as pending; stock is adjusted when it is confirmed.
5. **Manage order status and payments.** Open an order from the Orders list. Use the status controls to move it through the available order stages. Record actual money received in the Payments section. COD is treated as expected collection until a payment is recorded.
6. **Review and export reports.** Open `/reports`, filter orders by search, status, payment, source, or date, then use the CSV or PDF buttons. The sales export provides daily totals for the selected date range.
7. **Set business details.** Open `/settings` to review or update the business profile, currency, and related settings.

## Local run commands

The standard setup commands are in [installation.md](installation.md). The current isolated preview runs at port `8000`. To restart that same preview, run this from the project root:

```sh
APP_ENV=local APP_DEBUG=true APP_URL=http://127.0.0.1:8000 APP_KEY='base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=' DB_CONNECTION=sqlite DB_DATABASE=/tmp/socialorder-live-preview.sqlite SESSION_DRIVER=file CACHE_STORE=array QUEUE_CONNECTION=sync MAIL_MAILER=log php8.4 artisan serve --host=127.0.0.1 --port=8000
```

This command uses the temporary SQLite preview data under `/tmp`. For a durable local setup, configure working MySQL credentials in `.env` and follow [installation.md](installation.md). Do not run migrations against MySQL until its credentials are confirmed.

## Screen walkthrough video

See [socialorder-dashboard-walkthrough.webm](media/socialorder-dashboard-walkthrough.webm) for a visual tour of the dashboard and the main frontend sections.
