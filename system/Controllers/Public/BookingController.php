<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\DiscountCode;
use App\Models\Event;
use App\Models\EventForm;
use App\Services\Bookings\GuestAccount;
use App\Services\Forms\FormDefinition;
use App\Services\Forms\FormValidator;
use App\Services\Mail\BookingMailer;
use App\Services\Payments\PaymentService;
use App\Services\Pricing\PricingEngine;
use App\Services\Pricing\Quote;
use App\Services\Tickets\TicketService;
use App\Models\Ticket;

/**
 * The booking form (docs/BOOKING_FORM.md §7): show it with the buyer's draft, quote the price
 * as they go (and autosave), then validate, re-quote, hold quota and create the booking.
 */
final class BookingController
{
    private const QUOTES_PER_MINUTE = 90;

    public function show(Request $request, string $slug): Response
    {
        [$event, $blocked] = self::open($slug);
        if ($blocked !== null) {
            return $blocked;
        }
        $form = EventForm::tryLoad($slug);
        if ($form === null) {
            return Response::view('booking/unavailable', ['pageTitle' => tr($event['title']), 'event' => $event], 'public');
        }
        if (($login = self::needsLogin($form, $request)) !== null) {
            return $login;
        }
        $user = Auth::user();
        $eventId = Event::id($slug);
        $draft = self::draft($user, $eventId);
        $answers = $draft['answers'] ?? [];
        $answers = $user !== null ? self::prefill($form, $answers, $user) : $answers;
        $answers = self::choosePackage($form, $answers, $request->string('package'));
        $ticketBlock = $form->ticketBlock();
        if ($ticketBlock !== null && $request->string('access') !== '') {
            $answers[$ticketBlock['id'] . '_code'] = substr($request->string('access'), 0, 40);
        }
        $errors = $_SESSION['_booking_errors'] ?? [];
        unset($_SESSION['_booking_errors']);
        $at = Clock::now();
        [$quote] = self::quoteFor($form, $answers, $eventId);
        return Response::view('public/book', [
            'pageTitle' => t('book.title', ['event' => tr($event['title'])]),
            'event' => $event,
            'user' => $user,
            'form' => $form,
            'answers' => $answers,
            'errors' => $errors,
            'at' => $at,
            'display' => self::present($quote, $form),
            'step' => $request->string('package') !== '' ? null : ($draft['step'] ?? null), // a chosen package starts at step 1
            'remaining' => Booking::remaining($eventId, $form),
        ], 'public');
    }

    /** AJAX: price the answers so far, and autosave them as the draft. */
    public function quote(Request $request, string $slug): Response
    {
        [, $blocked] = self::open($slug);
        if ($blocked !== null) {
            return Response::json(['error' => 'closed'], 409);
        }
        if (!self::throttle()) {
            return Response::json(['error' => 'slow_down'], 429);
        }
        $form = EventForm::tryLoad($slug);
        if ($form === null) {
            return Response::json(['error' => 'no_form'], 404);
        }
        if (!Auth::check() && !GuestAccount::allowed($form)) {
            return Response::json(['error' => 'login'], 401);
        }
        $raw = is_array($request->input('answers')) ? $request->input('answers') : [];
        $eventId = Event::id($slug);
        [$quote] = self::quoteFor($form, $raw, $eventId);
        if ($form->setting('autosave_draft') !== false) {
            self::saveDraft($form, Auth::user(), $eventId, $raw, substr($request->string('step'), 0, 40) ?: null);
        }
        return Response::json(self::json($quote, $form));
    }

