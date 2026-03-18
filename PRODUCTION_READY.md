# JoyNest Production Readiness

## 1. Environment

- Set `JOYNEST_APP_ENV=production`
- Set `JOYNEST_AUTO_MIGRATE=0`
- Supply database credentials through environment variables
- Serve the app over HTTPS so secure cookies stay enabled

## 2. Database

- Import [`database/house_renting.sql`](/C:/Users/alphonce/Desktop/Projects/HOUSE_RENTING_SYSTEM/database/house_renting.sql)
- Run `php database/run_runtime_migrations.php` once before first production start
- Do not rely on page-load schema changes in production

## 3. Security

- Use strong admin, landlord, and tenant passwords
- Keep `display_errors` off in production
- Ensure upload folders are writable but not executable
- Back up the database and uploaded files regularly

## 4. Verification

- Test login, registration, and password reset
- Test tenant rental application flow
- Test landlord approval, lease upload, and tenant management
- Test admin approval and reporting flows
- Test manual rent payment and system billing flows

## 5. Deployment

- Point Apache/Nginx document root to the project folder
- Configure environment variables in Apache virtual host or server config
- Enable HTTPS and secure session cookies
- Monitor PHP and web server logs after launch
