<?php
/** Shared wrapper for a block. @var string $id @var string $heading @var string $body (safe HTML) */
?>
<section id="<?= e($id) ?>" class="border-b border-gray-100 py-8 last:border-b-0">
    <h2 class="mb-4 text-xl font-semibold text-gray-900"><?= e($heading) ?></h2>
    <?= $body ?>
</section>