    public function submit(Request $request, string $slug): Response
    {
        [$event, $blocked] = self::open($slug);
        if ($blocked !== null) {
            return $blocked;
        }
        $form = EventForm::tryLoad($slug);
        if ($form === null) {
            return Response::redirect('/e/' . $slug . '/book');
        }
        if (($login = self::needsLogin($form, $request, '/e/' . $slug . '/book')) !== null) {
            return $login;
        }
        $user = Auth::user();
        $eventId = Event::id($slug);
        $raw = is_array($request->input('answers')) ? $request->input('answers') : [];
        $pdo = Database::pdo();
        $pdo->exec('BEGIN IMMEDIATE'); // one booking at a time decides who gets the last places
        $open = true;
        try {
            [$quote, $clean, $errors] = self::quoteFor($form, $raw, $eventId);
            foreach ($quote->errors as $err) {
                $errors[$err['field'] ?? '_quote'] ??= self::message($err, $form);
            }
            if ($errors === [] && !$quote->ok()) {
                $errors['package'] = 'validation.required';
            }
            $userId = $user !== null ? (int) $user['id'] : null;
            if ($errors === [] && $userId === null) {
                $userId = GuestAccount::resolve($form, $clean, $request->ip());
                if ($userId === null) {
                    $errors[($form->blockOfType('attendees')['id'] ?? 'attendees') . '.0.' . GuestAccount::emailField($form)] = 'validation.email';
                }
            }
            if ($errors !== []) {
                $pdo->exec('ROLLBACK');
                $open = false;
                self::saveDraft($form, $user, $eventId, $raw, self::firstErrorStep($form, $errors));
                $_SESSION['_booking_errors'] = $errors;
                flash('error', t('book.fix_errors'));
                return Response::redirect('/e/' . $slug . '/book');
            }
            $booking = Booking::create($eventId, $userId, $form, $clean, $quote);
            self::deleteDraft($user, $eventId);
            $pdo->exec('COMMIT');
            $open = false;
        } catch (\Throwable $e) {
            if ($open) {
                $pdo->exec('ROLLBACK');
            }
            throw $e;
        }
        if ($user === null) {
            Booking::rememberGuest($booking['ref']);
        }
        AuditLog::record($userId, 'booking', $booking['ref'], 'create', ['total_cents' => $quote->totalCents, 'due_now_cents' => $quote->dueNowCents], $request->ip());
        if ((int) $booking['due_now_cents'] <= 0) {
            PaymentService::confirmFree($booking);
            return Response::redirect('/bookings/' . $booking['ref']);
        }
        return PaymentController::goPay($booking);
    }

    /** A booking's page: status, what was paid, a pay button while it can be paid. Only its buyer and staff see it. */
    public function result(Request $request, string $ref): Response
    {
        $booking = Booking::findByRef($ref);
        if ($booking === null) {
            return App::notFound();
        }
        if (!Booking::canView($booking, Auth::user())) {
            return Auth::check() ? App::notFound() : Response::redirect('/login?next=' . rawurlencode($request->path));
        }
        $event = Database::one('SELECT slug FROM events_index WHERE id = ?', [$booking['event_id']]);
        $event = $event ? Event::find($event['slug']) : null;
        $snapshot = json_decode((string) $booking['quote_json'], true) ?: [];
        TicketService::issueFor((int) $booking['id']); // a retry, should issuing have failed at payment time
        return Response::view('booking/result', [
            'pageTitle' => t('book.result_title', ['ref' => $booking['ref']]),
            'booking' => $booking,
            'event' => $event,
            'items' => Booking::items((int) $booking['id']),
            'attendees' => Booking::attendees((int) $booking['id']),
            'snapshot' => $snapshot,
            'payable' => $booking['status'] === 'pending_payment' && (string) $booking['hold_expires_at'] > now_utc() && (int) $booking['due_now_cents'] > 0,
            'polling' => $booking['status'] === 'pending_payment' && $request->string('paying') === '1',
            'notices' => $booking['status'] === 'deposit_paid' ? BookingMailer::notices($booking) : [],
            'tickets' => Ticket::forBooking((int) $booking['id'], true),
        ], 'public');
    }

    // ---------------------------------------------------------------- helpers

