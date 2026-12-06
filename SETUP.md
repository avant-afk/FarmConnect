# FarmConnect setup

## Database

FarmConnect uses the `farmer_market_db` MySQL database configured in `db.php`.
Import `database_setup.sql` in phpMyAdmin (select the FarmConnect project
database, or run the SQL file as-is). It adds listing photo and expiry fields,
a farmer display-name preference, notification, status-history, review and
dispute tables, and seeds produce categories. It can be reapplied safely. The
existing user, listing, order and market-price rows are retained; existing
orders receive an initial tracking-history entry.

Make sure Apache and MySQL are running in XAMPP, then open:

`http://localhost/farmer-market-system/`

Uploaded listing photos are stored in `uploads/listings`. The web server needs
permission to write there. Only JPEG, PNG and WebP files up to 5 MB are accepted.

## Publishing on cPanel hosting

The XAMPP address above is only available on your computer. To let other people
visit the site, arrange a public domain (or a temporary domain supplied by your
host) and PHP/MySQL hosting with cPanel. FarmConnect has not been uploaded to a
hosting account by this setup guide.

1. Add your domain in cPanel and point its DNS to the hosting provider. Enable
   the provider's free SSL certificate, then use the HTTPS address.
2. Create a MySQL database and a dedicated database user in cPanel. Grant that
   user access to the new database. Do not use the MySQL `root` account.
3. Upload the application files to the domain's document root (commonly
   `public_html`). Keep `.htaccess` and the existing `uploads/listings/.htaccess`
   file. Do not upload the `page-screenshots` folder.
4. Create `farmer-market-config.php` one directory above `public_html`, with
   the database values supplied by cPanel:

   ```php
   <?php
   return [
       'host' => 'localhost',
       'username' => 'cpanel_database_user',
       'password' => 'your-private-database-password',
       'database' => 'cpanel_database_name',
   ];
   ```

   Replace the example values; do not commit or share the real password. If your
   host places the site files somewhere else, set `FARMCONNECT_CONFIG_FILE` to
   the full path of this private PHP file. Alternatively, configure `DB_HOST`,
   `DB_USER`, `DB_PASSWORD`, and `DB_NAME` as server environment variables.
5. Set the server environment variable `APP_ENV` to `production`. The app will
   refuse to connect if production database settings are missing.
6. Create/select the new cPanel database in phpMyAdmin and import
   `database_setup.sql`. The root `.htaccess` blocks public downloads of SQL and
   documentation files; upload the SQL file only if your host's phpMyAdmin
   import workflow needs it available temporarily.
7. Visit your HTTPS domain, test registration and login, uploads, marketplace
   search, order flows, and contact form. Create an administrator only after
   registration, using the cPanel Terminal if available:

   ```text
   php /path/to/public_html/promote_admin.php admin@example.com
   ```

   If cPanel has no Terminal, ask the host how to run a one-time PHP CLI command.
   Do not make the admin-promotion script web-accessible.
8. Configure routine backups in cPanel and keep database backups outside the
   public website directory. The in-app backup download is available only to
   administrators and requires `mysqldump` on the host.

Do not copy your XAMPP database credentials to the public server. Use a fresh,
least-privilege database user and keep the configuration file and backups
private.

## Administrator access

Admin registration is intentionally disabled. First create an ordinary account
through the site, then promote its email from a Windows command prompt:

```text
C:\xampp\php\php.exe C:\xampp\htdocs\farmer-market-system\promote_admin.php admin@example.com
```

Log out and back in after promotion. Admin accounts can manage accounts,
listings, orders and contact messages; publish market-price records; and
download reports and a database backup.

## Marketplace features

Farmers can manage listing stock and optional expiry dates. Expired listings
are hidden from buyers, and stock is checked again when an order is confirmed.
Buyers can search listings by county (including their profile county) and
search produce by name/category. Order requests, messages, status changes,
reviews and issue reports create in-app notifications. Both order participants
can follow the status timeline; only buyers can review completed orders. Order
disputes are visible to the participants and authorized administrators.

Farmers are shown by first name and last initial on public listings by default.
They can opt into showing their full name. Contact details remain private from
public listings; order participants can see the names needed to manage an
order. County filters use the profile's approximate county and do not request
device GPS. The privacy page describes marketplace data use. Admin analytics
summarize orders, confirmed value, reviews, demand by county/produce, open
disputes and listings nearing expiry. Market prices are entered by
administrators, not supplied by an external market feed. The weather widget
uses the free Open-Meteo forecast service and sends approximate county
coordinates to that service.

Administrators can generate a database SQL backup and CSV reports from the
admin dashboard. Store downloaded backups in a private location outside the
public website folder.
