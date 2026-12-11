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
use App\Services\Forms\FormBuilder;
use App\Services\Forms\FormDefinition;
use App\Services\Forms\FormException;

/**
 * The booking form editor (docs/BOOKING_FORM.md): the visual builder by default, or the YAML
 * itself (?mode=yaml), each next to a live preview that can be shown "as on" another date.
 * Both save the same YAML file; the builder sends JSON that is turned into YAML (ADR 0013).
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
        $yaml = $saved ?? EventForm::starter();
        $data = FormBuilder::data($yaml);
        if ($request->string('mode') === 'yaml' || $data === null) {
            return self::page($event, $yaml, $errors, $saved === null);
        }
        return self::builder($event, $data, $errors, $saved === null);
    }

    public function save(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $fromBuilder = $request->input('json') !== null;
        $data = [];
        try {
            if ($fromBuilder) {
                $data = FormBuilder::fromJson((string) $request->input('json'));
                $yaml = FormBuilder::toYaml($data);
            } else {
                $yaml = (string) $request->input('yaml', '');
            }
            $form = EventForm::save($slug, $yaml);
        } catch (FormException $e) {
            flash('error', t('form.not_saved'));
            return $fromBuilder
                ? self::builder($event, $data, $e->errors(), false, 422)
                : self::page($event, $yaml, $e->errors(), false, 422);
        }
        AuditLog::record((int) Auth::user()['id'], 'event_form', $slug, 'save', ['hash' => $form->hash, 'via' => $fromBuilder ? 'builder' : 'yaml'], $request->ip());
        flash('success', t('form.saved'));
        return Response::redirect('/admin/events/' . $slug . '/form' . ($fromBuilder ? '' : '?mode=yaml'));
    }

    /** JSON: errors, or the rendered form for the preview pane. */
    public function preview(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return Response::json(['error' => 'not_found'], 404);
        }
        $at = self::at($request);
        try {
            $yaml = self::yamlFrom($request);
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

    /** The YAML being edited: sent as is by the YAML editor, or as JSON by the builder. */
    private static function yamlFrom(Request $request): string
    {
        $json = $request->input('json');
        if ($json !== null) {
            return FormBuilder::toYaml(FormBuilder::fromJson((string) $json));
        }
        return (string) $request->input('yaml', '');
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

    private static function builder(array $event, array $data, array $errors, bool $isStarter, int $status = 200): Response
    {
        return Response::view('admin/events/edit', [
            'pageTitle' => tr($event['title']) ?: $event['slug'],
            'active' => 'events',
            'event' => $event,
            'tab' => 'builder',
            'formData' => $data,
            'formErrors' => $errors,
            'isStarter' => $isStarter,
            'errors' => [],
        ], 'admin', $status);
    }
}
