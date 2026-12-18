<?php

declare(strict_types=1);

/**
 * Routes. $router is provided by App::handle().
 * POST routes get the 'csrf' middleware automatically. More specific routes come first.
 *
 * @var App\Core\Router $router
 */

use App\Controllers\Admin\BookingsController;
use App\Controllers\Admin\CodesController;
use App\Controllers\Admin\PagesController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\EmailsController;
use App\Controllers\Admin\EmailTemplatesController;
use App\Controllers\Admin\SiteTextsController;
use App\Controllers\Admin\EventsController;
use App\Controllers\Admin\FormController;
use App\Controllers\Admin\PrivacyController;
use App\Controllers\Admin\ReportsController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\UpdatesController;
use App\Controllers\Admin\UsersController;
use App\Controllers\Public\AccountController;
use App\Controllers\Public\AuthController;
use App\Controllers\Public\BookingController;
use App\Controllers\Public\EventController;
use App\Controllers\Public\HomeController;
use App\Controllers\Public\InstallController;
use App\Controllers\Public\MediaController;
use App\Controllers\Public\PageController;
use App\Controllers\Public\PaymentController;
use App\Controllers\Public\SheetFeedController;
use App\Controllers\Public\TicketController;

$router->get('/install', [InstallController::class, 'show']);
$router->post('/install', [InstallController::class, 'store']);

// Public site
$router->get('/', [HomeController::class, 'index']);
$router->get('/e/{slug}', [EventController::class, 'show']);
$router->get('/e/{slug}/book', [BookingController::class, 'show']);
$router->post('/e/{slug}/book/quote', [BookingController::class, 'quote']);
$router->post('/e/{slug}/book', [BookingController::class, 'submit']);
$router->get('/bookings/{ref}', [BookingController::class, 'result']);
$router->get('/bookings/{ref}/status', [PaymentController::class, 'status']);
$router->post('/bookings/{ref}/pay', [PaymentController::class, 'pay']);
$router->get('/bookings/{ref}/pdf', [TicketController::class, 'confirmation']);
$router->get('/t/{code}', [TicketController::class, 'show']);
$router->get('/t/{code}/pdf', [TicketController::class, 'pdf']);

// Viva Smart Checkout: return pages and the webhook (no CSRF: Viva calls it, and it trusts nothing it is sent)
$router->get('/payments/viva/success', [PaymentController::class, 'success']);
$router->get('/payments/viva/failure', [PaymentController::class, 'failure']);
$router->get('/payments/viva/webhook', [PaymentController::class, 'webhookKey']);
$router->add('POST', '/payments/viva/webhook', [PaymentController::class, 'webhook']);
// Google Sheet mirror of an event's bookings (docs/GOOGLE_SHEET.md): the secret token is the credential
$router->get('/sheet/{token}', [SheetFeedController::class, 'show']);
$router->get('/e/{slug}/calendar.ics', [EventController::class, 'calendar']);
$router->get('/media/events/{slug}/{file}', [MediaController::class, 'event']);
$router->get('/terms', [PageController::class, 'terms']);
$router->get('/privacy', [PageController::class, 'privacy']);
$router->get('/p/{slug}', [PageController::class, 'show']);
$router->get('/sitemap.xml', [PageController::class, 'sitemap']);
$router->get('/robots.txt', [PageController::class, 'robots']);

// Accounts
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);
$router->get('/register', [AuthController::class, 'showRegister'], ['guest']);
$router->post('/register', [AuthController::class, 'register'], ['guest']);
$router->get('/verify-email/{token}', [AuthController::class, 'verifyEmail']);
$router->get('/forgot-password', [AuthController::class, 'showForgot'], ['guest']);
$router->post('/forgot-password', [AuthController::class, 'forgot'], ['guest']);
$router->get('/reset-password/{token}', [AuthController::class, 'showReset']);
$router->post('/reset-password/{token}', [AuthController::class, 'reset']);
$router->get('/auth/google', [AuthController::class, 'googleStart']);
$router->get('/auth/google/callback', [AuthController::class, 'googleCallback']);
$router->get('/account', [AccountController::class, 'show'], ['auth']);
$router->post('/account/profile', [AccountController::class, 'updateProfile'], ['auth']);
$router->post('/account/password', [AccountController::class, 'updatePassword'], ['auth']);
$router->post('/account/verify', [AuthController::class, 'resendVerification'], ['auth']);
$router->get('/account/data', [AccountController::class, 'data'], ['auth']);
$router->post('/account/delete', [AccountController::class, 'delete'], ['auth']);

