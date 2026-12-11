<?php
/**
 * @var string|null $pageTitle
 * @var array|null $meta  description, canonical, image (absolute URL), type, jsonld (array), accent (#rrggbb), noindex,
 *                       scripts (extra files under assets/js)
 */
$siteName = (string) setting('site.name', config('app.name'));
$meta ??= [];
$title = isset($pageTitle) && $pageTitle !== '' && $pageTitle !== $siteName ? $pageTitle . ' · ' . $siteName : $siteName;
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<?php if (!empty($meta['description'])): ?>
<meta name="description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<?php if (!empty($meta['noindex'])): ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<?php if (!empty($meta['canonical'])): ?>
<link rel="canonical" href="<?= e($meta['canonical']) ?>">
<meta property="og:url" content="<?= e($meta['canonical']) ?>">
<meta property="og:title" content="<?= e($pageTitle ?? $siteName) ?>">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:type" content="<?= e($meta['type'] ?? 'website') ?>">
<meta property="og:locale" content="<?= e(App\Core\Lang::locale() === 'el' ? 'el_GR' : 'en_US') ?>">
<?php if (!empty($meta['description'])): ?>
<meta property="og:description" content="<?= e($meta['description']) ?>">
<?php endif; ?>
<meta name="twitter:card" content="<?= !empty($meta['image']) ? 'summary_large_image' : 'summary' ?>">
<?php if (!empty($meta['image'])): ?>
<meta property="og:image" content="<?= e($meta['image']) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:image" content="<?= e($meta['image']) ?>">
<?php endif; ?>
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php if (!empty($meta['accent']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $meta['accent'])): ?>
<style nonce="<?= e(App\Core\Csp::nonce()) ?>">:root{--accent:<?= e($meta['accent']) ?>}</style>
<?php endif; ?>
<?php if (!empty($meta['jsonld'])): ?>
<script type="application/ld+json"><?= json_encode($meta['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach ((array) ($meta['scripts'] ?? []) as $script): ?>
<script src="<?= e(asset('js/' . $script)) ?>" defer></script>
<?php endforeach; ?>
