# JoyNest User Manual

## 1. Introduction

JoyNest is a house renting and tenancy management system designed for three main user groups:

- `Tenant`: searches for houses, sends rental applications, tracks approvals, manages payments, and submits maintenance requests.
- `Landlord`: lists houses, reviews tenant applications, uploads contracts, records rent payments, and manages active tenants.
- `Admin`: oversees the full platform, approves landlord requests, manages users, reviews applications, tracks payments, and monitors support and maintenance.

The system also includes shared tools such as notifications, messaging, support, reporting, map-based house discovery, profile management, security settings, and system billing.

## 2. Main User Roles

### 2.1 Guest User

A guest user can:

- Open the homepage
- View platform features
- Browse the live map
- Search visible house listings
- Open house preview pages
- Register an account
- Log in to the system

### 2.2 Tenant

A tenant can:

- Create and update an account
- Browse houses and save favorites
- Apply for a house or room
- Track application progress
- View signed lease details
- Send maintenance or problem reports
- View rent payment records
- Receive notifications
- Chat with landlords
- Contact support

### 2.3 Landlord

A landlord can:

- Register and request landlord approval
- Add full-house or per-room listings
- Upload house images
- Set house location on the map
- Review and approve or reject applications
- Upload contracts and lease dates
- Manage active tenants
- Record rent payments
- Review maintenance requests
- Use premium and system billing features
- Chat with tenants

### 2.4 Admin

An admin can:

- Review landlord verification requests
- Manage all users
- View all houses
- Manage all rental applications
- Track rent payments
- Track system billing
- Monitor support messages
- Review maintenance requests
- View reports and platform activity

## 3. Accessing the System

### 3.1 Login

To log in:

1. Open `login.php`
2. Enter email and password
3. Submit the login form

After login, users are redirected to `dashboard.php`.

### 3.2 Registration

To register:

1. Open `register.php`
2. Enter name, email, phone number, password, and role details
3. Choose the correct document type where required
4. Submit the form

Phone numbers are validated in Tanzania format and should start with `255`.

### 3.3 Logout

Users can log out from:

- the account dropdown in the top bar
- the sidebar `Logout` link

This ends the active session and returns the user to the home page.

## 4. Shared Navigation

Once logged in, JoyNest provides:

- `Dashboard`
- `Messages`
- `Profile`
- `Notifications`
- `Security Center`
- `Plans & Trial`
- `Reports`
- `Support`
- `Logout`

The sidebar menu changes depending on whether the user is a tenant, landlord, or admin.

## 5. Homepage and Discovery Features

### 5.1 Homepage

The homepage `index.php` provides:

- a search bar for house title, location, or price
- featured and premium house ordering
- listing previews with image, location, and price
- fast access to registration or dashboard
- summary counts for homes, landlords, bookings, and locations

### 5.2 Features Page

The features page highlights what JoyNest offers for:

- tenants
- landlords
- general platform usage

### 5.3 Live Map

The map page `map.php` allows users to:

- view houses on a live map
- filter by house status
- use current location
- search within a radius
- open house preview links from map popups

## 6. Tenant Manual

### 6.1 Tenant Dashboard

The tenant dashboard shows:

- total applications
- wishlist count
- unread alerts
- quick links to houses, wishlist, applications, payments, billing, and maintenance

### 6.2 Browse Houses

From `houses.php`, a tenant can:

- view available listings
- open house details
- compare locations and prices
- move to booking/application flow

### 6.3 Wishlist

From `wishlist.php`, a tenant can:

- save preferred houses
- revisit favorite listings quickly
- remove saved listings later

### 6.4 View House

From `view_house.php`, a tenant can:

- see house images
- view price, description, and location
- review house or room availability
- contact the landlord
- submit a rental application

### 6.5 Rental Applications

From `fetch_tenant_bookings.php`, a tenant can:

- view all rental applications
- see status such as pending, approved, rejected, cancelled, or completed
- view lease details if a contract has been uploaded
- read landlord response notes
- withdraw an application before lease activation

Displayed details include:

- application code
- house or room name
- location
- price
- lease dates
- landlord notes
- contract status

### 6.6 Maintenance Requests

If tenant management is enabled by the landlord and the contract is active, a tenant can:

1. Open `My Applications`
2. Choose `Request Maintenance`
3. Select request type
4. Set priority
5. Add subject and details
6. Optionally attach a file
7. Submit the request

Request types include:

- service
- problem
- other

Priority options include:

- low
- normal
- high
- urgent

### 6.7 Rent Payments

From `rent_payments.php`, a tenant can:

- view payment history
- see amount paid
- see balance amount
- see due dates
- review payment method and reference
- identify overdue records

`Balance amount` means the amount still unpaid after the recorded payment.

