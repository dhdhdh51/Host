<?php

declare(strict_types=1);

namespace App\Controllers\PublicSite;

use App\Core\Controller;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Services\MailService;
use App\Services\SettingService;

final class PageController extends Controller
{
    public function features(): Response
    {
        return $this->view('public/features', [
            'layout'    => 'public',
            'metaTitle' => 'Features',
        ]);
    }

    public function about(): Response
    {
        return $this->legalPage('pages.about', 'About us', 'About');
    }

    public function terms(): Response
    {
        return $this->legalPage('pages.terms', 'Terms of Service', 'Terms');
    }

    public function privacy(): Response
    {
        return $this->legalPage('pages.privacy', 'Privacy Policy', 'Privacy');
    }

    public function refund(): Response
    {
        return $this->legalPage('pages.refund', 'Refund Policy', 'Refunds');
    }

    public function contact(): Response
    {
        return $this->view('public/contact', [
            'layout'       => 'public',
            'metaTitle'    => 'Contact us',
            'supportEmail' => (string) SettingService::get('branding.support_email', ''),
            'supportPhone' => (string) SettingService::get('branding.support_phone', ''),
        ]);
    }

    /**
     * Public contact form. Rate limited and delivered by email only - it never
     * creates an account or a ticket, so it cannot be used to spam the panel.
     */
    public function submitContact(): Response
    {
        $data = $this->validate([
            'name'    => 'required|max:120',
            'email'   => 'required|email|max:190',
            'subject' => 'required|max:190',
            'message' => 'required|min:10|max:5000',
        ]);

        if (!RateLimiter::attempt('contact:' . Request::clientIp(), 5, 3600)) {
            return $this->error('Too many messages from this connection. Please email us directly.', '/contact');
        }

        $mailer = new MailService();
        $brand  = (string) SettingService::get('branding.site_name', 'HostFlow');
        $to     = (string) SettingService::get('email.admin_notify_to', '')
            ?: (string) SettingService::get('branding.support_email', '');

        if ($to === '') {
            return $this->error('The contact form is not configured yet. Please email us instead.', '/contact');
        }

        $body = '<h2>Website enquiry</h2>'
            . '<table class="data">'
            . '<tr><td>Name</td><td>' . e((string) $data['name']) . '</td></tr>'
            . '<tr><td>Email</td><td>' . e((string) $data['email']) . '</td></tr>'
            . '<tr><td>IP</td><td>' . e(Request::clientIp()) . '</td></tr>'
            . '</table>'
            . '<p><strong>' . e((string) $data['subject']) . '</strong></p>'
            . '<blockquote>' . nl2br(e((string) $data['message'])) . '</blockquote>';

        $queued = $mailer->queue(
            $to,
            'Support',
            '[' . $brand . '] Enquiry: ' . substr((string) $data['subject'], 0, 120),
            '<!doctype html><html><body style="font-family:system-ui,sans-serif">' . $body . '</body></html>',
            null,
            null,
            3
        );

        if (!$queued) {
            return $this->error('Your message could not be sent. Please email us directly.', '/contact');
        }

        return $this->success('Thanks for getting in touch - we will reply by email shortly.', '/contact');
    }

    private function legalPage(string $settingKey, string $title, string $shortTitle): Response
    {
        $content = trim((string) SettingService::get($settingKey, ''));

        return $this->view('public/legal', [
            'layout'      => 'public',
            'metaTitle'   => $title,
            'pageTitle'   => $title,
            'shortTitle'  => $shortTitle,
            // Stored as HTML by an administrator; rendered raw by design and
            // only editable by a super admin.
            'contentHtml' => $content,
            'isEmpty'     => $content === '',
        ]);
    }
}
