<?php
/** @var string|null $pageTitle */
$siteName = (string) setting('site.name', config('app.name'));
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(isset($pageTitle) && $pageTitle !== $siteName ? $pageTitle . ' · ' . $siteName : $siteName) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
