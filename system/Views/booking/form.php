<?php
/**
 * The multi-step booking form, rendered from a FormDefinition. Every step is in the page;
 * public/assets/js/booking.js shows one step at a time, evaluates visible_if (conditions.js),
 * sets the number of attendee cards and asks the server for the price.
 *
 * @var App\Services\Forms\FormDefinition $form
 * @var array $event @var array $answers @var array $errors @var DateTimeImmutable $at
 * @var array $display  initial quote for the summary (BookingController::present)
 * @var string $quoteUrl @var string $submitUrl @var bool $preview @var string|null $step
 * @var array $hidden   extra hidden inputs (name => value)
 * @var array $remaining quota key => places left (null = unlimited), to show "Sold out"
 */
use App\Core\View;
use App\Services\Forms\FormDefinition;

$preview ??= false;
$hidden ??= [];
$step ??= null;
$remaining ??= [];
$tz = $form->timezone();
$currency = $form->currency();
$available = $form->availablePackages($at);
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200 sm:text-sm';
$attendeesBlock = $form->blockOfType('attendees');
$attendeesId = $attendeesBlock['id'] ?? 'attendees';

// How many attendee cards to render: the largest count any source can ask for.
$maxCards = 1;
foreach ((array) ($attendeesBlock['count_from'] ?? []) as $source) {
    $f = $form->field((string) $source);
    if (($f['type'] ?? '') === 'occupancy_select') {
        foreach ((array) $f['options'] as $o) {
            $maxCards = max($maxCards, (int) ($o['persons'] ?? 1));
        }
    } elseif (($f['type'] ?? '') === 'ticket_select') {
        $maxCards = max($maxCards, min(50, array_sum(array_map(static fn ($o) => (int) ($o['max'] ?? 10), (array) $f['options']))));
    } elseif ($f !== null) {
        $maxCards = max($maxCards, min(50, (int) ($f['validation']['max'] ?? 10)));
    }
}

$name = static fn (array $path): string => 'answers[' . implode('][', $path) . ']';
$domId = static fn (array $path): string => 'b-' . implode('-', $path);
$value = static function (array $path) use ($answers) {
    $v = $answers;
    foreach ($path as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) {
            return null;
        }
        $v = $v[$k];
    }
    return $v;
};
$visAttr = static fn ($cond): string => $cond ? ' data-visible-if="' . e(json_encode($cond, JSON_UNESCAPED_UNICODE)) . '"' : '';
$errorText = static function (array $path) use ($errors): string {
    $key = implode('.', $path);
    return isset($errors[$key]) ? '<p class="mt-1 text-sm text-red-600" data-error-for="' . e($key) . '">' . e(t($errors[$key])) . '</p>' : '';
};
$label = static function (array $f, string $for = '') : string {
    $req = !empty($f['required']) ? ' <span class="text-red-600" aria-hidden="true">*</span>' : '';
    $text = tr($f['label'] ?? $f['id']);
    $help = isset($f['help']) ? '<span class="mt-0.5 block text-xs font-normal text-gray-500">' . e(tr($f['help'])) . '</span>' : '';
    return $for !== ''
        ? '<label for="' . e($for) . '" class="mb-1 block text-sm font-medium text-gray-800">' . e($text) . $req . $help . '</label>'
        : '<span class="mb-1 block text-sm font-medium text-gray-800">' . e($text) . $req . $help . '</span>';
};
$priceText = static fn (int $cents): string => $cents === 0 ? t('book.free') : money($cents, $currency);

