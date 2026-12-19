<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Services\Mail\EmailTexts;
use App\Services\Mail\Mailer;

/** Settings → Email templates: the wording of the notification emails, per language (admins and super admins). */
final class EmailTemplatesController
{
    public function edit(Request $request, string $template): Response
    {
        if (!EmailTexts::exists($template)) {
            return App::notFound();
        }
        return $this->form($template, self::current($template), []);
    }

    public function update(Request $request, string $template): Response
    {
        if (!EmailTexts::exists($template)) {
            return App::notFound();
        }
        if ($request->string('reset') === '1') {
            EmailTexts::reset($template);
            AuditLog::record((int) Auth::user()['id'], 'settings', 'email_template', 'reset', ['template' => $template], $request->ip());
            flash('success', t('email_templates.reset_done'));
            return Response::redirect('/admin/settings/emails/' . $template);
        }
        [$texts, $errors] = EmailTexts::clean($template, $request->input('texts'));
        if ($errors) {
            flash('error', t('settings.fix_errors'));
            return $this->form($template, $texts, $errors, 422);
        }
        EmailTexts::save($texts);
        AuditLog::record((int) Auth::user()['id'], 'settings', 'email_template', 'update', ['template' => $template], $request->ip());
        flash('success', t('settings.saved'));
        return Response::redirect('/admin/settings/emails/' . $template);
    }

    /** The template with the saved texts and sample booking data, in the chosen language. */
    public function preview(Request $request, string $template): Response
    {
        if (!EmailTexts::exists($template)) {
            return App::notFound();
        }
        $locale = Lang::isAvailable($request->string('lang')) ? $request->string('lang') : Lang::locale();
        $view = $template === 'common' ? 'booking_confirmed' : $template;
        $previous = Lang::locale();
        Lang::setLocale($locale);
        try {
            [, $html] = Mailer::render($view, self::sample($view, $view === 'booking_confirmed' && $request->string('deposit') === '1'));
        } finally {
            Lang::setLocale($previous);
        }
        $html = preg_replace('/<head([^>]*)>/i', '<head$1><base target="_blank">', $html, 1) ?? $html;
        $response = Response::html($html);
        $response->headers['Content-Security-Policy'] = EmailsController::PREVIEW_CSP;
        $response->headers['X-Frame-Options'] = 'SAMEORIGIN';
        return $response;
    }

    private function form(string $template, array $texts, array $errors, int $status = 200): Response
    {
        return Response::view('admin/settings/email-template', [
            'pageTitle' => t('email_templates.name.' . $template),
            'active' => 'settings',
            'template' => $template,
            'texts' => $texts,
            'errors' => $errors,
        ], 'admin', $status);
    }

    /** @return array<string, array<string,string>> the saved overrides of a template, every language present */
    private static function current(string $template): array
    {
        $overrides = EmailTexts::overrides();
        $out = [];
        foreach (array_keys(EmailTexts::TEMPLATES[$template]) as $key) {
            foreach (Lang::AVAILABLE as $code => $_) {
                $out[$key][$code] = (string) ($overrides[$key][$code] ?? '');
            }
        }
        return $out;
    }

    /** Made-up data for a preview: no real buyer appears in it. $deposit: the confirmation after a deposit. */
    private static function sample(string $view, bool $deposit = false): array
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $event = [
            'title' => ['el' => 'Παράδειγμα εκδήλωσης', 'en' => 'Sample event'],
            'slug' => 'sample',
            'starts_at' => gmdate('Y-m-d\T09:00:00\Z', strtotime('+60 days')),
            'ends_at' => gmdate('Y-m-d\T18:00:00\Z', strtotime('+63 days')),
            'balance_instructions' => ['el' => 'Τράπεζα · IBAN GR00 0000 0000 0000 0000 0000 000', 'en' => 'Bank · IBAN GR00 0000 0000 0000 0000 0000 000'],
        ];
        $booking = [
            'id' => 0, 'ref' => 'AB12CD', 'currency' => 'EUR', 'locale' => Lang::locale(),
            'status' => match ($view) {
                'booking_received' => 'pending', 'booking_cancelled' => 'cancelled', 'booking_conflict' => 'conflict',
                'balance_reminder' => 'deposit_paid', default => $deposit ? 'deposit_paid' : 'paid',
            },
            'total_cents' => 48000,
            'paid_cents' => $view === 'booking_received' ? 0 : ($deposit || $view === 'balance_reminder' ? 14400 : 48000),
            'due_now_cents' => $deposit ? 14400 : 48000,
            'hold_expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 1800),
            'created_at' => $now,
        ];
        return [
            'booking' => $booking,
            'event' => $event,
            'name' => 'Maria Papadopoulou',
            'to' => 'maria@example.com',
            'items' => [
                ['kind' => 'package', 'label' => 'Full pass', 'quantity' => 2, 'total_cents' => 36000],
                ['kind' => 'addon', 'label' => 'Hotel, 3 nights', 'quantity' => 1, 'total_cents' => 12000],
            ],
            'package' => [
                'label' => 'Full pass',
                'includes' => [['el' => 'Όλα τα workshops και τα πάρτι', 'en' => 'All workshops and parties'], ['el' => 'Ξενοδοχείο', 'en' => 'Hotel']],
                'excludes' => [['el' => 'Ποτά', 'en' => 'Drinks']],
            ],
            'attendees' => [['name' => 'Maria Papadopoulou', 'email' => 'maria@example.com'], ['name' => 'Nikos Georgiou', 'email' => '']],
            'tickets' => [],
            'notices' => $deposit ? [['el' => 'Η προκαταβολή δεν επιστρέφεται.', 'en' => 'The deposit is not refundable.']] : [],
            'link' => absolute_url('/'),
            'calendar' => null,
            'problem' => 'conflict',
            'detail' => 'Full pass',
            'site' => (string) setting('site.name', config('app.name')),
        ];
    }
}
