<?php
/**
 * Helpers shared by the edit tabs. After a failed save the submitted values come back from
 * $_SESSION['_old'] so nothing typed is lost.
 */
$old = $_SESSION['_old'] ?? [];
$val = static fn (string $key, mixed $current) => array_key_exists($key, $old) ? $old[$key] : $current;
$field = static fn (array $args) => App\Core\View::partial('field', $args + ['errors' => $errors]);
$trfield = static fn (array $args) => App\Core\View::partial('trfield', $args + ['errors' => $errors]);
$card = 'space-y-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm';
$h2 = 'text-sm font-semibold uppercase tracking-wide text-gray-500';
$save = '<div class="sticky bottom-0 -mx-1 flex justify-end bg-gray-50/90 px-1 py-3 backdrop-blur"><button type="submit" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-semibold text-white hover:bg-gray-700">' . e(t('app.save')) . '</button></div>';
