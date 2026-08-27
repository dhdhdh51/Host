<?php

declare(strict_types=1);

/**
 * Route table.
 *
 * Middleware aliases: guest, auth, customer, admin, superadmin,
 * permission:<name>. They run before the controller, so authorisation is never
 * left to the action body alone.
 *
 * @var App\Core\Router $router
 */

use App\Controllers\Admin;
use App\Controllers\Auth;
use App\Controllers\Client;
use App\Controllers\PublicSite;
use App\Controllers\Webhook;

// ---------------------------------------------------------------------------
// Public website
// ---------------------------------------------------------------------------
$router->get('/', [PublicSite\HomeController::class, 'index']);
$router->get('/hosting', [PublicSite\PlanController::class, 'index']);
$router->get('/hosting/{slug}', [PublicSite\PlanController::class, 'show']);
$router->get('/features', [PublicSite\PageController::class, 'features']);
$router->get('/about', [PublicSite\PageController::class, 'about']);
$router->get('/contact', [PublicSite\PageController::class, 'contact']);
$router->post('/contact', [PublicSite\PageController::class, 'submitContact']);
$router->get('/terms', [PublicSite\PageController::class, 'terms']);
$router->get('/privacy', [PublicSite\PageController::class, 'privacy']);
$router->get('/refund-policy', [PublicSite\PageController::class, 'refund']);

// ---------------------------------------------------------------------------
// Authentication
// ---------------------------------------------------------------------------
$router->get('/login', [Auth\LoginController::class, 'show'], ['guest']);
$router->post('/login', [Auth\LoginController::class, 'login'], ['guest']);
$router->post('/logout', [Auth\LoginController::class, 'logout'], ['auth']);
$router->get('/register', [Auth\RegisterController::class, 'show'], ['guest']);
$router->post('/register', [Auth\RegisterController::class, 'register'], ['guest']);
$router->get('/verify-email', [Auth\VerifyController::class, 'verify']);
$router->get('/forgot-password', [Auth\PasswordController::class, 'showRequest'], ['guest']);
$router->post('/forgot-password', [Auth\PasswordController::class, 'sendLink'], ['guest']);
$router->get('/reset-password', [Auth\PasswordController::class, 'showReset'], ['guest']);
$router->post('/reset-password', [Auth\PasswordController::class, 'reset'], ['guest']);

// ---------------------------------------------------------------------------
// Cart and checkout (cart works for guests; checkout requires an account)
// ---------------------------------------------------------------------------
$router->get('/cart', [PublicSite\CartController::class, 'show']);
$router->post('/cart/add', [PublicSite\CartController::class, 'add']);
$router->post('/cart/remove', [PublicSite\CartController::class, 'remove']);
$router->post('/cart/cycle', [PublicSite\CartController::class, 'updateCycle']);
$router->post('/cart/coupon', [PublicSite\CartController::class, 'applyCoupon']);
$router->post('/cart/coupon/remove', [PublicSite\CartController::class, 'removeCoupon']);
$router->post('/cart/clear', [PublicSite\CartController::class, 'clear']);
$router->get('/checkout', [Client\CheckoutController::class, 'show'], ['auth', 'customer']);
$router->post('/checkout', [Client\CheckoutController::class, 'place'], ['auth', 'customer']);

