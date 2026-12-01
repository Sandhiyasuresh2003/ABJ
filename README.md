<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Public website settings

Admins can update the homepage map location from Back Office → About Us. Enter an address, coordinates, or a full Google Maps URL; the saved value is used to render the public map.

## Request email notifications

Leave and permission request notifications are sent to the selected employee's `employees.email` address when a request is created and when its status changes to Approved or Rejected. Configure a real mail transport in `.env` (for example `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_FROM_ADDRESS`) to deliver messages. With `MAIL_MAILER=log`, Laravel writes the messages to the application log instead of delivering them.

Callback form submissions are emailed to `REQUEST_MD_EMAIL` (default: `kavimdu3784@gmail.com`). Leave and permission requests also send a separate approval email there. Employee emails contain no approval actions. The leave and permission approval email contains signed Approve and Reject links valid for seven days; opening a link shows a confirmation page, and submitting it updates the table and emails the employee. A completed request cannot be changed by replaying these links. If the final notification fails, the decision is rolled back so the MD can retry. An MD login is not required; keep these approval links private. If the MD has a user account with the configured email, it is recorded in `reviewed_by`; otherwise this remains null and `reviewed_at` records the decision time.

Set `APP_URL` to the application's externally reachable URL so the MD can open email links from another device. `http://localhost` only works on the machine running the app. After editing `.env`, run `php artisan config:clear`. Gmail SMTP authentication must succeed before either notification can be delivered.

## Password recovery

Password recovery does not send email. A signed-in administrator can open **Recovery codes** in the sidebar, select the account, and generate a one-time recovery code. Share the code with the account owner through a trusted channel; it is displayed only once, stored hashed, expires after 30 days, and is invalidated when used or replaced. The account owner enters their email and recovery code on the Forgot password page, then sets and confirms a new password. The verification session expires after 10 minutes.

Run `php artisan migrate` after deploying to create the recovery-code table.

## Team Leader lead workflow

Assign an employee account the **Team Leader** role from Employees. Team Leaders can view every lead and update lead details and status. An employee can send a scheduled site visit request to a Team Leader; only that assigned Team Leader can mark it Success or Failed. Successful visits are also added to completed site visit history.

Employees can use **TL updates** beside My assigned leads to review Team Leader changes and visit results, with the newest change first and new values highlighted. Leads changed by a Team Leader and leads with a Success or Failed visit result are prioritized at the top of the employee’s lead list.

Run `php artisan migrate` after deploying to create or update the site visit task table.

## Booking workflow

Admins, Owners, and Team Leaders can open **Bookings**, enter a lead phone number, and record its booking date. The lead’s assigned employee is shown automatically; a lead can only be booked once. Employees can view only their own bookings for the current month from **My bookings**.
