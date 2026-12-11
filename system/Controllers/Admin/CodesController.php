<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\DiscountCode;

/** Discount and booker codes: list, create and edit in an off-canvas panel, delete unused ones. */
final class CodesController
{
    public function index(Request $request): Response
    {
        $q = mb_strtoupper($request->string('q'));
        $codes = array_values(array_filter(DiscountCode::all(), static fn ($c) => $q === '' || str_contains(mb_strtoupper($c['code'] . ' ' . $c['booker']), $q)));
        return Response::view('admin/codes/index', [
            'pageTitle' => t('codes.title'),
            'active' => 'codes',
            'codes' => $codes,
            'events' => Database::all('SELECT id, title FROM events_index ORDER BY starts_at DESC'),
            'q' => $request->string('q'),
        ]);
    }

    public function store(Request $request): Response
    {
        return $this->persist($request, null);
    }

    public function update(Request $request, string $id): Response
    {
        if (DiscountCode::find((int) $id) === null) {
            return App::notFound();
        }
        return $this->persist($request, (int) $id);
    }

    public function destroy(Request $request, string $id): Response
    {
        $code = DiscountCode::find((int) $id);
        if ($code === null) {
            return App::notFound();
        }
        if (DiscountCode::everUsed((int) $id)) {
            DiscountCode::save(['active' => 0] + self::row($code), (int) $id);
            flash('info', t('codes.deactivated'));
        } else {
            DiscountCode::delete((int) $id);
            flash('success', t('codes.deleted'));
        }
        AuditLog::record((int) Auth::user()['id'], 'discount_code', $code['code'], 'delete', [], $request->ip());
        return Response::redirect('/admin/codes');
    }

    private function persist(Request $request, ?int $id): Response
    {
        [$data, $error] = self::validate($request, $id);
        if ($error !== null) {
            flash('error', $error);
            return Response::redirect('/admin/codes');
        }
        $id = DiscountCode::save($data, $id);
        AuditLog::record((int) Auth::user()['id'], 'discount_code', $data['code'], 'save', ['id' => $id], $request->ip());
        flash('success', t('codes.saved', ['code' => $data['code']]));
        return Response::redirect('/admin/codes');
    }

    /** @return array{0: array, 1: ?string} data for DiscountCode::save, or an error message */
    public static function validate(Request $request, ?int $id): array
    {
        $tz = (string) config('app.timezone', 'Europe/Athens');
        $code = mb_strtoupper(preg_replace('/\s+/', '', $request->string('code')) ?? '');
        $type = $request->string('type') === 'percent' ? 'percent' : 'fixed';
        $eventId = (int) $request->string('event_id') ?: null;
        $amountRaw = str_replace(',', '.', $request->string('amount'));
        $data = [
            'event_id' => $eventId,
            'code' => $code,
            'booker' => mb_substr($request->string('booker'), 0, 120),
            'type' => $type,
            'amount' => $type === 'percent' ? (int) $amountRaw : (int) round((float) $amountRaw * 100),
            'per' => $type === 'fixed' && $request->string('per') === 'person' ? 'person' : 'booking',
            'valid_from' => EventsController::toUtc($request->string('valid_from'), $tz),
            'valid_until' => EventsController::toUtc($request->string('valid_until'), $tz),
            'packages_json' => json_encode(array_values(array_filter(array_map('trim', explode(',', $request->string('packages'))), static fn ($p) => preg_match('/^[a-z][a-z0-9_]*$/', $p)))),
            'max_uses' => $request->string('max_uses') === '' ? null : max(1, (int) $request->string('max_uses')),
            'stackable' => $request->input('stackable') ? 1 : 0,
            'priority' => (int) $request->string('priority'),
            'active' => $request->input('active') ? 1 : 0,
        ];
        $error = match (true) {
            !preg_match('/^[A-Z0-9_-]{2,40}$/', $code) => t('codes.error.code'),
            DiscountCode::exists($code, $eventId, $id) => t('codes.error.taken', ['code' => $code]),
            !is_numeric($amountRaw) || $data['amount'] <= 0 => t('codes.error.amount'),
            $type === 'percent' && $data['amount'] > 100 => t('codes.error.percent'),
            $data['valid_from'] && $data['valid_until'] && $data['valid_until'] < $data['valid_from'] => t('codes.error.dates'),
            default => null,
        };
        return [$data, $error];
    }

    private static function row(array $c): array
    {
        return array_intersect_key($c, array_flip(['event_id', 'code', 'booker', 'type', 'amount', 'per', 'valid_from', 'valid_until', 'packages_json', 'max_uses', 'stackable', 'priority', 'active']));
    }
}
