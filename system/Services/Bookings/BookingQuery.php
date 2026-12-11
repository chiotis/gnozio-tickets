<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Database;

/**
 * The filter state of the bookings table, read from (and written back to) the URL, and the
 * SQL it stands for. docs/ADMIN_BOOKINGS.md §1. Everything goes through prepared statements;
 * sort columns come from a fixed list.
 */
final class BookingQuery
{
    public const STATUSES = ['pending_payment', 'confirmed', 'deposit_paid', 'paid', 'conflict', 'cancelled', 'expired'];
    public const PAY_STATES = ['unpaid', 'deposit', 'full', 'over'];
    public const PER_PAGE = [25, 50, 100, 250];
    public const SORTS = [
        'ref' => 'b.ref', 'created' => 'b.created_at', 'booker' => 'u.name COLLATE NOCASE', 'event' => 'e.starts_at',
        'package' => 'b.package_id', 'persons' => 'b.persons', 'total' => 'b.total_cents', 'paid' => 'b.paid_cents',
        'balance' => '(b.total_cents - b.paid_cents)', 'status' => 'b.status',
    ];
    /** Statuses whose money is real (for reports and totals that mean "sold"). */
    public const SOLD = ['confirmed', 'deposit_paid', 'paid', 'conflict'];

    public string $q = '';
    public string $event = '';
    /** @var list<string> */
    public array $status = [];
    /** @var list<string> */
    public array $package = [];
    public string $occupancy = '';
    public string $addon = '';
    public string $pay = '';
    public bool $overdue = false;
    public string $code = '';
    public string $booker = '';
    public string $from = '';
    public string $to = '';
    public string $tier = '';
    public bool $notes = false;
    public string $tag = '';
    public string $sort = 'created';
    public string $dir = 'desc';
    public int $per = 50;
    public int $page = 1;
    /** @var list<int> when set, only these bookings (bulk actions and "export selected") */
    public array $only = [];

