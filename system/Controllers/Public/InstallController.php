<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Services\Install\Installer;

/** /install: only reachable while storage/config.local.php does not exist (see App::handle). */
final class InstallController
{
    public function show(Request $request, array $errors = []): Response
    {
        $installer = $this->installer();
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host = (string) ($request->server['HTTP_HOST'] ?? 'localhost');

        return Response::view('install/index', [
            'pageTitle' => t('install.title'),
            'checks' => $installer->requirements(),
            'ready' => $installer->requirementsMet(),
            'errors' => $errors,
            'detectedUrl' => $scheme . '://' . $host . Request::basePath(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'width' => 'max-w-2xl',
        ], 'auth', $errors ? 422 : 200);
    }

    public function store(Request $request): Response
    {
        $installer = $this->installer();
        $input = [];
        foreach (['site_name', 'app_url', 'timezone', 'locale', 'admin_name', 'admin_email', 'admin_password', 'admin_password_confirm'] as $key) {
            $input[$key] = $request->string($key);
        }
        $input['admin_password'] = (string) ($request->post['admin_password'] ?? '');
        $input['admin_password_confirm'] = (string) ($request->post['admin_password_confirm'] ?? '');

        if (!$installer->requirementsMet()) {
            return $this->show($request);
        }
        $errors = $installer->validate($input);
        if ($errors) {
            $_SESSION['_old'] = array_diff_key($input, ['admin_password' => 1, 'admin_password_confirm' => 1]);
            return $this->show($request, $errors);
        }

        try {
            $installer->install($input);
        } catch (\Throwable $e) {
            Logger::error('Install failed: ' . $e->getMessage());
            flash('error', t('install.failed', ['error' => $e->getMessage()]));
            return Response::redirect('/install');
        }

        $_SESSION['locale'] = $input['locale'];
        flash('success', t('install.done'));
        return Response::redirect('/login');
    }

    private function installer(): Installer
    {
        return new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH);
    }
}