    /** @return array{0: ?array, 1: ?Response} the event, or a response when booking is not possible */
    private static function open(string $slug): array
    {
        $event = EventController::visible($slug);
        if ($event === null) {
            return [null, App::notFound()];
        }
        $state = Event::bookingState($event);
        if ($state !== 'open' && !Auth::isStaff(Auth::user())) {
            flash('info', t('event.booking_' . $state));
            return [$event, Response::redirect('/e/' . $slug)];
        }
        return [$event, null];
    }

    /** ?package= from a package card on the event page chooses that package, if it is on sale now. */
    private static function choosePackage(FormDefinition $form, array $answers, string $package): array
    {
        $block = $form->blockOfType('package_select');
        if ($package === '' || $block === null || !array_key_exists($package, $form->availablePackages(Clock::now()))) {
            return $answers;
        }
        $answers[$block['id']] = $package;
        return $answers;
    }

    /** A guest on a form that requires an account goes to sign in first. */
    private static function needsLogin(FormDefinition $form, Request $request, ?string $next = null): ?Response
    {
        if (Auth::check() || GuestAccount::allowed($form)) {
            return null;
        }
        return Response::redirect('/login?next=' . rawurlencode($next ?? $request->path));
    }

    /** Drafts of signed-in buyers live in the database, a guest's in the session. */
    private static function draft(?array $user, int $eventId): ?array
    {
        return $user !== null ? Booking::draft((int) $user['id'], $eventId) : ($_SESSION['_guest_drafts'][$eventId] ?? null);
    }

    private static function saveDraft(FormDefinition $form, ?array $user, int $eventId, array $answers, ?string $step): void
    {
        if ($user !== null) {
            Booking::saveDraft($form, (int) $user['id'], $eventId, $answers, $step);
            return;
        }
        $_SESSION['_guest_drafts'][$eventId] = ['answers' => Booking::draftable($form, $answers), 'step' => $step];
    }

    private static function deleteDraft(?array $user, int $eventId): void
    {
        if ($user !== null) {
            Booking::deleteDraft((int) $user['id'], $eventId);
        }
        unset($_SESSION['_guest_drafts'][$eventId]);
    }

    /** @return array{0: Quote, 1: array, 2: array} quote, clean answers, validation errors */
    public static function quoteFor(FormDefinition $form, array $raw, int $eventId, ?\DateTimeImmutable $at = null): array
    {
        $at = ($at ?? Clock::now())->setTimezone($form->timezone());
        [$clean, $errors] = FormValidator::validate($form, $raw, $at);
        $codeBlock = $form->blockOfType('discount_code');
        $codes = $codeBlock !== null ? DiscountCode::forQuote($eventId, (string) ($clean[$codeBlock['id']] ?? '')) : [];
        $quote = PricingEngine::quote($form, $clean, $at, $codes, Booking::remaining($eventId, $form));
        return [$quote, $clean, $errors];
    }

    /** Card 1 starts with the signed-in buyer's name, email and phone. */
    private static function prefill(FormDefinition $form, array $answers, array $user): array
    {
        $block = $form->blockOfType('attendees');
        if ($block === null || empty($block['prefill_first_from_account']) || !empty($answers[$block['id']][0])) {
            return $answers;
        }
        $card = [];
        foreach ((array) $block['fields'] as $f) {
            $v = match (true) {
                $f['type'] === 'email' => $user['email'] ?? null,
                $f['type'] === 'phone' => $user['phone'] ?? null,
                $f['type'] === 'text' && in_array($f['id'], ['full_name', 'name'], true) => $user['name'] ?? null,
                default => null,
            };
            if ($v) {
                $card[$f['id']] = $v;
            }
        }
        $answers[$block['id']][0] = $card;
        return $answers;
    }

    private static function throttle(): bool
    {
        $minute = (int) floor(time() / 60);
        $bucket = $_SESSION['_quote_rate'] ?? ['m' => $minute, 'n' => 0];
        if ($bucket['m'] !== $minute) {
            $bucket = ['m' => $minute, 'n' => 0];
        }
        $bucket['n']++;
        $_SESSION['_quote_rate'] = $bucket;
        return $bucket['n'] <= self::QUOTES_PER_MINUTE;
    }