/** One plain field (text, select, yes_no, ...) at $path. */
$field = static function (array $f, array $path, array $extraCondition = []) use ($name, $domId, $value, $visAttr, $errorText, $label, $input, $event): string {
    $type = $f['type'];
    $id = $domId($path);
    $n = $name($path);
    $v = $value($path);
    $required = !empty($f['required']) ? ' required' : '';
    $cond = $f['visible_if'] ?? null;
    if ($extraCondition) {
        $cond = $cond ? ['all' => [$extraCondition, $cond]] : $extraCondition;
    }
    $rules = (array) ($f['validation'] ?? []);
    ob_start();
    echo '<div class="mt-4" data-field="' . e(implode('.', $path)) . '"' . $visAttr($cond) . '>';
    switch ($type) {
        case 'info':
            $notice = ($f['style'] ?? '') === 'notice';
            echo '<div class="' . ($notice ? 'rounded-lg border border-amber-300 bg-amber-50 p-4 font-bold text-amber-900' : 'text-sm text-gray-700') . '">'
                . nl2br(e(tr($f['text'] ?? $f['label'] ?? ''))) . '</div>';
            break;
        case 'textarea':
            echo $label($f, $id) . '<textarea id="' . e($id) . '" name="' . e($n) . '" rows="3" class="' . e($input) . '"' . $required . '>' . e((string) $v) . '</textarea>';
            break;
        case 'select':
        case 'country':
            if ($type === 'country' && !isset($f['options'])) {
                echo $label($f, $id) . '<input id="' . e($id) . '" name="' . e($n) . '" value="' . e((string) $v) . '" autocomplete="country-name" class="' . e($input) . '"' . $required . '>';
                break;
            }
            echo $label($f, $id) . '<select id="' . e($id) . '" name="' . e($n) . '" class="' . e($input) . '"' . $required . '><option value="">' . e(t('book.choose')) . '</option>';
            foreach (FormDefinition::options($f) as $oid => $olabel) {
                echo '<option value="' . e($oid) . '"' . ((string) $v === (string) $oid ? ' selected' : '') . '>' . e(tr($olabel)) . '</option>';
            }
            echo '</select>';
            break;
        case 'radio':
        case 'yes_no':
            $opts = $type === 'yes_no' ? ['yes' => t('book.yes'), 'no' => t('book.no')] : FormDefinition::options($f);
            echo '<fieldset><legend class="contents">' . $label($f) . '</legend><div class="flex flex-wrap gap-2">';
            foreach ($opts as $oid => $olabel) {
                echo '<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-4 py-2.5 text-sm has-checked:border-(--accent) has-checked:bg-gray-50 has-checked:ring-1 has-checked:ring-(--accent) has-disabled:cursor-not-allowed has-disabled:opacity-40">'
                    . '<input type="radio" name="' . e($n) . '" value="' . e($oid) . '"' . ((string) $v === (string) $oid ? ' checked' : '') . $required . ' class="h-4 w-4 accent-(--accent)">'
                    . e(tr($olabel)) . '</label>';
            }
            echo '</div></fieldset>';
            break;
        case 'checkbox':
            if (isset($f['options'])) {
                echo '<fieldset><legend class="contents">' . $label($f) . '</legend><div class="space-y-2">';
                foreach (FormDefinition::options($f) as $oid => $olabel) {
                    echo '<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="' . e($n) . '[]" value="' . e($oid) . '"'
                        . (in_array((string) $oid, array_map('strval', (array) $v), true) ? ' checked' : '') . ' class="h-4 w-4 accent-(--accent)">' . e(tr($olabel)) . '</label>';
                }
                echo '</div></fieldset>';
                break;
            }
            // fall through to a single checkbox
        case 'terms':
            $link = '';
            if ($type === 'terms') {
                // The event's own terms link, else the site's terms page when it has text.
                $href = $event['terms_url'] ?: (App\Models\Page::published('terms') ? url('/terms') : '');
                $link = $href !== '' ? ' <a href="' . e($href) . '" target="_blank" rel="noopener" class="underline">' . e(t('book.read_terms')) . '</a>' : '';
            }
            echo '<label class="flex items-start gap-3 text-sm text-gray-800"><input type="checkbox" name="' . e($n) . '" value="1"' . ($v ? ' checked' : '') . $required
                . ' class="mt-0.5 h-5 w-5 shrink-0 accent-(--accent)"><span>' . e(tr($f['label'] ?? '')) . (!empty($f['required']) ? ' <span class="text-red-600">*</span>' : '') . $link . '</span></label>';
            break;
        default:
            $htmlType = ['email' => 'email', 'phone' => 'tel', 'date' => 'date', 'number' => 'number'][$type] ?? 'text';
            $auto = ['email' => 'email', 'phone' => 'tel'][$type] ?? ($f['id'] === 'full_name' ? 'name' : 'off');
            $attrs = '';
            if ($type === 'number') {
                $attrs .= isset($rules['min']) ? ' min="' . e((string) $rules['min']) . '"' : '';
                $attrs .= isset($rules['max']) ? ' max="' . e((string) $rules['max']) . '"' : '';
                $attrs .= ' inputmode="numeric"';
                $v ??= $f['default'] ?? null;
            }
            if (isset($rules['pattern']) && is_string($rules['pattern'])) {
                $attrs .= ' pattern="' . e($rules['pattern']) . '"';
            }
            echo $label($f, $id) . '<input id="' . e($id) . '" name="' . e($n) . '" type="' . $htmlType . '" value="' . e(is_scalar($v) ? (string) $v : '') . '" autocomplete="' . $auto . '"' . $attrs . $required . ' class="' . e($input) . '">';
    }
    echo $errorText($path) . '</div>';
    return (string) ob_get_clean();
};

