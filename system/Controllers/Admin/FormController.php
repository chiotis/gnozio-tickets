<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Public\BookingController;
use App\Core\App;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventForm;
use App\Services\Forms\FormDefinition;
use App\Services\Forms\FormException;

/**
 * The booking form editor: YAML on the left, a live preview on the right (docs/BOOKING_FORM.md).
 * The preview can be shown "as on" another date, to check price tiers and time-limited offers.
 */
final class FormController
{
    public function edit(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $saved = EventForm::yaml($slug);
        $errors = [];
        if ($saved !== null) {
            try {
                FormDefinition::fromYaml($saved);
            } catch (FormException $e) {
                $errors = $e->errors();
            }
        }
        return self::page($event, $saved ?? EventForm::starter(), $errors, $saved === null);
    }

    public function save(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $yaml = (string) $request->input('yaml', '');
        try {
            $form = EventForm::save($slug, $yaml);
        } catch (FormException $e) {
            flash('error', t('form.not_saved'));
            return self::page($event, $yaml, $e->errors(), false, 422);
        }
        AuditLog::record((int) Auth::user()['id'], 'event_form', $slug, 'save', ['hash' => $form->hash], $request->ip());
        flash('success', t('form.saved'));
        return Response::redirect('/admin/events/' . $slug . '/form');
    }

    /** JSON: errors, or the rendered form for the preview pane. */
    public function preview(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return Response::json(['error' => 'not_found'], 404);
        }
        $yaml = (string) $request->input('yaml', '');
        $at = self::at($request);
        try {
            $form = FormDefinition::fromYaml($yaml);
        } catch (FormException $e) {
            return Response::json(['ok' => false, 'errors' => $e->errors()]);
        }
        [$quote] = BookingController::quoteFor($form, [], Event::id($slug), $at);
        $html = View::render('booking/form', [
            'form' => $form, 'event' => $event, 'answers' => [], 'errors' => [], 'at' => $at->setTimezone($form->timezone()),
            'display' => BookingController::present($quote, $form), 'preview' => true,
            'quoteUrl' => url('/admin/events/' . $slug . '/form/quote'), 'submitUrl' => '#',
            'hidden' => ['yaml' => $yaml, 'at' => $at->setTimezone($form->timezone())->format('Y-m-d\TH:i')],
        ]);
        return Response::json(['ok' => true, 'errors' => [], 'html' => $html]);
    }

    /** JSON quote for the preview (nothing is saved). */
    public function quote(Request $request, string $slug): Response
    {
        if (Event::find($slug) === null) {
            return Response::json(['error' => 'not_found'], 404);
        }
        try {
            $form = FormDefinition::fromYaml((string) $request->input('yaml', ''));
        } catch (FormException) {
            return Response::json(['error' => 'invalid'], 422);
        }
        $raw = is_array($request->input('answers')) ? $request->input('answers') : [];
        [$quote] = BookingController::quoteFor($form, $raw, Event::id($slug), self::at($request));
        return Response::json(BookingController::json($quote, $form));
    }

    private static function at(Request $request): \DateTimeImmutable
    {
        $at = $request->string('at');
        $tz = new \DateTimeZone((string) config('app.timezone', 'Europe/Athens'));
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $at)) {
            return new \DateTimeImmutable($at, $tz);
        }
        return Clock::now();
    }

    private static function page(array $event, string $yaml, array $errors, bool $isStarter, int $status = 200): Response
    {
        return Response::view('admin/events/edit', [
            'pageTitle' => tr($event['title']) ?: $event['slug'],
            'active' => 'events',
            'event' => $event,
            'tab' => 'form',
            'yaml' => $yaml,
            'formErrors' => $errors,
            'isStarter' => $isStarter,
            'errors' => [],
        ], 'admin', $status);
    }
}