    private static function firstErrorStep(FormDefinition $form, array $errors): ?string
    {
        foreach (array_keys($errors) as $path) {
            $id = explode('.', (string) $path)[0];
            $f = $form->field($id);
            if ($f !== null) {
                return $f['_step'];
            }
        }
        return null;
    }

    /** A quote message in the current language. */
    public static function message(array $m, FormDefinition $form): string
    {
        $params = $m['params'] ?? [];
        foreach ($params as $k => $v) {
            $params[$k] = is_array($v) ? tr($v) : (string) $v;
        }
        return t($m['key'], $params);
    }

    /** A quote as display strings, for the summary partial and the JSON response. */
    public static function present(Quote $q, FormDefinition $form): array
    {
        $cur = $q->currency;
        $lines = [];
        foreach ($q->lines as $l) {
            $unit = $l['unit_cents'] === 0 ? t('book.free') : money(abs($l['unit_cents']), $cur);
            $detail = match ($l['kind']) {
                'package' => trim(($l['quantity'] > 1 ? $l['quantity'] . ' × ' . $unit : '') . ($l['detail'] ? ' · ' . tr($l['detail']) : ''), ' ·'),
                'surcharge', 'option' => is_array($l['detail'])
                    ? t($l['detail']['per'] === 'night' ? 'book.detail_nights' : 'book.detail_person_nights', ['price' => $unit, 'nights' => $l['detail']['nights'], 'persons' => $l['detail']['persons']])
                    : ($l['quantity'] > 1 ? $l['quantity'] . ' × ' . $unit : ''),
                'code' => $l['detail'] ? t('book.booker', ['name' => (string) $l['detail']]) : '',
                default => $l['quantity'] > 1 ? $l['quantity'] . ' × ' . $unit : '',
            };
            $label = $l['kind'] === 'code' ? t('book.code_line', ['code' => (string) $l['label']]) : tr($l['label']);
            $lines[] = [
                'label' => $label,
                'detail' => $detail,
                'amount' => $l['total_cents'] === 0 ? t('book.free') : ($l['total_cents'] < 0 ? '−' . money(-$l['total_cents'], $cur) : money($l['total_cents'], $cur)),
                'negative' => $l['total_cents'] < 0,
            ];
        }
        return [
            'lines' => $lines,
            'total' => money($q->totalCents, $cur),
            'due_now' => money($q->dueNowCents, $cur),
            'balance' => money($q->balanceCents, $cur),
            'payment_mode' => $q->paymentMode,
            'warnings' => array_map(static fn ($w) => self::message($w, $form), $q->warnings),
            'errors' => array_map(static fn ($e) => ['field' => $e['field'], 'message' => self::message($e, $form)], $q->errors),
        ];
    }

    public static function json(Quote $q, FormDefinition $form): array
    {
        $display = self::present($q, $form);
        $codeBlock = $form->blockOfType('discount_code');
        return [
            'ok' => $q->ok(),
            'persons' => $q->persons,
            'total' => $display['total'],
            'due_now' => $display['due_now'],
            'has_package' => $q->packageId !== null,
            'payment' => [
                'mode' => $q->paymentMode,
                'full_allowed' => $q->fullAllowed,
                'deposit_allowed' => $q->depositCents !== null,
                'full' => money($q->totalCents, $q->currency),
                'deposit' => $q->depositCents !== null ? money($q->depositCents, $q->currency) : null,
                'balance_text' => $q->depositCents !== null ? t('book.deposit_balance', ['amount' => money($q->totalCents - $q->depositCents, $q->currency)]) : '',
            ],
            'codes' => array_map(static fn ($c) => $c['code'], $q->codes),
            'code_errors' => array_values(array_map(static fn ($e) => $e['message'], array_filter($display['errors'], static fn ($e) => $codeBlock !== null && $e['field'] === $codeBlock['id']))),
            'summary_html' => View::render('booking/summary', ['display' => $display]),
        ];
    }
}