/** A radio card list for package/occupancy/option blocks. */
$cards = static function (array $block, array $options, callable $extra) use ($name, $value, $errorText, $label, $visAttr): string {
    $n = $name([$block['id']]);
    $v = (string) ($value([$block['id']]) ?? '');
    ob_start();
    echo '<fieldset class="mt-2" data-field="' . e($block['id']) . '"' . $visAttr($block['visible_if'] ?? null) . '><legend class="contents">' . $label($block) . '</legend><div class="grid gap-3">';
    foreach ($options as $o) {
        [$attrs, $body] = $extra($o);
        echo '<label class="relative flex cursor-pointer gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm has-checked:border-(--accent) has-checked:ring-2 has-checked:ring-(--accent) has-disabled:cursor-not-allowed has-disabled:opacity-40">'
            . '<input type="radio" name="' . e($n) . '" value="' . e((string) $o['id']) . '"' . ($v === (string) $o['id'] ? ' checked' : '')
            . (!empty($block['required']) || $block['type'] === 'package_select' ? ' required' : '') . $attrs . ' class="mt-1 h-4 w-4 shrink-0 accent-(--accent)">'
            . '<span class="min-w-0 flex-1">' . $body . '</span></label>';
    }
    echo '</div>' . $errorText([$block['id']]) . '</fieldset>';
    return (string) ob_get_clean();
};

