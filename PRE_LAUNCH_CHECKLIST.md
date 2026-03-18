# JoyNest Pre-Launch Checklist

## 1. Secrets and Environment

- Set `JOYNEST_APP_ENV=production`
- Set `JOYNEST_AUTO_MIGRATE=0`
- Set `JOYNEST_DB_HOST`, `JOYNEST_DB_PORT`, `JOYNEST_DB_NAME`, `JOYNEST_DB_USER`, and `JOYNEST_DB_PASS`
- Set `JOYNEST_SESSION_NAME` and `JOYNEST_SESSION_DOMAIN` for your live domain
- Set `JOYNEST_FORCE_SECURE_COOKIE=1`
- Set `JOYNEST_PAYMENT_CALLBACK_SECRET` to a long random secret
- Set `JOYNEST_AT_WEBHOOK_SECRET` to a long random secret
- Set `AFRICASTALKING_USERNAME` and `AFRICASTALKING_API_KEY` if SMS will be enabled

## 2. Database and Files

- Import [`database/house_renting.sql`](/C:/Users/alphonce/Desktop/Projects/HOUSE_RENTING_SYSTEM/database/house_renting.sql)
- Run `php database/run_runtime_migrations.php` once before first production start
- Confirm `uploads/` and any contract upload folders are writable by PHP
- Configure the web server so upload directories are not executable
- Remove any old local demo data you do not want in production

## 3. Web Server

- Serve the site only over HTTPS
- Point the document root to the project folder
- Configure PHP error display off at the server level too
- Log PHP and web server errors to files you can inspect after launch
- Restrict access to any admin-only paths at the app and server level where practical

## 4. Manual Smoke Test

- Register a new tenant account
- Register a landlord request and approve it from admin
- Log in as landlord and create a house
- View the house as tenant and submit a rental application
- Approve and reject applications from landlord and admin flows
- Upload a lease/contract and verify tenant management actions
- Send a support message and reply from admin
- Send a chat message between tenant and landlord
- Verify notifications update correctly
- If payments are live, test the callback with the `X-JOYNEST-WEBHOOK-SECRET` header
- If inbound SMS is live, test the webhook with the `X-JOYNEST-WEBHOOK-SECRET` header

## 5. Security Review Before DNS Cutover

- Change all admin passwords to strong unique passwords
- Confirm no real secrets remain hardcoded in repo files
- Confirm disabled utility files return `403`
- Confirm session cookies are `Secure` and `HttpOnly`
- Confirm forms that mutate data still submit successfully with CSRF enabled

## 6. Launch Day

- Back up the database before going live
- Deploy the final code
- Restart PHP/web services
- Run the smoke test on the live domain
- Watch PHP and web server logs for the first hour
- Keep one admin account and one tenant account ready for post-launch verification
