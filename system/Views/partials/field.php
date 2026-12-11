<?php
/**
 * A labelled form field.
 * @var string $name  @var string $label  @var string $type  @var string $value
 * @var array $errors  @var string|null $help  @var array|null $options (for selects: value => label)
 */
$type ??= 'text';
$value ??= '';
$errors ??= [];
$help ??= null;
$options ??= null;
$autocomplete ??= null;
$required ??= false;
$error = $errors[$name] ?? null;
$id = 'f-' . $name;
$inputClass = 'block w-full rounded-md border bg-white px-3 py-2 text-sm text-gray-900 shadow-sm focus:outline-none focus:ring-2 '
    . ($error ? 'border-red-400 focus:ring-red-200' : 'border-gray-300 focus:border-gray-500 focus:ring-gray-200');
?>
<div>
    <label for="<?= e($id) ?>" class="mb-1 block text-sm font-medium text-gray-700"><?= e($label) ?></label>
    <?php if ($options !== null): ?>
        <select id="<?= e($id) ?>" name="<?= e($name) ?>" class="<?= e($inputClass) ?>">
            <?php foreach ($options as $optValue => $optLabel): ?>
                <option value="<?= e($optValue) ?>" <?= (string) $optValue === (string) $value ? 'selected' : '' ?>><?= e($optLabel) ?></option>
            <?php endforeach; ?>
        </select>
    <?php else: ?>
        <input id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>"
               class="<?= e($inputClass) ?>"
               <?= $autocomplete ? 'autocomplete="' . e($autocomplete) . '"' : '' ?>
               <?= $required ? 'required' : '' ?>
               <?= $error ? 'aria-invalid="true" aria-describedby="' . e($id) . '-error"' : '' ?>>
    <?php endif; ?>
    <?php if ($error): ?>
        <p id="<?= e($id) ?>-error" class="mt-1 text-sm text-red-600"><?= e(t($error)) ?></p>
    <?php elseif ($help): ?>
        <p class="mt-1 text-xs text-gray-500"><?= e($help) ?></p>
    <?php endif; ?>
</div>