$renderBlock = static function (array $block) use ($form, $field, $cards, $available, $at, $tz, $currency, $priceText, $name, $value, $visAttr, $errorText, $label, $input, $maxCards, $attendeesId, $attendeesBlock, $event, $preview, $remaining): string {
    $type = $block['type'];
    switch ($type) {
        case 'ticket_select':
            $code = (string) ($value([$block['id'] . '_code']) ?? '');
            $html = '<fieldset class="mt-2" data-field="' . e($block['id']) . '" data-ticket-select' . $visAttr($block['visible_if'] ?? null) . '><legend class="contents">' . $label($block) . '</legend><div class="grid gap-3">';
            $shown = 0;
            $hasLocked = false;
            foreach ($form->ticketTypes() as $tid => $t) {
                $tid = (string) $tid;
                $access = (string) ($t['access_code'] ?? '');
                $hasLocked = $hasLocked || $access !== '';
                $unlocked = $access === '' || strcasecmp($access, $code) === 0;
                if ((!$unlocked && !$preview) || !$form->ticketAvailable($tid, $at)) {
                    continue;
                }
                $shown++;
                $tier = (array) $form->tierOf($t, $at);
                $left = array_key_exists(FormDefinition::ticketQuota($tid), $remaining) ? $remaining[FormDefinition::ticketQuota($tid)] : null;
                if (isset($t['quota']) && array_key_exists((string) $t['quota'], $remaining) && $remaining[(string) $t['quota']] !== null) {
                    $left = $left === null ? $remaining[(string) $t['quota']] : min($left, $remaining[(string) $t['quota']]);
                }
                $soldOut = $left !== null && $left <= 0;
                $max = max(0, min((int) ($t['max'] ?? 10), $left ?? PHP_INT_MAX));
                $id = 'b-' . $block['id'] . '-' . $tid;
                $v = (int) ($value([$block['id'], $tid]) ?? 0);
                $html .= '<div class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-gray-200 bg-white p-4 shadow-sm' . ($soldOut ? ' opacity-50' : '') . '" data-ticket-type="' . e($tid) . '" data-ticket-label="' . e(tr($t['label'] ?? $tid)) . '">'
                    . '<div class="min-w-0 flex-1"><label for="' . e($id) . '" class="text-base font-semibold text-gray-900">' . e(tr($t['label'] ?? $tid)) . '</label>'
                    . ($access !== '' ? '<span class="mt-1 block w-fit rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">' . e(t('book.ticket_unlocked')) . '</span>' : '');
                if (!empty($t['description'])) {
                    $html .= '<p class="mt-1 text-sm text-gray-600">' . e(tr($t['description'])) . '</p>';
                }
                if (!empty($tier['label'])) {
                    $html .= '<p class="mt-1 text-xs font-medium text-green-700">' . e(tr($tier['label'])) . '</p>';
                }
                if (!empty($tier['next']) && !empty($tier['until'])) {
                    $html .= '<p class="mt-1 text-xs text-gray-500">' . e(t('book.price_rises', ['price' => money((int) $tier['next']['price'], $currency),
                        'date' => format_day($form->date((string) $tier['until'], true)->modify('+1 second'))])) . '</p>';
                }
                if ($soldOut) {
                    $html .= '<p class="mt-1 text-sm font-semibold text-red-700">' . e(t('book.sold_out')) . '</p>';
                } elseif ($left !== null && $left < 10) {
                    $html .= '<p class="mt-1 text-xs font-medium text-amber-700">' . e(t('book.tickets_left', ['n' => $left])) . '</p>';
                }
                $html .= $errorText([$block['id'], $tid]) . '</div>'
                    . '<div class="flex shrink-0 items-center gap-3"><span class="whitespace-nowrap text-base font-semibold text-gray-900">' . e($priceText((int) $tier['price'])) . '</span>'
                    . '<input id="' . e($id) . '" name="' . e($name([$block['id'], $tid])) . '" type="number" inputmode="numeric" min="0" max="' . $max . '" value="' . ($soldOut ? 0 : $v) . '"'
                    . ($soldOut ? ' disabled' : '') . ' class="' . e(str_replace('block w-full', 'block w-20', $input)) . ' text-center" aria-label="' . e(t('book.ticket_quantity', ['type' => tr($t['label'] ?? $tid)])) . '"></div></div>';
            }
            if ($shown === 0) {
                $html .= '<p class="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">' . e(t('book.no_tickets')) . '</p>';
            }
            $html .= '</div>' . $errorText([$block['id']]);
            if ($hasLocked && !$preview) {
                $cid = 'b-' . $block['id'] . '-code';
                $html .= '<div class="mt-4"><label for="' . e($cid) . '" class="mb-1 block text-sm font-medium text-gray-800">' . e(t('book.access_code')) . '</label>'
                    . '<div class="flex gap-2"><input id="' . e($cid) . '" name="' . e($name([$block['id'] . '_code'])) . '" value="' . e($code) . '" autocomplete="off" autocapitalize="characters" class="' . e($input) . '">'
                    . '<button type="button" data-apply-access class="shrink-0 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50">' . e(t('book.apply')) . '</button></div>'
                    . '<p class="mt-1 text-xs text-gray-500">' . e(t('book.access_code_help')) . '</p></div>';
            }
            return $html . '</fieldset>';

        case 'package_select':
            $options = [];
            foreach ($available as $id => $p) {
                $options[] = ['id' => $id] + $p;
            }
            if ($options === []) {
                return '<p class="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">' . e(t('book.no_packages')) . '</p>';
            }
            return $cards($block, $options, static function (array $p) use ($form, $at, $tz, $currency, $priceText): array {
                $tier = $form->tier((string) $p['id'], $at);
                $perPerson = ($p['price_per'] ?? 'person') === 'person';
                $body = '<span class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">'
                    . '<span class="text-base font-semibold text-gray-900">' . e(tr($p['label'] ?? $p['id'])) . '</span>'
                    . '<span class="text-base font-semibold text-gray-900">' . e($priceText((int) $tier['price'])) . ($perPerson ? ' <span class="text-xs font-normal text-gray-500">' . e(t('book.per_person')) . '</span>' : '') . '</span></span>';
                if (!empty($p['badge'])) {
                    $body .= '<span class="mt-1 inline-block rounded-full bg-(--accent) px-2 py-0.5 text-xs font-semibold text-white">' . e(tr($p['badge'])) . '</span>';
                }
                if (!empty($tier['label'])) {
                    $body .= '<span class="mt-1 block text-xs font-medium text-green-700">' . e(tr($tier['label'])) . '</span>';
                }
                if (isset($p['discount'])) {
                    $body .= '<span class="mt-1 block text-sm font-medium text-green-700">' . e(t('book.offer_off', ['amount' => money((int) $p['discount']['amount'], $currency)])) . '</span>';
                }
                if (!empty($p['starts_on'])) {
                    $body .= '<span class="mt-1 block text-sm text-gray-700">' . e(format_days((string) $p['starts_on'], isset($p['ends_on']) ? (string) $p['ends_on'] : null)) . '</span>';
                }
                if (!empty($p['includes'])) {
                    $body .= '<ul class="mt-2 space-y-0.5 text-sm text-gray-600">';
                    foreach ((array) $p['includes'] as $inc) {
                        $body .= '<li class="flex gap-2"><span aria-hidden="true" class="text-(--accent)">✓</span><span>' . e(tr($inc)) . '</span></li>';
                    }
                    $body .= '</ul>';
                }
                if (!empty($tier['next']) && !empty($tier['until'])) {
                    $body .= '<span class="mt-2 block text-xs text-gray-500">' . e(t('book.price_rises', ['price' => money((int) $tier['next']['price'], $currency),
                        'date' => format_day($form->date((string) $tier['until'], true)->modify('+1 second'))])) . '</span>';
                }
                if (isset($p['payment']['deposit'])) {
                    $d = $p['payment']['deposit'];
                    $body .= '<span class="mt-1 block text-xs text-gray-500">' . e(t(($d['per'] ?? 'person') === 'person' ? 'book.deposit_from_pp' : 'book.deposit_from', ['amount' => money((int) $d['amount'], $currency)])) . '</span>';
                }
                if (!empty($p['available_until']) && ($p['sort'] ?? '') === 'top') {
                    $body .= '<span class="mt-1 block text-xs font-medium text-red-700">' . e(t('book.offer_until', ['date' => $form->date((string) $p['available_until'], true)->format('d/m H:i')])) . '</span>';
                }
                $attrs = isset($p['restrict']) ? ' data-restrict="' . e(json_encode($p['restrict'])) . '"' : '';
                return [$attrs, $body];
            });

        case 'occupancy_select':
        case 'option_select':
            $html = $cards($block, (array) $block['options'], static function (array $o) use ($block, $priceText, $currency): array {
                $extra = '';
                if ($block['type'] === 'occupancy_select') {
                    $s = $o['surcharge'] ?? null;
                    if ($s && (int) $s['amount'] > 0) {
                        $extra = '+' . money((int) $s['amount'], $currency) . ' ' . t('book.surcharge_per.' . ($s['per'] ?? 'booking'));
                    }
                    $attrs = ' data-persons="' . (int) ($o['persons'] ?? 1) . '"';
                } else {
                    $per = $o['per'] ?? 'booking';
                    $extra = (int) ($o['price'] ?? 0) > 0 ? '+' . money((int) $o['price'], $currency) . ($per !== 'booking' ? ' ' . t('book.surcharge_per.' . $per) : '') : '';
                    $attrs = '';
                }
                $body = '<span class="flex flex-wrap items-baseline justify-between gap-x-3"><span class="font-medium text-gray-900">' . e(tr($o['label'] ?? $o['id'])) . '</span>'
                    . ($extra !== '' ? '<span class="text-sm text-gray-700">' . e($extra) . '</span>' : '') . '</span>';
                if (!empty($o['help'])) {
                    $body .= '<span class="mt-1 block text-sm text-gray-600">' . e(tr($o['help'])) . '</span>';
                }
                return [$attrs, $body];
            });
            foreach ((array) $block['options'] as $o) {
                foreach ((array) ($o['fields'] ?? []) as $nested) {
                    $html .= $field($nested, [$nested['id']], ['field' => $block['id'], 'eq' => $o['id']]);
                }
            }
            return $html;

        case 'number':
        case 'text': case 'textarea': case 'email': case 'phone': case 'date': case 'select': case 'radio':
        case 'checkbox': case 'yes_no': case 'country': case 'id_document': case 'info': case 'terms':
            return $field($block, [$block['id']]);

        case 'addon':
            $price = (int) ($block['price'] ?? 0);
            $per = $block['per'] ?? 'booking';
            $priceLabel = $price === 0 ? t('book.free') : '+' . money($price, $currency) . ($per === 'person' ? ' ' . t('book.per_person') : '');
            $head = '<div class="flex flex-wrap items-baseline justify-between gap-x-3"><span class="font-medium text-gray-900">' . e(tr($block['label'] ?? $block['id']))
                . (!empty($block['required']) ? ' <span class="text-red-600">*</span>' : '') . '</span><span class="text-sm font-medium text-gray-700">' . e($priceLabel) . '</span></div>'
                . (isset($block['help']) ? '<p class="mt-1 text-sm text-gray-600">' . e(tr($block['help'])) . '</p>' : '');
            $one = static function (array $path, string $rowLabel) use ($block, $field): string {
                $input = $block['input'] ?? 'yes_no';
                $f = ['type' => $input === 'quantity' ? 'number' : ($input === 'checkbox' ? 'checkbox' : 'yes_no'), 'id' => $block['id'],
                    'label' => $input === 'checkbox' ? t('book.addon_take') : $rowLabel, 'required' => !empty($block['required']) && $input === 'yes_no',
                    'validation' => ['min' => 0, 'max' => $block['max'] ?? 20]];
                return $field($f, $path);
            };
            $html = '<div class="mt-4 rounded-xl border border-gray-200 p-4" data-field="' . e($block['id']) . '"' . $visAttr($block['visible_if'] ?? null) . '>' . $head;
            if ($per === 'person' && $attendeesBlock !== null) {
                for ($i = 0; $i < $maxCards; $i++) {
                    $html .= '<div data-attendee="' . $i . '"' . (isset($block['visible_if']) ? $visAttr($block['visible_if']) : '') . '>'
                        . $one([$attendeesId, (string) $i, $block['id']], t('book.attendee_n', ['n' => $i + 1])) . '</div>';
                }
            } else {
                $html .= $one([$block['id']], tr($block['label'] ?? ''));
            }
            return $html . '</div>';

        case 'attendees':
            $html = '<div data-attendees data-count-from="' . e(json_encode(array_values((array) ($block['count_from'] ?? [])))) . '" data-min="' . (int) ($block['min'] ?? 1) . '">';
            for ($i = 0; $i < $maxCards; $i++) {
                $html .= '<div class="mt-4 rounded-xl border border-gray-200 p-4 sm:p-5" data-attendee="' . $i . '">'
                    . '<h3 class="font-semibold text-gray-900">' . e(t($form->ticketBlock() !== null ? 'book.ticket_n' : 'book.attendee_n', ['n' => $i + 1]))
                    . ' <span class="text-sm font-normal text-gray-500" data-ticket-of></span>'
                    . ($i === 0 && $form->ticketBlock() === null ? ' <span class="text-sm font-normal text-gray-500">' . e(t('book.attendee_you')) . '</span>' : '') . '</h3>';
                foreach ((array) $block['fields'] as $f) {
                    $html .= $field($f, [$attendeesId, (string) $i, $f['id']]);
                }
                $html .= '</div>';
            }
            return $html . '</div>';

        case 'discount_code':
            $id = 'b-' . $block['id'];
            return '<div class="mt-4" data-field="' . e($block['id']) . '"' . $visAttr($block['visible_if'] ?? null) . '>' . $label($block + ['label' => t('book.code')], $id)
                . '<div class="flex gap-2"><input id="' . e($id) . '" name="' . e($name([$block['id']])) . '" value="' . e((string) $value([$block['id']])) . '" autocomplete="off" autocapitalize="characters" class="' . e($input) . ' uppercase">'
                . '<button type="button" data-apply-code class="shrink-0 rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50">' . e(t('book.apply')) . '</button></div>'
                . '<p class="mt-1 text-xs text-gray-500">' . e(t('book.code_help')) . '</p>'
                . '<p class="mt-1 hidden text-sm text-red-600" data-code-error></p><p class="mt-1 hidden text-sm text-green-700" data-code-ok data-text="' . e(t('book.code_applied')) . ' "></p>' . $errorText([$block['id']]) . '</div>';

        case 'payment_option':
            $v = (string) ($value([$block['id']]) ?? 'full');
            $n = $name([$block['id']]);
            $radio = static fn (string $mode, string $text) => '<label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-gray-200 p-4 has-checked:border-(--accent) has-checked:ring-2 has-checked:ring-(--accent)" data-pay="' . $mode . '">'
                . '<span class="flex items-center gap-3"><input type="radio" name="' . e($n) . '" value="' . $mode . '"' . ($v === $mode ? ' checked' : '') . ' class="h-4 w-4 accent-(--accent)"><span class="font-medium text-gray-900">' . e($text) . '</span></span>'
                . '<span class="font-semibold text-gray-900" data-pay-amount="' . $mode . '"></span></label>';
            $instructions = tr($event['balance_instructions'] ?? '');
            return '<fieldset class="mt-6" data-field="' . e($block['id']) . '"' . $visAttr($block['visible_if'] ?? null) . '><legend class="mb-2 text-sm font-medium text-gray-800">' . e(t('book.payment')) . '</legend><div class="grid gap-3">'
                . $radio('full', t('book.pay_full')) . $radio('deposit', t('book.pay_deposit')) . '</div>'
                . '<div class="mt-3 hidden rounded-lg bg-gray-50 p-4 text-sm text-gray-700" data-deposit-info><p data-deposit-balance class="font-medium"></p>'
                . ($instructions !== '' ? '<p class="mt-2 whitespace-pre-line">' . e($instructions) . '</p>' : '') . '</div></fieldset>';

        case 'summary':
            return '<div class="mt-6 rounded-xl border border-gray-200 bg-gray-50 p-4 lg:hidden" data-summary-copy></div>';
    }
    return '';
};
$steps = $form->steps();
?>
<form method="post" action="<?= e($submitUrl) ?>" data-booking data-quote-url="<?= e($quoteUrl) ?>" data-preview="<?= $preview ? '1' : '0' ?>"
      data-start-step="<?= e((string) ($step ?? '')) ?>" data-busy="<?= e(t('book.submitting')) ?>" class="<?= $preview ? '' : 'lg:grid lg:grid-cols-3 lg:gap-8' ?>">
    <?= csrf_field() ?>
    <?php foreach ($hidden as $hName => $hValue): ?>
        <input type="hidden" name="<?= e($hName) ?>" value="<?= e($hValue) ?>">
    <?php endforeach; ?>
    <input type="hidden" name="step" value="<?= e((string) ($step ?? '')) ?>" data-step-input>
    <div class="<?= $preview ? '' : 'lg:col-span-2' ?>">
        <ol class="mb-6 flex flex-wrap gap-x-4 gap-y-2 text-sm" data-step-nav aria-label="<?= e(t('book.steps')) ?>">
            <?php foreach ($steps as $i => $s): ?>
                <li data-step-tab="<?= e($s['id']) ?>"<?= $visAttr($s['visible_if'] ?? null) ?> class="flex items-center gap-2 text-gray-500">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full border border-current text-xs font-semibold" data-step-number><?= $i + 1 ?></span>
                    <span class="hidden sm:inline"><?= e(tr($s['title'])) ?></span>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php foreach ($steps as $s): ?>
            <section data-step="<?= e($s['id']) ?>"<?= $visAttr($s['visible_if'] ?? null) ?> class="mb-8" aria-labelledby="step-<?= e($s['id']) ?>">
                <h2 id="step-<?= e($s['id']) ?>" class="text-xl font-semibold text-gray-900"><?= e(tr($s['title'])) ?></h2>
                <?php foreach ($s['blocks'] as $block): ?>
                    <?= $renderBlock($form->field((string) $block['id']) ?? $block) ?>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
        <div class="flex items-center justify-between gap-3 border-t border-gray-200 pt-5">
            <button type="button" data-step-back class="invisible rounded-lg px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-100">← <?= e(t('book.back')) ?></button>
            <button type="button" data-step-next class="hidden rounded-lg bg-gray-900 px-6 py-3 text-base font-semibold text-white hover:bg-gray-800"><?= e(t('book.next')) ?> →</button>
            <?php if (!$preview): ?>
                <button type="submit" data-step-submit class="rounded-lg bg-(--accent) px-6 py-3 text-base font-semibold text-white shadow-sm hover:opacity-90"><?= e(t('book.continue_to_payment')) ?></button>
            <?php else: ?>
                <span data-step-submit class="rounded-lg bg-gray-200 px-6 py-3 text-sm font-semibold text-gray-600"><?= e(t('book.continue_to_payment')) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <aside class="<?= $preview ? 'mt-6' : 'hidden lg:block' ?>">
        <div class="sticky top-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" data-summary aria-live="polite">
            <?= View::render('booking/summary', ['display' => $display]) ?>
        </div>
    </aside>
    <?php if (!$preview): ?>
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur lg:hidden" data-summary-bar>
        <div class="mx-auto flex max-w-2xl items-center justify-between gap-3 text-sm">
            <span class="text-gray-600"><?= e(t('book.total')) ?> <strong class="text-base text-gray-900" data-bar-total><?= e($display['total'] ?? '–') ?></strong></span>
            <span class="text-gray-600" data-bar-due-wrap><?= e(t('book.due_now')) ?> <strong class="text-base text-gray-900" data-bar-due><?= e($display['due_now'] ?? '–') ?></strong></span>
        </div>
    </div>
    <?php endif; ?>
</form>
