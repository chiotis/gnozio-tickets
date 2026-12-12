<?php
/** Locations, schedule and FAQ: lists of rows that can be added, removed and reordered (vanilla JS repeater). @var array $event @var array $errors */
include __DIR__ . '/_form.php';
$input = 'block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200';
$langs = array_keys(App\Core\Lang::AVAILABLE);

/** A pair of EL/EN inputs for one translatable value inside a row. */
$tr = static function (string $name, string $label, mixed $value, bool $textarea = false) use ($input, $langs): string {
    $html = '<div><span class="mb-1 block text-xs font-medium text-gray-600">' . e($label) . '</span><div class="grid grid-cols-1 gap-2 sm:grid-cols-2">';
    foreach ($langs as $code) {
        $v = is_array($value) ? (string) ($value[$code] ?? '') : '';
        $attrs = 'name="' . e($name . '[' . $code . ']') . '" lang="' . $code . '" placeholder="' . strtoupper($code) . '" aria-label="' . e($label . ' (' . strtoupper($code) . ')') . '"';
        $html .= $textarea ? '<textarea rows="2" ' . $attrs . ' class="' . $input . '">' . e($v) . '</textarea>' : '<input type="text" ' . $attrs . ' value="' . e($v) . '" class="' . $input . '">';
    }
    return $html . '</div></div>';
};
$plain = static fn (string $name, string $label, mixed $value, string $type = 'text', string $extra = '') => '<label class="block"><span class="mb-1 block text-xs font-medium text-gray-600">' . e($label) . '</span>'
    . '<input type="' . $type . '" name="' . e($name) . '" value="' . e((string) $value) . '" ' . $extra . ' class="' . $input . '"></label>';
$row = static fn (string $inner, bool $movable = true): string => '<div data-repeater-row class="relative space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4 pr-12">' . $inner
    . '<div class="absolute right-2 top-2 flex flex-col items-center gap-1">'
    . '<button type="button" data-repeater-remove class="rounded p-1.5 text-gray-500 hover:bg-white hover:text-red-600" aria-label="' . e(t('app.remove')) . '" title="' . e(t('app.remove')) . '">✕</button>'
    . (!$movable ? '' : '<button type="button" data-repeater-move="up" class="rounded p-1.5 text-gray-500 hover:bg-white hover:text-gray-900" aria-label="' . e(t('app.move_up')) . '" title="' . e(t('app.move_up')) . '">↑</button>'
    . '<button type="button" data-repeater-move="down" class="rounded p-1.5 text-gray-500 hover:bg-white hover:text-gray-900" aria-label="' . e(t('app.move_down')) . '" title="' . e(t('app.move_down')) . '">↓</button>')
    . '</div></div>';

$rows = [
    'locations' => static fn (string $i, array $v) => $row(
        $tr("locations[$i][name]", t('events.field.place_name'), $v['name'] ?? [])
        . $tr("locations[$i][address]", t('events.field.address'), $v['address'] ?? [])
        . '<div class="grid grid-cols-2 gap-2">' . $plain("locations[$i][lat]", t('events.field.lat'), $v['lat'] ?? '', 'text', 'inputmode="decimal"')
        . $plain("locations[$i][lng]", t('events.field.lng'), $v['lng'] ?? '', 'text', 'inputmode="decimal"') . '</div>'
    ),
    'schedule' => static fn (string $i, array $v) => $row(
        '<div class="grid grid-cols-2 gap-2 sm:w-1/2">' . $plain("schedule[$i][date]", t('events.field.date'), $v['date'] ?? '', 'date')
        . $plain("schedule[$i][time]", t('events.field.time'), $v['time'] ?? '', 'time') . '</div>'
        . $tr("schedule[$i][title]", t('events.field.title'), $v['title'] ?? [])
        . $tr("schedule[$i][location]", t('events.field.place_name'), $v['location'] ?? [])
        . $tr("schedule[$i][description]", t('events.field.description'), $v['description'] ?? [], true),
        false // the schedule is sorted by date and time
    ),
    'faq' => static fn (string $i, array $v) => $row(
        $tr("faq[$i][q]", t('events.field.question'), $v['q'] ?? [])
        . $tr("faq[$i][a]", t('events.field.answer'), $v['a'] ?? [], true)
    ),
];
$help = ['locations' => 'events.locations_help', 'schedule' => 'events.schedule_help', 'faq' => 'events.faq_help'];
$titles = ['locations' => 'event.location', 'schedule' => 'event.schedule', 'faq' => 'event.faq'];
?>
<form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/program')) ?>" novalidate class="space-y-6">
    <?= csrf_field() ?>
    <?php foreach ($rows as $key => $render):
        $items = is_array($old[$key] ?? null) ? array_values($old[$key]) : $event[$key]; ?>
        <section class="<?= $card ?>" data-repeater>
            <div>
                <h2 class="<?= $h2 ?>"><?= e(t($titles[$key])) ?></h2>
                <p class="mt-1 text-xs text-gray-500"><?= e(t($help[$key])) ?></p>
                <?php if (isset($errors[$key])): ?><p class="mt-1 text-sm text-red-600"><?= e(t($errors[$key])) ?></p><?php endif; ?>
            </div>
            <div class="space-y-3" data-repeater-list>
                <?php foreach ($items as $i => $item): ?><?= $render((string) $i, is_array($item) ? $item : []) ?><?php endforeach; ?>
            </div>
            <template data-repeater-template><?= $render('__INDEX__', []) ?></template>
            <button type="button" data-repeater-add class="rounded-md border border-dashed border-gray-400 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">+ <?= e(t('app.add')) ?></button>
        </section>
    <?php endforeach; ?>
    <?= $save ?>
</form>