### 6.8 Messages

From `messages.php` and `chat.php`, a tenant can:

- see conversation list
- open a house-specific chat
- message landlords directly
- track unread conversations

### 6.9 Support

From `support.php`, a tenant can:

- send support tickets to admin
- include subject and message
- get help for bookings, listings, login issues, or general system problems

### 6.10 Notifications

From `notifications.php`, a tenant can:

- see application updates
- see payment updates
- see maintenance updates
- see messaging alerts
- open a notification and jump to the related page
- delete old notifications

### 6.11 Profile

From `profile.php` and `edit_profile.php`, a tenant can manage:

- name
- email
- phone number
- occupation
- document type
- document number
- emergency contact
- profile picture
- bio

## 7. Landlord Manual

### 7.1 Landlord Onboarding

A landlord first:

1. registers an account
2. submits landlord verification details
3. waits for admin approval

Only approved landlords can fully manage listings.

### 7.2 Landlord Dashboard

The landlord dashboard shows:

- total listings
- total rental applications
- pending requests
- quick access to listing creation, houses, applications, payments, billing, and maintenance

### 7.3 Add House

From `add_house.php`, a landlord can add:

- house title
- location
- rental type
- description
- duration type
- price
- latitude and longitude
- map pin
- room entries for per-room rentals
- multiple images

Supported rental types:

- `Full House`
- `Per Room`

Supported duration types:

- `Daily`
- `Monthly`
- `Yearly`

### 7.4 My Houses

From `my_houses.php`, a landlord can:

- view all owned houses
- open edit flow
- delete a house
- track listing readiness

### 7.5 Edit House

From `edit_house.php`, a landlord can update:

- title
- location
- description
- price
- rental duration
- room setup
- images
- property details

### 7.6 Rental Application Management

From `landlord_bookings.php`, a landlord can:

- view all applications per house
- filter by house
- approve or reject applications
- review tenant details
- review document information
- see occupation and contact details
- send response notes
- message the tenant directly

### 7.7 Lease Preparation and Contracts

From the rental application page, a landlord can:

1. open `Prepare Lease`
2. enter start date
3. enter end date
4. upload contract file
5. save the lease

Supported contract uploads include:

- PDF
- JPG
- JPEG
- PNG

### 7.8 Tenant Management

If the landlord enables tenant management, the system unlocks:

- active tenant controls
- tenant detail editing
- service request handling
- contract termination tools

This is useful after a lease is active and signed.

### 7.9 Rent Payments

From `rent_payments.php`, a landlord can:

- record payments manually
- select the application or lease
- see expected rent
- enter amount paid
- let balance auto-calculate
- set payment status
- choose payment method
- add payer phone number
- set due date and paid date
- add transaction reference and notes

Supported payment methods include:

- cash
- bank transfer
- M-Pesa
- Tigo Pesa
- Airtel Money
- other

### 7.10 Maintenance Management

From `maintenance_requests.php` and tenant management flows, a landlord can:

- review maintenance requests
- see priority and subject
- respond to tenants
- move requests through operational statuses

### 7.11 System Billing

From `system_billing.php`, a landlord can:

- review service catalog items
- manage plan and trial items
- pay for premium or featured services manually
- track verification and SMS bundle records

### 7.12 Messaging and Notifications

A landlord can:

- message tenants directly
- receive notifications for new applications
- receive payment updates
- receive maintenance request alerts

## 8. Admin Manual

### 8.1 Admin Dashboard

From `admin_panel.php`, the admin can monitor:

- pending landlord requests
- pending rental applications
- maintenance backlog
- total users
- total houses
- total applications
- collected rent
- outstanding balance
- support inbox count

### 8.2 Manage Landlord Requests

From `manage_landlord_requests.php`, admin can:

- review landlord verification submissions
- inspect uploaded proof documents
- approve or reject landlord onboarding

### 8.3 Manage Users

From `manage_users.php`, admin can:

- view all accounts
- review names, email, and roles
- manage account lifecycle
- remove unwanted or abusive accounts

### 8.4 Manage Houses

From `view_all_houses.php`, admin can:

- inspect all listings on the platform
- review status and ownership
- monitor listing growth and quality

### 8.5 Manage Rental Applications

From `manage_bookings.php`, admin can:

- review all system rental applications
- approve applications
- reject applications
- monitor tenancy flow across houses

### 8.6 Rent Payments

From `rent_payments.php`, admin can:

- view payment records across the system
- record or inspect rent status
- monitor paid and balance totals
- identify overdue payments

### 8.7 System Billing

From `system_billing.php`, admin can:

- manage platform service billing
- assign billing items to users
- record subscriptions
- activate premium and featured services
- manage verification payments
- review system billing history

### 8.8 Maintenance Oversight

