<?php
/**
 * A translatable field: one input (or textarea) per language, side by side on desktop.
 * @var string $name  @var string $label  @var array $value ['el' => .., 'en' => ..]
 * @var array $errors  @var bool|null $textarea  @var int|null $rows  @var string|null $help
 */
$errors ??= [];
$textarea ??= false;
$rows ??= 4;
$help ??= null;
$value = is_array($value ?? null) ? $value : [];
$error = $errors[$name] ?? null;
$inputClass = 'block w-full rounded-md border bg-white px-3 py-2 text-sm text-gray-900 shadow-sm focus:outline-none focus:ring-2 '
    . ($error ? 'border-red-400 focus:ring-red-200' : 'border-gray-300 focus:border-gray-500 focus:ring-gray-200');
?>
<fieldset>
    <legend class="mb-1 block text-sm font-medium text-gray-700"><?= e($label) ?></legend>
    <div class="grid grid-cols-1 gap-2 <?= $textarea ? 'lg:grid-cols-2' : 'sm:grid-cols-2' ?>">
        <?php foreach (App\Core\Lang::AVAILABLE as $code => $langName): $id = 'f-' . $name . '-' . $code; ?>
            <div class="relative">
                <label for="<?= e($id) ?>" class="pointer-events-none absolute right-2 top-2 rounded bg-gray-100 px-1.5 text-[10px] font-semibold uppercase text-gray-500"><?= e($code) ?></label>
                <?php if ($textarea): ?>
                    <textarea id="<?= e($id) ?>" name="<?= e($name) ?>[<?= e($code) ?>]" rows="<?= (int) $rows ?>" lang="<?= e($code) ?>" class="<?= e($inputClass) ?> pr-10"><?= e($value[$code] ?? '') ?></textarea>
                <?php else: ?>
                    <input id="<?= e($id) ?>" name="<?= e($name) ?>[<?= e($code) ?>]" type="text" value="<?= e($value[$code] ?? '') ?>" lang="<?= e($code) ?>" class="<?= e($inputClass) ?> pr-10">
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($error): ?>
        <p class="mt-1 text-sm text-red-600"><?= e(t($error)) ?></p>
    <?php elseif ($help): ?>
        <p class="mt-1 text-xs text-gray-500"><?= e($help) ?></p>
    <?php endif; ?>
</fieldset>
