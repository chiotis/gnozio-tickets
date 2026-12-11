<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\Bookings\BookingActions;
use App\Services\Bookings\BookingColumns;
use App\Services\Bookings\BookingExport;
use App\Services\Bookings\BookingFields;
use App\Services\Bookings\BookingQuery;
use App\Services\Export\CsvWriter;
use App\Services\Export\XlsxWriter;
use App\Services\Mail\BookingMailer;
use App\Models\Ticket;
use App\Services\Tickets\TicketService;

/**
 * Back office for bookings (docs/ADMIN_BOOKINGS.md): the data table, the side panel loaded as
 * an HTML fragment, row and bulk actions, saved views, the column chooser and exports.
 * Staff may do everything here except cancelling, changing status and seeing sensitive data,
 * which need an admin.
 */
final class BookingsController
{
    public const BULK = ['mark_paid', 'tag_add', 'tag_remove', 'email', 'status', 'export'];
    private const BULK_ADMIN = ['status'];

    public function index(Request $request): Response
    {
        $query = BookingQuery::fromArray($request->query);
        $eventId = $query->eventId();
        $form = $query->event !== '' ? BookingFields::current($query->event) : null;
        $available = BookingColumns::available($form, $eventId === null);
        $columns = BookingColumns::chosen(self::userId(), $eventId, $available, $eventId === null);
        $rows = $query->rows();
        $totals = $query->totals();
        $ids = array_map('intval', array_column($rows, 'id'));
        $addons = [];
        $attendees = [];
        if ($ids !== []) {
            foreach (Database::all("SELECT booking_id, ref_id, label, quantity FROM booking_items WHERE kind = 'addon' AND booking_id IN (" . BookingQuery::marks($ids) . ') ORDER BY id', $ids) as $r) {
                $addons[(int) $r['booking_id']][] = $r;
            }
            if (array_filter($columns, static fn ($c) => str_starts_with($c, 'a:'))) {
                foreach (Database::all('SELECT * FROM attendees WHERE booking_id IN (' . BookingQuery::marks($ids) . ') ORDER BY position', $ids) as $a) {
                    $attendees[(int) $a['booking_id']][] = $a;
                }
            }
        }
        return Response::view('admin/bookings/index', [
            'pageTitle' => t('bookings.title'),
            'active' => 'bookings',
            'query' => $query,
            'rows' => $rows,
            'totals' => $totals,
            'addons' => $addons,
            'attendees' => $attendees,
            'columns' => $columns,
            'available' => $available,
            'form' => $form,
            'events' => Database::all('SELECT id, slug, title FROM events_index ORDER BY starts_at DESC'),
            'views' => self::views($eventId),
            'presets' => self::presets($query, $form),
            'tags' => BookingActions::allTags(),
            'tiers' => array_column(Database::all('SELECT DISTINCT tier_label FROM bookings WHERE tier_label IS NOT NULL' . ($eventId !== null ? ' AND event_id = ' . (int) $eventId : '') . ' ORDER BY tier_label'), 'tier_label'),
            'return' => self::returnPath($request),
            'open' => (int) $request->string('open'),
            'tab' => $request->string('tab'),
        ]);
    }

    /** /admin/events/<slug>/bookings is the table filtered by that event. */
    public function forEvent(Request $request, string $slug): Response
    {
        return Response::redirect('/admin/bookings?' . http_build_query(['event' => $slug]));
    }

    /** The side panel of one booking, as an HTML fragment. */
    public function panel(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        $return = self::safeReturn($request->string('return'));
        return Response::html(View::render('admin/bookings/panel', [
            'b' => $b,
            'buyer' => Database::one('SELECT id, name, email, phone FROM users WHERE id = ?', [$b['user_id']]),
            'event' => Booking::event($b),
            'items' => Booking::items((int) $b['id']),
            'attendees' => Booking::attendees((int) $b['id']),
            'answers' => BookingFields::bookingAnswers($b),
            'payments' => Database::all('SELECT p.*, u.name AS recorded_name FROM payments p LEFT JOIN users u ON u.id = p.recorded_by WHERE p.booking_id = ? ORDER BY p.id DESC', [$b['id']]),
            'emails' => BookingActions::emails((int) $b['id']),
            'notes' => BookingActions::notes((int) $b['id']),
            'history' => BookingActions::history((string) $b['ref']),
            'tags' => BookingActions::tags((int) $b['id']),
            'allTags' => BookingActions::allTags(),
            'codes' => Database::all('SELECT * FROM booking_codes WHERE booking_id = ?', [$b['id']]),
            'tickets' => Ticket::forBooking((int) $b['id']),
            'ticketsExpected' => BookingFields::form($b)?->issuesTickets() ?? false,
            'return' => $return,
            'tab' => $request->string('tab') ?: 'summary',
            'isAdmin' => Auth::hasRole('admin'),
        ]));
    }