// ---------------------------------------------------------------------------
// Customer panel
// ---------------------------------------------------------------------------
$router->group('/client', ['auth'], function ($router): void {
    // Verification screens must stay reachable before the customer gate passes.
    $router->get('/verify-email', [Client\VerificationController::class, 'show']);
    $router->post('/verify-email/resend', [Client\VerificationController::class, 'resend']);

    $router->get('', [Client\DashboardController::class, 'index'], ['customer']);
    $router->get('/services', [Client\ServiceController::class, 'index'], ['customer']);
    $router->get('/services/{id}', [Client\ServiceController::class, 'show'], ['customer']);
    $router->post('/services/{id}/password', [Client\ServiceController::class, 'revealPassword'], ['customer']);
    $router->post('/services/{id}/auto-renew', [Client\ServiceController::class, 'toggleAutoRenew'], ['customer']);
    $router->post('/services/{id}/cancel', [Client\ServiceController::class, 'requestCancellation'], ['customer']);

    $router->get('/orders', [Client\OrderController::class, 'index'], ['customer']);
    $router->get('/orders/{id}', [Client\OrderController::class, 'show'], ['customer']);

    $router->get('/invoices', [Client\InvoiceController::class, 'index'], ['customer']);
    $router->get('/invoices/{id}', [Client\InvoiceController::class, 'show'], ['customer']);
    $router->get('/invoices/{id}/pdf', [Client\InvoiceController::class, 'pdf'], ['customer']);
    $router->post('/invoices/{id}/pay', [Client\InvoiceController::class, 'pay'], ['customer']);
    $router->get('/invoices/{id}/return/{gateway}', [Client\InvoiceController::class, 'gatewayReturn'], ['customer']);
    $router->post('/invoices/{id}/return/{gateway}', [Client\InvoiceController::class, 'gatewayReturn'], ['customer']);
    $router->post('/invoices/{id}/report-transfer', [Client\InvoiceController::class, 'reportTransfer'], ['customer']);

    $router->get('/domains', [Client\DomainController::class, 'index'], ['customer']);
    $router->post('/domains/{id}/nameservers', [Client\DomainController::class, 'updateNameservers'], ['customer']);

    $router->get('/tickets', [Client\TicketController::class, 'index'], ['customer']);
    $router->get('/tickets/new', [Client\TicketController::class, 'create'], ['customer']);
    $router->post('/tickets', [Client\TicketController::class, 'store'], ['customer']);
    $router->get('/tickets/{id}', [Client\TicketController::class, 'show'], ['customer']);
    $router->post('/tickets/{id}/reply', [Client\TicketController::class, 'reply'], ['customer']);
    $router->post('/tickets/{id}/close', [Client\TicketController::class, 'close'], ['customer']);
    $router->get('/tickets/attachment/{id}', [Client\TicketController::class, 'attachment'], ['customer']);

    $router->get('/profile', [Client\ProfileController::class, 'show'], ['customer']);
    $router->post('/profile', [Client\ProfileController::class, 'update'], ['customer']);
    $router->post('/profile/password', [Client\ProfileController::class, 'changePassword'], ['customer']);

    $router->get('/notifications', [Client\NotificationController::class, 'index'], ['customer']);
    $router->post('/notifications/{id}/read', [Client\NotificationController::class, 'markRead'], ['customer']);
    $router->post('/notifications/read-all', [Client\NotificationController::class, 'markAllRead'], ['customer']);
});

// ---------------------------------------------------------------------------
// Gateway webhooks (no session, no CSRF - authenticated by signature)
// ---------------------------------------------------------------------------
$router->post('/webhook/{gateway}', [Webhook\WebhookController::class, 'handle']);
$router->get('/webhook/{gateway}', [Webhook\WebhookController::class, 'ping']);

// ---------------------------------------------------------------------------
// HTTP cron fallback for hosts without shell cron
// ---------------------------------------------------------------------------
$router->get('/cron/run', [Webhook\CronController::class, 'run']);

