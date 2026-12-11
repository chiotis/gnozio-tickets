<?php /** @var string $status */
$colours = ['draft' => 'bg-gray-100 text-gray-700', 'published' => 'bg-green-100 text-green-800', 'archived' => 'bg-amber-100 text-amber-800'];
?>
<span class="inline-flex items-center rounded px-2 py-0.5 text-xs font-medium <?= $colours[$status] ?? $colours['draft'] ?>"><?= e(t('events.status.' . $status)) ?></span>
