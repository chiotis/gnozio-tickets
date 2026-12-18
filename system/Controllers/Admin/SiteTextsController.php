<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Services\Content\SiteTexts;

/** Settings → Site texts: the wording of the event page and booking form, per language (admins and super admins). */
final class SiteTextsController
{
    public function edit(Request $request, string $group): Response
    {
        if (!SiteTexts::exists($group)) {
            return App::notFound();
        }
        return $this->form($group, self::current($group), []);
    }

    public function update(Request $request, string $group): Response
    {
        if (!SiteTexts::exists($group)) {
            return App::notFound();
        }
        if ($request->string('reset') === '1') {
            SiteTexts::reset($group);
            AuditLog::record((int) Auth::user()['id'], 'settings', 'site_texts', 'reset', ['group' => $group], $request->ip());
            flash('success', t('site_texts.reset_done'));
            return Response::redirect('/admin/settings/texts/' . $group);
        }
        [$texts, $errors] = SiteTexts::clean($group, $request->input('texts'));
        if ($errors) {
            flash('error', t('settings.fix_errors'));
            return $this->form($group, $texts, $errors, 422);
        }
        SiteTexts::save($texts);
        AuditLog::record((int) Auth::user()['id'], 'settings', 'site_texts', 'update', ['group' => $group], $request->ip());
        flash('success', t('settings.saved'));
        return Response::redirect('/admin/settings/texts/' . $group);
    }

    private function form(string $group, array $texts, array $errors, int $status = 200): Response
    {
        return Response::view('admin/settings/site-texts', [
            'pageTitle' => t('site_texts.name.' . $group),
            'active' => 'settings',
            'group' => $group,
            'texts' => $texts,
            'errors' => $errors,
        ], 'admin', $status);
    }

    /** @return array<string, array<string,string>> the saved overrides of a group, every language present */
    private static function current(string $group): array
    {
        $overrides = SiteTexts::overrides();
        $out = [];
        foreach (SiteTexts::keys($group) as $key) {
            foreach (Lang::AVAILABLE as $code => $_) {
                $out[$key][$code] = (string) ($overrides[$key][$code] ?? '');
            }
        }
        return $out;
    }
}
