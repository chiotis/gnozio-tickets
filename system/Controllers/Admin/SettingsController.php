<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Update\ReleaseChecker;
use App\Services\Update\Updater;

/** Settings with tabs. Each tab has a view in Views/admin/settings/ and a field list here. */
final class SettingsController
{
    public const TABS = ['general', 'email', 'signin', 'system'];

    /** Editable fields per tab: setting key => input name. */
    private const FIELDS = [
        'general' => [
            'site.name' => 'site_name',
            'site.locale' => 'site_locale',
            'site.contact_email' => 'contact_email',
        ],
        'email' => [
            'mail.from_name' => 'from_name',
            'mail.from_email' => 'from_email',
            'mail.smtp_host' => 'smtp_host',
            'mail.smtp_port' => 'smtp_port',
            'mail.smtp_encryption' => 'smtp_encryption',
            'mail.smtp_username' => 'smtp_username',
            'mail.smtp_password' => 'smtp_password',
        ],
        'signin' => [
            'google.client_id' => 'google_client_id',
            'google.client_secret' => 'google_client_secret',
        ],
    ];

    public function index(Request $request): Response
    {
        $tab = in_array($request->string('tab'), self::TABS, true) ? $request->string('tab') : 'general';
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);

        return Response::view('admin/settings/index', [
            'pageTitle' => t('settings.title'),
            'active' => 'settings',
            'tab' => $tab,
            'tabs' => self::TABS,
            'errors' => $errors,
        ] + ($tab === 'system' ? $this->updateState() : []));
    }

    /** What Settings → System shows about updates. Checks GitHub when the cached answer is over 6 h old. */
    private function updateState(): array
    {
        $check = (new ReleaseChecker(STORAGE_PATH))->check();
        $latest = $check['latest'];
        return [
            'updateCheck' => $check,
            'updateProblems' => $latest ? (new Updater(BASE_PATH, STORAGE_PATH, Database::defaultPath(), APP_VERSION))->preflight($latest) : [],
            'lastUpdate' => Updater::lastRun(STORAGE_PATH),
        ];
    }

    public function update(Request $request, string $tab): Response
    {
        if (!isset(self::FIELDS[$tab])) {
            return \App\Core\App::notFound();
        }
        $values = [];
        foreach (self::FIELDS[$tab] as $key => $input) {
            $values[$key] = $request->string($input);
        }

        // An empty password field means "keep the current one".
        if ($tab === 'email' && $values['mail.smtp_password'] === '') {
            unset($values['mail.smtp_password']);
        }
        if ($tab === 'signin' && $values['google.client_secret'] === '' && $values['google.client_id'] !== '') {
            unset($values['google.client_secret']);
        }

        $errors = $this->validate($tab, $values);
        if ($errors) {
            $_SESSION['_old'] = array_combine(array_values(self::FIELDS[$tab]), array_map(
                fn ($key) => $values[$key] ?? '', array_keys(self::FIELDS[$tab])
            ));
            flash('error', t('settings.fix_errors'));
            $_SESSION['_errors'] = $errors;
            return Response::redirect('/admin/settings?tab=' . $tab);
        }
        Setting::setMany($values);
        $changed = array_keys($values);
        AuditLog::record((int) Auth::user()['id'], 'settings', $tab, 'update', ['keys' => $changed], $request->ip());
        if ($tab === 'general') {
            $_SESSION['locale'] = $values['site.locale'];
        }
        flash('success', t('settings.saved'));
        return Response::redirect('/admin/settings?tab=' . $tab);
    }

    /** Send a test email to the signed-in admin with the saved SMTP settings. */
    public function testEmail(Request $request): Response
    {
        $user = Auth::user();
        $ok = \App\Services\Mail\Mailer::send($user['email'], 'test', [], $user['locale']);
        flash($ok ? 'success' : 'error', $ok ? t('settings.test_sent', ['email' => $user['email']]) : t('settings.test_failed'));
        return Response::redirect('/admin/settings?tab=email');
    }

    /** @return array<string,string> input name => translation key */
    private function validate(string $tab, array $v): array
    {
        $errors = [];
        if ($tab === 'general') {
            if ($v['site.name'] === '') {
                $errors['site_name'] = 'validation.required';
            }
            if (!Lang::isAvailable($v['site.locale'])) {
                $errors['site_locale'] = 'validation.required';
            }
            if ($v['site.contact_email'] !== '' && !filter_var($v['site.contact_email'], FILTER_VALIDATE_EMAIL)) {
                $errors['contact_email'] = 'validation.email';
            }
        }
        if ($tab === 'email') {
            if ($v['mail.from_email'] !== '' && !filter_var($v['mail.from_email'], FILTER_VALIDATE_EMAIL)) {
                $errors['from_email'] = 'validation.email';
            }
            if ($v['mail.smtp_port'] !== '' && !ctype_digit($v['mail.smtp_port'])) {
                $errors['smtp_port'] = 'validation.number';
            }
            if (!in_array($v['mail.smtp_encryption'], ['', 'tls', 'ssl'], true)) {
                $errors['smtp_encryption'] = 'validation.required';
            }
        }
        if ($tab === 'signin' && $v['google.client_id'] !== '' && !str_ends_with($v['google.client_id'], '.apps.googleusercontent.com')) {
            $errors['google_client_id'] = 'settings.google_client_id_invalid';
        }
        return $errors;
    }
}
