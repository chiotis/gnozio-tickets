<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Payments\VivaClient;
use App\Services\Update\ReleaseChecker;
use App\Services\Update\Updater;

/** Settings with tabs. Each tab has a view in Views/admin/settings/ and a field list here. */
final class SettingsController
{
    public const TABS = ['general', 'email', 'templates', 'texts', 'signin', 'payments', 'privacy', 'system'];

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
        'payments' => [
            'viva.env' => 'viva_env',
            'viva.merchant_id' => 'viva_merchant_id',
            'viva.api_key' => 'viva_api_key',
            'viva.client_id' => 'viva_client_id',
            'viva.client_secret' => 'viva_client_secret',
            'viva.source_code' => 'viva_source_code',
            'viva.payment_minutes' => 'viva_payment_minutes',
        ],
        'privacy' => [
            'privacy.retention_months' => 'retention_months',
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
        ] + ($tab === 'system' ? $this->updateState() : [])
          + ($tab === 'payments' ? ['webhooks' => Database::all('SELECT * FROM webhook_log ORDER BY id DESC LIMIT 20')] : [])
          + ($tab === 'privacy' ? PrivacyController::lookup($request->string('email')) : []));
    }

    /** What Settings → System shows about updates. Checks GitHub when the cached answer is over 6 h old. */
    private function updateState(): array
    {
        $check = ReleaseChecker::forInstall()->check();
        $latest = $check['latest'];
        return [
            'updateCheck' => $check,
            'updateProblems' => $latest ? (new Updater(BASE_PATH, STORAGE_PATH, Database::defaultPath(), APP_VERSION))->preflight($latest) : [],
            'lastUpdate' => Updater::lastRun(STORAGE_PATH),
            'updateChannel' => (string) \App\Models\Setting::get('updates.channel', 'stable'),
            'restorePlans' => array_values(array_filter(array_map(
                static fn (array $b) => (new Updater(BASE_PATH, STORAGE_PATH, Database::defaultPath(), APP_VERSION))->restorePlan($b['name']),
                Updater::backups(STORAGE_PATH),
            ))),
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

        // Viva secrets: empty keeps the current one; stored encrypted.
        if ($tab === 'payments') {
            foreach (VivaClient::SECRETS as $key) {
                if ($values[$key] === '') {
                    unset($values[$key]);
                }
            }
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
        if ($tab === 'payments') {
            foreach (VivaClient::SECRETS as $key) {
                if (isset($values[$key])) {
                    $values[$key] = Crypto::encrypt($values[$key]);
                }
            }
            VivaClient::forgetToken();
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

    /** Test the saved Viva credentials: an OAuth token and the webhook key. */
    public function testViva(Request $request): Response
    {
        $missing = VivaClient::missing();
        if ($missing !== []) {
            flash('error', t('settings.viva_missing', ['keys' => implode(', ', $missing)]));
            return Response::redirect('/admin/settings?tab=payments');
        }
        $problems = [];
        try {
            VivaClient::forgetToken();
            VivaClient::checkOAuth();
        } catch (\Throwable $e) {
            $problems[] = t('settings.viva_oauth_failed') . ' (' . $e->getMessage() . ')';
        }
        try {
            $key = VivaClient::webhookKey();
            // Viva verifies the webhook with a GET from the internet: ask our own address the same way.
            $problems = array_merge($problems, self::checkOwnWebhook($key));
        } catch (\Throwable $e) {
            $problems[] = t('settings.viva_basic_failed') . ' (' . $e->getMessage() . ')';
        }
        flash($problems ? 'error' : 'success', $problems ? implode(' ', $problems) : t('settings.viva_ok', ['env' => VivaClient::env()]));
        return Response::redirect('/admin/settings?tab=payments');
    }

    /** @return list<string> problems with the public webhook address */
    private static function checkOwnWebhook(string $key): array
    {
        $url = absolute_url('/payments/viva/webhook');
        if (!str_starts_with($url, 'https://')) {
            return [t('settings.viva_webhook_not_https', ['url' => $url])];
        }
        try {
            $r = \App\Services\Http\HttpClient::get($url, ['Accept: application/json']);
        } catch (\Throwable $e) {
            return [t('settings.viva_webhook_unreachable', ['url' => $url, 'error' => $e->getMessage()])];
        }
        $json = json_decode($r['body'], true);
        if ($r['status'] !== 200 || !is_array($json) || ($json['Key'] ?? null) !== $key) {
            return [t('settings.viva_webhook_bad_answer', ['url' => $url, 'status' => (string) $r['status']])];
        }
        return [];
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
        if ($tab === 'privacy' && $v['privacy.retention_months'] !== ''
            && (!ctype_digit($v['privacy.retention_months']) || (int) $v['privacy.retention_months'] < 1 || (int) $v['privacy.retention_months'] > 240)) {
            $errors['retention_months'] = 'privacy.retention_invalid';
        }
        if ($tab === 'payments') {
            if (!in_array($v['viva.env'], ['demo', 'live'], true)) {
                $errors['viva_env'] = 'validation.required';
            }
            if ($v['viva.source_code'] !== '' && !preg_match('/^\d{4}$/', $v['viva.source_code'])) {
                $errors['viva_source_code'] = 'settings.viva_source_invalid';
            }
            if ($v['viva.payment_minutes'] !== '' && (!ctype_digit($v['viva.payment_minutes']) || (int) $v['viva.payment_minutes'] < 5 || (int) $v['viva.payment_minutes'] > 120)) {
                $errors['viva_payment_minutes'] = 'settings.viva_minutes_invalid';
            }
        }
        if ($tab === 'signin' && $v['google.client_id'] !== '' && !str_ends_with($v['google.client_id'], '.apps.googleusercontent.com')) {
            $errors['google_client_id'] = 'settings.google_client_id_invalid';
        }
        return $errors;
    }
}