From `maintenance_requests.php`, admin can:

- see platform-wide maintenance issues
- track progress and unresolved requests

### 8.9 Support Administration

From `support_admin.php`, admin can:

- read support messages
- respond to users
- keep support operations organized

### 8.10 Reports

From `reports.php`, admin can:

- see applications summary
- see approved and closed counts
- track rent collected
- track outstanding balances
- view maintenance workload
- inspect recent applications, payments, and maintenance entries

## 9. Profile and Account Management

### 9.1 Profile Information

Users can store:

- profile photo
- personal bio
- occupation
- document type and number
- emergency contact details

Landlords can also store payment receiver information such as:

- payment account name
- M-Pesa number
- Tigo Pesa number
- Airtel Money number
- bank name
- bank account name
- bank account number

### 9.2 Document Type Handling

The system validates document type separately from the document number.

Examples include:

- NIDA
- Passport
- Driving License
- Voter ID
- Other Document

### 9.3 Phone Number Handling

Phone numbers are normalized to Tanzania format and should begin with:

- `255`

## 10. Notifications

JoyNest notifications can be triggered by:

- rental applications
- application approvals or rejections
- booking changes
- lease events
- maintenance requests
- chat messages
- support events
- payment updates
- admin notices

Opening a notification marks it as read and redirects the user to the relevant page.

## 11. Messaging

The messaging system allows:

- tenant-to-landlord communication
- house-linked chat context
- unread message count tracking
- conversation grouping by house and partner

## 12. Support System

The support system allows users to:

- send internal support requests to admin
- describe issues clearly
- request help with system or tenancy workflows

Admins can then review and respond through the admin support area.

## 13. Payments and Billing

JoyNest separates two types of financial records:

### 13.1 Rent Payments

Used for:

- tenant rent
- balances
- due dates
- overdue tracking
- landlord or admin recording

### 13.2 System Billing

Used for:

- subscription plans
- featured listings
- premium listings
- account verification
- SMS bundles
- other platform service charges

## 14. Reports

The report system currently focuses on:

- applications
- active approvals
- closed or rejected applications
- rent collected
- outstanding rent
- maintenance requests

Reports are available to:

- landlords
- admins

## 15. Security Features

Current system security includes:

- password hashing
- role-based access checks
- CSRF protection on protected form flows
- secured session handling
- login lockout and rate-limiting logic
- support for secure cookies in production
- notification-based operational awareness

The Security Center page also reminds users about:

- login hygiene
- password rotation
- account protection
- trial status

## 16. Language Support

The system supports multiple languages from the sidebar language switcher, including:

- English
- Kiswahili
- Spanish
- Korean
- Chinese

## 17. Typical Workflows

### 17.1 Tenant Rental Workflow

1. Register account
2. Log in
3. Browse houses
4. Open a house
5. Submit a rental application
6. Wait for landlord or admin review
7. Receive notification
8. Review lease if approved
9. Pay rent
10. Request maintenance if needed

### 17.2 Landlord Listing Workflow

1. Register landlord account
2. Wait for approval
3. Add house
4. Upload images and map location
5. Receive tenant applications
6. Approve or reject applicants
7. Upload lease contract
8. Record payments
9. Manage active tenants

### 17.3 Admin Oversight Workflow

1. Review landlord requests
2. Monitor users and houses
3. Watch application flow
4. Review payment records
5. Monitor maintenance and support
6. Use reports for operational insight

## 18. Troubleshooting Guide

### 18.1 Cannot Log In

Check:

- correct email and password
- active internet or network connection
- whether the session expired

### 18.2 Profile or Other Page Fails

Check:

- database is running
- Apache is running
- the user has permission for that page
- schema migrations have been applied

### 18.3 Notifications Do Not Redirect

Check:

- that the notification exists
- that the user is logged in
- that the related target record still exists

### 18.4 Payment Balance Looks Wrong

Remember:

- `Amount paid` = money received now
- `Balance amount` = amount still remaining

### 18.5 Remote Tester Cannot Open the System

Check:

- ngrok is still running
- Apache is still running
- the PC hosting the system is still on
- the public tunnel link has not expired

## 19. Best Practices for Daily Use

- Keep user phone numbers in `255` format
- Use the correct document type for identity records
- Upload clear house images
- Approve or reject applications promptly
- Record payments immediately after receiving them
- Use tenant management only for active tenants
- Respond to maintenance and support issues quickly
- Review notifications daily
- Change default admin passwords before production use

## 20. Conclusion

JoyNest is designed to support the full rental lifecycle:

- discovery
- listing management
- rental applications
- approvals
- contracts
- tenant management
- payments
- maintenance
- support
- reporting

It is best used when each role works within its own workflow while admin maintains overall platform quality and safety.