    // ---------------------------------------------------------------- row actions

    public function markBalancePaid(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        $result = BookingActions::markBalancePaid((int) $b['id'], self::method($request), self::paidAt($request), self::ref($request), self::userId(), (bool) $request->input('notify'));
        self::toast($result, t('bookings.toast.balance_paid', ['ref' => $b['ref']]));
        return self::back($request, (int) $b['id'], 'payments');
    }

    public function recordPayment(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        $amount = self::cents($request->string('amount'));
        $result = BookingActions::recordPayment((int) $b['id'], $amount, self::method($request), self::paidAt($request), self::ref($request),
            mb_substr($request->string('note'), 0, 500), self::userId(), (bool) $request->input('notify'));
        self::toast($result, t('bookings.toast.payment_recorded', ['amount' => money(max(0, $amount), (string) $b['currency']), 'ref' => $b['ref']]));
        return self::back($request, (int) $b['id'], 'payments');
    }

    public function cancel(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        self::toast(BookingActions::cancel((int) $b['id'], self::userId(), (bool) $request->input('notify')), t('bookings.toast.cancelled', ['ref' => $b['ref']]));
        return self::back($request, (int) $b['id'], 'summary');
    }

    public function status(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        $status = $request->string('status');
        self::toast(BookingActions::setStatus((int) $b['id'], $status, self::userId(), (bool) $request->input('notify')),
            t('bookings.toast.status', ['ref' => $b['ref'], 'status' => t('bookings.status.' . (in_array($status, BookingQuery::STATUSES, true) ? $status : 'paid'))]));
        return self::back($request, (int) $b['id'], 'summary');
    }

    public function tags(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        if ($request->string('remove') !== '') {
            BookingActions::removeTag((int) $b['id'], $request->string('remove'), self::userId());
        } else {
            foreach (explode(',', $request->string('tag')) as $tag) {
                BookingActions::addTag((int) $b['id'], $tag, self::userId());
            }
        }
        return self::back($request, (int) $b['id'], 'summary');
    }

    public function note(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        if (BookingActions::addNote((int) $b['id'], $request->string('body'), self::userId())) {
            flash('success', t('bookings.toast.note_added'));
        }
        return self::back($request, (int) $b['id'], 'notes');
    }

    public function answers(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        [$result, $info] = BookingActions::updateAnswers((int) $b['id'], is_array($request->post['answers'] ?? null) ? $request->post['answers'] : [], self::userId());
        $result === 'ok' ? flash('success', t($info ? 'bookings.toast.saved' : 'bookings.toast.no_changes')) : flash('error', t('bookings.toast.invalid'));
        return self::back($request, (int) $b['id'], 'summary');
    }

