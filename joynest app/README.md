# JoyNest App

Cross-platform starter app for Android and iPhone built with Expo React Native.

## What is included

- Login with the new PHP mobile API
- House browsing
- Tenant bookings view
- Profile summary
- One codebase for Android and iPhone

## Before running

1. Install Node.js
2. In this folder run `npm install`
3. Update the API base URL in `src/config.ts`

Important:
- If you test on a real phone, do not use `127.0.0.1`
- Use your computer's local IP, for example `http://192.168.1.50/HOUSE_RENTING_SYSTEM/api/v1`

## Commands

- `npm start`
- `npm run android`
- `npm run ios`

## Current API endpoints

- `POST /login.php`
- `POST /logout.php`
- `GET /me.php`
- `GET /houses.php`
- `GET /bookings.php`
- `POST /bookings.php`

## Next recommended steps

- Add persistent secure token storage
- Add landlord mobile screens
- Add push notifications
- Add chat and notifications pages
- Add contract upload/download flows