// Administration
$router->get('/admin', [DashboardController::class, 'index'], ['auth', 'role:checkin']);
$router->get('/admin/bookings', [BookingsController::class, 'index'], ['auth', 'role:staff']);
$router->get('/admin/bookings/export', [BookingsController::class, 'export'], ['auth', 'role:staff']);
$router->get('/admin/bookings/bulk', [BookingsController::class, 'bulkConfirm'], ['auth', 'role:staff']);
$router->post('/admin/bookings/bulk', [BookingsController::class, 'bulk'], ['auth', 'role:staff']);
$router->post('/admin/bookings/columns', [BookingsController::class, 'saveColumns'], ['auth', 'role:staff']);
$router->post('/admin/bookings/views', [BookingsController::class, 'saveView'], ['auth', 'role:staff']);
$router->post('/admin/bookings/views/{id}/delete', [BookingsController::class, 'deleteView'], ['auth', 'role:staff']);
$router->get('/admin/bookings/{id}/panel', [BookingsController::class, 'panel'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/balance', [BookingsController::class, 'markBalancePaid'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/payments', [BookingsController::class, 'recordPayment'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/cancel', [BookingsController::class, 'cancel'], ['auth', 'role:admin']);
$router->post('/admin/bookings/{id}/status', [BookingsController::class, 'status'], ['auth', 'role:admin']);
$router->post('/admin/bookings/{id}/tags', [BookingsController::class, 'tags'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/notes', [BookingsController::class, 'note'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/answers', [BookingsController::class, 'answers'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/email', [BookingsController::class, 'email'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/attendees/{attendee}/reveal', [BookingsController::class, 'reveal'], ['auth', 'role:admin']);
$router->post('/admin/bookings/{id}/attendees/{attendee}', [BookingsController::class, 'attendee'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/tickets/issue', [BookingsController::class, 'issueTickets'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/tickets/{ticket}/reissue', [BookingsController::class, 'reissueTicket'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/tickets/{ticket}/rename', [BookingsController::class, 'renameTicket'], ['auth', 'role:staff']);
$router->post('/admin/bookings/{id}/tickets/{ticket}/void', [BookingsController::class, 'voidTicket'], ['auth', 'role:admin']);
$router->get('/admin/reports/codes', [ReportsController::class, 'codes'], ['auth', 'role:staff']);
$router->get('/admin/events/{slug}/bookings', [BookingsController::class, 'forEvent'], ['auth', 'role:staff']);
$router->get('/admin/events/{slug}/dashboard', [ReportsController::class, 'event'], ['auth', 'role:staff']);
$router->get('/admin/events', [EventsController::class, 'index'], ['auth', 'role:admin']);
$router->get('/admin/events/new', [EventsController::class, 'create'], ['auth', 'role:admin']);
$router->post('/admin/events', [EventsController::class, 'store'], ['auth', 'role:admin']);
$router->get('/admin/events/{slug}', [EventsController::class, 'edit'], ['auth', 'role:admin']);
$router->get('/admin/events/{slug}/form', [FormController::class, 'edit'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/form', [FormController::class, 'save'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/form/preview', [FormController::class, 'preview'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/form/quote', [FormController::class, 'quote'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/images/upload', [EventsController::class, 'upload'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/images/delete', [EventsController::class, 'deleteImage'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/images', [EventsController::class, 'saveImages'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/delete', [EventsController::class, 'destroy'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/sheet', [EventsController::class, 'sheet'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/duplicate', [EventsController::class, 'duplicate'], ['auth', 'role:admin']);
$router->post('/admin/events/{slug}/{tab}', [EventsController::class, 'update'], ['auth', 'role:admin']);
$router->get('/admin/codes', [CodesController::class, 'index'], ['auth', 'role:admin']);
$router->post('/admin/codes', [CodesController::class, 'store'], ['auth', 'role:admin']);
$router->post('/admin/codes/{id}/delete', [CodesController::class, 'destroy'], ['auth', 'role:admin']);
$router->post('/admin/codes/{id}', [CodesController::class, 'update'], ['auth', 'role:admin']);
$router->get('/admin/pages', [PagesController::class, 'index'], ['auth', 'role:admin']);
$router->get('/admin/pages/new', [PagesController::class, 'create'], ['auth', 'role:admin']);
$router->post('/admin/pages', [PagesController::class, 'store'], ['auth', 'role:admin']);
$router->get('/admin/pages/{slug}', [PagesController::class, 'edit'], ['auth', 'role:admin']);
$router->post('/admin/pages/{slug}/delete', [PagesController::class, 'destroy'], ['auth', 'role:admin']);
$router->post('/admin/pages/{slug}', [PagesController::class, 'update'], ['auth', 'role:admin']);
$router->get('/admin/users', [UsersController::class, 'index'], ['auth', 'role:admin']);
$router->post('/admin/users', [UsersController::class, 'store'], ['auth', 'role:admin']);
$router->get('/admin/users/{id}', [UsersController::class, 'show'], ['auth', 'role:admin']);
$router->post('/admin/users/{id}', [UsersController::class, 'update'], ['auth', 'role:admin']);
$router->post('/admin/users/{id}/status', [UsersController::class, 'status'], ['auth', 'role:admin']);
$router->post('/admin/users/{id}/password-link', [UsersController::class, 'sendLink'], ['auth', 'role:admin']);
$router->get('/admin/settings', [SettingsController::class, 'index'], ['auth', 'role:admin']);
$router->get('/admin/emails/{id}/preview', [EmailsController::class, 'preview'], ['auth', 'role:staff']);
$router->post('/admin/settings/email/test', [SettingsController::class, 'testEmail'], ['auth', 'role:admin']);
$router->post('/admin/settings/payments/test', [SettingsController::class, 'testViva'], ['auth', 'role:admin']);
$router->post('/admin/settings/updates/check', [UpdatesController::class, 'check'], ['auth', 'role:admin']);
$router->post('/admin/settings/updates/apply', [UpdatesController::class, 'apply'], ['auth', 'role:superadmin']);
$router->post('/admin/settings/updates/channel', [UpdatesController::class, 'channel'], ['auth', 'role:superadmin']);
$router->post('/admin/settings/updates/restore', [UpdatesController::class, 'restore'], ['auth', 'role:superadmin']);
$router->get('/admin/privacy/export', [PrivacyController::class, 'export'], ['auth', 'role:admin']);
$router->post('/admin/privacy/erase', [PrivacyController::class, 'erase'], ['auth', 'role:admin']);
$router->get('/admin/settings/emails/{template}', [EmailTemplatesController::class, 'edit'], ['auth', 'role:admin']);
$router->get('/admin/settings/emails/{template}/preview', [EmailTemplatesController::class, 'preview'], ['auth', 'role:admin']);
$router->post('/admin/settings/emails/{template}', [EmailTemplatesController::class, 'update'], ['auth', 'role:admin']);
$router->get('/admin/settings/texts/{group}', [SiteTextsController::class, 'edit'], ['auth', 'role:admin']);
$router->post('/admin/settings/texts/{group}', [SiteTextsController::class, 'update'], ['auth', 'role:admin']);
$router->post('/admin/settings/{tab}', [SettingsController::class, 'update'], ['auth', 'role:admin']);