    public function attendee(Request $request, string $id, string $attendeeId): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        [$result, $info] = BookingActions::updateAttendee((int) $b['id'], (int) $attendeeId, $request->post, self::userId(), Auth::hasRole('admin'));
        match ($result) {
            'ok' => flash('success', t($info ? 'bookings.toast.saved' : 'bookings.toast.no_changes')),
            'invalid' => flash('error', t('bookings.toast.invalid')),
            default => flash('error', t('errors.404')),
        };
        return self::back($request, (int) $b['id'], 'attendees');
    }

    /** Show a masked ID number to an admin; every look is in the audit log. */
    public function reveal(Request $request, string $id, string $attendeeId): Response
    {
        $b = self::booking($id);
        $a = $b !== null ? Database::one('SELECT * FROM attendees WHERE id = ? AND booking_id = ?', [(int) $attendeeId, $b['id']]) : null;
        if ($a === null) {
            return Response::json(['error' => 'not_found'], 404);
        }
        BookingActions::audit(self::userId(), $b, 'sensitive_revealed', ['attendee' => (int) $a['position']]);
        $answers = [];
        foreach (BookingFields::attendeeAnswers($b, $a, true) as $fid => $o) {
            if ($o['sensitive']) {
                $answers[$fid] = $o['value'];
            }
        }
        return Response::json(['value' => BookingFields::idNumber($a), 'birth_date' => (string) $a['birth_date'], 'answers' => $answers]);
    }

    // ---------------------------------------------------------------- tickets (M7)

    /** Issue the tickets a confirmed booking is missing, even if its form does not issue them. */
    public function issueTickets(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        if (!in_array($b['status'], Booking::CONSUMING, true)) {
            flash('error', t('tickets.toast.not_confirmed'));
            return self::back($request, (int) $b['id'], 'tickets');
        }
        $n = TicketService::issueFor((int) $b['id'], true);
        if ($n > 0) {
            BookingActions::audit(self::userId(), $b, 'tickets_issued', ['count' => $n]);
        }
        flash($n > 0 ? 'success' : 'info', $n > 0 ? t('tickets.toast.issued', ['n' => $n]) : t('tickets.toast.none_missing'));
        return self::back($request, (int) $b['id'], 'tickets');
    }

    public function reissueTicket(Request $request, string $id, string $ticketId): Response
    {
        [$b, $ticket] = self::ticket($id, $ticketId);
        if ($ticket === null) {
            return App::notFound();
        }
        $new = TicketService::reissue((int) $ticket['id']);
        if ($new !== null) {
            BookingActions::audit(self::userId(), $b, 'ticket_reissued', ['ticket' => $ticket['short_code'] . ' → ' . $new['short_code']]);
            if ((bool) $request->input('notify')) {
                BookingMailer::ticketsChanged((int) $b['id']);
            }
        }
        self::toast($new !== null ? 'ok' : 'not_allowed', t('tickets.toast.reissued', ['code' => $new['short_code'] ?? '']));
        return self::back($request, (int) $b['id'], 'tickets');
    }

    public function renameTicket(Request $request, string $id, string $ticketId): Response
    {
        [$b, $ticket] = self::ticket($id, $ticketId);
        if ($ticket === null) {
            return App::notFound();
        }
        $name = trim($request->string('holder_name'));
        $ok = $name !== $ticket['holder_name'] && TicketService::rename((int) $ticket['id'], $name);
        if ($ok) {
            BookingActions::audit(self::userId(), $b, 'ticket_renamed', ['ticket' => $ticket['short_code']]);
        }
        self::toast($ok ? 'ok' : 'invalid', t('tickets.toast.renamed'));
        return self::back($request, (int) $b['id'], 'tickets');
    }

    public function voidTicket(Request $request, string $id, string $ticketId): Response
    {
        [$b, $ticket] = self::ticket($id, $ticketId);
        if ($ticket === null) {
            return App::notFound();
        }
        $ok = TicketService::void((int) $ticket['id']);
        if ($ok) {
            BookingActions::audit(self::userId(), $b, 'ticket_voided', ['ticket' => $ticket['short_code']]);
        }
        self::toast($ok ? 'ok' : 'already', t('tickets.toast.voided', ['code' => $ticket['short_code']]));
        return self::back($request, (int) $b['id'], 'tickets');
    }

    /** @return array{0: ?array, 1: ?array} the booking and one of its tickets */
    private static function ticket(string $id, string $ticketId): array
    {
        $b = self::booking($id);
        $t = $b !== null && ctype_digit($ticketId) ? Ticket::find((int) $ticketId) : null;
        return $t !== null && (int) $t['booking_id'] === (int) $b['id'] ? [$b, $t] : [$b, null];
    }

    public function email(Request $request, string $id): Response
    {
        $b = self::booking($id);
        if ($b === null) {
            return App::notFound();
        }
        $ok = BookingActions::resend((int) $b['id'], $request->string('template'), self::userId());
        flash($ok ? 'success' : 'error', t($ok ? 'bookings.toast.email_sent' : 'bookings.toast.email_failed'));
        return self::back($request, (int) $b['id'], 'emails');
    }

    // ---------------------------------------------------------------- bulk

    /** Step 1 of a bulk action: what will happen, to how many bookings, and its options. */
    public function bulkConfirm(Request $request): Response
    {
        $action = $request->string('action');
        if (!in_array($action, self::BULK, true) || (in_array($action, self::BULK_ADMIN, true) && !Auth::hasRole('admin'))) {
            flash('error', t('bookings.bulk.choose'));
            return Response::redirect(self::safeReturn($request->string('return')));
        }
        [$query, $ids] = self::selection($request);
        if ($ids === []) {
            flash('error', t('bookings.bulk.none'));
            return Response::redirect(self::safeReturn($request->string('return')));
        }
        $preview = null;
        if ($action === 'email') {
            $data = BookingMailer::data($ids[0]);
            $preview = $data !== null ? BookingMailer::mergeFields($data) : null;
        }
        return Response::view('admin/bookings/bulk', [
            'pageTitle' => t('bookings.bulk.title'),
            'active' => 'bookings',
            'action' => $action,
            'ids' => $ids,
            'all' => $request->string('all') === '1',
            'query' => $query,
            'balance' => $action === 'mark_paid' ? (int) (Database::one('SELECT COALESCE(SUM(MAX(total_cents - paid_cents, 0)), 0) AS s FROM bookings WHERE id IN (' . BookingQuery::marks($ids) . ") AND status IN ('deposit_paid', 'confirmed', 'conflict', 'paid')", $ids)['s'] ?? 0) : 0,
            'preview' => $preview,
            'tags' => BookingActions::allTags(),
            'return' => self::safeReturn($request->string('return')),
            'isAdmin' => Auth::hasRole('admin'),
        ]);
    }

    /** Step 2: run it, one booking at a time, and report the outcome in a toast. */
    public function bulk(Request $request): Response
    {
        $action = $request->string('action');
        $return = self::safeReturn($request->string('return'));
        if (!in_array($action, self::BULK, true) || $action === 'export' || (in_array($action, self::BULK_ADMIN, true) && !Auth::hasRole('admin'))) {
            return Response::redirect($return);
        }
        [, $ids] = self::selection($request);
        $user = self::userId();
        $done = 0;
        $skipped = 0;
        $notify = (bool) $request->input('notify');
        $subject = mb_substr($request->string('subject'), 0, 200);
        $body = mb_substr(is_string($request->post['body'] ?? null) ? $request->post['body'] : '', 0, 10000);
        if ($action === 'email' && $request->string('template') === 'custom' && (trim($subject) === '' || trim($body) === '')) {
            flash('error', t('bookings.bulk.email_empty'));
            return Response::redirect($return);
        }
        foreach (array_chunk($ids, 50) as $chunk) {
            foreach ($chunk as $bookingId) {
                $ok = match ($action) {
                    'mark_paid' => BookingActions::markBalancePaid($bookingId, self::method($request), self::paidAt($request), self::ref($request), $user, $notify) === 'ok',
                    'tag_add' => BookingActions::addTag($bookingId, $request->string('tag'), $user),
                    'tag_remove' => BookingActions::removeTag($bookingId, $request->string('tag'), $user),
                    'status' => BookingActions::setStatus($bookingId, $request->string('status'), $user, $notify) === 'ok',
                    'email' => $request->string('template') === 'custom'
                        ? self::customEmail($bookingId, $subject, $body, $user)
                        : BookingActions::resend($bookingId, $request->string('template'), $user),
                };
                $ok ? $done++ : $skipped++;
            }
        }
        AuditLog::record($user, 'bookings', null, 'bulk_' . $action, ['done' => $done, 'skipped' => $skipped], $request->ip());
        flash($done > 0 ? 'success' : 'warning', t('bookings.bulk.result', ['done' => $done, 'skipped' => $skipped]));
        return Response::redirect($return);
    }

    private static function customEmail(int $bookingId, string $subject, string $body, int $user): bool
    {
        $ok = BookingMailer::custom($bookingId, $subject, $body);
        $b = Booking::find($bookingId);
        if ($b !== null) {
            BookingActions::audit($user, $b, 'email_sent', ['template' => 'custom', 'subject' => $subject, 'ok' => $ok]);
        }
        return $ok;
    }

    // ---------------------------------------------------------------- views, columns, export

    public function saveColumns(Request $request): Response
    {
        $eventId = BookingQuery::fromArray(['event' => $request->string('event')])->eventId();
        if ($request->input('reset')) {
            BookingColumns::reset(self::userId(), $eventId);
        } else {
            BookingColumns::save(self::userId(), $eventId, is_array($request->post['columns'] ?? null) ? $request->post['columns'] : []);
        }
        return Response::redirect(self::safeReturn($request->string('return')));
    }

    public function saveView(Request $request): Response
    {
        $return = self::safeReturn($request->string('return'));
        $name = mb_substr($request->string('name'), 0, 80);
        if ($name === '') {
            flash('error', t('bookings.views.name_required'));
            return Response::redirect($return);
        }
        $query = (string) (parse_url($return, PHP_URL_QUERY) ?? '');
        parse_str($query, $params);
        unset($params['page'], $params['open'], $params['tab']);
        $shared = $request->input('shared') && Auth::hasRole('admin');
        Database::query('INSERT INTO saved_views (user_id, event_id, name, query, shared, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [self::userId(), BookingQuery::fromArray($params)->eventId(), $name, http_build_query($params), $shared ? 1 : 0, now_utc()]);
        flash('success', t('bookings.views.saved', ['name' => $name]));
        return Response::redirect($return);
    }

    public function deleteView(Request $request, string $id): Response
    {
        $view = Database::one('SELECT * FROM saved_views WHERE id = ?', [(int) $id]);
        if ($view !== null && ((int) $view['user_id'] === self::userId() || Auth::hasRole('admin'))) {
            Database::query('DELETE FROM saved_views WHERE id = ?', [(int) $id]);
            flash('success', t('bookings.views.deleted'));
        }
        return Response::redirect(self::safeReturn($request->string('return')));
    }

    /** Exports of the filtered (or selected) bookings: attendees by default, XLSX or CSV. */
    public function export(Request $request): Response
    {
        [$query, $ids] = self::selection($request, false);
        $type = in_array($request->string('type'), BookingExport::TYPES, true) ? $request->string('type') : 'attendees';
        $sensitive = $request->string('sensitive') === '1' && Auth::hasRole('admin');
        if ($ids !== []) {
            $query->only = $ids;
        }
        $table = BookingExport::build($type, $query, $sensitive);
        AuditLog::record(self::userId(), 'bookings', null, 'export', ['type' => $type, 'rows' => count($table['rows']), 'sensitive' => $sensitive,
            'filter' => $query->toArray(['page' => '', 'per' => ''])], $request->ip());
        $name = 'bookings-' . $type . ($query->event !== '' ? '-' . $query->event : '') . '-' . gmdate('Ymd-Hi');
        if ($request->string('format') === 'csv') {
            return Response::text(CsvWriter::build($table['header'], $table['rows'], $table['types']), 'text/csv; charset=UTF-8')
                ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '.csv"');
        }
        $xlsx = (new XlsxWriter())->sheet(t('bookings.export.' . $type), $table['header'], $table['rows'], $table['types'])->toString();
        return Response::text($xlsx, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '.xlsx"');
    }

    // ---------------------------------------------------------------- helpers

    /**
     * The bookings a bulk action or export is about: the ticked ids, or every booking that
     * matches the filter when "all matching" was chosen.
     * @return array{0: BookingQuery, 1: list<int>}
     */
    private static function selection(Request $request, bool $requireSome = true): array
    {
        $query = BookingQuery::fromArray($request->post + $request->query);
        if ($request->string('all') === '1') {
            return [$query, $query->ids()];
        }
        $raw = $request->input('ids', []);
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw)), static fn ($i) => $i > 0)));
        if ($ids === []) {
            return [$query, []];
        }
        $found = array_map('intval', array_column(Database::all('SELECT id FROM bookings WHERE id IN (' . BookingQuery::marks($ids) . ') ORDER BY id', $ids), 'id'));
        return [$query, $found];
    }

    private static function views(?int $eventId): array
    {
        return Database::all('SELECT * FROM saved_views WHERE (user_id = ? OR shared = 1) AND (event_id IS NULL OR event_id IS ? OR ? IS NULL) ORDER BY name COLLATE NOCASE',
            [self::userId(), $eventId, $eventId]);
    }

    /** Built-in views every event gets: open balances, conflicts, awaiting payment, one per add-on. */
    private static function presets(BookingQuery $query, ?\App\Services\Forms\FormDefinition $form): array
    {
        $base = $query->event !== '' ? ['event' => $query->event] : [];
        $out = [
            ['name' => t('bookings.preset.balances'), 'params' => $base + ['status' => 'deposit_paid,confirmed,conflict', 'pay' => 'deposit']],
            ['name' => t('bookings.preset.awaiting'), 'params' => $base + ['status' => 'pending_payment']],
            ['name' => t('bookings.preset.conflicts'), 'params' => $base + ['status' => 'conflict']],
            ['name' => t('bookings.preset.paid'), 'params' => $base + ['status' => 'paid']],
        ];
        foreach ($form !== null ? $form->blocksOfType('addon') : [] as $a) {
            $out[] = ['name' => t('bookings.preset.addon', ['addon' => tr($a['label'] ?? $a['id'])]), 'params' => $base + ['addon' => (string) $a['id'], 'status' => implode(',', BookingQuery::SOLD)]];
        }
        return $out;
    }

    private static function booking(string $id): ?array
    {
        return ctype_digit($id) ? Booking::find((int) $id) : null;
    }

    private static function userId(): int
    {
        return (int) (Auth::user()['id'] ?? 0);
    }

    private static function method(Request $request): string
    {
        return in_array($request->string('method'), BookingActions::METHODS, true) ? $request->string('method') : 'bank';
    }

    /** The payment date staff typed (local day), else now; stored in UTC. */
    private static function paidAt(Request $request): string
    {
        $day = $request->string('paid_on');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            $local = new \DateTimeImmutable($day . ' 12:00', new \DateTimeZone((string) config('app.timezone', 'Europe/Athens')));
            return $local->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }
        return now_utc();
    }

    private static function ref(Request $request): ?string
    {
        $ref = mb_substr($request->string('reference'), 0, 120);
        return $ref !== '' ? $ref : null;
    }

    /** "120", "120.50" or "120,50" in euros → cents (0 when not a positive amount). */
    public static function cents(string $amount): int
    {
        $amount = str_replace([' ', '€'], '', $amount);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $amount)) {
            $amount = str_replace('.', '', $amount); // 1.250,50
        }
        $amount = str_replace(',', '.', $amount);
        return is_numeric($amount) && (float) $amount > 0 ? (int) round((float) $amount * 100) : 0;
    }

    private static function toast(string $result, string $success): void
    {
        match ($result) {
            'ok' => flash('success', $success),
            'nothing_due' => flash('info', t('bookings.toast.nothing_due')),
            'already' => flash('info', t('bookings.toast.already')),
            'invalid' => flash('error', t('bookings.toast.invalid')),
            default => flash('error', t('bookings.toast.not_allowed')),
        };
    }

    /** Back to the table with the same filters, the panel open on the booking and tab. */
    private static function back(Request $request, int $id, string $tab): Response
    {
        $return = self::safeReturn($request->string('return'));
        return Response::redirect($return . (str_contains($return, '?') ? '&' : '?') . http_build_query(['open' => $id, 'tab' => $tab]));
    }

    /** A path back into the bookings table, never anywhere else. */
    public static function safeReturn(string $return): string
    {
        if (!preg_match('#^/admin/bookings(\?[^\s<>"\\\\]*)?$#', $return)) {
            return '/admin/bookings';
        }
        $query = (string) (parse_url($return, PHP_URL_QUERY) ?? '');
        parse_str($query, $params);
        unset($params['open'], $params['tab']);
        return '/admin/bookings' . ($params ? '?' . http_build_query($params) : '');
    }

    /** This page's address without the install folder, for return links. */
    private static function returnPath(Request $request): string
    {
        $params = $request->query;
        unset($params['open'], $params['tab']);
        return '/admin/bookings' . ($params ? '?' . http_build_query($params) : '');
    }
}