// ---------------------------------------------------------------------------
// Admin panel
// ---------------------------------------------------------------------------
$router->group('/admin', ['auth', 'admin'], function ($router): void {
    $router->get('', [Admin\DashboardController::class, 'index']);

    // Customers ------------------------------------------------------------
    $router->get('/customers', [Admin\CustomerController::class, 'index'], ['permission:customers.view']);
    $router->get('/customers/create', [Admin\CustomerController::class, 'create'], ['permission:customers.edit']);
    $router->post('/customers', [Admin\CustomerController::class, 'store'], ['permission:customers.edit']);
    $router->get('/customers/{id}', [Admin\CustomerController::class, 'show'], ['permission:customers.view']);
    $router->post('/customers/{id}', [Admin\CustomerController::class, 'update'], ['permission:customers.edit']);
    $router->post('/customers/{id}/status', [Admin\CustomerController::class, 'setStatus'], ['permission:customers.edit']);
    $router->post('/customers/{id}/password', [Admin\CustomerController::class, 'resetPassword'], ['permission:customers.edit']);

    // Staff and roles -------------------------------------------------------
    $router->get('/staff', [Admin\StaffController::class, 'index'], ['superadmin']);
    $router->post('/staff', [Admin\StaffController::class, 'store'], ['superadmin']);
    $router->post('/staff/{id}', [Admin\StaffController::class, 'update'], ['superadmin']);
    $router->get('/roles/{id}', [Admin\StaffController::class, 'editRole'], ['superadmin']);
    $router->post('/roles/{id}', [Admin\StaffController::class, 'updateRole'], ['superadmin']);

    // Catalogue -------------------------------------------------------------
    $router->get('/products', [Admin\ProductController::class, 'index'], ['permission:products.view']);
    $router->get('/products/create', [Admin\ProductController::class, 'create'], ['permission:products.manage']);
    $router->post('/products', [Admin\ProductController::class, 'store'], ['permission:products.manage']);
    $router->get('/products/{id}', [Admin\ProductController::class, 'edit'], ['permission:products.view']);
    $router->post('/products/{id}', [Admin\ProductController::class, 'update'], ['permission:products.manage']);
    $router->post('/products/{id}/delete', [Admin\ProductController::class, 'destroy'], ['permission:products.manage']);
    $router->get('/categories', [Admin\ProductController::class, 'categories'], ['permission:products.view']);
    $router->post('/categories', [Admin\ProductController::class, 'saveCategory'], ['permission:products.manage']);
    $router->post('/categories/{id}/delete', [Admin\ProductController::class, 'deleteCategory'], ['permission:products.manage']);

    // Servers ---------------------------------------------------------------
    $router->get('/servers', [Admin\ServerController::class, 'index'], ['permission:servers.view']);
    $router->get('/servers/create', [Admin\ServerController::class, 'create'], ['permission:servers.manage']);
    $router->post('/servers', [Admin\ServerController::class, 'store'], ['permission:servers.manage']);
    $router->get('/servers/{id}', [Admin\ServerController::class, 'edit'], ['permission:servers.view']);
    $router->post('/servers/{id}', [Admin\ServerController::class, 'update'], ['permission:servers.manage']);
    $router->post('/servers/{id}/test', [Admin\ServerController::class, 'test'], ['permission:servers.manage']);
    $router->post('/servers/{id}/packages', [Admin\ServerController::class, 'packages'], ['permission:servers.manage']);
    $router->post('/servers/{id}/delete', [Admin\ServerController::class, 'destroy'], ['permission:servers.manage']);

    // Orders ----------------------------------------------------------------
    $router->get('/orders', [Admin\OrderController::class, 'index'], ['permission:orders.view']);
    $router->get('/orders/{id}', [Admin\OrderController::class, 'show'], ['permission:orders.view']);
    $router->post('/orders/{id}/status', [Admin\OrderController::class, 'setStatus'], ['permission:orders.manage']);
    $router->post('/orders/{id}/cancel', [Admin\OrderController::class, 'cancel'], ['permission:orders.manage']);
    $router->post('/orders/{id}/provision', [Admin\OrderController::class, 'provision'], ['permission:orders.manage']);
    $router->post('/orders/{id}/notes', [Admin\OrderController::class, 'saveNotes'], ['permission:orders.manage']);

    // Invoices --------------------------------------------------------------
    $router->get('/invoices', [Admin\InvoiceController::class, 'index'], ['permission:invoices.view']);
    $router->get('/invoices/create', [Admin\InvoiceController::class, 'create'], ['permission:invoices.manage']);
    $router->post('/invoices', [Admin\InvoiceController::class, 'store'], ['permission:invoices.manage']);
    $router->get('/invoices/{id}', [Admin\InvoiceController::class, 'show'], ['permission:invoices.view']);
    $router->get('/invoices/{id}/pdf', [Admin\InvoiceController::class, 'pdf'], ['permission:invoices.view']);
    $router->post('/invoices/{id}/payment', [Admin\InvoiceController::class, 'recordPayment'], ['permission:payments.manage']);
    $router->post('/invoices/{id}/cancel', [Admin\InvoiceController::class, 'cancel'], ['permission:invoices.manage']);
    $router->post('/invoices/{id}/reopen', [Admin\InvoiceController::class, 'reopen'], ['permission:invoices.manage']);
    $router->post('/invoices/{id}/remind', [Admin\InvoiceController::class, 'sendReminder'], ['permission:invoices.manage']);

    // Payments --------------------------------------------------------------
    $router->get('/payments', [Admin\PaymentController::class, 'index'], ['permission:payments.view']);
    $router->get('/payments/{id}', [Admin\PaymentController::class, 'show'], ['permission:payments.view']);
    $router->post('/payments/{id}/refund', [Admin\PaymentController::class, 'refund'], ['permission:payments.manage']);

    // Services --------------------------------------------------------------
    $router->get('/services', [Admin\ServiceController::class, 'index'], ['permission:services.view']);
    $router->get('/services/{id}', [Admin\ServiceController::class, 'show'], ['permission:services.view']);
    $router->post('/services/{id}', [Admin\ServiceController::class, 'update'], ['permission:services.manage']);
    $router->post('/services/{id}/suspend', [Admin\ServiceController::class, 'suspend'], ['permission:services.manage']);
    $router->post('/services/{id}/unsuspend', [Admin\ServiceController::class, 'unsuspend'], ['permission:services.manage']);
    $router->post('/services/{id}/terminate', [Admin\ServiceController::class, 'terminate'], ['permission:services.manage']);
    $router->post('/services/{id}/retry', [Admin\ServiceController::class, 'retry'], ['permission:services.manage']);
    $router->post('/services/{id}/sync', [Admin\ServiceController::class, 'sync'], ['permission:services.manage']);
    $router->post('/services/{id}/package', [Admin\ServiceController::class, 'changePackage'], ['permission:services.manage']);
    $router->post('/services/{id}/server', [Admin\ServiceController::class, 'changeServer'], ['permission:services.manage']);
    $router->post('/services/{id}/password-reset', [Admin\ServiceController::class, 'resetPassword'], ['permission:services.manage']);

    // Provisioning queue ----------------------------------------------------
    $router->get('/provisioning', [Admin\ProvisioningController::class, 'index'], ['permission:provisioning.manage']);
    $router->get('/provisioning/{id}', [Admin\ProvisioningController::class, 'show'], ['permission:provisioning.manage']);
    $router->post('/provisioning/{id}/retry', [Admin\ProvisioningController::class, 'retry'], ['permission:provisioning.manage']);
    $router->post('/provisioning/{id}/cancel', [Admin\ProvisioningController::class, 'cancel'], ['permission:provisioning.manage']);
    $router->post('/provisioning/run', [Admin\ProvisioningController::class, 'runNow'], ['permission:provisioning.manage']);

    // Marketing and billing setup -------------------------------------------
    $router->get('/coupons', [Admin\CouponController::class, 'index'], ['permission:coupons.manage']);
    $router->get('/coupons/create', [Admin\CouponController::class, 'create'], ['permission:coupons.manage']);
    $router->post('/coupons', [Admin\CouponController::class, 'store'], ['permission:coupons.manage']);
    $router->get('/coupons/{id}', [Admin\CouponController::class, 'edit'], ['permission:coupons.manage']);
    $router->post('/coupons/{id}', [Admin\CouponController::class, 'update'], ['permission:coupons.manage']);
    $router->post('/coupons/{id}/delete', [Admin\CouponController::class, 'destroy'], ['permission:coupons.manage']);

    $router->get('/taxes', [Admin\TaxController::class, 'index'], ['permission:taxes.manage']);
    $router->post('/taxes', [Admin\TaxController::class, 'save'], ['permission:taxes.manage']);
    $router->post('/taxes/{id}/delete', [Admin\TaxController::class, 'destroy'], ['permission:taxes.manage']);

    // Domains ---------------------------------------------------------------
    $router->get('/domains', [Admin\DomainController::class, 'index'], ['permission:domains.view']);
    $router->post('/domains', [Admin\DomainController::class, 'store'], ['permission:domains.manage']);
    $router->get('/domains/{id}', [Admin\DomainController::class, 'edit'], ['permission:domains.view']);
    $router->post('/domains/{id}', [Admin\DomainController::class, 'update'], ['permission:domains.manage']);
    $router->post('/domains/{id}/delete', [Admin\DomainController::class, 'destroy'], ['permission:domains.manage']);

    // Support ---------------------------------------------------------------
    $router->get('/tickets', [Admin\TicketController::class, 'index'], ['permission:tickets.view']);
    $router->get('/tickets/{id}', [Admin\TicketController::class, 'show'], ['permission:tickets.view']);
    $router->post('/tickets/{id}/reply', [Admin\TicketController::class, 'reply'], ['permission:tickets.reply']);
    $router->post('/tickets/{id}/assign', [Admin\TicketController::class, 'assign'], ['permission:tickets.reply']);
    $router->post('/tickets/{id}/priority', [Admin\TicketController::class, 'priority'], ['permission:tickets.reply']);
    $router->post('/tickets/{id}/close', [Admin\TicketController::class, 'close'], ['permission:tickets.reply']);
    $router->get('/tickets/attachment/{id}', [Admin\TicketController::class, 'attachment'], ['permission:tickets.view']);
    $router->get('/departments', [Admin\TicketController::class, 'departments'], ['permission:tickets.reply']);
    $router->post('/departments', [Admin\TicketController::class, 'saveDepartment'], ['permission:tickets.reply']);

    // Email -----------------------------------------------------------------
    $router->get('/emails', [Admin\EmailController::class, 'index'], ['permission:emails.manage']);
    $router->get('/emails/queue', [Admin\EmailController::class, 'queue'], ['permission:emails.manage']);
    $router->post('/emails/queue/retry', [Admin\EmailController::class, 'retryQueue'], ['permission:emails.manage']);
    $router->get('/emails/{id}', [Admin\EmailController::class, 'edit'], ['permission:emails.manage']);
    $router->post('/emails/{id}', [Admin\EmailController::class, 'update'], ['permission:emails.manage']);

    // Reports and logs ------------------------------------------------------
    $router->get('/reports', [Admin\ReportController::class, 'index'], ['permission:reports.view']);
    $router->get('/reports/export', [Admin\ReportController::class, 'export'], ['permission:reports.view']);
    $router->get('/logs', [Admin\LogController::class, 'activity'], ['permission:logs.view']);
    $router->get('/logs/api', [Admin\LogController::class, 'api'], ['permission:logs.view']);
    $router->get('/logs/api/{id}', [Admin\LogController::class, 'apiDetail'], ['permission:logs.view']);
    $router->get('/logs/webhooks', [Admin\LogController::class, 'webhooks'], ['permission:logs.view']);
    $router->get('/logs/webhooks/{id}', [Admin\LogController::class, 'webhookDetail'], ['permission:logs.view']);
    $router->get('/logs/cron', [Admin\LogController::class, 'cron'], ['permission:logs.view']);

    // Settings, backups, maintenance ----------------------------------------
    $router->get('/settings', [Admin\SettingsController::class, 'index'], ['permission:settings.manage']);
    $router->get('/settings/{group}', [Admin\SettingsController::class, 'group'], ['permission:settings.manage']);
    $router->post('/settings/{group}', [Admin\SettingsController::class, 'save'], ['permission:settings.manage']);
    $router->post('/settings/email/test', [Admin\SettingsController::class, 'sendTestEmail'], ['permission:settings.manage']);

    $router->get('/backups', [Admin\BackupController::class, 'index'], ['permission:backups.manage']);
    $router->post('/backups', [Admin\BackupController::class, 'create'], ['permission:backups.manage']);
    $router->get('/backups/{id}/download', [Admin\BackupController::class, 'download'], ['permission:backups.manage']);
    $router->post('/backups/{id}/delete', [Admin\BackupController::class, 'destroy'], ['permission:backups.manage']);
});
