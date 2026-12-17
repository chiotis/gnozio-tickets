<?php
/** @var array $event @var array $errors */
use App\Controllers\Admin\EventsController as C;
include __DIR__ . '/_form.php';
$tz = (string) $val('timezone', $event['timezone']);
$dt = static fn (string $key) => is_string($old[$key] ?? null) ? $old[$key] : C::fromUtc($event[$key], $tz);
?>
<form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/details')) ?>" novalidate class="space-y-6">
    <?= csrf_field() ?>
    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('events.section.basics')) ?></h2>
        <?= $trfield(['name' => 'title', 'label' => t('events.field.title'), 'value' => $val('title', $event['title'])]) ?>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <?= $field(['name' => 'slug', 'label' => t('events.field.slug'), 'value' => (string) $val('slug', $event['slug']), 'help' => t('events.field.slug_change_help')]) ?>
            <?= $field(['name' => 'status', 'label' => t('events.status'), 'value' => (string) $val('status', $event['status']),
                'options' => array_combine(App\Models\Event::STATUSES, array_map(fn ($s) => t('events.status.' . $s), App\Models\Event::STATUSES))]) ?>
        </div>
        <?= $trfield(['name' => 'summary', 'label' => t('events.field.summary'), 'value' => $val('summary', $event['summary']), 'help' => t('events.field.summary_help')]) ?>
        <?= $trfield(['name' => 'hero_subtitle', 'label' => t('events.field.subtitle'), 'value' => $val('hero_subtitle', $event['hero']['subtitle'])]) ?>
    </section>

    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('events.section.dates')) ?></h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <?= $field(['name' => 'starts_at', 'label' => t('events.field.starts_at'), 'type' => 'datetime-local', 'value' => $dt('starts_at')]) ?>
            <?= $field(['name' => 'ends_at', 'label' => t('events.field.ends_at'), 'type' => 'datetime-local', 'value' => $dt('ends_at')]) ?>
            <?= $field(['name' => 'booking_opens_at', 'label' => t('events.field.booking_opens_at'), 'type' => 'datetime-local', 'value' => $dt('booking_opens_at'), 'help' => t('events.field.booking_opens_help')]) ?>
            <?= $field(['name' => 'booking_closes_at', 'label' => t('events.field.booking_closes_at'), 'type' => 'datetime-local', 'value' => $dt('booking_closes_at'), 'help' => t('events.field.booking_closes_help')]) ?>
        </div>
        <?= $field(['name' => 'timezone', 'label' => t('settings.timezone'), 'value' => $tz, 'options' => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())]) ?>
    </section>

    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('events.section.price')) ?></h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <?= $field(['name' => 'from_price', 'label' => t('events.field.from_price'), 'type' => 'text',
                'value' => (string) $val('from_price', $event['from_price_cents'] !== null ? number_format($event['from_price_cents'] / 100, $event['from_price_cents'] % 100 ? 2 : 0, '.', '') : ''),
                'help' => t('events.field.from_price_help')]) ?>
            <?= $field(['name' => 'currency', 'label' => t('events.field.currency'), 'value' => (string) $val('currency', $event['currency']), 'options' => ['EUR' => 'EUR €', 'USD' => 'USD $', 'GBP' => 'GBP £']]) ?>
            <?= $field(['name' => 'accent', 'label' => t('events.field.accent'), 'type' => 'color', 'value' => (string) $val('accent', $event['accent'])]) ?>
        </div>
        <?= $trfield(['name' => 'balance_instructions', 'label' => t('events.field.balance_instructions'), 'value' => $val('balance_instructions', $event['balance_instructions']), 'textarea' => true, 'rows' => 3, 'help' => t('events.field.balance_instructions_help')]) ?>
    </section>

    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('events.section.contact')) ?></h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <?= $field(['name' => 'contact_email', 'label' => t('events.field.contact_email'), 'type' => 'email', 'value' => (string) $val('contact_email', $event['contact_email'])]) ?>
            <?= $field(['name' => 'terms_url', 'label' => t('events.field.terms_url'), 'value' => (string) $val('terms_url', $event['terms_url']), 'help' => t('events.field.url_help')]) ?>
            <?= $field(['name' => 'privacy_url', 'label' => t('events.field.privacy_url'), 'value' => (string) $val('privacy_url', $event['privacy_url']), 'help' => t('events.field.url_help')]) ?>
        </div>
        <?= $field(['name' => 'notify_emails', 'label' => t('events.field.notify_emails'), 'value' => (string) $val('notify_emails', $event['notify_emails']), 'help' => t('events.field.notify_emails_help')]) ?>
        <?php $defaultRetention = (string) setting('privacy.retention_months', ''); ?>
        <?= $field(['name' => 'retention_months', 'label' => t('privacy.event_retention'), 'type' => 'number',
            'value' => (string) $val('retention_months', (string) ($event['retention_months'] ?? '')),
            'help' => $defaultRetention !== '' ? t('privacy.event_retention_default', ['months' => $defaultRetention]) : t('privacy.event_retention_keep')]) ?>
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="hero_overlay" value="1" class="h-4 w-4 rounded border-gray-300" <?= $val('hero_overlay', $event['hero']['overlay'] ? '1' : '') ? 'checked' : '' ?>>
            <?= e(t('events.field.overlay')) ?>
        </label>
    </section>
    <?= $save ?>
</form>

<?php if ($event['status'] === 'draft'): ?>
    <form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/delete')) ?>" class="mt-8 rounded-lg border border-red-200 bg-white p-5" data-confirm="<?= e(t('events.delete_confirm')) ?>">
        <?= csrf_field() ?>
        <p class="mb-3 text-sm text-gray-600"><?= e(t('events.delete_help')) ?></p>
        <button type="submit" class="rounded-md border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50"><?= e(t('events.delete')) ?></button>
    </form>
<?php endif; ?>