    public static function fromArray(array $in): self
    {
        $q = new self();
        $str = static fn (string $k, int $max = 120): string => is_string($in[$k] ?? null) ? mb_substr(trim($in[$k]), 0, $max) : '';
        $list = static fn (string $k): array => array_values(array_filter(array_map('strval', is_array($in[$k] ?? null) ? $in[$k] : (($in[$k] ?? '') !== '' && is_string($in[$k]) ? explode(',', $in[$k]) : [])),
            static fn ($v) => preg_match('/^[a-z0-9_]{1,64}$/', $v) === 1));
        $q->q = $str('q', 200);
        $q->event = preg_match('/^[a-z0-9-]{1,80}$/', $str('event')) ? $str('event') : '';
        $q->status = array_values(array_intersect($list('status'), self::STATUSES));
        $q->package = $list('package');
        $q->occupancy = preg_match('/^[a-z0-9_]{1,64}$/', $str('occupancy')) ? $str('occupancy') : '';
        $q->addon = preg_match('/^[a-z0-9_]{1,64}$/', $str('addon')) ? $str('addon') : '';
        $q->pay = in_array($str('pay'), self::PAY_STATES, true) ? $str('pay') : '';
        $q->overdue = $str('overdue') === '1';
        $q->code = mb_strtoupper($str('code', 40));
        $q->booker = $str('booker');
        $q->from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $str('from')) ? $str('from') : '';
        $q->to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $str('to')) ? $str('to') : '';
        $q->tier = $str('tier');
        $q->notes = $str('notes') === '1';
        $q->tag = $str('tag', 40);
        $q->sort = isset(self::SORTS[$str('sort')]) ? $str('sort') : 'created';
        $q->dir = $str('dir') === 'asc' ? 'asc' : 'desc';
        $q->per = in_array((int) $str('per'), self::PER_PAGE, true) ? (int) $str('per') : 50;
        $q->page = max(1, (int) $str('page'));
        return $q;
    }

    /** The filter as URL parameters (empty values left out), with $override applied. */
    public function toArray(array $override = []): array
    {
        $out = [
            'q' => $this->q, 'event' => $this->event, 'status' => implode(',', $this->status), 'package' => implode(',', $this->package),
            'occupancy' => $this->occupancy, 'addon' => $this->addon, 'pay' => $this->pay, 'overdue' => $this->overdue ? '1' : '',
            'code' => $this->code, 'booker' => $this->booker, 'from' => $this->from, 'to' => $this->to, 'tier' => $this->tier,
            'notes' => $this->notes ? '1' : '', 'tag' => $this->tag,
            'sort' => $this->sort === 'created' ? '' : $this->sort, 'dir' => $this->dir === 'desc' ? '' : $this->dir,
            'per' => $this->per === 50 ? '' : (string) $this->per, 'page' => $this->page === 1 ? '' : (string) $this->page,
        ];
        $out = array_merge($out, $override);
        return array_filter($out, static fn ($v) => $v !== '' && $v !== null);
    }

    public function url(array $override = [], string $path = '/admin/bookings'): string
    {
        $query = http_build_query($this->toArray($override));
        return url($path) . ($query !== '' ? '?' . $query : '');
    }

    /** Is any filter (not sort or paging) set? */
    public function filtered(): bool
    {
        return array_diff_key($this->toArray(), array_flip(['sort', 'dir', 'per', 'page', 'event', 'q'])) !== [];
    }

    public function eventId(): ?int
    {
        if ($this->event === '') {
            return null;
        }
        $row = Database::one('SELECT id FROM events_index WHERE slug = ?', [$this->event]);
        return $row !== null ? (int) $row['id'] : -1;
    }

    /** @return array{0: string, 1: array} WHERE clause (without the keyword) and its parameters */
    public function where(?string $now = null): array
    {
        $now ??= now_utc();
        $w = [];
        $p = [];
        if ($this->only !== []) {
            $w[] = 'b.id IN (' . self::marks($this->only) . ')';
            array_push($p, ...$this->only);
        }
        if ($this->q !== '') {
            $w[] = "b.search_text LIKE ? ESCAPE '\\'";
            $p[] = BookingSearch::pattern($this->q);
        }
        if (($eventId = $this->eventId()) !== null) {
            $w[] = 'b.event_id = ?';
            $p[] = $eventId;
        }
        if ($this->status !== []) {
            $w[] = 'b.status IN (' . self::marks($this->status) . ')';
            array_push($p, ...$this->status);
        } elseif ($this->only === []) {
            $w[] = "b.status <> 'expired'"; // expired bookings never had a deal: hidden unless asked for
        }
        if ($this->package !== []) {
            $w[] = 'b.package_id IN (' . self::marks($this->package) . ')';
            array_push($p, ...$this->package);
        }
        if ($this->occupancy !== '') {
            $w[] = 'b.occupancy_id = ?';
            $p[] = $this->occupancy;
        }
        if ($this->addon !== '') {
            $w[] = "EXISTS (SELECT 1 FROM booking_items i WHERE i.booking_id = b.id AND i.kind = 'addon' AND i.ref_id = ? AND i.quantity > 0)";
            $p[] = $this->addon;
        }
        $w[] = match ($this->pay) {
            'unpaid' => 'b.paid_cents <= 0',
            'deposit' => 'b.paid_cents > 0 AND b.paid_cents < b.total_cents',
            'full' => 'b.paid_cents = b.total_cents AND b.paid_cents > 0',
            'over' => 'b.paid_cents > b.total_cents',
            default => '1 = 1',
        };
        if ($this->overdue) {
            $w[] = "b.paid_cents < b.total_cents AND b.balance_due_at IS NOT NULL AND b.balance_due_at < ? AND b.status IN ('deposit_paid', 'confirmed', 'conflict')";
            $p[] = $now;
        }
        if ($this->code !== '') {
            $w[] = 'EXISTS (SELECT 1 FROM booking_codes c WHERE c.booking_id = b.id AND c.code = ? COLLATE NOCASE)';
            $p[] = $this->code;
        }
        if ($this->booker !== '') {
            $w[] = 'EXISTS (SELECT 1 FROM booking_codes c WHERE c.booking_id = b.id AND c.booker = ? COLLATE NOCASE)';
            $p[] = $this->booker;
        }
        if ($this->from !== '') {
            $w[] = 'b.created_at >= ?';
            $p[] = self::localDayToUtc($this->from, false);
        }
        if ($this->to !== '') {
            $w[] = 'b.created_at <= ?';
            $p[] = self::localDayToUtc($this->to, true);
        }
        if ($this->tier !== '') {
            $w[] = 'b.tier_label = ?';
            $p[] = $this->tier;
        }
        if ($this->notes) {
            $w[] = 'EXISTS (SELECT 1 FROM booking_notes n WHERE n.booking_id = b.id)';
        }
        if ($this->tag !== '') {
            $w[] = 'EXISTS (SELECT 1 FROM booking_tags t WHERE t.booking_id = b.id AND t.tag = ?)';
            $p[] = $this->tag;
        }
        return [implode(' AND ', $w), $p];
    }

    private const FROM = ' FROM bookings b LEFT JOIN users u ON u.id = b.user_id LEFT JOIN events_index e ON e.id = b.event_id ';

    /** Bookings, persons and money of the whole filtered set. */
    public function totals(): array
    {
        [$where, $params] = $this->where();
        $row = Database::one('SELECT COUNT(*) AS bookings, COALESCE(SUM(b.persons), 0) AS persons, COALESCE(SUM(b.total_cents), 0) AS total,
            COALESCE(SUM(b.paid_cents), 0) AS paid, COALESCE(SUM(MAX(b.total_cents - b.paid_cents, 0)), 0) AS balance' . self::FROM . 'WHERE ' . $where, $params) ?? [];
        return array_map('intval', $row);
    }

    /** One page of rows, with the buyer, event, codes, attendee names, tags and note count. */
    public function rows(?int $limit = null, ?int $offset = null): array
    {
        [$where, $params] = $this->where();
        $limit ??= $this->per;
        $offset ??= ($this->page - 1) * $this->per;
        return Database::all(
            'SELECT b.*, u.name AS buyer_name, u.email AS buyer_email, u.phone AS buyer_phone, e.slug AS event_slug, e.title AS event_title,
                (SELECT GROUP_CONCAT(c.code, \', \') FROM booking_codes c WHERE c.booking_id = b.id) AS codes,
                (SELECT GROUP_CONCAT(c.booker, \', \') FROM booking_codes c WHERE c.booking_id = b.id AND c.booker IS NOT NULL AND c.booker <> \'\') AS bookers,
                (SELECT GROUP_CONCAT(a.name, \', \') FROM attendees a WHERE a.booking_id = b.id) AS attendee_names,
                (SELECT GROUP_CONCAT(t.tag, \', \') FROM booking_tags t WHERE t.booking_id = b.id) AS tags,
                (SELECT COUNT(*) FROM booking_notes n WHERE n.booking_id = b.id) AS note_count'
            . self::FROM . 'WHERE ' . $where . ' ORDER BY ' . self::SORTS[$this->sort] . ' ' . strtoupper($this->dir) . ', b.id ' . strtoupper($this->dir)
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params
        );
    }

    /** Ids of every booking that matches (bulk actions on "all N matching"). @return list<int> */
    public function ids(int $max = 5000): array
    {
        [$where, $params] = $this->where();
        return array_map('intval', array_column(Database::all('SELECT b.id' . self::FROM . 'WHERE ' . $where . ' ORDER BY b.id LIMIT ' . $max, $params), 'id'));
    }

    /** "?, ?, ?" for an IN list. */
    public static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    public static function localDayToUtc(string $day, bool $endOfDay): string
    {
        $tz = new \DateTimeZone((string) config('app.timezone', 'Europe/Athens'));
        $d = new \DateTimeImmutable($day . ($endOfDay ? ' 23:59:59' : ' 00:00:00'), $tz);
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** "unpaid" | "deposit" | "full" | "over" for one booking. */
    public static function payState(array $b): string
    {
        $paid = (int) $b['paid_cents'];
        $total = (int) $b['total_cents'];
        return match (true) {
            $paid > $total => 'over',
            $paid <= 0 => $total === 0 ? 'full' : 'unpaid',
            $paid < $total => 'deposit',
            default => 'full',
        };
    }
}
