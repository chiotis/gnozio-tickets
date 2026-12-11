<?php
/** @var array $event @var array $errors */
include __DIR__ . '/_form.php';
$org = $event['organiser'];
?>
<form method="post" action="<?= e(url('/admin/events/' . $event['slug'] . '/content')) ?>" novalidate class="space-y-6">
    <?= csrf_field() ?>
    <p class="text-sm text-gray-600"><?= e(t('events.markdown_help')) ?></p>
    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('event.about')) ?></h2>
        <?= $trfield(['name' => 'about', 'label' => t('events.field.about'), 'value' => $val('about', App\Models\Event::aboutSections((string) $event['body'])), 'textarea' => true, 'rows' => 12]) ?>
    </section>
    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('event.policies')) ?></h2>
        <?= $trfield(['name' => 'policies', 'label' => t('events.field.policies'), 'value' => $val('policies', $event['policies']), 'textarea' => true, 'rows' => 6]) ?>
    </section>
    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('event.organiser')) ?></h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <?= $field(['name' => 'organiser_name', 'label' => t('events.field.organiser_name'), 'value' => (string) $val('organiser_name', $org['name'])]) ?>
            <?= $field(['name' => 'organiser_email', 'label' => t('auth.email'), 'type' => 'email', 'value' => (string) $val('organiser_email', $org['email'])]) ?>
            <?= $field(['name' => 'organiser_phone', 'label' => t('account.phone'), 'value' => (string) $val('organiser_phone', $org['phone'])]) ?>
        </div>
        <?= $trfield(['name' => 'organiser_text', 'label' => t('events.field.organiser_text'), 'value' => $val('organiser_text', $org['text']), 'textarea' => true, 'rows' => 4]) ?>
        <div>
            <label for="f-organiser_links" class="mb-1 block text-sm font-medium text-gray-700"><?= e(t('events.field.organiser_links')) ?></label>
            <textarea id="f-organiser_links" name="organiser_links" rows="3" class="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-gray-500 focus:outline-none focus:ring-2 focus:ring-gray-200"><?= e((string) $val('organiser_links', implode("\n", $org['links']))) ?></textarea>
            <?php if (isset($errors['organiser_links'])): ?><p class="mt-1 text-sm text-red-600"><?= e(t($errors['organiser_links'])) ?></p><?php else: ?><p class="mt-1 text-xs text-gray-500"><?= e(t('events.field.organiser_links_help')) ?></p><?php endif; ?>
        </div>
    </section>
    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('event.video')) ?></h2>
        <?= $field(['name' => 'video_url', 'label' => t('events.field.video_url'), 'value' => (string) $val('video_url', $event['video_url']), 'help' => t('events.field.video_help')]) ?>
    </section>
    <section class="<?= $card ?>">
        <h2 class="<?= $h2 ?>"><?= e(t('events.block.custom')) ?></h2>
        <?= $trfield(['name' => 'custom_title', 'label' => t('events.field.custom_title'), 'value' => $val('custom_title', $event['custom']['title'])]) ?>
        <?= $trfield(['name' => 'custom_body', 'label' => t('events.field.custom_body'), 'value' => $val('custom_body', $event['custom']['body']), 'textarea' => true, 'rows' => 6]) ?>
    </section>
    <?= $save ?>
</form>
