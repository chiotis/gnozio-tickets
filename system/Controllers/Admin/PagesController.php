<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Page;

/** Admin → Pages: terms, privacy and any other text page of the site, in every language. */
final class PagesController
{
    public function index(Request $request): Response
    {
        return Response::view('admin/pages/index', [
            'pageTitle' => t('pages.title'),
            'active' => 'pages',
            'pages' => Page::all(),
        ]);
    }

    public function create(Request $request): Response
    {
        $empty = array_fill_keys(array_keys(Lang::AVAILABLE), '');
        return $this->form(['slug' => '', 'title' => $empty, 'body' => $empty, 'footer' => true, 'order' => 0, 'builtin' => false, 'exists' => false], []);
    }

    public function edit(Request $request, string $slug): Response
    {
        $page = Page::find($slug);
        return $page === null ? App::notFound() : $this->form($page, []);
    }

    public function store(Request $request): Response
    {
        return $this->persist($request, null);
    }

    public function update(Request $request, string $slug): Response
    {
        $page = Page::find($slug);
        return $page === null ? App::notFound() : $this->persist($request, $page);
    }

    public function destroy(Request $request, string $slug): Response
    {
        $page = Page::find($slug);
        if ($page === null || !$page['exists']) {
            return App::notFound();
        }
        if ($page['builtin']) {
            flash('error', t('pages.builtin_keep'));
            return Response::redirect('/admin/pages/' . $slug);
        }
        Page::delete($slug);
        AuditLog::record((int) Auth::user()['id'], 'page', $slug, 'delete', [], $request->ip());
        flash('success', t('pages.deleted'));
        return Response::redirect('/admin/pages');
    }

    private function persist(Request $request, ?array $existing): Response
    {
        $builtin = $existing['builtin'] ?? false;
        $slug = $builtin ? $existing['slug'] : strtolower($request->string('slug'));
        $page = [
            'slug' => $slug,
            'title' => self::langs($request->input('title')),
            'body' => self::langs($request->input('body')),
            'footer' => $builtin || (bool) $request->input('footer'),
            'order' => (int) $request->string('order'),
            'builtin' => $builtin,
            'exists' => $existing['exists'] ?? false,
        ];
        $errors = [];
        if (!Page::validSlug($slug)) {
            $errors['slug'] = 'pages.error.slug';
        } elseif ($slug !== ($existing['slug'] ?? null) && (in_array($slug, Page::BUILTIN, true) || is_file(Page::path($slug)))) {
            $errors['slug'] = 'pages.error.slug_taken';
        }
        if (!$builtin && trim(implode('', $page['title'])) === '') {
            $errors['title'] = 'pages.error.title';
        }
        if ($errors) {
            return $this->form($page, $errors, $existing['slug'] ?? null, 422);
        }
        Page::save($slug, $page, $existing['slug'] ?? null);
        AuditLog::record((int) Auth::user()['id'], 'page', $slug, 'save', [], $request->ip());
        flash('success', t('pages.saved'));
        return Response::redirect('/admin/pages/' . $slug);
    }

    private function form(array $page, array $errors, ?string $action = null, int $status = 200): Response
    {
        $action ??= $page['exists'] || $page['builtin'] ? $page['slug'] : null;
        return Response::view('admin/pages/edit', [
            'pageTitle' => $action === null ? t('pages.new') : Page::title($page),
            'active' => 'pages',
            'page' => $page,
            'action' => $action === null ? '/admin/pages' : '/admin/pages/' . $action,
            'errors' => $errors,
        ], 'admin', $status);
    }

    /** @return array<string,string> one string per language */
    private static function langs(mixed $value): array
    {
        $out = [];
        foreach (Lang::AVAILABLE as $code => $_) {
            $v = is_array($value) ? ($value[$code] ?? '') : '';
            $out[$code] = is_string($v) ? str_replace("\r\n", "\n", trim($v)) : '';
        }
        return $out;
    }
}
