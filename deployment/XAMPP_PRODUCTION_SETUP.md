# JoyNest XAMPP Production Setup

## 1. Database

1. Create a production database in MariaDB/MySQL.
2. Import [`database/house_renting.sql`](/C:/Users/alphonce/Desktop/Projects/HOUSE_RENTING_SYSTEM/database/house_renting.sql).
3. Create a dedicated DB user for JoyNest.
4. Grant that user only the permissions JoyNest needs on the production database.

## 2. Apache Virtual Host

1. Open your XAMPP Apache vhost config file.
   Usually: `C:\xampp\apache\conf\extra\httpd-vhosts.conf`
2. Copy the contents of [deployment/apache-joynest-vhost.example.conf](/C:/Users/alphonce/Desktop/Projects/HOUSE_RENTING_SYSTEM/deployment/apache-joynest-vhost.example.conf).
3. Replace:
   - `joynest.example.com`
   - `www.joynest.example.com`
   - database credentials
   - webhook secrets
   - SMS credentials if you use them
4. Make sure the `DocumentRoot` matches your real project path on the server.

## 3. Apache Main Config Checks

1. Open `C:\xampp\apache\conf\httpd.conf`.
2. Confirm these modules are enabled:
   - `rewrite_module`
   - `ssl_module` if you will run HTTPS on Apache directly
   - `headers_module`
3. Confirm `Include conf/extra/httpd-vhosts.conf` is enabled.

## 4. Hosts File For Local Domain Testing

If you are testing on the same Windows machine before public DNS is ready:

1. Open `C:\Windows\System32\drivers\etc\hosts` as Administrator.
2. Add a line like:
   `127.0.0.1 joynest.example.com www.joynest.example.com`

## 5. HTTPS

You should run JoyNest behind HTTPS in production.

Options:
- Use a reverse proxy like Nginx, Caddy, or Cloudflare Tunnel in front of Apache.
- Or configure Apache SSL with your certificate in `httpd-ssl.conf`.

If HTTPS is enabled, keep:
- `JOYNEST_APP_ENV=production`
- `JOYNEST_FORCE_SECURE_COOKIE=1`

## 6. Writable Folders

Make sure Apache/PHP can write to:
- `uploads/`
- any contract upload directory used by the app

Also make sure uploaded folders are not executable.

## 7. One-Time Migration

Run this once after environment variables are configured:

```powershell
C:\xampp\php\php.exe C:\Users\alphonce\Desktop\Projects\HOUSE_RENTING_SYSTEM\database\run_runtime_migrations.php
```

## 8. Restart Services

After config changes:

1. Restart Apache
2. Restart MySQL/MariaDB if database users or privileges changed

## 9. Smoke Test

Use [PRE_LAUNCH_CHECKLIST.md](/C:/Users/alphonce/Desktop/Projects/HOUSE_RENTING_SYSTEM/PRE_LAUNCH_CHECKLIST.md) and verify:
- login
- registration
- landlord approval
- house creation
- booking flow
- support flow
- chat
- webhook secret-protected callbacks

## 10. Important Note

JoyNest does not automatically read `.env` files in PHP.
The values in [deployment/joynest-production.env.template](/C:/Users/alphonce/Desktop/Projects/HOUSE_RENTING_SYSTEM/deployment/joynest-production.env.template) are for reference and for copying into Apache `SetEnv` directives or your server environment manager.
